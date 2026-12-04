<?php
declare(strict_types=1);

/**
 * Cấu hình tập trung Cổng thanh toán Bloomora (đọc hoàn toàn từ biến môi trường/.env, không hardcode Secret Key).
 */
function bloomora_payment_config(): array
{
    $baseUrl = rtrim((string)bloomora_env('APP_BASE_URL', ''), '/');
    if ($baseUrl === '' && !empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        // Chuẩn hóa base root nếu đang gọi từ /api/... hoặc /api/payments/...
        $rootPath = preg_replace('#/api(/.*)?$#', '', $scriptDir);
        $baseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim((string)$rootPath, '/');
    }
    if ($baseUrl === '') {
        $baseUrl = 'http://127.0.0.1:8000';
    }

    $envMode = strtolower((string)(bloomora_env('PAYMENT_ENV', '') ?: bloomora_env('PAYMENT_ENVIRONMENT', 'sandbox')));
    if ($envMode === 'development') {
        $envMode = 'sandbox';
    }

    $sepayOrBankProvider = strtolower((string)(bloomora_env('PAYMENT_PROVIDER', '') ?: bloomora_env('BANK_AUTO_PROVIDER', 'sepay')));
    $bankCode    = trim((string)(bloomora_env('SEPAY_BANK_CODE', '') ?: bloomora_env('BANK_ID', '')));
    $bankAcc     = trim((string)(bloomora_env('SEPAY_BANK_ACCOUNT', '') ?: bloomora_env('BANK_ACCOUNT_NO', '')));
    $accountName = trim((string)(bloomora_env('SEPAY_ACCOUNT_NAME', '') ?: bloomora_env('BANK_ACCOUNT_NAME', '')));
    $apiToken    = trim((string)(bloomora_env('SEPAY_API_TOKEN', '') ?: bloomora_env('BANK_WEBHOOK_API_KEY', '')));
    $whSecret    = trim((string)(bloomora_env('SEPAY_WEBHOOK_SECRET', '') ?: bloomora_env('BANK_WEBHOOK_SECRET', '')));

    return [
        'env'               => $envMode,
        'base_url'          => $baseUrl,
        'expire_minutes'    => max(5, min(1440, (int)bloomora_env('PAYMENT_EXPIRE_MINUTES', '15'))),
        'sandbox_simulator' => in_array(strtolower((string)bloomora_env('PAYMENT_SANDBOX_SIMULATOR', '0')), ['1', 'true', 'yes'], true),

        'bank' => [
            'provider'        => $sepayOrBankProvider,
            'bank_id'         => $bankCode,
            'bank_name'       => (string)bloomora_env('BANK_NAME', ''),
            'account_no'      => $bankAcc,
            'account_name'    => $accountName,
            'webhook_api_key' => $apiToken,
            'webhook_secret'  => $whSecret,
        ],

        'vnpay' => [
            'tmn_code'    => (string)bloomora_env('VNPAY_TMN_CODE', ''),
            'hash_secret' => (string)bloomora_env('VNPAY_HASH_SECRET', ''),
            'pay_url'     => (string)bloomora_env('VNPAY_PAY_URL', 'https://sandbox.vnpayment.vn/paymentv2/vpcpay.html'),
            'api_url'     => (string)bloomora_env('VNPAY_API_URL', 'https://sandbox.vnpayment.vn/merchant_webapi/api/transaction'),
            'version'     => (string)bloomora_env('VNPAY_VERSION', '2.1.0'),
            'return_url'  => $baseUrl . '/api/payments/return.php?provider=vnpay',
            'ipn_url'     => $baseUrl . '/api/payments/webhook/vnpay.php',
        ],

        'momo' => [
            'partner_code' => (string)bloomora_env('MOMO_PARTNER_CODE', ''),
            'access_key'   => (string)bloomora_env('MOMO_ACCESS_KEY', ''),
            'secret_key'   => (string)bloomora_env('MOMO_SECRET_KEY', ''),
            'endpoint'     => rtrim((string)bloomora_env('MOMO_ENDPOINT', 'https://test-payment.momo.vn/v2/gateway/api'), '/'),
            'partner_name' => (string)bloomora_env('MOMO_PARTNER_NAME', 'Bloomora Florist'),
            'store_id'     => (string)bloomora_env('MOMO_STORE_ID', 'BloomoraStore01'),
            'return_url'   => $baseUrl . '/api/payments/return.php?provider=momo',
            'ipn_url'      => $baseUrl . '/api/payments/webhook/momo.php',
        ],
    ];
}

/**
 * Lọc ẩn toàn bộ khóa bí mật/credentials khỏi payload trước khi lưu log hoặc trả về frontend/admin.
 */
function bloomora_mask_sensitive_payload($data)
{
    if (!is_array($data)) {
        return $data;
    }
    $sensitiveKeys = [
        'secret', 'secretkey', 'hashsecret', 'vnp_securehash', 'accesskey', 'signature',
        'apikey', 'api_key', 'password', 'token', 'authorization', 'pin', 'otp', 'cvv', 'card_number'
    ];
    $clean = [];
    foreach ($data as $k => $v) {
        $lk = strtolower((string)$k);
        $isSensitive = false;
        foreach ($sensitiveKeys as $sk) {
            if (strpos($lk, $sk) !== false) {
                $isSensitive = true;
                break;
            }
        }
        if ($isSensitive) {
            $str = (string)$v;
            $clean[$k] = strlen($str) > 8 ? (substr($str, 0, 4) . '***' . substr($str, -4)) : '***REDACTED***';
        } elseif (is_array($v)) {
            $clean[$k] = bloomora_mask_sensitive_payload($v);
        } else {
            $clean[$k] = $v;
        }
    }
    return $clean;
}
