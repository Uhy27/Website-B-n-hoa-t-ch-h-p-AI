<?php
declare(strict_types=1);
/**
 * API Đơn hàng của Khách hàng:
 * - GET: Xem lịch sử đơn hàng & trạng thái có thể hủy (chỉ khi chưa có người tiếp nhận)
 * - POST (action=cancel): Khách hàng tự hủy đơn khi chưa có người nhận đơn (tự hoàn kho & voucher)
 */
require_once __DIR__ . '/../../core/bootstrap.php';
init_secure_session();
api_only_method(['GET', 'POST']);

if (empty($_SESSION['user_id'])) {
    json_response(['success' => false, 'message' => 'Vui lòng đăng nhập để quản lý đơn hàng.'], 401);
}

$pdo = getDBConnection();
$uid = (int)$_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $st = $pdo->prepare("
            SELECT id, order_code, receiver_name, receiver_phone, receiver_address, city,
                   delivery_date, delivery_time_slot, card_message, ribbon_message, voucher_code,
                   subtotal, shipping_fee, discount_amount, total_amount, paid_amount,
                   payment_method, payment_status, payment_confirmed_at, payment_expires_at,
                   order_status, assigned_florist_id, assigned_shipper_id, photo_proof, created_at
            FROM orders
            WHERE user_id = :uid
            ORDER BY id DESC
        ");
        $st->execute([':uid' => $uid]);
        $orders = $st->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($orders)) {
            $ids = array_column($orders, 'id');
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $it = $pdo->prepare("SELECT order_id, product_id, variant_id, product_name, variant_name, variant_sku, product_sku, unit_price, quantity, total_price, customization_json FROM order_items WHERE order_id IN ($ph)");
            $it->execute($ids);
            $by = [];
            foreach ($it->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $by[$r['order_id']][] = $r;
            }

            $pst = $pdo->prepare("SELECT id, order_id, payment_code, payment_method, provider, amount, refunded_amount, status, provider_transaction_id, transaction_reference, payment_url, qr_image_url, paid_at, expired_at, needs_reconciliation FROM payments WHERE order_id IN ($ph) ORDER BY id DESC");
            $pst->execute($ids);
            $payBy = [];
            foreach ($pst->fetchAll(PDO::FETCH_ASSOC) as $pr) {
                if (!isset($payBy[$pr['order_id']])) {
                    $payBy[$pr['order_id']] = $pr;
                }
            }

            foreach ($orders as &$o) {
                $o['items'] = $by[$o['id']] ?? [];
                $o['payment'] = $payBy[$o['id']] ?? null;
                $hasAssignee = !empty($o['assigned_florist_id']) || !empty($o['assigned_shipper_id']);
                $isPaid = in_array($o['payment_status'] ?? '', ['paid', 'partially_refunded'], true);
                $isBeforePickup = in_array($o['order_status'] ?? '', ['pending_payment', 'received'], true);
                $o['can_cancel'] = $isBeforePickup && !$hasAssignee && !$isPaid;
            }
        }
        json_response(['success' => true, 'count' => count($orders), 'data' => $orders]);
    }

    if ($method === 'POST') {
        $in = get_json_input();
        $action = trim((string)($in['action'] ?? ''));
        if ($action !== 'cancel') {
            json_response(['success' => false, 'message' => 'Hành động không hợp lệ.'], 400);
        }

        $orderId = (int)($in['order_id'] ?? 0);
        $reason = trim((string)($in['reason'] ?? 'Khách hàng yêu cầu hủy đơn trước khi cửa hàng tiếp nhận'));
        if ($orderId <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu mã đơn hàng cần hủy.'], 400);
        }

        $pdo->beginTransaction();
        $st = $pdo->prepare("SELECT * FROM orders WHERE id = :id AND user_id = :uid FOR UPDATE");
        $st->execute([':id' => $orderId, ':uid' => $uid]);
        $order = $st->fetch(PDO::FETCH_ASSOC);
        if (!$order) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Không tìm thấy đơn hàng của bạn.'], 404);
        }

        if ($order['order_status'] === 'cancelled') {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Đơn hàng này đã được hủy trước đó.'], 409);
        }

        $hasAssignee = !empty($order['assigned_florist_id']) || !empty($order['assigned_shipper_id']);
        $isAccepted = !in_array($order['order_status'], ['pending_payment', 'received'], true) || $hasAssignee;
        if ($isAccepted) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Đơn hàng đã có nhân viên/nghệ nhân tiếp nhận xử lý, không thể tự hủy. Vui lòng liên hệ Hotline Bloomora để được hỗ trợ.'], 409);
        }

        if (in_array($order['payment_status'], ['paid', 'partially_refunded'], true)) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Đơn hàng đã thanh toán trực tuyến, không thể tự hủy trực tiếp. Vui lòng liên hệ cửa hàng để đối soát hoàn tiền.'], 409);
        }

        $pdo->prepare("UPDATE orders SET order_status = 'cancelled', payment_status = IF(payment_status IN ('pending','processing'), 'cancelled', payment_status) WHERE id = :id")
            ->execute([':id' => $orderId]);
        $pdo->prepare("UPDATE payments SET status = 'cancelled' WHERE order_id = :oid AND status IN ('pending','processing')")
            ->execute([':oid' => $orderId]);

        // Hoàn tồn kho sản phẩm
        $itemsSt = $pdo->prepare("SELECT product_id, variant_id, quantity FROM order_items WHERE order_id = :oid");
        $itemsSt->execute([':oid' => $orderId]);
        foreach ($itemsSt->fetchAll(PDO::FETCH_ASSOC) as $it) {
            $pid = (int)$it['product_id'];
            $vid = !empty($it['variant_id']) ? (int)$it['variant_id'] : null;
            $qty = (int)$it['quantity'];
            if ($vid) {
                $pdo->prepare("UPDATE product_variants SET stock_quantity = stock_quantity + :q WHERE id = :vid")->execute([':q' => $qty, ':vid' => $vid]);
                $pdo->prepare("UPDATE products SET stock_quantity = COALESCE((SELECT SUM(stock_quantity) FROM product_variants WHERE product_id = :pid AND is_active = 1), stock_quantity + :q) WHERE id = :pid2")
                    ->execute([':pid' => $pid, ':q' => $qty, ':pid2' => $pid]);
            } else {
                $pdo->prepare("UPDATE products SET stock_quantity = stock_quantity + :q WHERE id = :pid")->execute([':q' => $qty, ':pid' => $pid]);
            }
        }

        try {
            if (class_exists('PromotionService')) {
                PromotionService::refundVoucherForOrder($pdo, $orderId);
            }
        } catch (Throwable $ignore) {}

        $note = sanitize_string("Khách hàng hủy đơn #{$order['order_code']}. Lý do: {$reason}", 255);
        $pdo->prepare("INSERT INTO order_status_history (order_id, status, note, created_by) VALUES (:oid, 'cancelled', :nt, :uid)")
            ->execute([':oid' => $orderId, ':nt' => $note, ':uid' => $uid]);
        log_activity($uid, 'customer_cancel_order', 'orders', $orderId, $note);

        $pdo->commit();
        json_response(['success' => true, 'message' => "Đã hủy đơn hàng #{$order['order_code']} thành công."]);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[User Orders] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi xử lý đơn hàng.'], 500);
}
