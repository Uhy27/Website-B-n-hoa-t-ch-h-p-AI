<?php
declare(strict_types=1);
/**
 * API Quản trị Tin tức hoa (Admin):
 * - Quản lý Bài viết (?type=posts mặc định): GET, POST, PUT, DELETE (xóa mềm status='deleted')
 * - Quản lý Danh mục (?type=categories): GET, POST, PUT, DELETE
 */
require_once __DIR__ . '/../../core/bootstrap.php';
require_admin_auth();

function bloomora_unique_news_slug(PDO $pdo, string $table, string $base, int $excludeId = 0): string
{
    $slug = bloomora_slugify($base);
    if ($slug === '') {
        $slug = 'tin-tuc-' . time();
    }
    $candidate = $slug;
    $i = 1;
    while (true) {
        $sql = $excludeId > 0
            ? "SELECT COUNT(*) FROM {$table} WHERE slug = :s AND id != :eid"
            : "SELECT COUNT(*) FROM {$table} WHERE slug = :s";
        $st = $pdo->prepare($sql);
        $params = [':s' => $candidate];
        if ($excludeId > 0) $params[':eid'] = $excludeId;
        $st->execute($params);
        if ((int)$st->fetchColumn() === 0) {
            return $candidate;
        }
        $i++;
        $candidate = $slug . '-' . $i;
    }
}

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $type = trim((string)($_GET['type'] ?? 'posts'));
    $adminId = (int)($_SESSION['user_id'] ?? 0);

    // ================= QUẢN LÝ DANH MỤC TIN TỨC =================
    if ($type === 'categories') {
        if ($method === 'GET') {
            $rows = $pdo->query("
                SELECT c.*,
                       (SELECT COUNT(*) FROM news_posts p WHERE p.category_id = c.id AND p.status != 'deleted') AS post_count
                FROM news_categories c
                ORDER BY c.id ASC
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_response(['success' => true, 'data' => $rows]);
        }

        $in = get_json_input();
        if ($method === 'POST') {
            $name = sanitize_string($in['name'] ?? '', 150);
            $desc = sanitize_string($in['description'] ?? '', 500);
            $rawStatus = trim((string)($in['status'] ?? 'active'));
            $status = in_array($rawStatus, ['active', 'inactive'], true) ? $rawStatus : 'active';
            if ($name === '') {
                json_response(['success' => false, 'message' => 'Vui lòng nhập tên danh mục tin tức.'], 400);
            }
            $slug = bloomora_unique_news_slug($pdo, 'news_categories', (string)($in['slug'] ?? $name));
            $pdo->prepare("INSERT INTO news_categories (name, slug, description, status) VALUES (:n, :s, :d, :st)")
                ->execute([':n' => $name, ':s' => $slug, ':d' => $desc ?: null, ':st' => $status]);
            $newId = (int)$pdo->lastInsertId();
            log_activity($adminId, 'create_news_category', 'news', $newId, "Tạo danh mục tin tức: {$name}");
            json_response(['success' => true, 'message' => 'Đã thêm danh mục tin tức thành công.', 'data' => ['id' => $newId, 'slug' => $slug]], 201);
        }

        if ($method === 'PUT') {
            $id = (int)($_GET['id'] ?? ($in['id'] ?? 0));
            $name = sanitize_string($in['name'] ?? '', 150);
            $desc = sanitize_string($in['description'] ?? '', 500);
            $rawStatus = trim((string)($in['status'] ?? 'active'));
            $status = in_array($rawStatus, ['active', 'inactive'], true) ? $rawStatus : 'active';
            if ($id <= 0 || $name === '') {
                json_response(['success' => false, 'message' => 'Dữ liệu cập nhật danh mục không hợp lệ.'], 400);
            }
            $slug = bloomora_unique_news_slug($pdo, 'news_categories', (string)($in['slug'] ?? $name), $id);
            $pdo->prepare("UPDATE news_categories SET name = :n, slug = :s, description = :d, status = :st WHERE id = :id")
                ->execute([':n' => $name, ':s' => $slug, ':d' => $desc ?: null, ':st' => $status, ':id' => $id]);
            log_activity($adminId, 'update_news_category', 'news', $id, "Cập nhật danh mục tin tức #{$id}: {$name}");
            json_response(['success' => true, 'message' => 'Cập nhật danh mục tin tức thành công.']);
        }

        if ($method === 'DELETE') {
            $id = (int)($_GET['id'] ?? 0);
            if ($id <= 0) json_response(['success' => false, 'message' => 'Thiếu ID danh mục.'], 400);
            $cnt = $pdo->prepare("SELECT COUNT(*) FROM news_posts WHERE category_id = :id AND status != 'deleted'");
            $cnt->execute([':id' => $id]);
            if ((int)$cnt->fetchColumn() > 0) {
                json_response(['success' => false, 'message' => 'Danh mục đang có bài viết, vui lòng chuyển bài sang danh mục khác trước khi xóa.'], 409);
            }
            $pdo->prepare("DELETE FROM news_categories WHERE id = :id")->execute([':id' => $id]);
            log_activity($adminId, 'delete_news_category', 'news', $id, "Xóa danh mục tin tức #{$id}");
            json_response(['success' => true, 'message' => 'Đã xóa danh mục tin tức.']);
        }
    }

    // ================= QUẢN LÝ BÀI VIẾT TIN TỨC =================
    if ($method === 'GET') {
        $singleId = (int)($_GET['id'] ?? 0);
        if ($singleId > 0) {
            $st = $pdo->prepare("SELECT * FROM news_posts WHERE id = :id LIMIT 1");
            $st->execute([':id' => $singleId]);
            $row = $st->fetch(PDO::FETCH_ASSOC);
            if (!$row) json_response(['success' => false, 'message' => 'Không tìm thấy bài viết.'], 404);
            json_response(['success' => true, 'data' => $row]);
        }

        $status = trim((string)($_GET['status'] ?? 'all'));
        $catId  = (int)($_GET['category_id'] ?? 0);
        $q      = trim((string)($_GET['q'] ?? ''));

        $where = $status === 'deleted' ? ["p.status = 'deleted'"] : ($status === 'all' ? ["p.status != 'deleted'"] : ['p.status = :st']);
        $params = ($status !== 'all' && $status !== 'deleted') ? [':st' => $status] : [];
        if ($catId > 0) {
            $where[] = 'p.category_id = :cid';
            $params[':cid'] = $catId;
        }
        if ($q !== '') {
            $where[] = '(p.title LIKE :q1 OR p.slug LIKE :q2)';
            $params[':q1'] = "%{$q}%";
            $params[':q2'] = "%{$q}%";
        }
        $wSql = 'WHERE ' . implode(' AND ', $where);

        $st = $pdo->prepare("
            SELECT p.*, c.name AS category_name, COALESCE(u.full_name, 'Admin') AS author_name
            FROM news_posts p
            INNER JOIN news_categories c ON p.category_id = c.id
            LEFT JOIN users u ON p.author_id = u.id
            {$wSql}
            ORDER BY p.is_featured DESC, COALESCE(p.published_at, p.created_at) DESC, p.id DESC
        ");
        $st->execute($params);
        $posts = $st->fetchAll(PDO::FETCH_ASSOC);

        $stats = $pdo->query("
            SELECT
              SUM(status != 'deleted') AS total,
              SUM(status = 'published') AS published,
              SUM(status = 'draft') AS draft,
              SUM(status = 'hidden') AS hidden,
              SUM(status = 'published' AND is_featured = 1) AS featured
            FROM news_posts
        ")->fetch(PDO::FETCH_ASSOC);

        $cats = $pdo->query("SELECT id, name, slug, status FROM news_categories ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

        json_response([
            'success'    => true,
            'stats'      => $stats,
            'categories' => $cats,
            'data'       => $posts,
        ]);
    }

    $in = get_json_input();

    if ($method === 'POST') {
        $catId = (int)($in['category_id'] ?? 0);
        $title = sanitize_string($in['title'] ?? '', 255);
        $thumb = sanitize_string($in['thumbnail'] ?? '', 500);
        $excerpt = trim((string)($in['excerpt'] ?? ''));
        $content = trim((string)($in['content'] ?? ''));
        $rawStatus = trim((string)($in['status'] ?? 'published'));
        $status = in_array($rawStatus, ['draft', 'published', 'hidden'], true) ? $rawStatus : 'published';
        $isFeatured = !empty($in['is_featured']) ? 1 : 0;

        if ($catId <= 0 || $title === '' || $content === '') {
            json_response(['success' => false, 'message' => 'Vui lòng chọn danh mục, nhập tiêu đề và nội dung bài viết.'], 400);
        }
        $slug = bloomora_unique_news_slug($pdo, 'news_posts', (string)($in['slug'] ?? $title));
        $pubAt = $status === 'published' ? bloomora_now() : null;

        $pdo->prepare("
            INSERT INTO news_posts (category_id, title, slug, thumbnail, excerpt, content, author_id, status, is_featured, published_at)
            VALUES (:cid, :tt, :sl, :th, :ex, :ct, :aid, :st, :feat, :pub)
        ")->execute([
            ':cid' => $catId, ':tt' => $title, ':sl' => $slug,
            ':th'  => $thumb !== '' ? $thumb : null,
            ':ex'  => $excerpt !== '' ? $excerpt : null,
            ':ct'  => $content, ':aid' => $adminId,
            ':st'  => $status, ':feat' => $isFeatured, ':pub' => $pubAt,
        ]);
        $newId = (int)$pdo->lastInsertId();
        log_activity($adminId, 'create_news_post', 'news', $newId, "Tạo bài viết: {$title}");
        json_response(['success' => true, 'message' => 'Đã tạo bài viết tin tức thành công.', 'data' => ['id' => $newId, 'slug' => $slug]], 201);
    }

    if ($method === 'PUT') {
        $id = (int)($_GET['id'] ?? ($in['id'] ?? 0));
        if ($id <= 0) json_response(['success' => false, 'message' => 'Thiếu ID bài viết.'], 400);

        $curSt = $pdo->prepare("SELECT * FROM news_posts WHERE id = :id LIMIT 1");
        $curSt->execute([':id' => $id]);
        $cur = $curSt->fetch(PDO::FETCH_ASSOC);
        if (!$cur) json_response(['success' => false, 'message' => 'Không tìm thấy bài viết.'], 404);

        $catId = array_key_exists('category_id', $in) ? (int)$in['category_id'] : (int)$cur['category_id'];
        $title = array_key_exists('title', $in) ? sanitize_string($in['title'], 255) : $cur['title'];
        $thumb = array_key_exists('thumbnail', $in) ? sanitize_string($in['thumbnail'], 500) : ($cur['thumbnail'] ?? '');
        $excerpt = array_key_exists('excerpt', $in) ? trim((string)$in['excerpt']) : (string)($cur['excerpt'] ?? '');
        $content = array_key_exists('content', $in) ? trim((string)$in['content']) : (string)$cur['content'];
        $status = array_key_exists('status', $in) ? trim((string)$in['status']) : $cur['status'];
        $isFeatured = array_key_exists('is_featured', $in) ? (!empty($in['is_featured']) ? 1 : 0) : (int)$cur['is_featured'];

        if (!in_array($status, ['draft', 'published', 'hidden', 'deleted'], true) || $title === '' || $catId <= 0) {
            json_response(['success' => false, 'message' => 'Dữ liệu cập nhật bài viết không hợp lệ.'], 400);
        }

        $slug = array_key_exists('slug', $in) && trim((string)$in['slug']) !== ''
            ? bloomora_unique_news_slug($pdo, 'news_posts', (string)$in['slug'], $id)
            : $cur['slug'];
        $pubAt = $cur['published_at'];
        if ($status === 'published' && empty($pubAt)) {
            $pubAt = bloomora_now();
        }

        $pdo->prepare("
            UPDATE news_posts
            SET category_id = :cid, title = :tt, slug = :sl, thumbnail = :th,
                excerpt = :ex, content = :ct, status = :st, is_featured = :feat, published_at = :pub
            WHERE id = :id
        ")->execute([
            ':cid' => $catId, ':tt' => $title, ':sl' => $slug,
            ':th'  => $thumb !== '' ? $thumb : null,
            ':ex'  => $excerpt !== '' ? $excerpt : null,
            ':ct'  => $content, ':st' => $status, ':feat' => $isFeatured, ':pub' => $pubAt, ':id' => $id,
        ]);
        log_activity($adminId, 'update_news_post', 'news', $id, "Cập nhật bài viết #{$id} ({$status})");
        json_response(['success' => true, 'message' => 'Cập nhật bài viết thành công.']);
    }

    if ($method === 'DELETE') {
        $id = (int)($_GET['id'] ?? 0);
        if ($id <= 0) json_response(['success' => false, 'message' => 'Thiếu ID bài viết cần xóa.'], 400);
        $pdo->prepare("UPDATE news_posts SET status = 'deleted', is_featured = 0 WHERE id = :id")->execute([':id' => $id]);
        log_activity($adminId, 'soft_delete_news_post', 'news', $id, "Xóa mềm bài viết #{$id}");
        json_response(['success' => true, 'message' => 'Đã chuyển bài viết vào thùng rác (xóa mềm).']);
    }

    json_response(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
} catch (Throwable $e) {
    error_log('[Admin News API] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi xử lý quản trị tin tức.'], 500);
}
