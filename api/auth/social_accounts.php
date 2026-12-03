<?php
declare(strict_types=1);
/**
 * GET /api/auth/social_accounts.php - Lấy danh sách tài khoản mạng xã hội đã liên kết
 * POST /api/auth/social_accounts.php - Xác nhận liên kết, bổ sung email Facebook, hoặc ngắt liên kết
 */
require_once __DIR__ . '/../../core/bootstrap.php';
init_secure_session();
api_only_method(['GET', 'POST']);

$svc = new SocialAuthService();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
    if (empty($_SESSION['user_id'])) {
        json_response([
            'success' => true,
            'isLoggedIn' => false,
            'data' => [
                'configured' => [
                    'google'   => bloomora_oauth_is_configured('google'),
                    'facebook' => bloomora_oauth_is_configured('facebook'),
                ],
            ],
        ]);
    }
    try {
        $summary = $svc->getUserSocialSummary((int)$_SESSION['user_id']);
        json_response(['success' => true, 'isLoggedIn' => true, 'data' => $summary]);
    } catch (Throwable $e) {
        json_response(['success' => false, 'message' => $e->getMessage()], 400);
    }
}

$in = get_json_input();
$action = (string)($in['action'] ?? '');

try {
    if ($action === 'confirm_link') {
        $pending = $_SESSION['pending_social_link'] ?? null;
        if (!is_array($pending) || (int)($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['pending_social_link']);
            json_response(['success' => false, 'message' => 'Phiên xác nhận liên kết đã hết hạn. Vui lòng thử lại.'], 400);
        }
        $password = (string)($in['password'] ?? '');
        $user = $svc->confirmLinkWithPassword($pending, $password);
        unset($_SESSION['pending_social_link']);
        json_response(['success' => true, 'message' => 'Đã xác nhận liên kết tài khoản thành công.', 'data' => $user]);
    }

    if ($action === 'complete_email') {
        $pending = $_SESSION['pending_social_signup'] ?? null;
        if (!is_array($pending) || (int)($pending['expires_at'] ?? 0) < time()) {
            unset($_SESSION['pending_social_signup']);
            json_response(['success' => false, 'message' => 'Phiên đăng ký Facebook đã hết hạn. Vui lòng thử lại.'], 400);
        }
        $email = strtolower(trim((string)($in['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['success' => false, 'message' => 'Vui lòng nhập địa chỉ email hợp lệ.'], 400);
        }
        $user = $svc->completeMissingEmailSignup($pending, $email);
        unset($_SESSION['pending_social_signup']);
        json_response(['success' => true, 'message' => 'Hoàn tất đăng ký tài khoản thành công.', 'data' => $user]);
    }

    if ($action === 'unlink') {
        if (empty($_SESSION['user_id'])) {
            json_response(['success' => false, 'message' => 'Vui lòng đăng nhập để thực hiện thao tác này.'], 401);
        }
        $provider = (string)($in['provider'] ?? '');
        $svc->unlinkProvider((int)$_SESSION['user_id'], $provider);
        $summary = $svc->getUserSocialSummary((int)$_SESSION['user_id']);
        json_response(['success' => true, 'message' => 'Đã ngắt liên kết ' . ucfirst($provider) . '.', 'data' => $summary]);
    }

    json_response(['success' => false, 'message' => 'Hành động không hợp lệ.'], 400);
} catch (Throwable $e) {
    $code = str_contains($e->getMessage(), 'phương thức đăng nhập cuối') ? 409 : 400;
    json_response(['success' => false, 'message' => $e->getMessage()], $code);
}
