<?php
declare(strict_types=1);
/** GET /api/auth/google/callback.php */
require_once __DIR__ . '/../../../core/bootstrap.php';
init_secure_session();
api_only_method('GET');

$cfg = bloomora_oauth_config();
$baseUrl = $cfg['base_url'];
$redirectErr = function (string $msg) use ($baseUrl): void {
    header('Location: ' . $baseUrl . '/index.html?auth_error=' . rawurlencode($msg));
    exit;
};

if (!empty($_GET['error'])) {
    $errCode = (string)$_GET['error'];
    $msg = $errCode === 'access_denied' ? 'Bạn đã hủy đăng nhập bằng Google.' : ('Google trả về lỗi: ' . $errCode);
    $redirectErr($msg);
}

$tx = $_SESSION['oauth_tx'] ?? null;
unset($_SESSION['oauth_tx']);

$state = (string)($_GET['state'] ?? '');
$code = (string)($_GET['code'] ?? '');
if (!is_array($tx) || ($tx['provider'] ?? '') !== 'google' || (int)($tx['expires_at'] ?? 0) < time()) {
    $redirectErr('Phiên xác thực Google đã hết hạn. Vui lòng thử lại.');
}
if ($state === '' || !hash_equals((string)($tx['state'] ?? ''), $state)) {
    $redirectErr('Trạng thái bảo mật (state) không hợp lệ.');
}
if ($code === '') {
    $redirectErr('Thiếu mã xác thực (authorization code) từ Google.');
}

try {
    $googleSvc = new GoogleOAuthService($cfg['google']);
    if (!$googleSvc->isConfigured()) {
        $redirectErr('Đăng nhập Google chưa được cấu hình.');
    }

    $tokens = $googleSvc->exchangeCodeForTokens($code, (string)$tx['code_verifier']);
    $profile = $googleSvc->verifyIdToken((string)$tokens['id_token'], (string)$tx['nonce']);

    $socialSvc = new SocialAuthService();
    $loggedInId = (($tx['intent'] ?? '') === 'link' && !empty($tx['user_id'])) ? (int)$tx['user_id'] : null;
    $result = $socialSvc->handleOAuthProfile($profile, $loggedInId);

    if ($result['status'] === 'confirm_link_required') {
        $_SESSION['pending_social_link'] = array_merge($result['profile'], ['expires_at' => time() + 600]);
        header('Location: ' . $baseUrl . '/index.html?social_action=confirm_link&provider=google&email=' . rawurlencode($result['email']));
        exit;
    }
    if ($result['status'] === 'linked') {
        header('Location: ' . $baseUrl . '/index.html?social_action=linked&provider=google');
        exit;
    }

    header('Location: ' . $baseUrl . '/index.html?social_action=login_success&provider=google');
    exit;
} catch (Throwable $e) {
    error_log('[Google OAuth Callback] ' . $e->getMessage());
    $redirectErr($e->getMessage());
}
