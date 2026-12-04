<?php
declare(strict_types=1);

/**
 * API Chatbot AI cho Bloomora Florist
 * GET  /api/chat.php?action=status          -> Kiểm tra trạng thái dịch vụ AI & phiên đăng nhập
 * GET  /api/chat.php?action=history&session_id=... -> Lấy lịch sử hội thoại theo quyền phiên
 * POST /api/chat.php?action=reset           -> Đặt lại phiên trò chuyện mới
 * POST /api/chat.php                        -> Gửi tin nhắn tới Bloomora AI Assistant
 */
require_once __DIR__ . '/../core/bootstrap.php';

init_secure_session();
header('Content-Type: application/json; charset=UTF-8');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$sessionUserId = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;

if ($method === 'GET') {
    $action = (string)($_GET['action'] ?? 'health');

    if ($action === 'status' || $action === 'health') {
        $ai = new AIService();
        $availability = $ai->getAiAvailability();
        json_response([
            'success'      => true,
            'status'       => 'ok',
            'ai_ready'     => $availability['configured'],
            'logged_in'    => ($sessionUserId !== null && $sessionUserId > 0),
        ]);
    }

    if ($action === 'history') {
        $sid = ChatValidator::sanitizeSessionId((string)($_GET['session_id'] ?? ''));
        $repo = new ChatRepository();
        if ($sid === '' || !$repo->canAccessSession($sid, $sessionUserId)) {
            json_response([
                'success'    => true,
                'session_id' => $sid,
                'messages'   => [],
            ]);
        }

        json_response([
            'success'    => true,
            'session_id' => $sid,
            'messages'   => $repo->getRecentMessages($sid, 20),
        ]);
    }

    json_response(['success' => false, 'message' => 'Action không hợp lệ.'], 400);
}

if ($method === 'POST') {
    $input  = get_json_input();
    $action = (string)($_GET['action'] ?? ($input['action'] ?? 'chat'));

    if ($action === 'reset') {
        $oldSid = (string)($input['session_id'] ?? '');
        $repo   = new ChatRepository();
        $newSid = $repo->resetSession($oldSid, $sessionUserId);
        json_response([
            'success'    => true,
            'session_id' => $newSid,
            'message'    => 'Đã khởi tạo cuộc trò chuyện mới.',
        ]);
    }

    $rateKey = $sessionUserId !== null
        ? 'user_' . $sessionUserId
        : 'ip_' . ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1');

    if (!ChatValidator::checkRateLimit($rateKey)) {
        json_response([
            'success'    => false,
            'error_code' => 'RATE_LIMITED',
            'message'    => 'Bạn gửi tin nhắn hơi nhanh rồi ạ, vui lòng chờ khoảng 1 phút rồi thử lại nhé!',
            'reply'      => 'Bạn gửi tin nhắn hơi nhanh rồi ạ, vui lòng chờ khoảng 1 phút rồi thử lại nhé!',
        ], 429);
    }

    $rawMessage = (string)($input['message'] ?? '');
    $validated  = ChatValidator::validateMessage($rawMessage);
    if (empty($validated['ok'])) {
        $errMsg = (string)($validated['message'] ?? 'Vui lòng nhập nội dung tin nhắn hợp lệ.');
        json_response([
            'success'    => false,
            'error_code' => 'INVALID_INPUT',
            'message'    => $errMsg,
            'reply'      => $errMsg,
        ], 400);
    }

    $sessionId = ChatValidator::sanitizeSessionId((string)($input['session_id'] ?? ''));

    try {
        $aiService = new AIService();
        // Tuyệt đối chỉ truyền $sessionUserId lấy từ $_SESSION['user_id'], bỏ qua mọi user_id từ body
        $result = $aiService->handleMessage($sessionId, (string)$validated['clean_message'], $sessionUserId);

        if (empty($result['success'])) {
            $status = ($result['error_code'] ?? '') === 'INVALID_INPUT' ? 400 : 503;
            json_response($result, $status);
        }

        json_response($result, 200);
    } catch (Throwable $e) {
        error_log('[Bloomora Chat API] ' . $e->getMessage());
        json_response([
            'success'    => false,
            'error_code' => 'SERVER_ERROR',
            'message'    => 'Hệ thống tư vấn AI tạm thời gặp sự cố. Bạn vui lòng thử lại sau ít phút nhé!',
            'reply'      => 'Hệ thống tư vấn AI tạm thời gặp sự cố. Bạn vui lòng thử lại sau ít phút nhé!',
        ], 500);
    }
}

json_response(['success' => false, 'message' => 'Phương thức không được hỗ trợ.'], 405);
