<?php
declare(strict_types=1);
/**
 * API Quản trị Hệ thống AI Tự động cập nhật Tin tức hoa (Admin)
 */
require_once __DIR__ . '/../../core/bootstrap.php';
require_admin_auth();

try {
    $pdo = getDBConnection();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    $adminId = (int)($_SESSION['user_id'] ?? 0);
    $autoSvc = new NewsAutomationService($pdo);
    $aiSvc   = new NewsAIContentService($pdo);

    if ($method === 'GET') {
        $stats = $pdo->query("
            SELECT
              COUNT(*) AS total_ai,
              SUM(status = 'pending_review' OR status = 'draft') AS pending_review,
              SUM(status = 'published') AS published,
              SUM(status = 'rejected') AS rejected
            FROM news_posts
            WHERE is_ai_generated = 1 AND status != 'deleted'
        ")->fetch(PDO::FETCH_ASSOC);

        $settings = $autoSvc->getSettings();
        $sources  = $pdo->query("
            SELECT s.*, c.name AS category_name
            FROM news_sources s
            LEFT JOIN news_categories c ON s.category_id = c.id
            ORDER BY s.id ASC
        ")->fetchAll(PDO::FETCH_ASSOC);

        $posts = $pdo->query("
            SELECT p.*, c.name AS category_name
            FROM news_posts p
            INNER JOIN news_categories c ON p.category_id = c.id
            WHERE p.is_ai_generated = 1 AND p.status != 'deleted'
            ORDER BY (p.status = 'pending_review') DESC, p.id DESC
            LIMIT 60
        ")->fetchAll(PDO::FETCH_ASSOC);

        $jobs = $pdo->query("SELECT * FROM news_ai_jobs ORDER BY id DESC LIMIT 10")->fetchAll(PDO::FETCH_ASSOC);
        $logs = $pdo->query("
            SELECT l.*, s.name AS source_name
            FROM news_ai_logs l
            LEFT JOIN news_sources s ON l.source_id = s.id
            ORDER BY l.id DESC LIMIT 20
        ")->fetchAll(PDO::FETCH_ASSOC);

        json_response([
            'success'        => true,
            'stats'          => $stats,
            'settings'       => $settings,
            'api_key_status' => $aiSvc->getApiKeyStatus(),
            'sources'        => $sources,
            'posts'          => $posts,
            'jobs'           => $jobs,
            'logs'           => $logs,
        ]);
    }

    if ($method === 'POST') {
        $in = get_json_input();
        $action = trim((string)($in['action'] ?? ''));

        if ($action === 'save_settings') {
            $autoSvc->saveSettings([
                'auto_enabled'      => !empty($in['auto_enabled']) ? '1' : '0',
                'posts_per_run'     => (string)max(1, min(10, (int)($in['posts_per_run'] ?? 3))),
                'frequency_minutes' => (string)max(15, min(10080, (int)($in['frequency_minutes'] ?? 360))),
                'daily_limit'       => (string)max(1, min(50, (int)($in['daily_limit'] ?? 10))),
                'ai_provider'       => in_array($in['ai_provider'] ?? 'gemini', ['gemini', 'openai'], true) ? $in['ai_provider'] : 'gemini',
                'ai_model'          => sanitize_string($in['ai_model'] ?? 'gemini-2.0-flash', 80),
                'selected_topics'   => is_array($in['selected_topics'] ?? null) ? $in['selected_topics'] : ($in['selected_topics'] ?? '[]'),
            ]);
            log_activity($adminId, 'update_news_ai_settings', 'news_ai', null, 'Cập nhật cấu hình AI Tin tức hoa');
            json_response(['success' => true, 'message' => 'Đã lưu cấu hình AI tự động cập nhật tin tức.']);
        }

        if ($action === 'save_source') {
            $id = (int)($in['id'] ?? 0);
            $name = sanitize_string($in['name'] ?? '', 150);
            $type = in_array($in['source_type'] ?? 'rss', ['rss', 'api', 'website'], true) ? $in['source_type'] : 'rss';
            $url  = trim((string)($in['url'] ?? ''));
            $catId = !empty($in['category_id']) ? (int)$in['category_id'] : null;
            $topic = sanitize_string($in['topic'] ?? '', 150);
            $active = isset($in['is_active']) ? ((int)$in['is_active'] ? 1 : 0) : 1;

            if ($name === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
                json_response(['success' => false, 'message' => 'Vui lòng nhập tên nguồn và URL hợp lệ.'], 400);
            }
            if ($id > 0) {
                $pdo->prepare("UPDATE news_sources SET name=:n, source_type=:t, url=:u, category_id=:c, topic=:tp, is_active=:a WHERE id=:id")
                    ->execute([':n' => $name, ':t' => $type, ':u' => $url, ':c' => $catId, ':tp' => $topic ?: null, ':a' => $active, ':id' => $id]);
                json_response(['success' => true, 'message' => 'Đã cập nhật nguồn tin thành công.']);
            }
            $pdo->prepare("INSERT INTO news_sources (name, source_type, url, category_id, topic, is_active) VALUES (:n, :t, :u, :c, :tp, :a)")
                ->execute([':n' => $name, ':t' => $type, ':u' => $url, ':c' => $catId, ':tp' => $topic ?: null, ':a' => $active]);
            json_response(['success' => true, 'message' => 'Đã thêm nguồn tin mới thành công.', 'data' => ['id' => (int)$pdo->lastInsertId()]], 201);
        }

        if ($action === 'delete_source') {
            $id = (int)($in['id'] ?? 0);
            if ($id <= 0) json_response(['success' => false, 'message' => 'Thiếu ID nguồn tin.'], 400);
            $pdo->prepare("DELETE FROM news_sources WHERE id = :id")->execute([':id' => $id]);
            json_response(['success' => true, 'message' => 'Đã xóa nguồn tin.']);
        }

        if ($action === 'run_now') {
            $res = $autoSvc->run('manual', null, true);
            json_response($res, !empty($res['success']) ? 200 : 409);
        }

        if ($action === 'approve_post') {
            $postId = (int)($in['post_id'] ?? 0);
            if ($postId <= 0) json_response(['success' => false, 'message' => 'Thiếu ID bài viết.'], 400);
            $pdo->prepare("UPDATE news_posts SET status = 'published', published_at = COALESCE(published_at, NOW()), rejection_reason = NULL WHERE id = :id")
                ->execute([':id' => $postId]);
            log_activity($adminId, 'approve_ai_news', 'news_ai', $postId, "Duyệt xuất bản bài AI #{$postId}");
            json_response(['success' => true, 'message' => 'Đã duyệt và xuất bản bài viết lên Trang chủ Tin tức hoa!']);
        }

        if ($action === 'reject_post') {
            $postId = (int)($in['post_id'] ?? 0);
            $reason = sanitize_string($in['reason'] ?? 'Nội dung chưa đạt yêu cầu biên tập', 255);
            if ($postId <= 0) json_response(['success' => false, 'message' => 'Thiếu ID bài viết.'], 400);
            $pdo->prepare("UPDATE news_posts SET status = 'rejected', rejection_reason = :r, is_featured = 0 WHERE id = :id")
                ->execute([':r' => $reason, ':id' => $postId]);
            log_activity($adminId, 'reject_ai_news', 'news_ai', $postId, "Từ chối bài AI #{$postId}: {$reason}");
            json_response(['success' => true, 'message' => 'Đã từ chối bài viết AI.']);
        }

        json_response(['success' => false, 'message' => 'Hành động không hợp lệ.'], 400);
    }

    json_response(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
} catch (Throwable $e) {
    error_log('[Admin News AI Error] ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Lỗi hệ thống AI Tin tức: ' . $e->getMessage()], 500);
}
