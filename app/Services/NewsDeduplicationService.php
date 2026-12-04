<?php
declare(strict_types=1);

/**
 * Dịch vụ chống trùng lặp bài viết Tin tức hoa theo URL nguồn, slug, content_hash và độ tương đồng tiêu đề/nội dung.
 */
class NewsDeduplicationService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDBConnection();
    }

    public function computeContentHash(string $title, string $excerpt): string
    {
        $norm = preg_replace('/\s+/u', ' ', mb_strtolower(trim($title . ' ' . $excerpt), 'UTF-8'));
        return hash('sha256', (string)$norm);
    }

    public function checkDuplicate(string $sourceUrl, string $title, string $excerpt = '', string $slug = ''): array
    {
        if ($sourceUrl !== '') {
            $st = $this->pdo->prepare("SELECT id, title FROM news_posts WHERE source_url = :u AND status != 'deleted' LIMIT 1");
            $st->execute([':u' => $sourceUrl]);
            if ($row = $st->fetch(PDO::FETCH_ASSOC)) {
                return ['is_duplicate' => true, 'reason' => "Trùng URL nguồn với bài #{$row['id']}"];
            }
        }

        $checkSlug = $slug !== '' ? $slug : bloomora_slugify($title);
        if ($checkSlug !== '') {
            $st = $this->pdo->prepare("SELECT id FROM news_posts WHERE slug = :s AND status != 'deleted' LIMIT 1");
            $st->execute([':s' => $checkSlug]);
            if ($id = $st->fetchColumn()) {
                return ['is_duplicate' => true, 'reason' => "Trùng slug với bài #{$id}"];
            }
        }

        $hash = $this->computeContentHash($title, $excerpt);
        $st = $this->pdo->prepare("SELECT id FROM news_posts WHERE content_hash = :h AND status != 'deleted' LIMIT 1");
        $st->execute([':h' => $hash]);
        if ($id = $st->fetchColumn()) {
            return ['is_duplicate' => true, 'reason' => "Trùng mã băm nội dung với bài #{$id}"];
        }

        // So sánh độ tương đồng tiêu đề & mô tả với 200 bài gần nhất
        $recent = $this->pdo->query("SELECT id, title, excerpt FROM news_posts WHERE status != 'deleted' ORDER BY id DESC LIMIT 200")->fetchAll(PDO::FETCH_ASSOC);
        $normTitle = mb_strtolower(trim($title), 'UTF-8');
        $normExcerpt = mb_strtolower(trim($excerpt), 'UTF-8');

        foreach ($recent as $r) {
            similar_text($normTitle, mb_strtolower((string)$r['title'], 'UTF-8'), $titlePct);
            if ($titlePct >= 78.0) {
                return ['is_duplicate' => true, 'reason' => "Tiêu đề tương đồng (" . round($titlePct) . "%) với bài #{$r['id']}"];
            }
            if ($normExcerpt !== '' && !empty($r['excerpt'])) {
                similar_text(mb_substr($normExcerpt, 0, 220, 'UTF-8'), mb_substr(mb_strtolower((string)$r['excerpt'], 'UTF-8'), 0, 220, 'UTF-8'), $exPct);
                if ($exPct >= 75.0) {
                    return ['is_duplicate' => true, 'reason' => "Nội dung tương đồng (" . round($exPct) . "%) với bài #{$r['id']}"];
                }
            }
        }

        return ['is_duplicate' => false, 'reason' => ''];
    }
}
