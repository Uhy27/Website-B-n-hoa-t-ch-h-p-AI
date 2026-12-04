<?php
declare(strict_types=1);
/**
 * API Tin tức hoa phía Khách hàng:
 * - GET ?slug=... hoặc ?id=... : Chi tiết bài viết + bài viết liên quan + danh mục
 * - GET ?category=...&q=...&sort=newest|oldest&page=1&limit=6 : Danh sách bài viết, nổi bật & danh mục
 */
require_once __DIR__ . '/../core/bootstrap.php';
api_only_method('GET');

try {
    $pdo = getDBConnection();

    $categories = $pdo->query("
        SELECT c.id, c.name, c.slug, c.description,
               (SELECT COUNT(*) FROM news_posts p WHERE p.category_id = c.id AND p.status = 'published') AS post_count
        FROM news_categories c
        WHERE c.status = 'active'
        ORDER BY c.id ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    $slug = trim((string)($_GET['slug'] ?? ''));
    $id   = (int)($_GET['id'] ?? 0);

    if ($slug !== '' || $id > 0) {
        $where = $slug !== '' ? 'p.slug = :val' : 'p.id = :val';
        $st = $pdo->prepare("
            SELECT p.*, c.name AS category_name, c.slug AS category_slug,
                   COALESCE(u.full_name, 'Ban Biên Tập Bloomora') AS author_name
            FROM news_posts p
            INNER JOIN news_categories c ON p.category_id = c.id
            LEFT JOIN users u ON p.author_id = u.id
            WHERE {$where} AND p.status = 'published'
            LIMIT 1
        ");
        $st->execute([':val' => $slug !== '' ? $slug : $id]);
        $post = $st->fetch(PDO::FETCH_ASSOC);
        if (!$post) {
            json_response(['success' => false, 'message' => 'Không tìm thấy bài viết hoặc bài viết đang tạm ẩn.'], 404);
        }

        $rel = $pdo->prepare("
            SELECT p.id, p.title, p.slug, p.thumbnail, p.excerpt, p.published_at, c.name AS category_name, c.slug AS category_slug
            FROM news_posts p
            INNER JOIN news_categories c ON p.category_id = c.id
            WHERE p.status = 'published' AND p.id != :id
            ORDER BY (p.category_id = :cid) DESC, COALESCE(p.published_at, p.created_at) DESC
            LIMIT 3
        ");
        $rel->execute([':id' => (int)$post['id'], ':cid' => (int)$post['category_id']]);

        json_response([
            'success'    => true,
            'data'       => $post,
            'related'    => $rel->fetchAll(PDO::FETCH_ASSOC),
            'categories' => $categories,
        ]);
    }

    $featured = $pdo->query("
        SELECT p.id, p.title, p.slug, p.thumbnail, p.excerpt, p.published_at, p.created_at,
               c.name AS category_name, c.slug AS category_slug
        FROM news_posts p
        INNER JOIN news_categories c ON p.category_id = c.id
        WHERE p.status = 'published' AND p.is_featured = 1
        ORDER BY COALESCE(p.published_at, p.created_at) DESC
        LIMIT 3
    ")->fetchAll(PDO::FETCH_ASSOC);

    $catSlug = trim((string)($_GET['category'] ?? 'all'));
    $q       = trim((string)($_GET['q'] ?? ''));
    $sort    = strtolower(trim((string)($_GET['sort'] ?? 'newest')));
    $page    = max(1, (int)($_GET['page'] ?? 1));
    $limit   = max(1, min(24, (int)($_GET['limit'] ?? 6)));
    $offset  = ($page - 1) * $limit;

    $where = ["p.status = 'published'"];
    $params = [];
    if ($catSlug !== '' && $catSlug !== 'all') {
        $where[] = 'c.slug = :cat';
        $params[':cat'] = $catSlug;
    }
    if ($q !== '') {
        $where[] = '(p.title LIKE :q1 OR p.excerpt LIKE :q2)';
        $params[':q1'] = "%{$q}%";
        $params[':q2'] = "%{$q}%";
    }
    $wSql = 'WHERE ' . implode(' AND ', $where);
    $orderSql = ($sort === 'oldest')
        ? 'ORDER BY COALESCE(p.published_at, p.created_at) ASC, p.id ASC'
        : 'ORDER BY COALESCE(p.published_at, p.created_at) DESC, p.id DESC';

    $cSt = $pdo->prepare("SELECT COUNT(*) FROM news_posts p INNER JOIN news_categories c ON p.category_id = c.id {$wSql}");
    $cSt->execute($params);
    $total = (int)$cSt->fetchColumn();

    $sql = "
        SELECT p.id, p.category_id, p.title, p.slug, p.thumbnail, p.excerpt, p.is_featured, p.published_at, p.created_at,
               c.name AS category_name, c.slug AS category_slug,
               COALESCE(u.full_name, 'Ban Biên Tập Bloomora') AS author_name
        FROM news_posts p
        INNER JOIN news_categories c ON p.category_id = c.id
        LEFT JOIN users u ON p.author_id = u.id
        {$wSql}
        {$orderSql}
        LIMIT :lim OFFSET :off
    ";
    $st = $pdo->prepare($sql);
    foreach ($params as $k => $v) {
        $st->bindValue($k, $v);
    }
    $st->bindValue(':lim', $limit, PDO::PARAM_INT);
    $st->bindValue(':off', $offset, PDO::PARAM_INT);
    $st->execute();

    json_response([
        'success'    => true,
        'categories' => $categories,
        'featured'   => $featured,
        'data'       => $st->fetchAll(PDO::FETCH_ASSOC),
        'pagination' => [
            'page'        => $page,
            'limit'       => $limit,
            'total'       => $total,
            'total_pages' => max(1, (int)ceil($total / $limit)),
        ],
    ]);
} catch (Throwable $e) {
    error_log('[Client News API] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi tải dữ liệu tin tức hoa.'], 500);
}
