<?php
declare(strict_types=1);

/**
 * Dịch vụ quản lý khởi tạo thanh toán, thử lại thanh toán và tra cứu trạng thái giao dịch.
 */
class PaymentService
{
    public static function resolveProvider(PDO $pdo, string $methodOrProvider): PaymentGatewayInterface
    {
        $key = strtolower(trim($methodOrProvider));
        $cfg = bloomora_payment_config();
        return match ($key) {
            'vnpay'                => new VNPayProvider($cfg),
            'momo'                 => new MoMoProvider($cfg),
            'vietqr', 'bank_transfer' => new BankTransferProvider($cfg, $pdo),
            'cod'                  => new CodProvider(),
            default                => new BankTransferProvider($cfg, $pdo),
        };
    }

    public static function mapMethodToProviderCode(string $paymentMethod): string
    {
        return match (strtolower(trim($paymentMethod))) {
            'vnpay'                   => 'vnpay',
            'momo'                    => 'momo',
            'cod'                     => 'cod',
            'vietqr', 'bank_transfer' => 'bank_transfer',
            default                   => 'bank_transfer',
        };
    }

    public static function generateUniquePaymentCode(PDO $pdo, string $orderCode, int $attempt = 1): string
    {
        $suffix = $attempt > 1 ? ('R' . $attempt) : '';
        $base = 'PAY' . $orderCode . $suffix;
        $st = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE payment_code = :c");
        $st->execute([':c' => $base]);
        if ((int)$st->fetchColumn() === 0) {
            return $base;
        }
        return 'PAY' . $orderCode . 'T' . random_int(100, 999);
    }

    public static function generateUniqueTxReference(PDO $pdo, string $orderCode, int $attempt = 1): string
    {
        $suffix = $attempt > 1 ? ('R' . $attempt) : '';
        $base = 'BM' . $orderCode . $suffix;
        $st = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE transaction_reference = :r");
        $st->execute([':r' => $base]);
        if ((int)$st->fetchColumn() === 0) {
            return $base;
        }
        return 'BM' . $orderCode . random_int(100, 999);
    }

