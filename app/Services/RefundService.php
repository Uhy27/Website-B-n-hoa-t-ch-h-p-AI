<?php
declare(strict_types=1);

/**
 * Dịch vụ Quản lý Hoàn tiền (Toàn phần & Một phần).
 * Không tự động hoàn tiền khi hủy đơn nếu không qua quy trình hoàn tiền có kiểm soát & audit log.
 */
class RefundService
{
    public static function createRefund(PDO $pdo, int $orderId, float $amount, string $reason, int $adminId): array
    {
        $cleanReason = sanitize_string($reason, 255);
        if ($orderId <= 0 || $cleanReason === '') {
            throw new InvalidArgumentException('Vui lòng chọn đơn hàng và nhập lý do hoàn tiền rõ ràng.');
        }

        $pdo->beginTransaction();

        $oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id FOR UPDATE");
        $oStmt->execute([':id' => $orderId]);
        $order = $oStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Đơn hàng không tồn tại.');
        }

        $pStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = :oid AND status IN ('paid', 'partially_refunded') ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $pStmt->execute([':oid' => $orderId]);
        $payment = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$payment) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Đơn hàng chưa có giao dịch đã thanh toán để hoàn tiền.');
        }

        $paidAmount     = round((float)$payment['amount'], 2);
        $alreadyRefunded= round((float)$payment['refunded_amount'], 2);
        $refundable     = round($paidAmount - $alreadyRefunded, 2);

        if ($refundable <= 0) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Giao dịch này đã được hoàn đủ số tiền trước đó.');
        }

        $reqAmount = $amount > 0 ? round($amount, 2) : $refundable;
        if ($reqAmount > $refundable + 0.01) {
            $pdo->rollBack();
            throw new InvalidArgumentException("Số tiền hoàn ({$reqAmount}₫) vượt quá số tiền còn có thể hoàn ({$refundable}₫).");
        }

        $refundRef = 'RF' . $order['order_code'] . '_' . date('His') . random_int(10, 99);
        $insRef = $pdo->prepare("
            INSERT INTO refunds (payment_id, order_id, refund_reference, amount, reason, status, requested_by)
            VALUES (:pid, :oid, :ref, :amt, :rsn, 'processing', :uid)
        ");
        $insRef->execute([
            ':pid' => (int)$payment['id'],
            ':oid' => $orderId,
            ':ref' => $refundRef,
            ':amt' => $reqAmount,
            ':rsn' => $cleanReason,
            ':uid' => $adminId > 0 ? $adminId : null,
        ]);
        $refundId = (int)$pdo->lastInsertId();

        $refundRow = [
            'id'               => $refundId,
            'refund_reference' => $refundRef,
            'amount'           => $reqAmount,
        ];

        $provider = PaymentService::resolveProvider($pdo, (string)$payment['provider']);
        $gwRes = $provider->refund($payment, $refundRow, $reqAmount, $cleanReason);

        if (empty($gwRes['success'])) {
            $pdo->prepare("UPDATE refunds SET status = 'failed', notes = :n WHERE id = :id")
                ->execute([':n' => sanitize_string((string)($gwRes['message'] ?? 'Thất bại'), 500), ':id' => $refundId]);
            $pdo->prepare("
                INSERT INTO payment_transactions (payment_id, transaction_reference, amount, transaction_type, status, response_message, response_payload)
                VALUES (:pid, :ref, :amt, 'refund', 'failed', :msg, :pay)
            ")->execute([
                ':pid' => (int)$payment['id'],
                ':ref' => $refundRef,
                ':amt' => $reqAmount,
                ':msg' => sanitize_string((string)($gwRes['message'] ?? ''), 255),
                ':pay' => !empty($gwRes['raw_response']) ? json_encode($gwRes['raw_response'], JSON_UNESCAPED_UNICODE) : null,
            ]);
            $pdo->commit();
            throw new RuntimeException((string)($gwRes['message'] ?? 'Không thể hoàn tiền qua cổng thanh toán.'));
        }

        $newRefunded = round($alreadyRefunded + $reqAmount, 2);
        $isFull = ($newRefunded >= $paidAmount - 0.01);
        $newPayStatus = $isFull ? 'refunded' : 'partially_refunded';

        $pdo->prepare("UPDATE refunds SET status = 'completed', provider_refund_id = :prid, notes = :n, completed_at = NOW() WHERE id = :id")
            ->execute([
                ':prid' => $gwRes['provider_refund_id'] ?? null,
                ':n'    => sanitize_string((string)($gwRes['message'] ?? ''), 500),
                ':id'   => $refundId,
            ]);

        $pdo->prepare("UPDATE payments SET refunded_amount = :ra, status = :st WHERE id = :pid")
            ->execute([':ra' => $newRefunded, ':st' => $newPayStatus, ':pid' => (int)$payment['id']]);

        $pdo->prepare("UPDATE orders SET payment_status = :st WHERE id = :oid")
            ->execute([':st' => $newPayStatus, ':oid' => $orderId]);

        $pdo->prepare("
            INSERT INTO payment_transactions (payment_id, transaction_reference, provider_transaction_id, amount, transaction_type, status, response_code, response_message, response_payload)
            VALUES (:pid, :ref, :prid, :amt, 'refund', 'completed', '00', :msg, :pay)
        ")->execute([
            ':pid'  => (int)$payment['id'],
            ':ref'  => $refundRef,
            ':prid' => $gwRes['provider_refund_id'] ?? null,
            ':amt'  => $reqAmount,
            ':msg'  => sanitize_string($cleanReason, 255),
            ':pay'  => !empty($gwRes['raw_response']) ? json_encode($gwRes['raw_response'], JSON_UNESCAPED_UNICODE) : null,
        ]);

        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, created_by) VALUES (:oid, :st, :n, :uid)")
            ->execute([
                ':oid'  => $orderId,
                ':st'   => $order['order_status'],
                ':n'    => "Hoàn tiền " . number_format($reqAmount, 0, ',', '.') . "₫ ({$newPayStatus}): {$cleanReason}",
                ':uid'  => $adminId > 0 ? $adminId : null,
            ]);

        log_activity($adminId ?: null, 'refund_payment', 'refunds', $refundId, "Hoàn tiền {$reqAmount}₫ cho đơn #{$order['order_code']}: {$cleanReason}");
        $pdo->commit();

        return [
            'refund_id'        => $refundId,
            'refund_reference' => $refundRef,
            'amount'           => $reqAmount,
            'refunded_total'   => $newRefunded,
            'payment_status'   => $newPayStatus,
            'message'          => (string)($gwRes['message'] ?? 'Đã hoàn tiền thành công.'),
        ];
    }
}
