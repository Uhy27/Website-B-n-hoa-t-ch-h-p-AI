<?php
declare(strict_types=1);

/**
 * Cổng thanh toán VNPay (API 2.1.0 - HMAC-SHA512).
 * Tuân thủ quy tắc sắp xếp tham số ASCII, urlencode, ký vnp_SecureHash và đối chiếu IPN.
 */
class VNPayProvider implements PaymentGatewayInterface
{
    private array $cfg;

    public function __construct(?array $cfg = null)
    {
        $all = $cfg ?: bloomora_payment_config();
        $this->cfg = $all['vnpay'] ?? [];
    }

    public function getProviderCode(): string
    {
        return 'vnpay';
    }

    public function getDisplayName(): string
    {
        return 'Cổng thanh toán VNPay';
    }

    public function isConfigured(): bool
    {
        return trim((string)($this->cfg['tmn_code'] ?? '')) !== ''
            && trim((string)($this->cfg['hash_secret'] ?? '')) !== '';
    }

    public function computeSignature(array $params, string $secret): string
    {
        $filtered = [];
        foreach ($params as $k => $v) {
            if ($v === null || $v === '' || $k === 'vnp_SecureHash' || $k === 'vnp_SecureHashType') {
                continue;
            }
            if (strpos((string)$k, 'vnp_') === 0) {
                $filtered[$k] = (string)$v;
            }
        }
        ksort($filtered);
        $parts = [];
        foreach ($filtered as $k => $v) {
            $parts[] = urlencode((string)$k) . '=' . urlencode($v);
        }
        $hashData = implode('&', $parts);
        return hash_hmac('sha512', $hashData, $secret);
    }

    public function createPayment(array $order, array $payment, array $options = []): array
    {
        if (!$this->isConfigured()) {
            return [
                'success'     => false,
                'configured'  => false,
                'provider'    => 'vnpay',
                'payment_url' => null,
                'message'     => 'Chưa cấu hình VNPAY_TMN_CODE và VNPAY_HASH_SECRET trên máy chủ. Chưa thể khởi tạo giao dịch VNPay.',
            ];
        }

        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $now = new DateTimeImmutable('now', $tz);
        $exp = !empty($payment['expired_at'])
            ? new DateTimeImmutable((string)$payment['expired_at'], $tz)
            : $now->modify('+15 minutes');

        $ip = $options['client_ip'] ?? ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');
        if ($ip === '::1') {
            $ip = '127.0.0.1';
        }

        $inputData = [
            'vnp_Version'    => (string)($this->cfg['version'] ?? '2.1.0'),
            'vnp_TmnCode'    => (string)$this->cfg['tmn_code'],
            'vnp_Amount'     => (string)((int)round(((float)$payment['amount']) * 100)),
            'vnp_Command'    => 'pay',
            'vnp_CreateDate' => $now->format('YmdHis'),
            'vnp_CurrCode'   => 'VND',
            'vnp_IpAddr'     => (string)$ip,
            'vnp_Locale'     => 'vn',
            'vnp_OrderInfo'  => 'Thanh toan don hoa Bloomora ' . ($order['order_code'] ?? $payment['transaction_reference']),
            'vnp_OrderType'  => 'other',
            'vnp_ReturnUrl'  => (string)($options['return_url'] ?? $this->cfg['return_url']),
            'vnp_TxnRef'     => (string)$payment['transaction_reference'],
            'vnp_ExpireDate' => $exp->format('YmdHis'),
        ];

        ksort($inputData);
        $queryParts = [];
        foreach ($inputData as $k => $v) {
            $queryParts[] = urlencode((string)$k) . '=' . urlencode((string)$v);
        }
        $queryString = implode('&', $queryParts);
        $secureHash = hash_hmac('sha512', $queryString, (string)$this->cfg['hash_secret']);
        $paymentUrl = (string)$this->cfg['pay_url'] . '?' . $queryString . '&vnp_SecureHash=' . $secureHash;

        return [
            'success'         => true,
            'configured'      => true,
            'provider'        => 'vnpay',
            'payment_url'     => $paymentUrl,
            'qr_content'      => null,
            'qr_image_url'    => null,
            'request_payload' => bloomora_mask_sensitive_payload($inputData),
            'message'         => 'Đã khởi tạo liên kết thanh toán VNPay.',
        ];
    }

