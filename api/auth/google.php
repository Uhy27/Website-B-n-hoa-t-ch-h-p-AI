<?php
declare(strict_types=1);
/** GET /api/auth/google.php */
require_once __DIR__ . '/../../core/bootstrap.php';
init_secure_session();
api_only_method('GET');

$cfg = bloomora_oauth_config();
$baseUrl = $cfg['base_url'];
$svc = new GoogleOAuthService($cfg['google']);

if (!$svc->isConfigured()) {
    header('Location: ' . $baseUrl . '/index.html?auth_error=' . rawurlencode('Đăng nhập Google chưa được cấu hình (thiếu GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET trong .env).'));
    exit;
}

$intent = (($_GET['intent'] ?? '') === 'link' && !empty($_SESSION['user_id'])) ? 'link' : 'login';
$state = bin2hex(random_bytes(32));
$nonce = bin2hex(random_bytes(24));
$codeVerifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
$codeChallenge = rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');

$_SESSION['oauth_tx'] = [
    'provider'      => 'google',
    'state'         => $state,
    'nonce'         => $nonce,
    'code_verifier' => $codeVerifier,
    'intent'        => $intent,
    'user_id'       => $intent === 'link' ? (int)$_SESSION['user_id'] : null,
    'expires_at'    => time() + 600,
];

header('Location: ' . $svc->getAuthorizationUrl($state, $codeChallenge, $nonce));
exit;
