<?php
declare(strict_types=1);

/**
 * Nhà cung cấp Thanh toán Chuyển khoản Ngân hàng qua QR Tự động (VietQR + Webhook đối tác SePay/Casso/OpenBanking).
 * - Không sử dụng mật khẩu/OTP ngân hàng cá nhân.
 * - Chỉ xác nhận giao dịch khi Webhook hợp lệ có API Key hoặc chữ ký HMAC khớp máy chủ.
 */
class BankTransferProvider implements PaymentGatewayInterface
{
    private array $cfg;
    private ?PDO $pdo;

    public function __construct(?array $cfg = null, ?PDO $pdo = null)
    {
        $all = $cfg ?: bloomora_payment_config();
        $this->cfg = $all['bank'] ?? [];
        $this->pdo = $pdo;
    }

    public function getProviderCode(): string
    {
        return 'bank_transfer';
    }

    public function getDisplayName(): string
    {
        return 'Chuyển khoản ngân hàng QR tự động';
    }

    public function isConfigured(): bool
    {
        return trim((string)($this->cfg['webhook_api_key'] ?? '')) !== ''
            || trim((string)($this->cfg['webhook_secret'] ?? '')) !== '';
    }

    private function resolveBankAccountInfo(): array
    {
        $bankId      = trim((string)($this->cfg['bank_id'] ?? ''));
        $bankName    = trim((string)($this->cfg['bank_name'] ?? ''));
        $accountNo   = trim((string)($this->cfg['account_no'] ?? ''));
        $accountName = trim((string)($this->cfg['account_name'] ?? ''));

        if ($this->pdo instanceof PDO && ($bankId === '' || $accountNo === '' || $accountName === '')) {
            try {
                $rows = $this->pdo->query("SELECT key_name, key_value FROM store_settings WHERE key_name IN ('vietqr_bank_id','vietqr_account_no','vietqr_account_name')")->fetchAll(PDO::FETCH_KEY_PAIR);
                if ($bankId === '' && !empty($rows['vietqr_bank_id'])) $bankId = trim((string)$rows['vietqr_bank_id']);
                if ($accountNo === '' && !empty($rows['vietqr_account_no'])) $accountNo = trim((string)$rows['vietqr_account_no']);
                if ($accountName === '' && !empty($rows['vietqr_account_name'])) $accountName = trim((string)$rows['vietqr_account_name']);
            } catch (Throwable $ignore) {}
        }

        return [
            'bank_id'      => $bankId ?: 'MB',
            'bank_name'    => $bankName ?: ($bankId === 'MB' ? 'MBBank (Ngân hàng Quân Đội)' : ($bankId ?: 'Ngân hàng thụ hưởng')),
            'account_no'   => $accountNo,
            'account_name' => $accountName,
        ];
    }

    public function createPayment(array $order, array $payment, array $options = []): array
    {
        $bank = $this->resolveBankAccountInfo();
        if ($bank['account_no'] === '' || $bank['account_name'] === '') {
            return [
                'success'    => false,
                'configured' => false,
                'provider'   => 'bank_transfer',
                'message'    => 'Chưa cấu hình số tài khoản ngân hàng thụ hưởng.',
            ];
        }

        $txRef = (string)$payment['transaction_reference'];
        $amt = (int)round((float)$payment['amount']);
        $subProvider = strtolower((string)($this->cfg['provider'] ?? 'sepay'));
        $qrImageUrl = ($subProvider === 'vietqr_legacy')
            ? ('https://img.vietqr.io/image/'
                . rawurlencode($bank['bank_id']) . '-'
                . rawurlencode($bank['account_no']) . '-compact2.png'
                . '?amount=' . $amt
                . '&addInfo=' . rawurlencode($txRef)
                . '&accountName=' . rawurlencode($bank['account_name']))
            : ('https://qr.sepay.vn/img?acc=' . rawurlencode($bank['account_no'])
                . '&bank=' . rawurlencode($bank['bank_id'])
                . '&amount=' . $amt
                . '&des=' . rawurlencode($txRef)
                . '&template=compact');

        return [
            'success'            => true,
            'configured'         => true,
            'webhook_configured' => $this->isConfigured(),
            'provider'           => 'bank_transfer',
            'payment_url'        => null,
            'qr_content'         => $txRef,
            'qr_image_url'       => $qrImageUrl,
            'bank_info'          => $bank,
            'request_payload'    => ['bank_id' => $bank['bank_id'], 'amount' => $amt, 'reference' => $txRef],
            'message'            => $this->isConfigured()
                ? 'Đã tạo mã VietQR tự động theo đơn hàng.'
                : 'Đã tạo mã VietQR. Lưu ý: Chưa cấu hình BANK_WEBHOOK_SECRET/API_KEY nên chưa thể tự động xác nhận biến động số dư theo thời gian thực.',
        ];
    }

