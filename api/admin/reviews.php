<?php
declare(strict_types=1);

/**
 * Admin Reviews Management API
 * GET  /api/admin/reviews.php - List all reviews with filters & stats
 * POST /api/admin/reviews.php - Moderate (approve/hide/reject) or Reply
 */

require_once __DIR__ . '/../../core/bootstrap.php';

require_admin_auth();

$reviewService = new ReviewService();
$adminId = (int)$_SESSION['user_id'];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    try {
        $filters = [
            'status'     => $_GET['status'] ?? 'all',
            'rating'     => isset($_GET['rating']) && $_GET['rating'] !== 'all' ? $_GET['rating'] : null,
            'q'          => $_GET['q'] ?? '',
            'product_id' => isset($_GET['product_id']) ? (int)$_GET['product_id'] : null,
            'page'       => isset($_GET['page']) ? (int)$_GET['page'] : 1,
            'limit'      => isset($_GET['limit']) ? (int)$_GET['limit'] : 15
        ];

        $result = $reviewService->getAdminReviews($filters);

        json_response([
            'success'    => true,
            'stats'      => $result['stats'],
            'data'       => $result['reviews'],
            'pagination' => $result['pagination']
        ]);
    } catch (Throwable $e) {
        error_log('[Admin Reviews GET Error] ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'Lỗi tải danh sách đánh giá.'], 500);
    }
}