    /**
     * Khởi tạo phiên thanh toán gắn với đơn hàng (bên trong transaction đang mở).
     */
    public static function createPaymentForOrder(PDO $pdo, array $order, int $attempt = 1, array $options = []): array
    {
        $cfg = bloomora_payment_config();
        $orderId = (int)$order['id'];
        $orderCode = (string)$order['order_code'];
        $method = strtolower((string)($order['payment_method'] ?? 'vietqr'));
        $providerCode = self::mapMethodToProviderCode($method);
        $provider = self::resolveProvider($pdo, $providerCode);
        $amount = round((float)$order['total_amount'], 2);

        $paymentCode = self::generateUniquePaymentCode($pdo, $orderCode, $attempt);
        $txRef       = self::generateUniqueTxReference($pdo, $orderCode, $attempt);

        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $now = new DateTimeImmutable('now', $tz);
        $expiredAt = ($providerCode === 'cod')
            ? null
            : $now->modify('+' . (int)$cfg['expire_minutes'] . ' minutes')->format('Y-m-d H:i:s');

        $paymentDraft = [
            'order_id'              => $orderId,
            'payment_code'          => $paymentCode,
            'payment_method'        => $method,
            'provider'              => $providerCode,
            'amount'                => $amount,
            'currency'              => 'VND',
            'status'                => 'pending',
            'transaction_reference' => $txRef,
            'expired_at'            => $expiredAt,
        ];

        $initRes = $provider->createPayment($order, $paymentDraft, $options);
        $isConfigured = (bool)($initRes['configured'] ?? false);
        $paymentUrl   = $initRes['payment_url'] ?? null;
        $qrContent    = $initRes['qr_content'] ?? null;
        $qrImageUrl   = $initRes['qr_image_url'] ?? null;

        // Nếu chọn MoMo nhưng chưa cấu hình MoMo Merchant API v2 -> vẫn cung cấp thông tin SĐT MoMo cửa hàng nếu có, nhưng gắn cờ chưa cấu hình API tự động
        $meta = [
            'provider_configured' => $isConfigured,
            'webhook_configured'  => $initRes['webhook_configured'] ?? $isConfigured,
            'bank_info'           => $initRes['bank_info'] ?? null,
            'notice_message'      => $initRes['message'] ?? null,
            'attempt'             => $attempt,
            'env'                 => $cfg['env'],
        ];

        if ($providerCode === 'momo' && !$isConfigured) {
            try {
                $momoPhone = (string)$pdo->query("SELECT key_value FROM store_settings WHERE key_name = 'momo_phone' LIMIT 1")->fetchColumn();
                if ($momoPhone !== '') {
                    $meta['fallback_momo_phone'] = $momoPhone;
                }
            } catch (Throwable $ignore) {}
        }

        $ins = $pdo->prepare("
            INSERT INTO payments (
                order_id, payment_code, payment_method, provider, amount, currency,
                status, transaction_reference, payment_url, qr_content, qr_image_url,
                is_sandbox, meta_json, expired_at
            ) VALUES (
                :oid, :pcode, :pmethod, :prov, :amt, 'VND',
                'pending', :txref, :purl, :qr, :qrimg,
                :sb, :meta, :exp
            )
        ");
        $ins->execute([
            ':oid'     => $orderId,
            ':pcode'   => $paymentCode,
            ':pmethod' => $method,
            ':prov'    => $providerCode,
            ':amt'     => $amount,
            ':txref'   => $txRef,
            ':purl'    => $paymentUrl,
            ':qr'      => $qrContent,
            ':qrimg'   => $qrImageUrl,
            ':sb'      => ($cfg['env'] === 'production') ? 0 : 1,
            ':meta'    => json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':exp'     => $expiredAt,
        ]);
        $paymentId = (int)$pdo->lastInsertId();

        // Đồng bộ payment_expires_at trên orders
        $pdo->prepare("UPDATE orders SET payment_expires_at = :exp WHERE id = :oid")
            ->execute([':exp' => $expiredAt, ':oid' => $orderId]);

        // Lưu lịch sử khởi tạo vào payment_transactions
        $pdo->prepare("
            INSERT INTO payment_transactions (
                payment_id, transaction_reference, amount, transaction_type, status,
                response_code, response_message, request_payload, response_payload
            ) VALUES (
                :pid, :txref, :amt, 'create', :st, :rc, :rm, :req, :res
            )
        ")->execute([
            ':pid'   => $paymentId,
            ':txref' => $txRef,
            ':amt'   => $amount,
            ':st'    => !empty($initRes['success']) ? 'pending' : 'unconfigured',
            ':rc'    => !empty($initRes['success']) ? '00' : 'NOT_CONFIGURED',
            ':rm'    => sanitize_string((string)($initRes['message'] ?? ''), 255),
            ':req'   => !empty($initRes['request_payload']) ? json_encode($initRes['request_payload'], JSON_UNESCAPED_UNICODE) : null,
            ':res'   => !empty($initRes['response_payload']) ? json_encode($initRes['response_payload'], JSON_UNESCAPED_UNICODE) : null,
        ]);

        return [
            'payment_id'            => $paymentId,
            'payment_code'          => $paymentCode,
            'transaction_reference' => $txRef,
            'payment_method'        => $method,
            'provider'              => $providerCode,
            'amount'                => $amount,
            'currency'              => 'VND',
            'status'                => 'pending',
            'payment_url'           => $paymentUrl,
            'qr_content'            => $qrContent,
            'qr_image_url'          => $qrImageUrl,
            'bank_info'             => $meta['bank_info'],
            'fallback_momo_phone'   => $meta['fallback_momo_phone'] ?? null,
            'provider_configured'   => $isConfigured,
            'webhook_configured'    => (bool)$meta['webhook_configured'],
            'is_sandbox'            => ($cfg['env'] !== 'production'),
            'sandbox_simulator'     => (bool)$cfg['sandbox_simulator'],
            'expired_at'            => $expiredAt,
            'notice_message'        => $meta['notice_message'],
        ];
    }

    /**
     * Tạo giao dịch thanh toán mới cho đơn hàng chưa thanh toán (Retry).
     */
    public static function retryPayment(PDO $pdo, int $orderId, ?string $newMethod = null, array $options = []): array
    {
        $pdo->beginTransaction();
        $oStmt = $pdo->prepare("SELECT * FROM orders WHERE id = :id FOR UPDATE");
        $oStmt->execute([':id' => $orderId]);
        $order = $oStmt->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Đơn hàng không tồn tại.');
        }