    public function verifyWebhook(array $headers, string $rawBody, array $params): array
    {
        // Chuẩn hóa header dạng chữ thường
        $normHeaders = [];
        foreach ($headers as $k => $v) {
            $normHeaders[strtolower((string)$k)] = is_array($v) ? (string)reset($v) : (string)$v;
        }

        $expectedKey    = trim((string)($this->cfg['webhook_api_key'] ?? ''));
        $expectedSecret = trim((string)($this->cfg['webhook_secret'] ?? ''));
        $sigValid       = false;

        if ($expectedKey === '' && $expectedSecret === '') {
            return [
                'signature_valid'         => false,
                'event_id'                => null,
                'transaction_reference'   => '',
                'provider_transaction_id' => null,
                'amount'                  => 0.0,
                'status'                  => 'failed',
                'response_code'           => 'NO_CREDENTIALS',
                'response_message'        => 'Máy chủ chưa cấu hình BANK_WEBHOOK_API_KEY hoặc BANK_WEBHOOK_SECRET.',
                'raw_sanitized'           => bloomora_mask_sensitive_payload($params),
            ];
        }

        // Cơ chế 1: API Key trong Authorization ("Apikey XXX" hoặc "Bearer XXX") hoặc X-Api-Key
        if ($expectedKey !== '') {
            $authHeader = trim((string)($normHeaders['authorization'] ?? ''));
            $xApiKey    = trim((string)($normHeaders['x-api-key'] ?? ''));
            $token = $xApiKey;
            if ($token === '' && preg_match('/^(?:Apikey|Bearer)\s+(.+)$/i', $authHeader, $m)) {
                $token = trim($m[1]);
            }
            if ($token !== '' && hash_equals($expectedKey, $token)) {
                $sigValid = true;
            }
        }

        // Cơ chế 2: Chữ ký HMAC-SHA256 trên rawBody ở header X-Webhook-Signature / X-Signature
        if (!$sigValid && $expectedSecret !== '') {
            $givenSig = strtolower(trim((string)($normHeaders['x-webhook-signature'] ?? ($normHeaders['x-signature'] ?? ''))));
            $calcSig = strtolower(hash_hmac('sha256', $rawBody, $expectedSecret));
            if ($givenSig !== '' && hash_equals($calcSig, $givenSig)) {
                $sigValid = true;
            }
        }

        // Chuẩn hóa payload linh hoạt (tương thích SePay, Casso hoặc Open Banking JSON chuẩn)
        $item = $params;
        if (isset($params['data']) && is_array($params['data']) && isset($params['data'][0]) && is_array($params['data'][0])) {
            $item = $params['data'][0];
        }

        $transferType = strtolower((string)($item['transferType'] ?? 'in'));
        $amount = (float)($item['transferAmount'] ?? ($item['amount'] ?? 0));
        $content = (string)($item['content'] ?? ($item['description'] ?? ($item['addInfo'] ?? '')));
        $explicitCode = trim((string)($item['code'] ?? ($item['transaction_reference'] ?? '')));
        $providerTxId = trim((string)($item['referenceCode'] ?? ($item['id'] ?? ($item['provider_transaction_id'] ?? ''))));
        $recvAccDigits = preg_replace('/\D+/', '', (string)($item['accountNumber'] ?? ''));
        $bankInfo = $this->resolveBankAccountInfo();
        $expectedAccDigits = preg_replace('/\D+/', '', (string)($bankInfo['account_no'] ?? ''));

        // Tách mã tham chiếu BM... hoặc mã đơn BL... từ nội dung chuyển khoản
        $txRef = $explicitCode;
        if ($txRef === '' && preg_match('/\b(BM[A-Z0-9]{5,}|BL[0-9]{5,}[A-Z0-9]*)\b/i', $content, $m)) {
            $txRef = strtoupper($m[1]);
        }

        $status = 'failed';
        $respMsg = $content ?: 'Bank transfer webhook';
        if ($sigValid) {
            if ($recvAccDigits !== '' && $expectedAccDigits !== '' && $recvAccDigits !== $expectedAccDigits) {
                $status = 'ignored';
                $respMsg = 'Số tài khoản nhận tiền không khớp cấu hình Bloomora.';
            } elseif ($transferType === 'in' && $amount > 0) {
                $status = 'paid';
            } else {
                $status = 'ignored';
                $respMsg = 'Giao dịch không phải tiền vào hoặc số tiền <= 0.';
            }
        }

        $eventId = $providerTxId !== '' ? ('BANK_' . $providerTxId) : ('BANK_' . sha1($rawBody));

        return [
            'signature_valid'         => $sigValid,
            'event_id'                => $eventId,
            'transaction_reference'   => $txRef,
            'provider_transaction_id' => $providerTxId !== '' ? $providerTxId : null,
            'amount'                  => $amount,
            'status'                  => $status,
            'response_code'           => $sigValid ? '200' : '401',
            'response_message'        => $sigValid ? $respMsg : 'Xác thực Webhook ngân hàng thất bại.',
            'raw_sanitized'           => bloomora_mask_sensitive_payload($params),
        ];
    }

    public function verifyReturn(array $params): array
    {
        return [
            'signature_valid' => false,
            'status'          => 'pending',
            'response_message'=> 'Chuyển khoản ngân hàng không sử dụng Return URL trình duyệt để xác nhận.',
        ];
    }

    public function queryTransaction(array $payment): array
    {
        return [
            'success'    => false,
            'configured' => $this->isConfigured(),
            'provider'   => 'bank_transfer',
            'status'     => (string)$payment['status'],
            'message'    => 'Chuyển khoản ngân hàng cập nhật tự động thông qua Webhook biến động số dư.',
        ];
    }

    public function refund(array $payment, array $refund, float $amount, string $reason): array
    {
        // Chuyển khoản ngân hàng thường hoàn tiền thủ công qua lệnh chi/UNC kế toán
        return [
            'success'            => true,
            'configured'         => false,
            'manual_payout'      => true,
            'provider_refund_id' => null,
            'message'            => 'Đã ghi nhận yêu cầu hoàn tiền chuyển khoản ngân hàng. Vui lòng thực hiện lệnh chuyển khoản hoàn trả từ tài khoản ngân hàng của cửa hàng.',
        ];
    }
}
