<?php
declare(strict_types=1);

/**
 * Dịch vụ gọi AI API (Gemini / OpenAI) để phân tích nguồn tin và viết lại bài báo tiếng Việt chuẩn Bloomora.
 * API Key chỉ đọc từ biến môi trường (.env), không lưu DB hoặc trả ra frontend.
 */
class NewsAIContentService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDBConnection();
    }

    public function getApiKeyStatus(): array
    {
        $gemini = trim((string)(bloomora_env('NEWS_AI_API_KEY', '') ?: bloomora_env('GEMINI_API_KEY', '')));
        $openai = trim((string)bloomora_env('OPENAI_API_KEY', ''));
        return [
            'has_gemini_key' => $gemini !== '',
            'has_openai_key' => $openai !== '',
            'configured'     => $gemini !== '' || $openai !== '',
        ];
    }

    public function generateFromSourceItem(array $item, array $settings, array $categories): array
    {
        $provider = strtolower(trim((string)($settings['ai_provider'] ?? 'gemini')));
        $model    = trim((string)($settings['ai_model'] ?? 'gemini-2.0-flash'));

        $catNames = array_map(fn($c) => $c['name'], $categories);
        $topicsJson = (string)($settings['selected_topics'] ?? '[]');

        $prompt = "Bạn là biên tập viên cao cấp của thương hiệu hoa tươi Bloomora Florist.\n"
            . "Hãy phân tích thông tin nguồn dưới đây và VIẾT LẠI thành một bài báo tiếng Việt có dấu tự nhiên, thanh lịch, KHÔNG sao chép nguyên văn, KHÔNG bịa đặt số liệu hay thông tin khoa học ngoài nguồn.\n\n"
            . "Thông tin nguồn:\n"
            . "- Tiêu đề gốc: {$item['original_title']}\n"
            . "- Tên nguồn: {$item['source_name']}\n"
            . "- URL nguồn: {$item['source_url']}\n"
            . "- Tóm tắt trích xuất: {$item['excerpt']}\n\n"
            . "Danh mục hợp lệ trên Bloomora: " . implode(' | ', $catNames) . "\n"
            . "Các chủ đề ưu tiên: {$topicsJson}\n\n"
            . "Trả về DUY NHẤT một JSON object hợp lệ (không bọc markdown ```) gồm đúng các khóa:\n"
            . "{\n"
            . "  \"sufficient_data\": true/false,\n"
            . "  \"title\": \"Tiêu đề bài báo tiếng Việt hấp dẫn\",\n"
            . "  \"excerpt\": \"Mô tả ngắn 1-2 câu súc tích\",\n"
            . "  \"content\": \"<p>Nội dung chi tiết có cấu trúc thẻ &lt;p&gt;, &lt;h3&gt;, &lt;ul&gt;&lt;li&gt; kèm ghi nhận nguồn tham khảo ở cuối bài</p>\",\n"
            . "  \"category_name\": \"Chọn chính xác 1 tên trong danh sách Danh mục hợp lệ\",\n"
            . "  \"seo_keywords\": \"từ khóa 1, từ khóa 2, từ khóa 3\",\n"
            . "  \"thumbnail_alt\": \"Mô tả ngắn cho ảnh đại diện hoa\"\n"
            . "}";

        if ($provider === 'openai') {
            $apiKey = trim((string)bloomora_env('OPENAI_API_KEY', ''));
            if ($apiKey === '') {
                throw new RuntimeException('Chưa cấu hình OPENAI_API_KEY trong file .env.');
            }
            $parsed = $this->callOpenAI($apiKey, $model ?: 'gpt-4o-mini', $prompt);
        } else {
            $apiKey = trim((string)(bloomora_env('NEWS_AI_API_KEY', '') ?: bloomora_env('GEMINI_API_KEY', '')));
            if ($apiKey === '') {
                throw new RuntimeException('Chưa cấu hình GEMINI_API_KEY / NEWS_AI_API_KEY trong file .env.');
            }
            $parsed = $this->callGemini($apiKey, $model ?: 'gemini-2.0-flash', $prompt);
        }

        if (empty($parsed['sufficient_data']) || empty($parsed['title']) || empty($parsed['content'])) {
            throw new RuntimeException('Nguồn tin không đủ dữ liệu hợp lệ để AI biên tập bài viết mới.');
        }

        // Map category_name -> category_id
        $catId = (int)($categories[0]['id'] ?? 1);
        $targetCatLower = mb_strtolower(trim((string)($parsed['category_name'] ?? '')), 'UTF-8');
        foreach ($categories as $c) {
            if (mb_strtolower((string)$c['name'], 'UTF-8') === $targetCatLower) {
                $catId = (int)$c['id'];
                break;
            }
        }

        return [
            'category_id'   => $catId,
            'title'         => sanitize_string((string)$parsed['title'], 255),
            'excerpt'       => trim((string)($parsed['excerpt'] ?? '')),
            'content'       => trim((string)$parsed['content']),
            'seo_keywords'  => sanitize_string((string)($parsed['seo_keywords'] ?? ''), 500),
            'thumbnail_alt' => sanitize_string((string)($parsed['thumbnail_alt'] ?? ''), 255),
        ];
    }

    /**
     * Chọn ảnh đại diện từ thư viện ảnh đã được cấp quyền của Bloomora; nếu không có thì đánh dấu thiếu ảnh.
     */
    public function pickAuthorizedThumbnail(int $categoryId): array
    {
        try {
            $st = $this->pdo->query("
                SELECT thumbnail FROM products
                WHERE is_active = 1 AND thumbnail LIKE 'uploads/products/%'
                ORDER BY RAND() LIMIT 1
            ");
            $path = (string)$st->fetchColumn();
            if ($path !== '' && is_file(__DIR__ . '/../../' . $path)) {
                return ['thumbnail' => $path, 'image_missing' => 0];
            }
        } catch (Throwable $ignore) {}
        return ['thumbnail' => null, 'image_missing' => 1];
    }

    private function callGemini(string $apiKey, string $model, string $prompt): array
    {
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);
        $payload = json_encode([
            'contents' => [['parts' => [['text' => $prompt]]]],
            'generationConfig' => ['temperature' => 0.4, 'responseMimeType' => 'application/json'],
        ], JSON_UNESCAPED_UNICODE);

        $raw = $this->httpPostJson($url, (string)$payload, ['Content-Type: application/json']);
        $res = json_decode($raw, true);
        $text = (string)($res['candidates'][0]['content']['parts'][0]['text'] ?? '');
        return $this->decodeAiJson($text);
    }

    private function callOpenAI(string $apiKey, string $model, string $prompt): array
    {
        $url = 'https://api.openai.com/v1/chat/completions';
        $payload = json_encode([
            'model'           => $model,
            'response_format' => ['type' => 'json_object'],
            'messages'        => [['role' => 'user', 'content' => $prompt]],
            'temperature'     => 0.4,
        ], JSON_UNESCAPED_UNICODE);

        $raw = $this->httpPostJson($url, (string)$payload, [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ]);
        $res = json_decode($raw, true);
        $text = (string)($res['choices'][0]['message']['content'] ?? '');
        return $this->decodeAiJson($text);
    }

    private function decodeAiJson(string $text): array
    {
        $clean = trim(preg_replace('/^```json\s*|\s*```$/i', '', trim($text)));
        $data = json_decode($clean, true);
        if (!is_array($data)) {
            throw new RuntimeException('AI trả về định dạng JSON không hợp lệ.');
        }
        return $data;
    }

    private function httpPostJson(string $url, string $body, array $headers): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $body,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => 25,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false || $code >= 400) {
            $errJson = is_string($raw) ? json_decode($raw, true) : null;
            $apiMsg = is_array($errJson) ? (string)($errJson['error']['message'] ?? '') : '';
            throw new RuntimeException("AI API lỗi ({$code}): " . ($apiMsg ?: ($err ?: 'Vui lòng kiểm tra khóa API trong .env')));
        }
        return (string)$raw;
    }
}