        if ($order['order_status'] === 'cancelled') {
            $pdo->rollBack();
            throw new InvalidArgumentException('Đơn hàng đã bị hủy, không thể thanh toán lại.');
        }
        if (in_array($order['payment_status'], ['paid', 'refunded', 'partially_refunded'], true)) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Đơn hàng đã thanh toán thành công trước đó.');
        }

        // Chống thanh toán trùng nếu đang có Webhook paid vừa vào
        $paidChk = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = :oid AND status = 'paid'");
        $paidChk->execute([':oid' => $orderId]);
        if ((int)$paidChk->fetchColumn() > 0) {
            $pdo->rollBack();
            throw new InvalidArgumentException('Giao dịch trước đó của đơn hàng đã được thanh toán.');
        }

        if ($newMethod !== null && $newMethod !== '') {
            $cleanMethod = strtolower(trim($newMethod));
            if (!in_array($cleanMethod, ['vietqr', 'bank_transfer', 'vnpay', 'momo', 'cod'], true)) {
                $pdo->rollBack();
                throw new InvalidArgumentException('Phương thức thanh toán không hợp lệ.');
            }
            $order['payment_method'] = $cleanMethod;
            $newOrderStatus = ($cleanMethod === 'cod') ? 'received' : 'pending_payment';
            $newPayStatus   = ($cleanMethod === 'cod') ? 'unpaid' : 'pending';
            $pdo->prepare("UPDATE orders SET payment_method = :pm, payment_status = :ps, order_status = :os WHERE id = :id")
                ->execute([':pm' => $cleanMethod, ':ps' => $newPayStatus, ':os' => $newOrderStatus, ':id' => $orderId]);
            $order['order_status'] = $newOrderStatus;
            $order['payment_status'] = $newPayStatus;
        } else {
            $pdo->prepare("UPDATE orders SET payment_status = 'pending' WHERE id = :id AND payment_status IN ('failed','expired','cancelled')")
                ->execute([':id' => $orderId]);
        }

        // Hủy các phiên thanh toán pending/processing cũ để chỉ còn 1 phiên active mới nhất
        $pdo->prepare("UPDATE payments SET status = 'cancelled' WHERE order_id = :oid AND status IN ('pending', 'processing')")
            ->execute([':oid' => $orderId]);

        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = :oid");
        $cntStmt->execute([':oid' => $orderId]);
        $attempt = (int)$cntStmt->fetchColumn() + 1;

        $paymentData = self::createPaymentForOrder($pdo, $order, $attempt, $options);
        $pdo->commit();
        return $paymentData;
    }

    /**
     * Đồng bộ trạng thái hết hạn (expired) và trả về trạng thái hiện tại cho Client/Admin.
     */
    public static function getPaymentStatus(PDO $pdo, string $code): array
    {
        $clean = strtoupper(trim($code));
        if ($clean === '') {
            throw new InvalidArgumentException('Thiếu mã thanh toán hoặc mã đơn hàng.');
        }

        $st = $pdo->prepare("
            SELECT p.*, o.order_code, o.order_status, o.payment_status AS order_payment_status,
                   o.payment_confirmed_at, o.total_amount, o.paid_amount, o.receiver_name,
                   o.delivery_date, o.delivery_time_slot, o.is_anonymous
            FROM payments p
            INNER JOIN orders o ON o.id = p.order_id
            WHERE p.payment_code = :pc OR p.transaction_reference = :tr OR o.order_code = :oc
            ORDER BY p.id DESC
            LIMIT 1
        ");
        $st->execute([':pc' => $clean, ':tr' => $clean, ':oc' => $clean]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new InvalidArgumentException('Không tìm thấy thông tin giao dịch thanh toán.');
        }

        // Tự động chuyển sang expired nếu đã quá hạn mà vẫn đang pending/processing
        if (in_array($row['status'], ['pending', 'processing'], true) && !empty($row['expired_at'])) {
            $expTs = strtotime((string)$row['expired_at']);
            if ($expTs !== false && $expTs < time()) {
                $pdo->prepare("UPDATE payments SET status = 'expired' WHERE id = :id AND status IN ('pending','processing')")
                    ->execute([':id' => (int)$row['id']]);
                $pdo->prepare("UPDATE orders SET payment_status = 'expired' WHERE id = :oid AND payment_status IN ('pending','processing')")
                    ->execute([':oid' => (int)$row['order_id']]);
                $row['status'] = 'expired';
                $row['order_payment_status'] = 'expired';
            }
        }

        $secondsLeft = null;
        if (!empty($row['expired_at']) && in_array($row['status'], ['pending', 'processing'], true)) {
            $secondsLeft = max(0, strtotime((string)$row['expired_at']) - time());
        }

        $meta = !empty($row['meta_json']) ? (json_decode((string)$row['meta_json'], true) ?: []) : [];
        $cfg = bloomora_payment_config();

        return [
            'payment_id'            => (int)$row['id'],
            'order_id'              => (int)$row['order_id'],
            'order_code'            => $row['order_code'],
            'order_status'          => $row['order_status'],
            'order_payment_status'  => $row['order_payment_status'],
            'payment_code'          => $row['payment_code'],
            'transaction_reference' => $row['transaction_reference'],
            'provider_transaction_id' => $row['provider_transaction_id'],
            'payment_method'        => $row['payment_method'],
            'provider'              => $row['provider'],
            'amount'                => (float)$row['amount'],
            'refunded_amount'       => (float)$row['refunded_amount'],
            'status'                => $row['status'],
            'payment_url'           => $row['payment_url'],
            'qr_content'            => $row['qr_content'],
            'qr_image_url'          => $row['qr_image_url'],
            'bank_info'             => $meta['bank_info'] ?? null,
            'fallback_momo_phone'   => $meta['fallback_momo_phone'] ?? null,
            'provider_configured'   => (bool)($meta['provider_configured'] ?? false),
            'webhook_configured'    => (bool)($meta['webhook_configured'] ?? false),
            'needs_reconciliation'  => (int)$row['needs_reconciliation'] === 1,
            'reconciliation_note'   => $row['reconciliation_note'],
            'paid_at'               => $row['paid_at'],
            'expired_at'            => $row['expired_at'],
            'seconds_remaining'     => $secondsLeft,
            'is_sandbox'            => (int)$row['is_sandbox'] === 1,
            'sandbox_simulator'     => (bool)$cfg['sandbox_simulator'],
            'notice_message'        => $meta['notice_message'] ?? null,
        ];
    }
}
