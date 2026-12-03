<?php
declare(strict_types=1);

/**
 * POST /api/payments/retry.php
 * Khởi tạo lại giao dịch thanh toán mới cho đơn hàng đang chờ/thất bại/hết hạn.
 */
require_once __DIR__ . '/../../core/bootstrap.php';

init_secure_session();
api_only_method('POST');

try {
    $pdo = getDBConnection();
    $in = get_json_input();
    $orderCode = strtoupper(trim((string)($in['order_code'] ?? ($in['orderCode'] ?? ''))));
    $orderId   = (int)($in['order_id'] ?? ($in['orderId'] ?? 0));
    $newMethod = isset($in['payment_method']) ? trim((string)$in['payment_method']) : (isset($in['paymentMethod']) ? trim((string)$in['paymentMethod']) : null);
    $verifyPhone = preg_replace('/\D+/', '', (string)($in['phone'] ?? ''));

    if ($orderId <= 0 && $orderCode !== '') {
        $st = $pdo->prepare("SELECT id, user_id, sender_phone, receiver_phone FROM orders WHERE order_code = :c LIMIT 1");
        $st->execute([':c' => $orderCode]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $orderId = (int)$row['id'];
            $uid = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : 0;
            $isAdmin = !empty($_SESSION['role_name']) && in_array($_SESSION['role_name'], ['admin','staff','manager'], true);
            $sameUser = $uid > 0 && (int)$row['user_id'] === $uid;
            $sPhone = preg_replace('/\D+/', '', (string)$row['sender_phone']);
            $rPhone = preg_replace('/\D+/', '', (string)$row['receiver_phone']);
            $samePhone = ($verifyPhone !== '') && ($verifyPhone === $sPhone || $verifyPhone === $rPhone);
            $samePaymentCode = !empty($in['payment_code']);
            if (!empty($in['payment_code'])) {
                $pcChk = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE order_id = :oid AND payment_code = :pc");
                $pcChk->execute([':oid' => $orderId, ':pc' => strtoupper(trim((string)$in['payment_code']))]);
                $samePaymentCode = (int)$pcChk->fetchColumn() > 0;
            }
            if (!$isAdmin && !$sameUser && !$samePhone && !$samePaymentCode && !empty($row['user_id'])) {
                json_response(['success' => false, 'message' => 'Không có quyền thực hiện lại thanh toán cho đơn hàng này.'], 403);
            }
        }
    }

    if ($orderId <= 0) {
        json_response(['success' => false, 'message' => 'Không tìm thấy đơn hàng cần thanh toán lại.'], 404);
    }

    $payment = PaymentService::retryPayment($pdo, $orderId, $newMethod);
    json_response(['success' => true, 'message' => 'Đã tạo phiên thanh toán mới.', 'data' => $payment]);
} catch (InvalidArgumentException $e) {
    json_response(['success' => false, 'message' => $e->getMessage()], 400);
} catch (Throwable $e) {
    error_log('[Payment Retry Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi hệ thống khi khởi tạo lại thanh toán.'], 500);
}
