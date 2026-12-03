<?php
declare(strict_types=1);

/**
 * Dịch vụ Đối soát Thanh toán, Xác nhận thu COD hợp lệ & Kiểm tra chéo với Cổng thanh toán.
 */
class PaymentReconciliationService
{
    /**
     * Xác nhận thu tiền mặt COD hợp lệ từ quy trình giao hàng / nhân viên phân quyền.
     */
    public static function confirmCodCollection(PDO $pdo, int $orderId, int $staffId, string $note = ''): array
    {
        $pdo->beginTransaction();
        $oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id FOR UPDATE");
        $oStmt->execute([':id' => $orderId]);
        $order = $oStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Đơn hàng không tồn tại.');
        }
        if ($order['payment_method'] !== 'cod') {
            $pdo->rollBack();
            throw new InvalidArgumentException('Chỉ áp dụng xác nhận thu tiền mặt cho đơn hàng phương thức COD.');
        }
        if ($order['order_status'] === 'cancelled') {
            $pdo->rollBack();
            throw new InvalidArgumentException('Không thể xác nhận thu tiền COD cho đơn hàng đã hủy.');
        }
        if ($order['payment_status'] === 'paid') {
            $pdo->commit();
            return ['already_paid' => true, 'message' => 'Đơn COD này đã được ghi nhận thu tiền trước đó.'];
        }

        $now = bloomora_now();
        $amt = round((float)$order['total_amount'], 2);

        $pdo->prepare("UPDATE orders SET payment_status = 'paid', paid_amount = :amt, payment_confirmed_at = :now WHERE id = :id")
            ->execute([':amt' => $amt, ':now' => $now, ':id' => $orderId]);

        $pStmt = $pdo->prepare("SELECT id, transaction_reference FROM payments WHERE order_id = :oid ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $pStmt->execute([':oid' => $orderId]);
        $pay = $pStmt->fetch(PDO::FETCH_ASSOC);
        if ($pay) {
            $pdo->prepare("UPDATE payments SET status = 'paid', paid_at = :now WHERE id = :id")
                ->execute([':now' => $now, ':id' => (int)$pay['id']]);
            $pdo->prepare("
                INSERT INTO payment_transactions (payment_id, transaction_reference, amount, transaction_type, status, response_code, response_message)
                VALUES (:pid, :ref, :amt, 'manual_verify', 'paid', 'COD_PAID', :msg)
            ")->execute([
                ':pid' => (int)$pay['id'],
                ':ref' => $pay['transaction_reference'],
                ':amt' => $amt,
                ':msg' => sanitize_string($note !== '' ? "Thu COD: {$note}" : 'Nhân viên giao hàng xác nhận đã thu đủ tiền mặt COD', 255),
            ]);
        }

        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, created_by) VALUES (:oid, :st, :n, :uid)")
            ->execute([
                ':oid'  => $orderId,
                ':st'   => $order['order_status'],
                ':n'    => 'Xác nhận đã thu tiền COD (' . number_format($amt, 0, ',', '.') . '₫)' . ($note !== '' ? ": {$note}" : ''),
                ':uid'  => $staffId > 0 ? $staffId : null,
            ]);

        log_activity($staffId ?: null, 'confirm_cod_collection', 'orders', $orderId, "Xác nhận thu tiền COD đơn #{$order['order_code']}: {$amt}₫");
        $pdo->commit();

        return ['already_paid' => false, 'message' => "Đã xác nhận thu tiền mặt COD cho đơn {$order['order_code']}."];
    }

    /**
     * Xác minh đối soát thủ công có kiểm soát chặt chẽ (bắt buộc lý do & mã tham chiếu sao kê + audit log).
     * Chỉ dùng cho giao dịch chuyển khoản khi chưa kết nối Webhook ngân hàng hoặc xử lý đối soát lệch.
     */
    public static function manualReconcileVerify(PDO $pdo, int $orderId, int $adminId, string $bankRef, string $reason): array
    {
        $cleanRef = sanitize_string($bankRef, 120);
        $cleanReason = sanitize_string($reason, 255);
        if ($cleanRef === '' || $cleanReason === '') {
            throw new InvalidArgumentException('Bắt buộc nhập mã sao kê/giao dịch ngân hàng đối chứng và lý do xác nhận đối soát.');
        }

        $pdo->beginTransaction();
        $oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id FOR UPDATE");
        $oStmt->execute([':id' => $orderId]);
        $order = $oStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Đơn hàng không tồn tại.');
        }

        $pStmt = $pdo->prepare("SELECT * FROM payments WHERE order_id = :oid ORDER BY id DESC LIMIT 1 FOR UPDATE");
        $pStmt->execute([':oid' => $orderId]);
        $payment = $pStmt->fetch(PDO::FETCH_ASSOC);
        if (!$payment) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Không tìm thấy phiên thanh toán cho đơn hàng này.');
        }

        if ($order['payment_status'] === 'paid' && (int)$payment['needs_reconciliation'] === 0) {
            $pdo->commit();
            return ['message' => 'Giao dịch đã ở trạng thái Đã thanh toán và khớp đối soát.'];
        }

        $now = bloomora_now();
        $amt = round((float)$payment['amount'], 2);

        $pdo->prepare("
            UPDATE payments
            SET status = 'paid',
                provider_transaction_id = COALESCE(NULLIF(provider_transaction_id, ''), :ptx),
                paid_at = COALESCE(paid_at, :now),
                needs_reconciliation = 0,
                reconciliation_note = :note
            WHERE id = :id
        ")->execute([
            ':ptx'  => $cleanRef,
            ':now'  => $now,
            ':note' => "Đối soát bởi Admin #{$adminId}: {$cleanReason} (Ref: {$cleanRef})",
            ':id'   => (int)$payment['id'],
        ]);

        $nextOrderSt = in_array($order['order_status'], ['pending_payment', 'received'], true) ? 'confirmed' : $order['order_status'];
        $pdo->prepare("
            UPDATE orders
            SET payment_status = 'paid',
                order_status = :ost,
                paid_amount = :amt,
                payment_confirmed_at = COALESCE(payment_confirmed_at, :now)
            WHERE id = :oid
        ")->execute([':ost' => $nextOrderSt, ':amt' => $amt, ':now' => $now, ':oid' => $orderId]);

        $pdo->prepare("
            INSERT INTO payment_transactions (payment_id, transaction_reference, provider_transaction_id, amount, transaction_type, status, response_code, response_message)
            VALUES (:pid, :ref, :ptx, :amt, 'reconcile', 'paid', 'ADMIN_RECONCILED', :msg)
        ")->execute([
            ':pid' => (int)$payment['id'],
            ':ref' => $payment['transaction_reference'],
            ':ptx' => $cleanRef,
            ':amt' => $amt,
            ':msg' => "Admin #{$adminId} đối soát thủ công: {$cleanReason}",
        ]);

        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, created_by) VALUES (:oid, :st, :n, :uid)")
            ->execute([
                ':oid' => $orderId,
                ':st'  => $nextOrderSt,
                ':n'   => "Đối soát khớp sao kê ({$cleanRef}): {$cleanReason}",
                ':uid' => $adminId > 0 ? $adminId : null,
            ]);

        log_activity($adminId ?: null, 'manual_reconcile_payment', 'payments', (int)$payment['id'], "Đối soát đơn #{$order['order_code']} với mã {$cleanRef}: {$cleanReason}");
        $pdo->commit();

        return ['message' => "Đã hoàn tất đối soát đơn {$order['order_code']} (Ref: {$cleanRef})."];
    }
}
