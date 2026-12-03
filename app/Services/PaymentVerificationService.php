<?php
declare(strict_types=1);

/**
 * Dịch vụ Xác minh Webhook / IPN và Return URL thanh toán (Idempotent & ACID FOR UPDATE).
 * Tuyệt đối không xác nhận đơn khi chữ ký sai, số tiền lệch hoặc từ Return URL trình duyệt đơn thuần.
 */
class PaymentVerificationService
{
    /**
     * Xử lý Webhook / IPN từ máy chủ cổng thanh toán hoặc đối tác ngân hàng.
     */
    public static function processWebhook(
        PDO $pdo,
        string $providerCode,
        array $headers,
        string $rawBody,
        array $params,
        string $sourceIp = ''
    ): array {
        $provider = PaymentService::resolveProvider($pdo, $providerCode);
        $parsed = $provider->verifyWebhook($headers, $rawBody, $params);

        $sigValid    = !empty($parsed['signature_valid']);
        $eventId     = !empty($parsed['event_id']) ? sanitize_string((string)$parsed['event_id'], 120) : null;
        $txRef       = trim((string)($parsed['transaction_reference'] ?? ''));
        $providerTxId= !empty($parsed['provider_transaction_id']) ? trim((string)$parsed['provider_transaction_id']) : null;
        $recvAmount  = round((float)($parsed['amount'] ?? 0.0), 2);
        $targetStatus= (string)($parsed['status'] ?? 'failed');
        $safePayload = json_encode($parsed['raw_sanitized'] ?? bloomora_mask_sensitive_payload($params), JSON_UNESCAPED_UNICODE);

        // 1. LUÔN xác thực chữ ký / API Key trước tiên (không tiết lộ trạng thái duplicate nếu chữ ký giả mạo)
        if (!$sigValid) {
            $logEventId = $eventId;
            if ($logEventId !== null) {
                $existsChk = $pdo->prepare("SELECT id FROM payment_webhooks WHERE provider = :prov AND event_id = :ev LIMIT 1");
                $existsChk->execute([':prov' => $provider->getProviderCode(), ':ev' => $logEventId]);
                if ($existsChk->fetchColumn()) {
                    // Không ghi đè bản ghi Webhook hợp lệ trước đó; ghi nhật ký thử xâm nhập riêng biệt
                    $logEventId = null;
                }
            }
            $whId = self::recordIncomingWebhook($pdo, $provider->getProviderCode(), $logEventId, $txRef, $providerTxId, $safePayload, false, $sourceIp);
            self::finishWebhook($pdo, $whId, 'failed', 401, (string)($parsed['response_message'] ?? 'Chữ ký không hợp lệ'));
            return [
                'ok'          => false,
                'duplicate'   => false,
                'rsp_code'    => '97',
                'http_status' => 401,
                'message'     => 'Invalid signature',
            ];
        }

        // 2. Chống Webhook gửi lặp theo (provider, event_id) sau khi đã xác thực chữ ký hợp lệ
        if ($eventId !== null) {
            $dupChk = $pdo->prepare("SELECT id, processing_status, signature_valid FROM payment_webhooks WHERE provider = :prov AND event_id = :ev LIMIT 1");
            $dupChk->execute([':prov' => $provider->getProviderCode(), ':ev' => $eventId]);
            if ($prevWh = $dupChk->fetch(PDO::FETCH_ASSOC)) {
                if ($prevWh['processing_status'] === 'processed') {
                    return [
                        'ok'            => true,
                        'duplicate'     => true,
                        'rsp_code'      => '02',
                        'http_status'   => 200,
                        'message'       => 'Order already confirmed (Webhook duplicate ignored cleanly)',
                    ];
                }
            }
        }

        // Ghi nhận bản ghi webhook (hoặc cập nhật nếu event đã nhận trước đó nhưng chưa processed)
        $whId = self::recordIncomingWebhook($pdo, $provider->getProviderCode(), $eventId, $txRef, $providerTxId, $safePayload, true, $sourceIp);

        if ($txRef === '') {
            self::finishWebhook($pdo, $whId, 'ignored', 200, 'Không tìm thấy mã tham chiếu giao dịch trong payload');
            return [
                'ok'          => false,
                'duplicate'   => false,
                'rsp_code'    => '01',
                'http_status' => 200,
                'message'     => 'Transaction reference not found',
            ];
        }

        // 2. Mở Transaction & khóa dòng FOR UPDATE chống race-condition giữa 2 webhook đồng thời
        $pdo->beginTransaction();
        $pStmt = $pdo->prepare("
            SELECT p.*, o.id AS ord_id, o.order_code, o.order_status, o.payment_status AS ord_pay_status,
                   o.total_amount, o.paid_amount
            FROM payments p
            INNER JOIN orders o ON o.id = p.order_id
            WHERE p.transaction_reference = :ref OR o.order_code = :oc
            ORDER BY p.id DESC
            LIMIT 1 FOR UPDATE
        ");
        $pStmt->execute([':ref' => $txRef, ':oc' => $txRef]);
        $payment = $pStmt->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            $pdo->rollBack();
            self::finishWebhook($pdo, $whId, 'ignored', 200, "Không tìm thấy đơn/giao dịch khớp mã {$txRef}");
            return [
                'ok'          => false,
                'duplicate'   => false,
                'rsp_code'    => '01',
                'http_status' => 200,
                'message'     => 'Order not found',
            ];
        }

        $paymentId = (int)$payment['id'];
        $orderId   = (int)$payment['order_id'];
        $expectedAmount = round((float)$payment['amount'], 2);

        // Bổ sung transaction_type='webhook'
        $insTx = $pdo->prepare("
            INSERT INTO payment_transactions (
                payment_id, transaction_reference, provider_transaction_id, amount,
                transaction_type, status, response_code, response_message, response_payload
            ) VALUES (
                :pid, :txref, :ptx, :amt, 'webhook', :st, :rc, :rm, :payload
            )
        ");

        // 3. Nếu Webhook báo thất bại/hủy/hết hạn
        if ($targetStatus !== 'paid') {
            $nextSt = in_array($targetStatus, ['failed', 'cancelled', 'expired', 'processing'], true) ? $targetStatus : 'failed';
            if (in_array($payment['status'], ['pending', 'processing'], true)) {
                $pdo->prepare("UPDATE payments SET status = :st, provider_transaction_id = COALESCE(provider_transaction_id, :ptx) WHERE id = :id")
                    ->execute([':st' => $nextSt, ':ptx' => $providerTxId, ':id' => $paymentId]);
                $pdo->prepare("UPDATE orders SET payment_status = :st WHERE id = :oid AND payment_status IN ('pending','processing','unpaid')")
                    ->execute([':st' => $nextSt, ':oid' => $orderId]);
            }
            $insTx->execute([
                ':pid' => $paymentId, ':txref' => $txRef, ':ptx' => $providerTxId, ':amt' => $recvAmount,
                ':st' => $nextSt, ':rc' => (string)($parsed['response_code'] ?? ''),
                ':rm' => sanitize_string((string)($parsed['response_message'] ?? 'Giao dịch không thành công'), 255),
                ':payload' => $safePayload,
            ]);
            $pdo->commit();
            self::finishWebhook($pdo, $whId, 'processed', 200, "Cập nhật trạng thái {$nextSt}");
            return [
                'ok'          => true,
                'duplicate'   => false,
                'rsp_code'    => '00',
                'http_status' => 200,
                'status'      => $nextSt,
                'message'     => 'Confirm Success',
            ];
        }

        // 4. Kiểm tra trùng thanh toán đã hoàn thành
        if ($payment['status'] === 'paid' || $payment['ord_pay_status'] === 'paid') {
            $sameProviderTx = ($providerTxId !== null && $providerTxId !== '' && $payment['provider_transaction_id'] === $providerTxId);
            if ($sameProviderTx) {
                $pdo->commit();
                self::finishWebhook($pdo, $whId, 'duplicate', 200, 'Giao dịch trùng provider_transaction_id đã xử lý');
                return [
                    'ok'          => true,
                    'duplicate'   => true,
                    'rsp_code'    => '02',
                    'http_status' => 200,
                    'message'     => 'Order already confirmed',
                ];
            }

            // Khách thanh toán 2 lần với mã giao dịch nhà cung cấp khác nhau -> đưa vào đối soát!
            $note = "Phát hiện thanh toán lặp lần 2 (Mã GD mới: {$providerTxId}, số tiền: {$recvAmount}₫). Cần đối soát hoàn tiền.";
            $pdo->prepare("UPDATE payments SET needs_reconciliation = 1, reconciliation_note = :n WHERE id = :id")
                ->execute([':n' => sanitize_string($note, 255), ':id' => $paymentId]);
            $insTx->execute([
                ':pid' => $paymentId, ':txref' => $txRef, ':ptx' => $providerTxId, ':amt' => $recvAmount,
                ':st' => 'double_payment_reconcile', ':rc' => 'DUPLICATE_PAY', ':rm' => sanitize_string($note, 255), ':payload' => $safePayload,
            ]);
            $pdo->commit();
            self::finishWebhook($pdo, $whId, 'processed', 200, $note);
            return [
                'ok'                   => true,
                'duplicate'            => true,
                'needs_reconciliation' => true,
                'rsp_code'             => '02',
                'http_status'          => 200,
                'message'              => 'Order already confirmed (flagged for reconciliation)',
            ];
        }

        // 5. Đối chiếu số tiền chính xác tuyệt đối
        if (abs($recvAmount - $expectedAmount) > 0.01) {
            $note = "Lệch số tiền thanh toán: nhận " . number_format($recvAmount, 0, ',', '.') . "₫ / cần " . number_format($expectedAmount, 0, ',', '.') . "₫";
            $pdo->prepare("UPDATE payments SET needs_reconciliation = 1, reconciliation_note = :n WHERE id = :id")
                ->execute([':n' => sanitize_string($note, 255), ':id' => $paymentId]);
            $insTx->execute([
                ':pid' => $paymentId, ':txref' => $txRef, ':ptx' => $providerTxId, ':amt' => $recvAmount,
                ':st' => 'amount_mismatch', ':rc' => '04', ':rm' => sanitize_string($note, 255), ':payload' => $safePayload,
            ]);
            $pdo->commit();
            self::finishWebhook($pdo, $whId, 'failed', 200, $note);
            return [
                'ok'                   => false,
                'duplicate'            => false,
                'needs_reconciliation' => true,
                'rsp_code'             => '04',
                'http_status'          => 200,
                'message'              => 'Invalid amount',
            ];
        }

        // 6. Kiểm tra giao dịch đến muộn sau khi hết hạn hoặc đơn đã hủy
        $isExpiredNow = ($payment['status'] === 'expired')
            || (!empty($payment['expired_at']) && strtotime((string)$payment['expired_at']) < time());
        $isCancelledOrder = ($payment['order_status'] === 'cancelled');

        if ($isExpiredNow || $isCancelledOrder) {
            $reasonLate = $isCancelledOrder
                ? "Tiền về ({$recvAmount}₫, GD: {$providerTxId}) sau khi đơn hàng #{$payment['order_code']} đã bị HỦY. Cần Admin đối soát/hoàn tiền."
                : "Tiền về ({$recvAmount}₫, GD: {$providerTxId}) sau khi phiên thanh toán đã HẾT HẠN. Cần Admin kiểm tra năng lực giao/tồn kho trước khi xác nhận hoặc hoàn tiền.";
            $pdo->prepare("
                UPDATE payments
                SET needs_reconciliation = 1,
                    reconciliation_note = :n,
                    provider_transaction_id = COALESCE(provider_transaction_id, :ptx)
                WHERE id = :id
            ")->execute([
                ':n'   => sanitize_string($reasonLate, 255),
                ':ptx' => $providerTxId,
                ':id'  => $paymentId,
            ]);
            $insTx->execute([
                ':pid' => $paymentId, ':txref' => $txRef, ':ptx' => $providerTxId, ':amt' => $recvAmount,
                ':st' => 'late_payment_reconcile', ':rc' => 'LATE_TX', ':rm' => sanitize_string($reasonLate, 255), ':payload' => $safePayload,
            ]);
            $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, created_by) VALUES (:oid, :st, :n, NULL)")
                ->execute([':oid' => $orderId, ':st' => $payment['order_status'], ':n' => $reasonLate]);
            $pdo->commit();
            self::finishWebhook($pdo, $whId, 'processed', 200, $reasonLate);
            return [
                'ok'                   => true,
                'duplicate'            => false,
                'needs_reconciliation' => true,
                'rsp_code'             => '00',
                'http_status'          => 200,
                'message'              => 'Late payment flagged for reconciliation',
            ];
        }

