<?php
declare(strict_types=1);

/**
 * Webhook / IPN từ máy chủ MoMo (POST JSON).
 */
require_once __DIR__ . '/../../../core/bootstrap.php';

api_only_method('POST');

try {
    $pdo = getDBConnection();
    $rawBody = (string)file_get_contents('php://input');
    $params = get_json_input();
    $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    $res = PaymentVerificationService::processWebhook($pdo, 'momo', $headers, $rawBody, $params, $ip);
    $http = (int)($res['http_status'] ?? 200);
    json_response([
        'success'              => !empty($res['ok']),
        'resultCode'           => !empty($res['ok']) ? 0 : ($res['rsp_code'] === '97' ? 13 : 99),
        'message'              => $res['message'] ?? '',
        'duplicate'            => !empty($res['duplicate']),
        'needs_reconciliation' => !empty($res['needs_reconciliation']),
    ], $http);
} catch (Throwable $e) {
    error_log('[MoMo IPN Error] ' . $e->getMessage());
    json_response(['success' => false, 'resultCode' => 99, 'message' => 'Internal server error'], 500);
}
