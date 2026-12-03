<?php
declare(strict_types=1);

/**
 * Cổng thanh toán MoMo (Payment Gateway API v2 - HMAC-SHA256).
 */
class MoMoProvider implements PaymentGatewayInterface
{
    private array $cfg;

    public function __construct(?array $cfg = null)
    {
        $all = $cfg ?: bloomora_payment_config();
        $this->cfg = $all['momo'] ?? [];
    }

    public function getProviderCode(): string
    {
        return 'momo';
    }

    public function getDisplayName(): string
    {
        return 'Ví điện tử MoMo';
    }

    public function isConfigured(): bool
    {
        return trim((string)($this->cfg['partner_code'] ?? '')) !== ''
            && trim((string)($this->cfg['access_key'] ?? '')) !== ''
            && trim((string)($this->cfg['secret_key'] ?? '')) !== '';
    }

    public function createPayment(array $order, array $payment, array $options = []): array
    {
        if (!$this->isConfigured()) {
            return [
                'success'     => false,
                'configured'  => false,
                'provider'    => 'momo',
                'payment_url' => null,
                'message'     => 'Chưa cấu hình MOMO_PARTNER_CODE, MOMO_ACCESS_KEY và MOMO_SECRET_KEY. Chưa thể khởi tạo giao dịch MoMo API tự động.',
            ];
        }

        $partnerCode = (string)$this->cfg['partner_code'];
        $accessKey   = (string)$this->cfg['access_key'];
        $secretKey   = (string)$this->cfg['secret_key'];
        $endpoint    = (string)$this->cfg['endpoint'] . '/create';
        $redirectUrl = (string)($options['return_url'] ?? $this->cfg['return_url']);
        $ipnUrl      = (string)($options['ipn_url'] ?? $this->cfg['ipn_url']);

        $amount      = (string)((int)round((float)$payment['amount']));
        $orderId     = (string)$payment['transaction_reference'];
        $requestId   = $orderId . '_' . time();
        $orderInfo   = 'Thanh toan don hoa Bloomora ' . ($order['order_code'] ?? $orderId);
        $requestType = 'captureWallet';
        $extraData   = base64_encode(json_encode(['order_code' => $order['order_code'] ?? '', 'payment_code' => $payment['payment_code'] ?? '']));

        $rawHash = "accessKey={$accessKey}&amount={$amount}&extraData={$extraData}&ipnUrl={$ipnUrl}&orderId={$orderId}&orderInfo={$orderInfo}&partnerCode={$partnerCode}&redirectUrl={$redirectUrl}&requestId={$requestId}&requestType={$requestType}";
        $signature = hash_hmac('sha256', $rawHash, $secretKey);

        $payload = [
            'partnerCode' => $partnerCode,
            'partnerName' => (string)($this->cfg['partner_name'] ?? 'Bloomora Florist'),
            'storeId'     => (string)($this->cfg['store_id'] ?? 'BloomoraStore01'),
            'requestId'   => $requestId,
            'amount'      => (int)$amount,
            'orderId'     => $orderId,
            'orderInfo'   => $orderInfo,
            'redirectUrl' => $redirectUrl,
            'ipnUrl'      => $ipnUrl,
            'lang'        => 'vi',
            'requestType' => $requestType,
            'autoCapture' => true,
            'extraData'   => $extraData,
            'signature'   => $signature,
        ];

        $resp = $this->postJson($endpoint, $payload);
        if (($resp['resultCode'] ?? -1) === 0 && !empty($resp['payUrl'])) {
            return [
                'success'         => true,
                'configured'      => true,
                'provider'        => 'momo',
                'payment_url'     => (string)$resp['payUrl'],
                'qr_content'      => $resp['qrCodeUrl'] ?? null,
                'qr_image_url'    => $resp['qrCodeUrl'] ?? null,
                'request_payload' => bloomora_mask_sensitive_payload($payload),
                'response_payload'=> bloomora_mask_sensitive_payload($resp),
                'message'         => 'Đã khởi tạo yêu cầu thanh toán MoMo.',
            ];
        }

        return [
            'success'          => false,
            'configured'       => true,
            'provider'         => 'momo',
            'payment_url'      => null,
            'request_payload'  => bloomora_mask_sensitive_payload($payload),
            'response_payload' => bloomora_mask_sensitive_payload($resp),
            'message'          => $resp['message'] ?? 'Không thể khởi tạo giao dịch từ máy chủ MoMo Sandbox/Production.',
        ];
    }

    public function computeWebhookSignature(array $params): string
    {
        $accessKey = (string)($this->cfg['access_key'] ?? '');
        $secretKey = (string)($this->cfg['secret_key'] ?? '');
        $rawHash = 'accessKey=' . $accessKey
            . '&amount=' . ($params['amount'] ?? '')
            . '&extraData=' . ($params['extraData'] ?? '')
            . '&message=' . ($params['message'] ?? '')
            . '&orderId=' . ($params['orderId'] ?? '')
            . '&orderInfo=' . ($params['orderInfo'] ?? '')
            . '&orderType=' . ($params['orderType'] ?? '')
            . '&partnerCode=' . ($params['partnerCode'] ?? '')
            . '&payType=' . ($params['payType'] ?? '')
            . '&requestId=' . ($params['requestId'] ?? '')
            . '&responseTime=' . ($params['responseTime'] ?? '')
            . '&resultCode=' . ($params['resultCode'] ?? '')
            . '&transId=' . ($params['transId'] ?? '');
        return hash_hmac('sha256', $rawHash, $secretKey);
    }

