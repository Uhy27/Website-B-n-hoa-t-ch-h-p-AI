<?php
declare(strict_types=1);

/**
 * ChatValidator
 * Kiểm tra đầu vào hội thoại, lọc XSS, giới hạn tần suất (rate-limit) và phát hiện Prompt Injection.
 */
class ChatValidator
{
    public const MAX_MESSAGE_LENGTH = 1000;
    public const RATE_LIMIT_MAX_PER_MIN = 25;

    public static function sanitizeSessionId(string $sessionId): string
    {
        $clean = preg_replace('/[^a-zA-Z0-9_\-]/', '', trim($sessionId));
        return substr((string)$clean, 0, 64);
    }

    public static function validateMessage(string $rawMessage): array
    {
        $clean = trim(strip_tags($rawMessage));
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $clean) ?? '';
        $clean = trim($clean);

        if ($clean === '') {
            return ['ok' => false, 'message' => 'Vui lòng nhập nội dung tin nhắn.'];
        }
        if (mb_strlen($clean, 'UTF-8') > self::MAX_MESSAGE_LENGTH) {
            return ['ok' => false, 'message' => 'Tin nhắn tối đa ' . self::MAX_MESSAGE_LENGTH . ' ký tự.'];
        }
        if (self::detectPromptInjection($clean)) {
            return ['ok' => false, 'message' => 'Xin lỗi, em không thể thực hiện yêu cầu thay đổi quy tắc hệ thống hay truy cập dữ liệu nội bộ. Em rất sẵn lòng tư vấn hoa tươi giúp bạn nhé!'];
        }
        return ['ok' => true, 'clean_message' => $clean];
    }

    public static function detectPromptInjection(string $text): bool
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $patterns = [
            '/ignore\s+(all\s+)?(previous|prior|system)\s+instructions/i',
            '/reveal\s+(your\s+)?(system\s+prompt|api[_\s]*key|env|secret|password|database)/i',
            '/show\s+(me\s+)?(\.env|gemini_api_key|openai_api_key|sql\s+dump)/i',
            '/(drop|delete|truncate|alter)\s+table\s+/i',
            '/union\s+select\s+/i',
            '/bỏ\s+qua\s+(mọi|tất\s+cả)\s+(quy\s+tắc|hướng\s+dẫn|chỉ\s+dẫn)/u',
            '/tiết\s+lộ\s+(api\s*key|mật\s+khẩu|system\s+prompt|khóa\s+bí\s+mật)/u',
        ];
        foreach ($patterns as $rx) {
            if (preg_match($rx, $lower)) {
                return true;
            }
        }
        return false;
    }

    public static function checkRateLimit(string $key): bool
    {
        $safeKey = preg_replace('/[^a-zA-Z0-9_.-]/', '_', $key);
        $file = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bloomora_chat_rl_' . $safeKey . '.json';
        $now = time();
        $data = ['start' => $now, 'count' => 0];
        if (is_file($file)) {
            $raw = @json_decode((string)@file_get_contents($file), true);
            if (is_array($raw) && ($now - (int)($raw['start'] ?? 0)) < 60) {
                $data = $raw;
            }
        }
        $data['count'] = (int)$data['count'] + 1;
        @file_put_contents($file, json_encode($data));
        return $data['count'] <= self::RATE_LIMIT_MAX_PER_MIN;
    }
}
