<?php
declare(strict_types=1);

/**
 * API QUẢN TRỊ LOẠI SẢN PHẨM
 * GET    /api/admin/product_types.php         - Danh sách tất cả loại SP + số lượng SP + thuộc tính được gán
 * GET    /api/admin/product_types.php?id=X    - Chi tiết 1 loại sản phẩm
 * POST   /api/admin/product_types.php         - Tạo loại sản phẩm mới + gán thuộc tính (tùy chọn)
 * PUT    /api/admin/product_types.php?id=X    - Cập nhật loại SP & đồng bộ cấu hình thuộc tính
 * PATCH  /api/admin/product_types.php?id=X    - Bật/tắt trạng thái hoạt động/ẩn
 * DELETE /api/admin/product_types.php?id=X    - Xóa an toàn (chặn nếu đang có SP sử dụng trừ khi truyền reassign_to_type_id)
 */
require_once __DIR__ . '/../../core/bootstrap.php';

require_admin_auth();

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $adminId = (int)($_SESSION['user_id'] ?? 0);

    if ($method === 'GET') {
        $detailId = (int)($_GET['id'] ?? 0);
        if ($detailId > 0) {
            $all = ProductService::getProductTypes($pdo, false);
            foreach ($all as $t) {
                if ($t['id'] === $detailId) {
                    json_response(['success' => true, 'data' => $t]);
                }
            }
            json_response(['success' => false, 'message' => 'Loại sản phẩm không tồn tại.'], 404);
        }

        $types = ProductService::getProductTypes($pdo, false);
        json_response(['success' => true, 'data' => $types]);
    }

    if ($method === 'POST') {
        $in = get_json_input();
        $name = sanitize_string($in['name'] ?? '', 120);
        if ($name === '') {
            json_response(['success' => false, 'message' => 'Tên loại sản phẩm là bắt buộc.'], 400);
        }

        $rawSlug = trim((string)($in['slug'] ?? '')) ?: $name;
        $slug = ProductService::slugify($rawSlug) ?: 'loai-san-pham';
        $rawCode = trim((string)($in['code'] ?? '')) ?: str_replace('-', '_', $slug);
        $code = strtolower(preg_replace('/[^a-zA-Z0-9_]/', '_', $rawCode));
        $code = trim(preg_replace('/_+/', '_', $code), '_');
        if ($code === '') {
            $code = 'type_' . substr(bin2hex(random_bytes(3)), 0, 6);
        }

        $chk = $pdo->prepare("SELECT COUNT(*) FROM product_types WHERE LOWER(name) = LOWER(:n) OR code = :c OR slug = :s");
        $chk->execute([':n' => $name, ':c' => $code, ':s' => $slug]);
        if ((int)$chk->fetchColumn() > 0) {
            json_response(['success' => false, 'message' => "Tên, mã ({$code}) hoặc slug ({$slug}) loại sản phẩm đã tồn tại."], 409);
        }

        $status = in_array($in['status'] ?? 'active', ['active', 'hidden'], true) ? (string)$in['status'] : 'active';
        $icon = sanitize_string($in['icon'] ?? 'ph-flower-lotus', 60) ?: 'ph-flower-lotus';
        $desc = isset($in['description']) ? trim((string)$in['description']) : null;
        $sortOrder = max(0, (int)($in['sort_order'] ?? 0));

        $pdo->beginTransaction();

        $ins = $pdo->prepare("
            INSERT INTO product_types (name, code, slug, description, icon, status, sort_order)
            VALUES (:n, :c, :s, :d, :ic, :st, :so)
        ");
        $ins->execute([
            ':n'  => $name,
            ':c'  => $code,
            ':s'  => $slug,
            ':d'  => $desc ?: null,
            ':ic' => $icon,
            ':st' => $status,
            ':so' => $sortOrder,
        ]);
        $newId = (int)$pdo->lastInsertId();

        if (!empty($in['attributes']) && is_array($in['attributes'])) {
            $ptaIns = $pdo->prepare("
                INSERT INTO product_type_attributes (product_type_id, attribute_id, is_required, is_filterable, is_visible, sort_order, default_value)
                VALUES (:tid, :aid, :req, :filt, :vis, :so, :def)
            ");
            foreach ($in['attributes'] as $idx => $a) {
                $aid = (int)($a['attribute_id'] ?? $a['id'] ?? 0);
                if ($aid <= 0) continue;
                $ptaIns->execute([
                    ':tid'  => $newId,
                    ':aid'  => $aid,
                    ':req'  => !empty($a['is_required']) ? 1 : 0,
                    ':filt' => !empty($a['is_filterable']) ? 1 : 0,
                    ':vis'  => array_key_exists('is_visible', $a) ? (!empty($a['is_visible']) ? 1 : 0) : 1,
                    ':so'   => isset($a['sort_order']) ? (int)$a['sort_order'] : ($idx + 1),
                    ':def'  => isset($a['default_value']) && trim((string)$a['default_value']) !== '' ? sanitize_string($a['default_value'], 255) : null,
                ]);
            }
        }

        log_activity($adminId, 'create_product_type', 'product_types', $newId, "Tạo loại sản phẩm: {$name} ({$code})");
        $pdo->commit();

        json_response([
            'success' => true,
            'message' => "Tạo loại sản phẩm \"{$name}\" thành công!",
            'data'    => ['id' => $newId, 'code' => $code, 'slug' => $slug]
        ], 201);
    }

    if ($method === 'PUT') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) {
            json_response(['success' => false, 'message' => 'Thiếu ID loại sản phẩm.'], 400);
        }
        $in = get_json_input();

        $curStmt = $pdo->prepare("SELECT * FROM product_types WHERE id = :id LIMIT 1");
        $curStmt->execute([':id' => $id]);
        $cur = $curStmt->fetch(PDO::FETCH_ASSOC);
        if (!$cur) {
            json_response(['success' => false, 'message' => 'Loại sản phẩm không tồn tại.'], 404);
        }

        $name = array_key_exists('name', $in) ? sanitize_string($in['name'], 120) : (string)$cur['name'];
        if ($name === '') {
            json_response(['success' => false, 'message' => 'Tên loại sản phẩm không được để trống.'], 400);
        }
        $slug = array_key_exists('slug', $in) && trim((string)$in['slug']) !== ''
            ? ProductService::slugify((string)$in['slug'])
            : (string)$cur['slug'];
        $status = array_key_exists('status', $in) && in_array($in['status'], ['active', 'hidden'], true)
            ? (string)$in['status']
            : (string)$cur['status'];
        $icon = array_key_exists('icon', $in) ? (sanitize_string($in['icon'], 60) ?: 'ph-flower-lotus') : (string)$cur['icon'];
        $desc = array_key_exists('description', $in) ? (trim((string)$in['description']) ?: null) : $cur['description'];
        $sortOrder = array_key_exists('sort_order', $in) ? max(0, (int)$in['sort_order']) : (int)$cur['sort_order'];

        $chk = $pdo->prepare("SELECT COUNT(*) FROM product_types WHERE (LOWER(name) = LOWER(:n) OR slug = :s) AND id != :id");
        $chk->execute([':n' => $name, ':s' => $slug, ':id' => $id]);
        if ((int)$chk->fetchColumn() > 0) {
            json_response(['success' => false, 'message' => 'Tên hoặc slug loại sản phẩm đã bị trùng.'], 409);
        }

        $pdo->beginTransaction();

        $pdo->prepare("
            UPDATE product_types
            SET name = :n, slug = :s, description = :d, icon = :ic, status = :st, sort_order = :so, updated_at = NOW()
            WHERE id = :id
        ")->execute([
            ':n' => $name, ':s' => $slug, ':d' => $desc, ':ic' => $icon, ':st' => $status, ':so' => $sortOrder, ':id' => $id
        ]);

        if (isset($in['attributes']) && is_array($in['attributes'])) {
            $newAttrIds = array_values(array_unique(array_filter(array_map(fn($a) => (int)($a['attribute_id'] ?? $a['id'] ?? 0), $in['attributes']))));

            // Bảo vệ tránh gỡ nhầm thuộc tính đang có dữ liệu ở sản phẩm
            $curAttrsStmt = $pdo->prepare("SELECT attribute_id FROM product_type_attributes WHERE product_type_id = :tid");
            $curAttrsStmt->execute([':tid' => $id]);
            $curAttrIds = array_map('intval', $curAttrsStmt->fetchAll(PDO::FETCH_COLUMN));
            $removedAttrs = array_diff($curAttrIds, $newAttrIds);

            if (!empty($removedAttrs) && empty($in['confirm_remove_used'])) {
                $ph = implode(',', array_fill(0, count($removedAttrs), '?'));
                $valChk = $pdo->prepare("
                    SELECT COUNT(*) FROM product_attribute_values pav
                    INNER JOIN products p ON p.id = pav.product_id
                    WHERE p.product_type_id = ? AND pav.attribute_id IN ({$ph})
                ");
                $valChk->execute(array_merge([$id], array_values($removedAttrs)));
                $usedCount = (int)$valChk->fetchColumn();
                if ($usedCount > 0) {
                    $pdo->rollBack();
                    json_response([
                        'success' => false,
                        'code'    => 'ATTRIBUTES_IN_USE',
                        'used_values_count' => $usedCount,
                        'message' => "Có {$usedCount} giá trị thuộc tính đang được sản phẩm thuộc loại này sử dụng. Xác nhận gỡ bỏ liên kết nếu thực sự cần thiết."
                    ], 409);
                }
            }

            $pdo->prepare("DELETE FROM product_type_attributes WHERE product_type_id = :tid")->execute([':tid' => $id]);
            $ptaIns = $pdo->prepare("
                INSERT INTO product_type_attributes (product_type_id, attribute_id, is_required, is_filterable, is_visible, sort_order, default_value)
                VALUES (:tid, :aid, :req, :filt, :vis, :so, :def)
            ");
            $seenAid = [];
            foreach ($in['attributes'] as $idx => $a) {
                $aid = (int)($a['attribute_id'] ?? $a['id'] ?? 0);
                if ($aid <= 0 || isset($seenAid[$aid])) continue;
                $seenAid[$aid] = true;
                $ptaIns->execute([
                    ':tid'  => $id,
                    ':aid'  => $aid,
                    ':req'  => !empty($a['is_required']) ? 1 : 0,
                    ':filt' => !empty($a['is_filterable']) ? 1 : 0,
                    ':vis'  => array_key_exists('is_visible', $a) ? (!empty($a['is_visible']) ? 1 : 0) : 1,
                    ':so'   => isset($a['sort_order']) ? (int)$a['sort_order'] : ($idx + 1),
                    ':def'  => isset($a['default_value']) && trim((string)$a['default_value']) !== '' ? sanitize_string($a['default_value'], 255) : null,
                ]);
            }
        }

        log_activity($adminId, 'update_product_type', 'product_types', $id, "Cập nhật loại sản phẩm: {$name}");
        $pdo->commit();

        json_response(['success' => true, 'message' => "Đã cập nhật loại sản phẩm \"{$name}\" thành công!"]);
    }

    if ($method === 'PATCH') {
        $id = (int)($_GET['id'] ?? 0);
        $in = get_json_input();
        if ($id <= 0) $id = (int)($in['id'] ?? 0);
        if ($id <= 0) json_response(['success' => false, 'message' => 'Thiếu ID loại sản phẩm.'], 400);

        $st = $pdo->prepare("SELECT id, name, status FROM product_types WHERE id = :id LIMIT 1");
        $st->execute([':id' => $id]);
        $cur = $st->fetch(PDO::FETCH_ASSOC);
        if (!$cur) json_response(['success' => false, 'message' => 'Loại sản phẩm không tồn tại.'], 404);

        $newStatus = isset($in['status']) && in_array($in['status'], ['active', 'hidden'], true)
            ? (string)$in['status']
            : ($cur['status'] === 'active' ? 'hidden' : 'active');

        $pdo->prepare("UPDATE product_types SET status = :st, updated_at = NOW() WHERE id = :id")
            ->execute([':st' => $newStatus, ':id' => $id]);

        json_response([
            'success' => true,
            'message' => $newStatus === 'active'
                ? "Đã hiển thị lại loại sản phẩm \"{$cur['name']}\"."
                : "Đã ẩn loại sản phẩm \"{$cur['name']}\".",
            'data' => ['id' => $id, 'status' => $newStatus]
        ]);
    }

    if ($method === 'DELETE') {
        $id = (int)($_GET['id'] ?? 0);
        $in = get_json_input();
        if ($id <= 0) $id = (int)($in['id'] ?? 0);
        if ($id <= 0) json_response(['success' => false, 'message' => 'Thiếu ID loại sản phẩm.'], 400);

        $reassignId = (int)($_GET['reassign_to_type_id'] ?? $in['reassign_to_type_id'] ?? 0);

        $pdo->beginTransaction();
        $curStmt = $pdo->prepare("SELECT id, name FROM product_types WHERE id = :id LIMIT 1 FOR UPDATE");
        $curStmt->execute([':id' => $id]);
        $cur = $curStmt->fetch(PDO::FETCH_ASSOC);
        if (!$cur) {
            $pdo->rollBack();
            json_response(['success' => false, 'message' => 'Loại sản phẩm không tồn tại.'], 404);
        }

        $pCntStmt = $pdo->prepare("SELECT COUNT(*) FROM products WHERE product_type_id = :tid");
        $pCntStmt->execute([':tid' => $id]);
        $prodCount = (int)$pCntStmt->fetchColumn();

        if ($prodCount > 0) {
            if ($reassignId <= 0 || $reassignId === $id) {
                $pdo->rollBack();
                json_response([
                    'success'         => false,
                    'code'            => 'HAS_LINKED_PRODUCTS',
                    'linked_products' => $prodCount,
                    'message'         => "Không thể xóa loại sản phẩm \"{$cur['name']}\" vì đang có {$prodCount} sản phẩm sử dụng. Vui lòng chuyển sang loại khác hoặc chọn Ẩn."
                ], 409);
            }
            $tChk = $pdo->prepare("SELECT id, name FROM product_types WHERE id = :tid LIMIT 1");
            $tChk->execute([':tid' => $reassignId]);
            $targetType = $tChk->fetch(PDO::FETCH_ASSOC);
            if (!$targetType) {
                $pdo->rollBack();
                json_response(['success' => false, 'message' => 'Loại sản phẩm đích không tồn tại.'], 404);
            }
            $pdo->prepare("UPDATE products SET product_type_id = :to_id WHERE product_type_id = :from_id")
                ->execute([':to_id' => $reassignId, ':from_id' => $id]);
        }

        $pdo->prepare("DELETE FROM product_types WHERE id = :id")->execute([':id' => $id]);
        log_activity($adminId, 'delete_product_type', 'product_types', $id, "Xóa loại sản phẩm: {$cur['name']}");
        $pdo->commit();

        json_response(['success' => true, 'message' => "Đã xóa loại sản phẩm \"{$cur['name']}\" an toàn."]);
    }

    json_response(['success' => false, 'message' => 'Phương thức HTTP không được hỗ trợ.'], 405);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Admin Product Types] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi hệ thống: ' . $e->getMessage()], 500);
}