if ($method === 'POST') {
    try {
        $input = get_json_input();
        $action = trim((string)($input['action'] ?? ''));

        if ($action === 'moderate') {
            $reviewId = (int)($input['review_id'] ?? 0);
            $modAction = trim((string)($input['status'] ?? '')); // approve, hide, reject
            $reason = isset($input['reason']) ? trim((string)$input['reason']) : null;

            if ($reviewId <= 0 || !in_array($modAction, ['approve', 'hide', 'reject'], true)) {
                json_response(['success' => false, 'message' => 'Dữ liệu kiểm duyệt không hợp lệ.'], 400);
            }

            $ok = $reviewService->moderateReview($reviewId, $adminId, $modAction, $reason);
            if (!$ok) {
                json_response(['success' => false, 'message' => 'Không tìm thấy đánh giá cần kiểm duyệt.'], 404);
            }

            $actionMessages = [
                'approve' => 'Đã duyệt đánh giá thành công và cập nhật điểm sao sản phẩm.',
                'hide'    => 'Đã ẩn đánh giá khỏi giao diện sản phẩm.',
                'reject'  => 'Đã từ chối đánh giá vi phạm.'
            ];

            json_response([
                'success' => true,
                'message' => $actionMessages[$modAction] ?? 'Thao tác kiểm duyệt thành công.',
                'new_status' => $modAction === 'approve' ? 'approved' : ($modAction === 'hide' ? 'hidden' : 'rejected')
            ]);
        }

        if ($action === 'create') {
            $pdo = getDBConnection();
            $productId = (int)($input['product_id'] ?? 0);
            $customerName = sanitize_string($input['customer_name'] ?? '', 100);
            $rating = max(1, min(5, (int)($input['rating'] ?? 5)));
            $comment = trim((string)($input['comment'] ?? ''));
            $title = sanitize_string($input['title'] ?? '', 200);
            $status = trim((string)($input['status'] ?? 'approved'));
            if (!in_array($status, ['pending', 'approved', 'hidden', 'rejected'], true)) {
                $status = 'approved';
            }
            if ($productId <= 0 || $customerName === '' || $comment === '') {
                json_response(['success' => false, 'message' => 'Vui lòng chọn sản phẩm, nhập tên khách hàng và nội dung đánh giá.'], 400);
            }

            // Tìm cặp (order_id, user_id) chưa có đánh giá cho product_id để thỏa FK + UNIQUE(order_id, product_id, user_id)
            $ordRow = $pdo->prepare("
                SELECT o.id AS order_id, COALESCE(o.user_id, :uid_fb) AS user_id
                FROM orders o
                LEFT JOIN order_items oi ON oi.order_id = o.id AND oi.product_id = :pid
                WHERE NOT EXISTS (
                    SELECT 1 FROM reviews r
                    WHERE r.order_id = o.id AND r.product_id = :pid_chk AND r.user_id = COALESCE(o.user_id, :uid_chk)
                )
                ORDER BY (oi.product_id IS NOT NULL) DESC, o.id DESC
                LIMIT 1
            ");
            $ordRow->execute([':pid' => $productId, ':pid_chk' => $productId, ':uid_fb' => $adminId, ':uid_chk' => $adminId]);
            $ctx = $ordRow->fetch(PDO::FETCH_ASSOC);
            $orderId = (int)($input['order_id'] ?? ($ctx['order_id'] ?? 0));
            $userId  = (int)($input['user_id'] ?? ($ctx['user_id'] ?? $adminId));
            if ($orderId <= 0) {
                json_response(['success' => false, 'message' => 'Cần có ít nhất 1 đơn hàng hợp lệ trong hệ thống để gắn đánh giá.'], 400);
            }

            $ins = $pdo->prepare("
                INSERT INTO reviews (product_id, order_id, user_id, customer_name, rating, title, comment, status, is_verified_purchase, moderated_by, moderated_at)
                VALUES (:pid, :oid, :uid, :cn, :rt, :tt, :cm, :st, 1, :mb, NOW())
            ");
            $ins->execute([
                ':pid' => $productId, ':oid' => $orderId, ':uid' => $userId,
                ':cn'  => $customerName, ':rt' => $rating,
                ':tt'  => $title !== '' ? $title : null, ':cm' => $comment,
                ':st'  => $status, ':mb' => $adminId,
            ]);
            $newId = (int)$pdo->lastInsertId();
            $reviewService->syncProductRating($productId);
            log_activity($adminId, 'create_review', 'reviews', $newId, "Admin thêm đánh giá #{$newId} cho SP #{$productId}");
            json_response(['success' => true, 'message' => 'Đã thêm đánh giá mới thành công.', 'data' => ['id' => $newId]], 201);
        }

        if ($action === 'reply') {
            $reviewId = (int)($input['review_id'] ?? 0);
            $content = trim((string)($input['reply_content'] ?? ''));

            if ($reviewId <= 0 || $content === '') {
                json_response(['success' => false, 'message' => 'Vui lòng nhập nội dung phản hồi cho đánh giá.'], 400);
            }

            $replyData = $reviewService->replyReview($reviewId, $adminId, $content);

            json_response([
                'success' => true,
                'message' => 'Đã gửi phản hồi chính thức từ Bloomora.',
                'data'    => $replyData
            ]);
        }

        json_response(['success' => false, 'message' => 'Hành động không được hỗ trợ.'], 400);
    } catch (InvalidArgumentException $e) {
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    } catch (Throwable $e) {
        error_log('[Admin Reviews POST Error] ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'Lỗi hệ thống khi xử lý kiểm duyệt đánh giá.'], 500);
    }
}

if ($method === 'PUT') {
    try {
        $pdo = getDBConnection();
        $input = get_json_input();
        $reviewId = (int)($_GET['id'] ?? ($input['id'] ?? 0));
        if ($reviewId <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu ID đánh giá.'], 400);
        }
        $curSt = $pdo->prepare("SELECT * FROM reviews WHERE id = :id LIMIT 1");
        $curSt->execute([':id' => $reviewId]);
        $cur = $curSt->fetch(PDO::FETCH_ASSOC);
        if (!$cur) {
            json_response(['success' => false, 'message' => 'Không tìm thấy đánh giá.'], 404);
        }

        $customerName = array_key_exists('customer_name', $input) ? sanitize_string($input['customer_name'], 100) : $cur['customer_name'];
        $rating = array_key_exists('rating', $input) ? max(1, min(5, (int)$input['rating'])) : (int)$cur['rating'];
        $title = array_key_exists('title', $input) ? sanitize_string($input['title'], 200) : ($cur['title'] ?? '');
        $comment = array_key_exists('comment', $input) ? trim((string)$input['comment']) : (string)$cur['comment'];
        $status = array_key_exists('status', $input) ? trim((string)$input['status']) : $cur['status'];
        if (!in_array($status, ['pending', 'approved', 'hidden', 'rejected'], true) || $customerName === '') {
            json_response(['success' => false, 'message' => 'Dữ liệu cập nhật đánh giá không hợp lệ.'], 400);
        }

        $pdo->prepare("
            UPDATE reviews
            SET customer_name = :cn, rating = :rt, title = :tt, comment = :cm, status = :st, moderated_by = :mb, moderated_at = NOW()
            WHERE id = :id
        ")->execute([
            ':cn' => $customerName, ':rt' => $rating,
            ':tt' => $title !== '' ? $title : null, ':cm' => $comment,
            ':st' => $status, ':mb' => $adminId, ':id' => $reviewId,
        ]);
        $reviewService->syncProductRating((int)$cur['product_id']);
        log_activity($adminId, 'update_review', 'reviews', $reviewId, "Sửa đánh giá #{$reviewId}");
        json_response(['success' => true, 'message' => 'Cập nhật đánh giá thành công.']);
    } catch (Throwable $e) {
        error_log('[Admin Reviews PUT Error] ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'Lỗi hệ thống khi sửa đánh giá.'], 500);
    }
} elseif ($method === 'DELETE') {
    try {
        $pdo = getDBConnection();
        $reviewId = (int)($_GET['id'] ?? 0);
        if ($reviewId <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu ID đánh giá cần xóa.'], 400);
        }
        $curSt = $pdo->prepare("SELECT id, product_id FROM reviews WHERE id = :id LIMIT 1");
        $curSt->execute([':id' => $reviewId]);
        $cur = $curSt->fetch(PDO::FETCH_ASSOC);
        if (!$cur) {
            json_response(['success' => false, 'message' => 'Không tìm thấy đánh giá.'], 404);
        }
        $pdo->prepare("DELETE FROM reviews WHERE id = :id")->execute([':id' => $reviewId]);
        $reviewService->syncProductRating((int)$cur['product_id']);
        log_activity($adminId, 'delete_review', 'reviews', $reviewId, "Xóa đánh giá #{$reviewId}");
        json_response(['success' => true, 'message' => 'Đã xóa đánh giá thành công.']);
    } catch (Throwable $e) {
        error_log('[Admin Reviews DELETE Error] ' . $e->getMessage());
        json_response(['success' => false, 'message' => 'Lỗi hệ thống khi xóa đánh giá.'], 500);
    }
} else {
    json_response(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
}