    public function verifyWebhook(array $headers, string $rawBody, array $params): array
    {
        return $this->parseMoMoPayload($params);
    }

    public function verifyReturn(array $params): array
    {
        return $this->parseMoMoPayload($params);
    }

    private function parseMoMoPayload(array $params): array
    {
        $secret = (string)($this->cfg['secret_key'] ?? '');
        $access = (string)($this->cfg['access_key'] ?? '');
        $givenSig = strtolower((string)($params['signature'] ?? ''));

        $orderId = trim((string)($params['orderId'] ?? ''));
        $transId = trim((string)($params['transId'] ?? ''));
        $resultCode = isset($params['resultCode']) ? (int)$params['resultCode'] : -1;
        $amount = isset($params['amount']) ? (float)$params['amount'] : 0.0;

        if ($secret === '' || $access === '' || $givenSig === '') {
            return [
                'signature_valid'         => false,
                'event_id'                => null,
                'transaction_reference'   => $orderId,
                'provider_transaction_id' => $transId !== '' ? $transId : null,
                'amount'                  => $amount,
                'status'                  => 'failed',
                'response_code'           => (string)$resultCode,
                'response_message'        => 'Thiếu MoMo secretKey/accessKey hoặc chữ ký.',
                'raw_sanitized'           => bloomora_mask_sensitive_payload($params),
            ];
        }

        $calcSig = strtolower($this->computeWebhookSignature($params));
        $sigValid = hash_equals($calcSig, $givenSig);

        $status = 'failed';
        if ($sigValid) {
            if ($resultCode === 0) {
                $status = 'paid';
            } elseif ($resultCode === 1006) {
                $status = 'cancelled';
            } elseif ($resultCode === 1005) {
                $status = 'expired';
            } elseif (in_array($resultCode, [1000, 7000, 7002], true)) {
                $status = 'processing';
            }
        }

        $eventId = $transId !== '' ? ('MOMO_' . $orderId . '_' . $transId) : ('MOMO_' . $orderId . '_' . ($params['requestId'] ?? $resultCode));

        return [
            'signature_valid'         => $sigValid,
            'event_id'                => $eventId,
            'transaction_reference'   => $orderId,
            'provider_transaction_id' => $transId !== '' ? $transId : null,
            'amount'                  => $amount,
            'status'                  => $status,
            'response_code'           => (string)$resultCode,
            'response_message'        => $sigValid ? (string)($params['message'] ?? '') : 'Chữ ký MoMo không hợp lệ.',
            'raw_sanitized'           => bloomora_mask_sensitive_payload($params),
        ];
    }

    public function queryTransaction(array $payment): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'configured' => false, 'message' => 'Chưa cấu hình MoMo API v2.'];
        }
        $partnerCode = (string)$this->cfg['partner_code'];
        $accessKey   = (string)$this->cfg['access_key'];
        $secretKey   = (string)$this->cfg['secret_key'];
        $orderId     = (string)$payment['transaction_reference'];
        $requestId   = 'QRY_' . $orderId . '_' . time();
        $rawHash     = "accessKey={$accessKey}&orderId={$orderId}&partnerCode={$partnerCode}&requestId={$requestId}";
        $signature   = hash_hmac('sha256', $rawHash, $secretKey);

        $resp = $this->postJson((string)$this->cfg['endpoint'] . '/query', [
            'partnerCode' => $partnerCode,
            'requestId'   => $requestId,
            'orderId'     => $orderId,
            'lang'        => 'vi',
            'signature'   => $signature,
        ]);

        return [
            'success'      => isset($resp['resultCode']),
            'configured'   => true,
            'provider'     => 'momo',
            'status'       => ((int)($resp['resultCode'] ?? -1) === 0) ? 'paid' : 'pending',
            'raw_response' => bloomora_mask_sensitive_payload($resp),
        ];
    }

    public function refund(array $payment, array $refund, float $amount, string $reason): array
    {
        if (!$this->isConfigured()) {
            return ['success' => false, 'configured' => false, 'message' => 'Chưa cấu hình MoMo API v2 để hoàn tiền tự động.'];
        }
        $partnerCode = (string)$this->cfg['partner_code'];
        $accessKey   = (string)$this->cfg['access_key'];
        $secretKey   = (string)$this->cfg['secret_key'];
        $orderId     = (string)$refund['refund_reference'];
        $requestId   = 'REF_' . $orderId;
        $transId     = (int)($payment['provider_transaction_id'] ?? 0);
        $amtInt      = (int)round($amount);
        $desc        = sanitize_string($reason, 200);

        $rawHash = "accessKey={$accessKey}&amount={$amtInt}&description={$desc}&orderId={$orderId}&partnerCode={$partnerCode}&requestId={$requestId}&transId={$transId}";
        $signature = hash_hmac('sha256', $rawHash, $secretKey);

        $resp = $this->postJson((string)$this->cfg['endpoint'] . '/refund', [
            'partnerCode' => $partnerCode,
            'orderId'     => $orderId,
            'requestId'   => $requestId,
            'amount'      => $amtInt,
            'transId'     => $transId,
            'lang'        => 'vi',
            'description' => $desc,
            'signature'   => $signature,
        ]);

        $ok = ((int)($resp['resultCode'] ?? -1) === 0);
        return [
            'success'            => $ok,
            'configured'         => true,
            'provider_refund_id' => isset($resp['transId']) ? (string)$resp['transId'] : null,
            'message'            => $ok ? 'MoMo đã hoàn tiền thành công.' : ('MoMo phản hồi: ' . ($resp['message'] ?? 'Lỗi kết nối MoMo')),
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
