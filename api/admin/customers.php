<?php
declare(strict_types=1);
/**
 * API Quản trị Khách hàng (Thêm / Xem / Sửa / Xóa)
 */
require_once __DIR__ . '/../../core/bootstrap.php';
require_admin_auth();

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $adminId = (int)($_SESSION['user_id'] ?? 0);

    if ($method === 'GET') {
        $singleId = (int)($_GET['id'] ?? 0);
        if ($singleId > 0) {
            $st = $pdo->prepare("SELECT id, email, full_name, phone, avatar, status, created_at, updated_at FROM users WHERE id = :id AND role_id = 3 LIMIT 1");
            $st->execute([':id' => $singleId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                json_response(['success' => false, 'message' => 'Không tìm thấy khách hàng.'], 404);
            }
            json_response(['success' => true, 'data' => $row]);
        }

        $page = max(1, (int)($_GET['page'] ?? 1));
        $limit = max(1, min(100, (int)($_GET['limit'] ?? 20)));
        $offset = ($page - 1) * $limit;
        $search = trim((string)($_GET['search'] ?? ''));
        $where = ['u.role_id = 3'];
        $params = [];
        if ($search !== '') {
            $where[] = '(u.full_name LIKE :s1 OR u.email LIKE :s2 OR u.phone LIKE :s3)';
            $params = [':s1' => "%$search%", ':s2' => "%$search%", ':s3' => "%$search%"];
        }
        $w = 'WHERE ' . implode(' AND ', $where);
        $c = $pdo->prepare("SELECT COUNT(*) FROM users u $w");
        $c->execute($params);
        $total = (int)$c->fetchColumn();

        $sql = "SELECT u.id, u.email, u.full_name, u.phone, u.avatar, u.status, u.created_at, u.updated_at,
                       COUNT(o.id) AS total_orders,
                       COALESCE(SUM(CASE WHEN o.order_status != 'cancelled' THEN o.total_amount ELSE 0 END), 0) AS total_spent
                FROM users u
                LEFT JOIN orders o ON o.user_id = u.id
                $w
                GROUP BY u.id
                ORDER BY u.created_at DESC
                LIMIT :l OFFSET :o";
        $st = $pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $st->bindValue($k, $v);
        }
        $st->bindValue(':l', $limit, PDO::PARAM_INT);
        $st->bindValue(':o', $offset, PDO::PARAM_INT);
        $st->execute();
        json_response(['success' => true, 'data' => ['total' => $total, 'page' => $page, 'limit' => $limit, 'items' => $st->fetchAll(PDO::FETCH_ASSOC)]]);
    }

    if ($method === 'POST') {
        $in = get_json_input();
        $fullName = sanitize_string($in['full_name'] ?? '', 100);
        $email = strtolower(trim((string)($in['email'] ?? '')));
        $phone = sanitize_string($in['phone'] ?? '', 20);
        $password = (string)($in['password'] ?? '');
        $status = trim((string)($in['status'] ?? 'active'));

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['success' => false, 'message' => 'Vui lòng nhập họ tên và địa chỉ email hợp lệ.'], 400);
        }
        if (!in_array($status, ['active', 'inactive', 'banned'], true)) {
            $status = 'active';
        }
        if ($password !== '' && mb_strlen($password) < 6) {
            json_response(['success' => false, 'message' => 'Mật khẩu phải có ít nhất 6 ký tự.'], 400);
        }

        $chk = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email) = :e");
        $chk->execute([':e' => $email]);
        if ((int)$chk->fetchColumn() > 0) {
            json_response(['success' => false, 'message' => 'Email này đã được sử dụng trên hệ thống.'], 409);
        }

        $roleId = (int)($pdo->query("SELECT id FROM roles WHERE name = 'customer' LIMIT 1")->fetchColumn() ?: 3);
        $hash = $password !== '' ? password_hash($password, PASSWORD_DEFAULT) : password_hash(bin2hex(random_bytes(12)), PASSWORD_DEFAULT);

        $ins = $pdo->prepare("INSERT INTO users (role_id, email, password_hash, full_name, phone, status) VALUES (:rid, :em, :ph, :fn, :tel, :st)");
        $ins->execute([
            ':rid' => $roleId,
            ':em'  => $email,
            ':ph'  => $hash,
            ':fn'  => $fullName,
            ':tel' => $phone !== '' ? $phone : null,
            ':st'  => $status,
        ]);
        $newId = (int)$pdo->lastInsertId();
        log_activity($adminId, 'create_customer', 'customers', $newId, "Tạo khách hàng {$fullName} ({$email})");

        json_response(['success' => true, 'message' => 'Đã thêm khách hàng mới thành công.', 'data' => ['id' => $newId]], 201);
    }

    if ($method === 'PUT') {
        $in = get_json_input();
        $id = (int)($_GET['id'] ?? ($in['id'] ?? 0));
        if ($id <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu ID khách hàng.'], 400);
        }

        $chk = $pdo->prepare("SELECT * FROM users WHERE id = :id AND role_id = 3 LIMIT 1");
        $chk->execute([':id' => $id]);
        $current = $chk->fetch(PDO::FETCH_ASSOC);
        if (!$current) {
            json_response(['success' => false, 'message' => 'Không tìm thấy khách hàng.'], 404);
        }

        // Hỗ trợ cả đổi trạng thái nhanh lẫn sửa đầy đủ hồ sơ khách hàng
        $fullName = array_key_exists('full_name', $in) ? sanitize_string($in['full_name'], 100) : $current['full_name'];
        $email    = array_key_exists('email', $in) ? strtolower(trim((string)$in['email'])) : $current['email'];
        $phone    = array_key_exists('phone', $in) ? sanitize_string($in['phone'], 20) : ($current['phone'] ?? '');
        $status   = array_key_exists('status', $in) ? trim((string)$in['status']) : $current['status'];
        $password = (string)($in['password'] ?? '');

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['success' => false, 'message' => 'Họ tên hoặc email không hợp lệ.'], 400);
        }
        if (!in_array($status, ['active', 'inactive', 'banned'], true)) {
            json_response(['success' => false, 'message' => 'Trạng thái khách hàng không hợp lệ.'], 400);
        }

        $dup = $pdo->prepare("SELECT COUNT(*) FROM users WHERE LOWER(email) = :e AND id != :id");
        $dup->execute([':e' => $email, ':id' => $id]);
        if ((int)$dup->fetchColumn() > 0) {
            json_response(['success' => false, 'message' => 'Email này đã thuộc về tài khoản khác.'], 409);
        }

        $fields = 'full_name = :fn, email = :em, phone = :ph, status = :st';
        $params = [
            ':fn' => $fullName,
            ':em' => $email,
            ':ph' => $phone !== '' ? $phone : null,
            ':st' => $status,
            ':id' => $id,
        ];
        if ($password !== '') {
            if (mb_strlen($password) < 6) {
                json_response(['success' => false, 'message' => 'Mật khẩu mới phải có ít nhất 6 ký tự.'], 400);
            }
            $fields .= ', password_hash = :pw';
            $params[':pw'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $pdo->prepare("UPDATE users SET {$fields} WHERE id = :id AND role_id = 3")->execute($params);
        log_activity($adminId, 'update_customer', 'customers', $id, "Cập nhật khách hàng #{$id} ({$fullName})");

        json_response(['success' => true, 'message' => 'Cập nhật thông tin khách hàng thành công.']);
    }

    if ($method === 'DELETE') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu ID khách hàng cần xóa.'], 400);
        }
        $ordChk = $pdo->prepare("SELECT COUNT(*) FROM orders WHERE user_id = :id");
        $ordChk->execute([':id' => $id]);
        if ((int)$ordChk->fetchColumn() > 0) {
            json_response(['success' => false, 'message' => 'Khách hàng đã có đơn hàng, không thể xóa vĩnh viễn. Vui lòng chuyển trạng thái sang Bị khóa thay thế.'], 409);
        }
        $del = $pdo->prepare("DELETE FROM users WHERE id = :id AND role_id = 3");
        $del->execute([':id' => $id]);
        if ($del->rowCount() === 0) {
            json_response(['success' => false, 'message' => 'Không tìm thấy khách hàng để xóa.'], 404);
        }
        log_activity($adminId, 'delete_customer', 'customers', $id, "Xóa khách hàng #{$id}");
        json_response(['success' => true, 'message' => 'Đã xóa khách hàng khỏi hệ thống.']);
    }

    json_response(['success' => false, 'message' => 'Phương thức HTTP không được hỗ trợ.'], 405);
} catch (Throwable $e) {
    error_log('[Admin Customers] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi hệ thống khi xử lý khách hàng.'], 500);
}