    public function verifyWebhook(array $headers, string $rawBody, array $params): array
    {
        return $this->parseVnpayParams($params);
    }

    public function verifyReturn(array $params): array
    {
        return $this->parseVnpayParams($params);
    }

    private function parseVnpayParams(array $params): array
    {
        $secret = (string)($this->cfg['hash_secret'] ?? '');
        $givenHash = strtolower((string)($params['vnp_SecureHash'] ?? ''));

        if ($secret === '' || $givenHash === '') {
            return [
                'signature_valid'         => false,
                'event_id'                => null,
                'transaction_reference'   => trim((string)($params['vnp_TxnRef'] ?? '')),
                'provider_transaction_id' => trim((string)($params['vnp_TransactionNo'] ?? '')),
                'amount'                  => isset($params['vnp_Amount']) ? round(((float)$params['vnp_Amount']) / 100, 2) : 0.0,
                'status'                  => 'failed',
                'response_code'           => (string)($params['vnp_ResponseCode'] ?? '97'),
                'response_message'        => 'Thiếu VNPay HashSecret hoặc vnp_SecureHash.',
                'raw_sanitized'           => bloomora_mask_sensitive_payload($params),
            ];
        }

        $calcHash = strtolower($this->computeSignature($params, $secret));
        $sigValid = hash_equals($calcHash, $givenHash);

        $rspCode = (string)($params['vnp_ResponseCode'] ?? '');
        $txStatus = (string)($params['vnp_TransactionStatus'] ?? '');
        $txNo = trim((string)($params['vnp_TransactionNo'] ?? ''));
        $txnRef = trim((string)($params['vnp_TxnRef'] ?? ''));
        $amount = isset($params['vnp_Amount']) ? round(((float)$params['vnp_Amount']) / 100, 2) : 0.0;

        $mappedStatus = 'failed';
        if ($sigValid) {
            if ($rspCode === '00' && ($txStatus === '00' || $txStatus === '')) {
                $mappedStatus = 'paid';
            } elseif ($rspCode === '24') {
                $mappedStatus = 'cancelled';
            } elseif ($rspCode === '15') {
                $mappedStatus = 'expired';
            }
        }

        $eventId = $txNo !== '' ? ('VNP_' . $txnRef . '_' . $txNo) : ('VNP_' . $txnRef . '_' . $rspCode);

        return [
            'signature_valid'         => $sigValid,
            'event_id'                => $eventId,
            'transaction_reference'   => $txnRef,
            'provider_transaction_id' => $txNo !== '' ? $txNo : null,
            'amount'                  => $amount,
            'status'                  => $mappedStatus,
            'response_code'           => $rspCode,
            'response_message'        => $sigValid ? "VNPay response {$rspCode}" : 'Chữ ký VNPay không hợp lệ.',
            'raw_sanitized'           => bloomora_mask_sensitive_payload($params),
        ];
    }

