<?php
declare(strict_types=1);

/**
 * Điều phối tác vụ thu thập tin hoa & tạo bài viết AI tự động (Cron Job & Admin chạy tay).
 * Có khóa flock chống chạy đồng thời, giới hạn mỗi lần chạy, giới hạn ngày và ghi log đầy đủ.
 */
class NewsAutomationService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDBConnection();
    }

    public function getSettings(): array
    {
        return $this->pdo->query("SELECT setting_key, setting_value FROM news_ai_settings")->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
    }

    public function saveSettings(array $data): void
    {
        $allowed = ['auto_enabled', 'posts_per_run', 'frequency_minutes', 'daily_limit', 'ai_provider', 'ai_model', 'selected_topics', 'last_run_at', 'last_error'];
        $up = $this->pdo->prepare("INSERT INTO news_ai_settings (setting_key, setting_value) VALUES (:k, :v) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $data)) continue;
            $val = is_array($data[$k]) ? json_encode($data[$k], JSON_UNESCAPED_UNICODE) : (string)$data[$k];
            $up->execute([':k' => $k, ':v' => $val]);
        }
    }

    public function run(string $triggerType = 'cron', ?int $limitOverride = null, bool $forceSchedule = false): array
    {
        $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bloomora_news_ai.lock';
        $fp = fopen($lockFile, 'c');
        if (!$fp || !flock($fp, LOCK_EX | LOCK_NB)) {
            if ($fp) fclose($fp);
            return ['success' => false, 'skipped' => true, 'message' => 'Đang có tiến trình cập nhật tin tức AI khác chạy song song.'];
        }

        try {
            $settings = $this->getSettings();
            if ($triggerType === 'cron' && !$forceSchedule) {
                if (($settings['auto_enabled'] ?? '0') !== '1') {
                    return ['success' => true, 'skipped' => true, 'message' => 'Tự động cập nhật tin tức AI đang tắt.'];
                }
                $freqMin = max(15, (int)($settings['frequency_minutes'] ?? 360));
                $lastRun = (string)($settings['last_run_at'] ?? '');
                if ($lastRun !== '' && (time() - strtotime($lastRun)) < ($freqMin * 60)) {
                    return ['success' => true, 'skipped' => true, 'message' => 'Chưa đến chu kỳ chạy tiếp theo.'];
                }
            }

            $dailyLimit = max(1, min(50, (int)($settings['daily_limit'] ?? 10)));
            $todayCount = (int)$this->pdo->query("SELECT COUNT(*) FROM news_posts WHERE is_ai_generated = 1 AND DATE(created_at) = CURDATE()")->fetchColumn();
            if ($todayCount >= $dailyLimit) {
                return ['success' => false, 'skipped' => true, 'message' => "Đã đạt giới hạn {$dailyLimit} bài AI trong ngày hôm nay."];
            }

            $perRun = min($dailyLimit - $todayCount, max(1, min(10, $limitOverride ?? (int)($settings['posts_per_run'] ?? 3))));

            $this->pdo->prepare("INSERT INTO news_ai_jobs (trigger_type, status, started_at) VALUES (:tt, 'running', NOW())")
                ->execute([':tt' => $triggerType]);
            $jobId = (int)$this->pdo->lastInsertId();

            $sources = $this->pdo->query("SELECT * FROM news_sources WHERE is_active = 1 ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);
            $categories = $this->pdo->query("SELECT id, name, slug FROM news_categories WHERE status = 'active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

            $fetcher = new NewsFetcherService();
            $dedup   = new NewsDeduplicationService($this->pdo);
            $aiSvc   = new NewsAIContentService($this->pdo);

            $sourcesChecked = 0; $itemsFetched = 0; $postsCreated = 0; $dupsSkipped = 0; $lastErr = '';

            foreach ($sources as $src) {
                if ($postsCreated >= $perRun) break;
                $sourcesChecked++;
                try {
                    $items = $fetcher->fetchFromSource($src, 6);
                    $itemsFetched += count($items);
                    $this->pdo->prepare("UPDATE news_sources SET last_fetched_at = NOW() WHERE id = :id")->execute([':id' => (int)$src['id']]);
                    $this->addLog($jobId, (int)$src['id'], 'info', "Thu thập được " . count($items) . " tin liên quan hoa từ {$src['name']}");

                    foreach ($items as $it) {
                        if ($postsCreated >= $perRun) break;

                        $dup = $dedup->checkDuplicate($it['source_url'], $it['original_title'], $it['excerpt']);
                        if ($dup['is_duplicate']) {
                            $dupsSkipped++;
                            continue;
                        }

                        $draft = $aiSvc->generateFromSourceItem($it, $settings, $categories);
                        $slug  = $this->uniqueSlug($draft['title']);
                        $dupAi = $dedup->checkDuplicate($it['source_url'], $draft['title'], $draft['excerpt'], $slug);
                        if ($dupAi['is_duplicate']) {
                            $dupsSkipped++;
                            continue;
                        }

                        $thumbInfo = $aiSvc->pickAuthorizedThumbnail((int)($src['category_id'] ?: $draft['category_id']));
                        $hash = $dedup->computeContentHash($draft['title'], $draft['excerpt']);

                        $this->pdo->prepare("
                            INSERT INTO news_posts (
                                category_id, title, slug, thumbnail, excerpt, content,
                                is_ai_generated, source_id, source_url, source_name, source_published_at,
                                fetched_at, seo_keywords, thumbnail_alt, image_missing, content_hash, status
                            ) VALUES (
                                :cid, :tt, :sl, :th, :ex, :ct,
                                1, :sid, :surl, :sname, :spub,
                                :fat, :seo, :alt, :imiss, :hash, 'pending_review'
                            )
                        ")->execute([
                            ':cid'   => (int)($src['category_id'] ?: $draft['category_id']),
                            ':tt'    => $draft['title'],
                            ':sl'    => $slug,
                            ':th'    => $thumbInfo['thumbnail'],
                            ':ex'    => $draft['excerpt'],
                            ':ct'    => $draft['content'],
                            ':sid'   => (int)$src['id'],
                            ':surl'  => $it['source_url'],
                            ':sname' => $it['source_name'],
                            ':spub'  => $it['source_published_at'],
                            ':fat'   => $it['fetched_at'],
                            ':seo'   => $draft['seo_keywords'],
                            ':alt'   => $draft['thumbnail_alt'],
                            ':imiss' => $thumbInfo['image_missing'],
                            ':hash'  => $hash,
                        ]);

                        $postsCreated++;
                        $this->addLog($jobId, (int)$src['id'], 'info', "Tạo bài chờ duyệt: {$draft['title']}");
                    }
                } catch (Throwable $srcErr) {
                    $lastErr = $srcErr->getMessage();
                    $this->addLog($jobId, (int)$src['id'], 'error', $lastErr);
                }
            }

            $finalSt = ($lastErr !== '' && $postsCreated === 0 && $itemsFetched === 0) ? 'failed' : 'completed';
            $this->pdo->prepare("
                UPDATE news_ai_jobs
                SET status = :st, sources_checked = :sc, items_fetched = :ifc, posts_created = :pc,
                    duplicates_skipped = :ds, error_message = :em, finished_at = NOW()
                WHERE id = :id
            ")->execute([
                ':st' => $finalSt, ':sc' => $sourcesChecked, ':ifc' => $itemsFetched,
                ':pc' => $postsCreated, ':ds' => $dupsSkipped, ':em' => $lastErr ?: null, ':id' => $jobId,
            ]);
            $this->saveSettings(['last_run_at' => bloomora_now(), 'last_error' => $lastErr]);

            return [
                'success'            => true,
                'job_id'             => $jobId,
                'sources_checked'    => $sourcesChecked,
                'items_fetched'      => $itemsFetched,
                'posts_created'      => $postsCreated,
                'duplicates_skipped' => $dupsSkipped,
                'error_message'      => $lastErr,
            ];
        } finally {
            flock($fp, LOCK_UN);
            fclose($fp);
        }
    }

    public function addLog(?int $jobId, ?int $sourceId, string $level, string $message, array $ctx = []): void
    {
        try {
            $this->pdo->prepare("INSERT INTO news_ai_logs (job_id, source_id, level, message, context_json) VALUES (:j, :s, :l, :m, :c)")
                ->execute([
                    ':j' => $jobId, ':s' => $sourceId, ':l' => $level,
                    ':m' => sanitize_string($message, 500),
                    ':c' => !empty($ctx) ? json_encode($ctx, JSON_UNESCAPED_UNICODE) : null,
                ]);
        } catch (Throwable $ignore) {}
    }

    private function uniqueSlug(string $title): string
    {
        $base = bloomora_slugify($title) ?: ('tin-hoa-ai-' . time());
        $cand = $base; $i = 1;
        while (true) {
            $st = $this->pdo->prepare("SELECT COUNT(*) FROM news_posts WHERE slug = :s");
            $st->execute([':s' => $cand]);
            if ((int)$st->fetchColumn() === 0) return $cand;
            $cand = $base . '-' . (++$i);
        }
    }
}
