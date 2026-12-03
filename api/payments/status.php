<?php
declare(strict_types=1);

/**
 * GET /api/payments/status.php?payment_code=... (hoặc ?order_code=...)
 * Kiểm tra trạng thái thanh toán theo thời gian thực (có giới hạn tần suất request).
 */
require_once __DIR__ . '/../../core/bootstrap.php';

api_only_method('GET');

// Giới hạn tần suất kiểm tra theo IP trong cửa sổ 60 giây (tối đa 90 lượt/phút)
function bloomora_check_status_rate_limit(): void
{
    $ip = preg_replace('/[^a-zA-Z0-9_.-]/', '_', (string)($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
    $cacheFile = sys_get_temp_dir() . '/bloomora_pay_rl_' . $ip . '.json';
    $now = time();
    $data = ['window_start' => $now, 'count' => 0];
    if (is_file($cacheFile)) {
        $raw = @json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($raw) && ($now - (int)($raw['window_start'] ?? 0)) < 60) {
            $data = $raw;
        }
    }
    $data['count'] = (int)$data['count'] + 1;
    @file_put_contents($cacheFile, json_encode($data));
    if ($data['count'] > 90) {
        json_response(['success' => false, 'message' => 'Bạn đang kiểm tra trạng thái quá nhanh. Vui lòng thử lại sau vài giây.'], 429);
    }
}

try {
    bloomora_check_status_rate_limit();
    $pdo = getDBConnection();
    $code = trim((string)($_GET['payment_code'] ?? ($_GET['order_code'] ?? ($_GET['code'] ?? ''))));
    if ($code === '') {
        json_response(['success' => false, 'message' => 'Vui lòng cung cấp payment_code hoặc order_code.'], 400);
    }

    $data = PaymentService::getPaymentStatus($pdo, $code);
    json_response(['success' => true, 'data' => $data]);
} catch (InvalidArgumentException $e) {
    json_response(['success' => false, 'message' => $e->getMessage()], 404);
} catch (Throwable $e) {
    error_log('[Payment Status Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Không thể kiểm tra trạng thái giao dịch.'], 500);
}