        // 7. Mọi điều kiện hợp lệ -> XÁC NHẬN THANH TOÁN & ĐƠN HÀNG ĐÚNG 1 LẦN DUY NHẤT!
        $nowStr = bloomora_now();
        $pdo->prepare("
            UPDATE payments
            SET status = 'paid',
                provider_transaction_id = :ptx,
                paid_at = :paid_at,
                needs_reconciliation = 0
            WHERE id = :id
        ")->execute([
            ':ptx'     => $providerTxId,
            ':paid_at' => $nowStr,
            ':id'      => $paymentId,
        ]);

        // Chỉ chuyển order_status sang 'confirmed' nếu đang chờ thanh toán / mới tiếp nhận (không ghi đè bước đã xử lý sau)
        $nextOrderStatus = in_array($payment['order_status'], ['pending_payment', 'received'], true)
            ? 'confirmed'
            : $payment['order_status'];

        $pdo->prepare("
            UPDATE orders
            SET payment_status = 'paid',
                order_status = :ost,
                payment_confirmed_at = :pcat,
                paid_amount = :pamt
            WHERE id = :oid
        ")->execute([
            ':ost'  => $nextOrderStatus,
            ':pcat' => $nowStr,
            ':pamt' => $recvAmount,
            ':oid'  => $orderId,
        ]);

        $insTx->execute([
            ':pid' => $paymentId, ':txref' => $txRef, ':ptx' => $providerTxId, ':amt' => $recvAmount,
            ':st' => 'paid', ':rc' => (string)($parsed['response_code'] ?? '00'),
            ':rm' => 'Xác nhận thanh toán tự động thành công', ':payload' => $safePayload,
        ]);

        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, created_by) VALUES (:oid, :st, :note, NULL)")
            ->execute([
                ':oid'  => $orderId,
                ':st'   => $nextOrderStatus,
                ':note' => "Hệ thống tự động xác nhận thanh toán qua {$provider->getProviderCode()} (" . number_format($recvAmount, 0, ',', '.') . "₫, mã GD: " . ($providerTxId ?: $txRef) . ").",
            ]);

        log_activity(null, 'auto_payment_confirmed', 'payments', $paymentId, "Tự động xác nhận thanh toán đơn #{$payment['order_code']} ({$provider->getProviderCode()}): {$recvAmount}₫");

        $pdo->commit();
        self::finishWebhook($pdo, $whId, 'processed', 200, 'Xác nhận thanh toán thành công');

        return [
            'ok'                      => true,
            'duplicate'               => false,
            'rsp_code'                => '00',
            'http_status'             => 200,
            'status'                  => 'paid',
            'order_code'              => $payment['order_code'],
            'payment_code'            => $payment['payment_code'],
            'provider_transaction_id' => $providerTxId,
            'message'                 => 'Confirm Success',
        ];
    }

    /**
     * Xử lý Return URL trình duyệt: CHỈ ghi log & xác minh chữ ký tạm thời để hiển thị UI.
     * TUYỆT ĐỐI KHÔNG tự đánh dấu 'paid' chỉ từ Return URL.
     */
    public static function inspectReturnUrl(PDO $pdo, string $providerCode, array $params): array
    {
        $provider = PaymentService::resolveProvider($pdo, $providerCode);
        $parsed = $provider->verifyReturn($params);
        $txRef = trim((string)($parsed['transaction_reference'] ?? ''));

        $payment = null;
        if ($txRef !== '') {
            $st = $pdo->prepare("
                SELECT p.*, o.order_code, o.order_status, o.payment_status AS order_payment_status
                FROM payments p
                INNER JOIN orders o ON o.id = p.order_id
                WHERE p.transaction_reference = :ref
                LIMIT 1
            ");
            $st->execute([':ref' => $txRef]);
            $payment = $st->fetch(PDO::FETCH_ASSOC) ?: null;

            if ($payment) {
                // Ghi log tham khảoReturn URL (không nâng trạng thái thành paid)
                $pdo->prepare("
                    INSERT INTO payment_transactions (
                        payment_id, transaction_reference, provider_transaction_id, amount,
                        transaction_type, status, response_code, response_message, response_payload
                    ) VALUES (:pid, :txref, :ptx, :amt, 'return', :st, :rc, :rm, :pay)
                ")->execute([
                    ':pid'   => (int)$payment['id'],
                    ':txref' => $txRef,
                    ':ptx'   => $parsed['provider_transaction_id'] ?? null,
                    ':amt'   => (float)($parsed['amount'] ?? 0),
                    ':st'    => !empty($parsed['signature_valid']) ? (string)$parsed['status'] : 'invalid_signature',
                    ':rc'    => (string)($parsed['response_code'] ?? ''),
                    ':rm'    => 'Return URL trình duyệt (chờ/đối chiếu trạng thái máy chủ)',
                    ':pay'   => json_encode($parsed['raw_sanitized'] ?? [], JSON_UNESCAPED_UNICODE),
                ]);
            }
        }

        // Trạng thái thực tế đáng tin cậy luôn đọc từ DB (được cập nhật qua Webhook/IPN)
        $dbStatus = $payment['status'] ?? 'unknown';
        $uiState = 'verifying';
        if ($dbStatus === 'paid') {
            $uiState = 'paid';
        } elseif ($dbStatus === 'expired') {
            $uiState = 'expired';
        } elseif ($dbStatus === 'failed' || $dbStatus === 'cancelled') {
            $uiState = 'failed';
        } elseif (!empty($parsed['signature_valid']) && in_array($parsed['status'], ['failed', 'cancelled', 'expired'], true)) {
            $uiState = $parsed['status'] === 'expired' ? 'expired' : 'failed';
        }

        return [
            'ui_state'        => $uiState, // paid | verifying | failed | expired
            'db_status'       => $dbStatus,
            'signature_valid' => !empty($parsed['signature_valid']),
            'payment_code'    => $payment['payment_code'] ?? null,
            'order_code'      => $payment['order_code'] ?? null,
            'message'         => $uiState === 'paid'
                ? 'Giao dịch đã được hệ thống xác nhận thanh toán thành công.'
                : ($uiState === 'verifying'
                    ? 'Đang chờ xác minh kết quả giao dịch từ máy chủ cổng thanh toán (Webhook/IPN).'
                    : 'Giao dịch chưa hoàn tất hoặc đã bị hủy/hết hạn.'),
        ];
    }

    private static function recordIncomingWebhook(
        PDO $pdo,
        string $provider,
        ?string $eventId,
        string $txRef,
        ?string $providerTxId,
        string $payload,
        bool $sigValid,
        string $sourceIp
    ): int {
        if ($eventId !== null) {
            $chk = $pdo->prepare("SELECT id FROM payment_webhooks WHERE provider = :p AND event_id = :e LIMIT 1");
            $chk->execute([':p' => $provider, ':e' => $eventId]);
            if ($id = $chk->fetchColumn()) {
                $pdo->prepare("UPDATE payment_webhooks SET signature_valid = :sv, payload = :pl WHERE id = :id")
                    ->execute([':sv' => $sigValid ? 1 : 0, ':pl' => $payload, ':id' => (int)$id]);
                return (int)$id;
            }
        }

        $ins = $pdo->prepare("
            INSERT INTO payment_webhooks (
                provider, event_id, transaction_reference, provider_transaction_id,
                payload, signature_valid, processing_status, source_ip
            ) VALUES (:p, :ev, :ref, :ptx, :pl, :sv, 'received', :ip)
        ");
        $ins->execute([
            ':p'   => $provider,
            ':ev'  => $eventId,
            ':ref' => $txRef !== '' ? $txRef : null,
            ':ptx' => $providerTxId,
            ':pl'  => $payload,
            ':sv'  => $sigValid ? 1 : 0,
            ':ip'  => $sourceIp ?: null,
        ]);
        return (int)$pdo->lastInsertId();
    }

    private static function finishWebhook(PDO $pdo, int $whId, string $status, int $httpCode, string $msg): void
    {
        try {
            $pdo->prepare("
                UPDATE payment_webhooks
                SET processing_status = :st, http_status = :hc, error_message = :msg, processed_at = NOW()
                WHERE id = :id
            ")->execute([
                ':st'  => $status,
                ':hc'  => $httpCode,
                ':msg' => sanitize_string($msg, 500),
                ':id'  => $whId,
            ]);
        } catch (Throwable $ignore) {}
    }
}
