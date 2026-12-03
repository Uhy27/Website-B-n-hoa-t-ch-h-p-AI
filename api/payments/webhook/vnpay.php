<?php
declare(strict_types=1);

/**
 * Webhook / IPN từ máy chủ VNPay (GET hoặc POST).
 * Trả về JSON chuẩn quy định của VNPay: {"RspCode":"...","Message":"..."}.
 */
require_once __DIR__ . '/../../../core/bootstrap.php';

try {
    $pdo = getDBConnection();
    $params = array_merge($_GET, $_POST);
    if (empty($params)) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode((string)$raw, true);
        if (is_array($decoded)) {
            $params = $decoded;
        }
    }
    $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');

    $res = PaymentVerificationService::processWebhook($pdo, 'vnpay', $headers, (string)json_encode($params), $params, $ip);
    json_response([
        'RspCode' => $res['rsp_code'] ?? '99',
        'Message' => $res['message'] ?? 'Unknown error',
    ], 200);
} catch (Throwable $e) {
    error_log('[VNPay IPN Error] ' . $e->getMessage());
    json_response(['RspCode' => '99', 'Message' => 'Internal server error'], 200);
}
