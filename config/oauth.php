<?php
declare(strict_types=1);

/**
 * Cấu hình OAuth 2.0 (Google & Facebook) đọc hoàn toàn từ .env / biến môi trường.
 * Không hardcode Client Secret / App Secret trong mã nguồn.
 */
function bloomora_oauth_config(): array
{
    $envBaseUrl = rtrim((string)bloomora_env('APP_BASE_URL', ''), '/');
    $reqBaseUrl = '';
    if (!empty($_SERVER['HTTP_HOST'])) {
        $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
        $scriptDir = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/'));
        $rootPath = preg_replace('#/api(/.*)?$#', '', $scriptDir);
        $reqBaseUrl = $scheme . '://' . $_SERVER['HTTP_HOST'] . rtrim((string)$rootPath, '/');
    }

    $baseUrl = $reqBaseUrl !== '' ? $reqBaseUrl : ($envBaseUrl !== '' ? $envBaseUrl : 'http://localhost/flow');

    return [
        'base_url' => $baseUrl,
        'google' => [
            'client_id'     => trim((string)bloomora_env('GOOGLE_CLIENT_ID', '')),
            'client_secret' => trim((string)bloomora_env('GOOGLE_CLIENT_SECRET', '')),
            'redirect_uri'  => trim((string)bloomora_env('GOOGLE_REDIRECT_URI', $baseUrl . '/api/auth/google/callback.php')),
            'auth_url'      => 'https://accounts.google.com/o/oauth2/v2/auth',
            'token_url'     => 'https://oauth2.googleapis.com/token',
            'jwks_url'      => 'https://www.googleapis.com/oauth2/v3/certs',
        ],
        'facebook' => [
            'app_id'       => trim((string)bloomora_env('FACEBOOK_APP_ID', '')),
            'app_secret'   => trim((string)bloomora_env('FACEBOOK_APP_SECRET', '')),
            'redirect_uri' => trim((string)bloomora_env('FACEBOOK_REDIRECT_URI', $baseUrl . '/api/auth/facebook/callback.php')),
            'graph_version'=> 'v19.0',
            'auth_url'     => 'https://www.facebook.com/v19.0/dialog/oauth',
            'graph_url'    => 'https://graph.facebook.com/v19.0',
        ],
    ];
}

function bloomora_oauth_is_configured(string $provider): bool
{
    $cfg = bloomora_oauth_config();
    if ($provider === 'google') {
        return $cfg['google']['client_id'] !== ''
            && $cfg['google']['client_secret'] !== ''
            && $cfg['google']['redirect_uri'] !== '';
    }
    if ($provider === 'facebook') {
        return $cfg['facebook']['app_id'] !== ''
            && $cfg['facebook']['app_secret'] !== ''
            && $cfg['facebook']['redirect_uri'] !== '';
    }
    return false;
}
