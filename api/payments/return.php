<?php
declare(strict_types=1);

/**
 * Xử lý Return URL sau khi khách rời cổng VNPay / MoMo.
 * Tuyệt đối KHÔNG dùng Return URL để xác nhận tiền — chỉ kiểm tra chữ ký & đọc trạng thái thật từ DB,
 * sau đó chuyển hướng về trang kết quả thanh toán trên giao diện Client.
 */
require_once __DIR__ . '/../../core/bootstrap.php';

try {
    $pdo = getDBConnection();
    $provider = strtolower(trim((string)($_GET['provider'] ?? '')));
    if ($provider === '') {
        if (isset($_GET['vnp_TxnRef'])) $provider = 'vnpay';
        elseif (isset($_GET['partnerCode']) || isset($_GET['orderId'])) $provider = 'momo';
        else $provider = 'bank_transfer';
    }

    $result = PaymentVerificationService::inspectReturnUrl($pdo, $provider, $_GET);

    if (($_GET['format'] ?? '') === 'json') {
        json_response(['success' => true, 'data' => $result]);
    }

    $cfg = bloomora_payment_config();
    $target = rtrim((string)$cfg['base_url'], '/') . '/index.html?payment_result=' . urlencode((string)$result['ui_state']);
    if (!empty($result['payment_code'])) {
        $target .= '&payment_code=' . urlencode((string)$result['payment_code']);
    }
    if (!empty($result['order_code'])) {
        $target .= '&order_code=' . urlencode((string)$result['order_code']);
    }
    header('Location: ' . $target, true, 302);
    exit;
} catch (Throwable $e) {
    error_log('[Payment Return Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi kiểm tra kết quả thanh toán.'], 500);
}