    public function queryTransaction(array $payment): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'configured' => false, 'message' => 'Chưa cấu hình VNPay credentials.'];
        }

        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $now = new DateTimeImmutable('now', $tz);
        $createDate = !empty($payment['created_at'])
            ? (new DateTimeImmutable((string)$payment['created_at'], $tz))->format('YmdHis')
            : $now->format('YmdHis');

        $reqId = 'QDR' . date('YmdHis') . random_int(100, 999);
        $version = (string)($this->cfg['version'] ?? '2.1.0');
        $command = 'querydr';
        $tmnCode = (string)$this->cfg['tmn_code'];
        $txnRef = (string)$payment['transaction_reference'];
        $txDate = $createDate;
        $curDate = $now->format('YmdHis');
        $ipAddr = '127.0.0.1';
        $orderInfo = 'Kiem tra giao dich ' . $txnRef;

        $rawSign = implode('|', [$reqId, $version, $command, $tmnCode, $txnRef, $txDate, $curDate, $ipAddr, $orderInfo]);
        $secureHash = hash_hmac('sha512', $rawSign, (string)$this->cfg['hash_secret']);

        $payload = [
            'vnp_RequestId'       => $reqId,
            'vnp_Version'         => $version,
            'vnp_Command'         => $command,
            'vnp_TmnCode'         => $tmnCode,
            'vnp_TxnRef'          => $txnRef,
            'vnp_OrderInfo'       => $orderInfo,
            'vnp_TransactionDate' => $txDate,
            'vnp_CreateDate'      => $curDate,
            'vnp_IpAddr'          => $ipAddr,
            'vnp_SecureHash'      => $secureHash,
        ];

        $resp = $this->postJson((string)$this->cfg['api_url'], $payload);
        return [
            'success'      => ($resp['vnp_ResponseCode'] ?? '') === '00',
            'configured'   => true,
            'provider'     => 'vnpay',
            'status'       => (($resp['vnp_ResponseCode'] ?? '') === '00' && ($resp['vnp_TransactionStatus'] ?? '') === '00') ? 'paid' : 'pending',
            'raw_response' => bloomora_mask_sensitive_payload($resp),
        ];
    }

    public function refund(array $payment, array $refund, float $amount, string $reason): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'configured' => false, 'message' => 'Chưa cấu hình VNPay API để gửi yêu cầu hoàn tiền tự động.'];
        }

        $tz = new DateTimeZone('Asia/Ho_Chi_Minh');
        $now = new DateTimeImmutable('now', $tz);
        $txDate = !empty($payment['paid_at'])
            ? (new DateTimeImmutable((string)$payment['paid_at'], $tz))->format('YmdHis')
            : $now->format('YmdHis');

        $reqId = (string)$refund['refund_reference'];
        $version = (string)($this->cfg['version'] ?? '2.1.0');
        $command = 'refund';
        $tmnCode = (string)$this->cfg['tmn_code'];
        $txType = ($amount < (float)$payment['amount']) ? '03' : '02';
        $txnRef = (string)$payment['transaction_reference'];
        $vnpAmount = (string)((int)round($amount * 100));
        $txNo = (string)($payment['provider_transaction_id'] ?? '');
        $createBy = 'BloomoraAdmin';
        $curDate = $now->format('YmdHis');
        $ipAddr = '127.0.0.1';
        $orderInfo = 'Hoan tien ' . $txnRef . ' - ' . sanitize_string($reason, 100);

        $rawSign = implode('|', [$reqId, $version, $command, $tmnCode, $txType, $txnRef, $vnpAmount, $txNo, $txDate, $createBy, $curDate, $ipAddr, $orderInfo]);
        $secureHash = hash_hmac('sha512', $rawSign, (string)$this->cfg['hash_secret']);

        $payload = [
            'vnp_RequestId'       => $reqId,
            'vnp_Version'         => $version,
            'vnp_Command'         => $command,
            'vnp_TmnCode'         => $tmnCode,
            'vnp_TransactionType' => $txType,
            'vnp_TxnRef'          => $txnRef,
            'vnp_Amount'          => $vnpAmount,
            'vnp_OrderInfo'       => $orderInfo,
            'vnp_TransactionNo'   => $txNo,
            'vnp_TransactionDate' => $txDate,
            'vnp_CreateBy'        => $createBy,
            'vnp_CreateDate'      => $curDate,
            'vnp_IpAddr'          => $ipAddr,
            'vnp_SecureHash'      => $secureHash,
        ];

        $resp = $this->postJson((string)$this->cfg['api_url'], $payload);
        $ok = ($resp['vnp_ResponseCode'] ?? '') === '00';
        return [
            'success'            => $ok,
            'configured'         => true,
            'provider_refund_id' => $resp['vnp_TransactionNo'] ?? null,
            'message'            => $ok ? 'VNPay đã tiếp nhận hoàn tiền thành công.' : ('VNPay phản hồi: ' . ($resp['vnp_Message'] ?? 'Không thể kết nối máy chủ VNPay')),
            'raw_response'       => bloomora_mask_sensitive_payload($resp),
        ];
    }

    private function postJson(string $url, array $payload): array
    {
        if (!function_exists('curl_init') || $url === '') {
            return [];
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 15,
        ]);
        $raw = curl_exec($ch);
        curl_close($ch);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        return is_array($decoded) ? $decoded : [];
    }
}
