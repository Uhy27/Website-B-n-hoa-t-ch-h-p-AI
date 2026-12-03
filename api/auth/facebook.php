<?php
declare(strict_types=1);
/** GET /api/auth/facebook.php */
require_once __DIR__ . '/../../core/bootstrap.php';
init_secure_session();
api_only_method('GET');

$cfg = bloomora_oauth_config();
$baseUrl = $cfg['base_url'];
$svc = new FacebookOAuthService($cfg['facebook']);

if (!$svc->isConfigured()) {
    header('Location: ' . $baseUrl . '/index.html?auth_error=' . rawurlencode('Đăng nhập Facebook chưa được cấu hình (thiếu FACEBOOK_APP_ID / FACEBOOK_APP_SECRET trong .env).'));
    exit;
}

$intent = (($_GET['intent'] ?? '') === 'link' && !empty($_SESSION['user_id'])) ? 'link' : 'login';
$state = bin2hex(random_bytes(32));

$_SESSION['oauth_tx'] = [
    'provider'   => 'facebook',
    'state'      => $state,
    'intent'     => $intent,
    'user_id'    => $intent === 'link' ? (int)$_SESSION['user_id'] : null,
    'expires_at' => time() + 600,
];

header('Location: ' . $svc->getAuthorizationUrl($state));
exit;
