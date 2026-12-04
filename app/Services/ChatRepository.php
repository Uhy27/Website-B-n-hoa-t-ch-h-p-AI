<?php
declare(strict_types=1);

/**
 * ChatRepository
 * Quản lý phiên hội thoại (`chat_sessions`), lịch sử tin nhắn (`chat_messages`), tóm tắt ngữ cảnh & reset phiên.
 */
class ChatRepository
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDBConnection();
    }

    public function ensureSession(string $sessionId, ?int $userId = null): string
    {
        $clean = ChatValidator::sanitizeSessionId($sessionId);
        if ($clean === '') {
            $clean = 'sess_' . bin2hex(random_bytes(16));
        }

        $st = $this->pdo->prepare("SELECT id, user_id FROM chat_sessions WHERE id = :id LIMIT 1");
        $st->execute([':id' => $clean]);
        $existing = $st->fetch(PDO::FETCH_ASSOC);

        if (!$existing) {
            $this->pdo->prepare("INSERT INTO chat_sessions (id, user_id) VALUES (:id, :uid)")
                ->execute([':id' => $clean, ':uid' => $userId]);
            return $clean;
        }

        // Chống truy cập chéo session thuộc người dùng khác
        if (!empty($existing['user_id']) && (int)$existing['user_id'] !== (int)$userId) {
            $newId = 'sess_' . bin2hex(random_bytes(16));
            $this->pdo->prepare("INSERT INTO chat_sessions (id, user_id) VALUES (:id, :uid)")
                ->execute([':id' => $newId, ':uid' => $userId]);
            return $newId;
        }

        if (empty($existing['user_id']) && $userId !== null && $userId > 0) {
            $this->pdo->prepare("UPDATE chat_sessions SET user_id = :uid WHERE id = :id")
                ->execute([':uid' => $userId, ':id' => $clean]);
        }

        return $clean;
    }

    public function canAccessSession(string $sessionId, ?int $userId = null): bool
    {
        $clean = ChatValidator::sanitizeSessionId($sessionId);
        if ($clean === '') return false;
        $st = $this->pdo->prepare("SELECT user_id FROM chat_sessions WHERE id = :id LIMIT 1");
        $st->execute([':id' => $clean]);
        $owner = $st->fetchColumn();
        if ($owner === false) return false;
        if ($owner !== null && (int)$owner !== (int)$userId) {
            return false;
        }
        return true;
    }

    public function getSessionContext(string $sessionId): array
    {
        $st = $this->pdo->prepare("SELECT last_intent, context_data FROM chat_sessions WHERE id = :id LIMIT 1");
        $st->execute([':id' => $sessionId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        if (!$row || empty($row['context_data'])) {
            return [];
        }
        $ctx = json_decode((string)$row['context_data'], true);
        return is_array($ctx) ? $ctx : [];
    }

    public function updateSessionContext(string $sessionId, ?string $lastIntent, array $contextData): void
    {
        $this->pdo->prepare("UPDATE chat_sessions SET last_intent = :li, context_data = :cd WHERE id = :id")
            ->execute([
                ':li' => $lastIntent,
                ':cd' => json_encode($contextData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ':id' => $sessionId,
            ]);
    }

    public function getRecentMessages(string $sessionId, int $limit = 10): array
    {
        $st = $this->pdo->prepare("
            SELECT id, sender, message, intent, metadata, created_at
            FROM (
                SELECT id, sender, message, intent, metadata, created_at
                FROM chat_messages
                WHERE session_id = :sid
                ORDER BY id DESC
                LIMIT :lim
            ) sub
            ORDER BY id ASC
        ");
        $st->bindValue(':sid', $sessionId);
        $st->bindValue(':lim', max(1, min(30, $limit)), PDO::PARAM_INT);
        $st->execute();
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            if (!empty($r['metadata'])) {
                $r['metadata'] = json_decode((string)$r['metadata'], true);
            }
        }
        return $rows;
    }

    public function getMessageCount(string $sessionId): int
    {
        $st = $this->pdo->prepare("SELECT COUNT(*) FROM chat_messages WHERE session_id = :sid");
        $st->execute([':sid' => $sessionId]);
        return (int)$st->fetchColumn();
    }

    public function saveMessage(string $sessionId, string $sender, string $text, ?string $intent = null, ?string $tool = null, ?array $meta = null): void
    {
        $this->pdo->prepare("
            INSERT INTO chat_messages (session_id, sender, message, intent, tool_called, metadata)
            VALUES (:sid, :snd, :msg, :int, :tool, :meta)
        ")->execute([
            ':sid'  => $sessionId,
            ':snd'  => $sender,
            ':msg'  => $text,
            ':int'  => $intent,
            ':tool' => $tool,
            ':meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ]);
    }

    public function resetSession(string $oldSessionId, ?int $userId = null): string
    {
        $clean = ChatValidator::sanitizeSessionId($oldSessionId);
        if ($clean !== '' && $this->canAccessSession($clean, $userId)) {
            $this->pdo->prepare("DELETE FROM chat_messages WHERE session_id = :sid")->execute([':sid' => $clean]);
            $this->pdo->prepare("DELETE FROM chat_sessions WHERE id = :sid")->execute([':sid' => $clean]);
        }
        $newId = 'sess_' . bin2hex(random_bytes(16));
        $this->pdo->prepare("INSERT INTO chat_sessions (id, user_id) VALUES (:id, :uid)")
            ->execute([':id' => $newId, ':uid' => $userId]);
        return $newId;
    }
}
