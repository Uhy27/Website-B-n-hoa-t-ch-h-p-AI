<?php
declare(strict_types=1);

/**
 * Webhook thông báo biến động số dư chuyển khoản ngân hàng (SePay / Casso / OpenBanking).
 * Xác thực qua Authorization Apikey hoặc chữ ký HMAC-SHA256 trên rawBody.
 */
require_once __DIR__ . '/../../../core/bootstrap.php';

api_only_method('POST');

try {
    $pdo = getDBConnection();
    $rawBody = (string)file_get_contents('php://input');
    $params = get_json_input();
    $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
    if (empty($headers['authorization']) && empty($headers['Authorization']) && !empty($_SERVER['HTTP_AUTHORIZATION'])) {
        $headers['Authorization'] = $_SERVER['HTTP_AUTHORIZATION'];
    }
    if (empty($headers['x-api-key']) && empty($headers['X-Api-Key']) && !empty($_SERVER['HTTP_X_API_KEY'])) {
        $headers['X-Api-Key'] = $_SERVER['HTTP_X_API_KEY'];
    }
    if (empty($headers['x-webhook-signature']) && empty($headers['X-Webhook-Signature']) && !empty($_SERVER['HTTP_X_WEBHOOK_SIGNATURE'])) {
        $headers['X-Webhook-Signature'] = $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'];
    }
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    $res = PaymentVerificationService::processWebhook($pdo, 'bank_transfer', $headers, $rawBody, $params, $ip);
    $http = (int)($res['http_status'] ?? 200);
    json_response([
        'success'              => !empty($res['ok']),
        'message'              => $res['message'] ?? '',
        'duplicate'            => !empty($res['duplicate']),
        'needs_reconciliation' => !empty($res['needs_reconciliation']),
        'order_code'           => $res['order_code'] ?? null,
    ], $http);
} catch (Throwable $e) {
    error_log('[Bank Webhook Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Internal server error'], 500);
}
