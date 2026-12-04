<?php
declare(strict_types=1);

/**
 * Dịch vụ thu thập tin tức hoa hợp lệ từ RSS Feed, API cấp phép hoặc metadata website chuyên ngành.
 * Chỉ trích xuất tiêu đề, URL gốc, ngày đăng, tóm tắt ngắn và lọc theo chủ đề hoa/cây cảnh.
 */
class NewsFetcherService
{
    private const FLORAL_KEYWORDS = [
        'hoa', 'lan', 'hồng', 'cúc', 'tulip', 'cắm hoa', 'tặng hoa', 'bó hoa', 'giỏ hoa', 'chăm sóc hoa',
        'cây cảnh', 'trang trí', 'quà tặng', 'sen', 'ly', 'hướng dương', 'flower', 'floral', 'garden',
        'rose', 'orchid', 'bouquet', 'plant', 'bloom', 'petal', 'gardening'
    ];

    public function fetchFromSource(array $source, int $maxItems = 8): array
    {
        $url = trim((string)($source['url'] ?? ''));
        $type = strtolower((string)($source['source_type'] ?? 'rss'));
        $sourceName = trim((string)($source['name'] ?? 'Nguồn tin hoa'));

        $this->assertSafeExternalUrl($url);

        $raw = $this->httpGetWithRetry($url, 1);
        $fetchedAt = bloomora_now();

        if ($type === 'rss') {
            $items = $this->parseRssOrAtom($raw, $sourceName, $fetchedAt);
        } elseif ($type === 'api') {
            $items = $this->parseJsonApi($raw, $sourceName, $fetchedAt);
        } else {
            $items = $this->parseWebsiteMeta($raw, $url, $sourceName, $fetchedAt);
        }

        // Lọc chỉ giữ các tin liên quan đến hoa tươi, cây cảnh, trang trí hoặc quà tặng
        $filtered = [];
        foreach ($items as $item) {
            if ($this->isFloralRelevant($item['original_title'] . ' ' . $item['excerpt'])) {
                $filtered[] = $item;
                if (count($filtered) >= $maxItems) {
                    break;
                }
            }
        }
        return $filtered;
    }

    public function parseRssOrAtom(string $xmlString, string $sourceName, string $fetchedAt): array
    {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($xmlString, 'SimpleXMLElement', LIBXML_NOCDATA);
        libxml_clear_errors();
        if ($xml === false) {
            throw new RuntimeException("Không thể phân tích RSS/Atom XML từ nguồn {$sourceName}.");
        }

        $items = [];
        if (isset($xml->channel->item)) {
            foreach ($xml->channel->item as $el) {
                $desc = trim(strip_tags((string)($el->description ?? '')));
                $items[] = [
                    'original_title'      => trim((string)$el->title),
                    'source_url'          => trim((string)$el->link),
                    'source_name'         => $sourceName,
                    'source_published_at' => $this->normalizeDate((string)($el->pubDate ?? '')),
                    'fetched_at'          => $fetchedAt,
                    'excerpt'             => mb_substr($desc, 0, 800, 'UTF-8'),
                ];
            }
        } elseif (isset($xml->entry)) {
            foreach ($xml->entry as $el) {
                $link = '';
                foreach ($el->link as $l) {
                    $href = (string)$l['href'];
                    if ($href !== '') { $link = $href; break; }
                }
                $desc = trim(strip_tags((string)($el->summary ?? ($el->content ?? ''))));
                $items[] = [
                    'original_title'      => trim((string)$el->title),
                    'source_url'          => trim($link),
                    'source_name'         => $sourceName,
                    'source_published_at' => $this->normalizeDate((string)($el->published ?? ($el->updated ?? ''))),
                    'fetched_at'          => $fetchedAt,
                    'excerpt'             => mb_substr($desc, 0, 800, 'UTF-8'),
                ];
            }
        }
        return array_values(array_filter($items, fn($i) => $i['original_title'] !== '' && $i['source_url'] !== ''));
    }

    private function parseJsonApi(string $jsonStr, string $sourceName, string $fetchedAt): array
    {
        $data = json_decode($jsonStr, true);
        if (!is_array($data)) {
            throw new RuntimeException("Phản hồi JSON API từ {$sourceName} không hợp lệ.");
        }
        $list = $data['items'] ?? ($data['articles'] ?? ($data['data'] ?? $data));
        if (!is_array($list)) return [];

        $out = [];
        foreach ($list as $row) {
            if (!is_array($row)) continue;
            $title = trim((string)($row['title'] ?? ''));
            $link = trim((string)($row['url'] ?? ($row['link'] ?? '')));
            $desc = trim(strip_tags((string)($row['description'] ?? ($row['excerpt'] ?? ''))));
            if ($title === '' || $link === '') continue;
            $out[] = [
                'original_title'      => $title,
                'source_url'          => $link,
                'source_name'         => $sourceName,
                'source_published_at' => $this->normalizeDate((string)($row['published_at'] ?? ($row['pubDate'] ?? ''))),
                'fetched_at'          => $fetchedAt,
                'excerpt'             => mb_substr($desc, 0, 800, 'UTF-8'),
            ];
        }
        return $out;
    }

    private function parseWebsiteMeta(string $html, string $url, string $sourceName, string $fetchedAt): array
    {
        $title = '';
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
            $title = html_entity_decode(trim(strip_tags($m[1])), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        $desc = '';
        if (preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\']([^"\']+)["\']/is', $html, $m)) {
            $desc = html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        if ($title === '') return [];
        return [[
            'original_title'      => $title,
            'source_url'          => $url,
            'source_name'         => $sourceName,
            'source_published_at' => $fetchedAt,
            'fetched_at'          => $fetchedAt,
            'excerpt'             => mb_substr($desc, 0, 800, 'UTF-8'),
        ]];
    }

    private function isFloralRelevant(string $text): bool
    {
        $lower = mb_strtolower($text, 'UTF-8');
        foreach (self::FLORAL_KEYWORDS as $kw) {
            if (mb_strpos($lower, $kw) !== false) {
                return true;
            }
        }
        return false;
    }

    private function normalizeDate(string $raw): ?string
    {
        if (trim($raw) === '') return null;
        $ts = strtotime($raw);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
    }

    private function assertSafeExternalUrl(string $url): void
    {
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            throw new InvalidArgumentException('URL nguồn tin không hợp lệ.');
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            throw new InvalidArgumentException('Chỉ hỗ trợ giao thức http/https cho nguồn tin.');
        }
    }

    private function httpGetWithRetry(string $url, int $retries = 1): string
    {
        $lastErr = '';
        for ($i = 0; $i <= $retries; $i++) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_MAXREDIRS      => 3,
                CURLOPT_TIMEOUT        => 12,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_USERAGENT      => 'BloomoraEditorialBot/1.0 (+https://bloomora.vn)',
            ]);
            $raw = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $err = curl_error($ch);
            curl_close($ch);

            if ($raw !== false && $code >= 200 && $code < 400) {
                return (string)$raw;
            }
            $lastErr = $err ?: "HTTP {$code}";
            if ($i < $retries) {
                usleep(400000);
            }
        }
        throw new RuntimeException("Lỗi kết nối nguồn tin ({$lastErr}).");
    }
}
