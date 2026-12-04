<?php
declare(strict_types=1);

/**
 * Cron Job tự động thu thập tin hoa & tạo bài viết AI cho Bloomora.
 * Chạy độc lập hoàn toàn với lượt truy cập website:
 *   php cron/auto_update_news.php [--force]
 */
require_once __DIR__ . '/../core/bootstrap.php';

$force = in_array('--force', $argv ?? [], true);

try {
    $pdo = getDBConnection();
    $svc = new NewsAutomationService($pdo);
    $res = $svc->run('cron', null, $force);
    echo '[' . bloomora_now() . '] ' . json_encode($res, JSON_UNESCAPED_UNICODE) . "\n";
} catch (Throwable $e) {
    error_log('[Cron Auto Update News] ' . $e->getMessage());
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
