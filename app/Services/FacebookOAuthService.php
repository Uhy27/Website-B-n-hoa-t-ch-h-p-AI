<?php
declare(strict_types=1);

/**
 * Dịch vụ Facebook Login (Meta for Developers) với debug_token và appsecret_proof.
 */
class FacebookOAuthService
{
    private array $cfg;

    public function __construct(?array $cfg = null)
    {
        $all = bloomora_oauth_config();
        $this->cfg = $cfg ?? $all['facebook'];
    }

    public function isConfigured(): bool
    {
        return ($this->cfg['app_id'] ?? '') !== ''
            && ($this->cfg['app_secret'] ?? '') !== ''
            && ($this->cfg['redirect_uri'] ?? '') !== '';
    }

    public function getAuthorizationUrl(string $state): string
    {
        $params = [
            'client_id'     => $this->cfg['app_id'],
            'redirect_uri'  => $this->cfg['redirect_uri'],
            'state'         => $state,
            'scope'         => 'email,public_profile',
            'response_type' => 'code',
        ];
        return $this->cfg['auth_url'] . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCodeForToken(string $code): string
    {
        $url = $this->cfg['graph_url'] . '/oauth/access_token?' . http_build_query([
            'client_id'     => $this->cfg['app_id'],
            'client_secret' => $this->cfg['app_secret'],
            'redirect_uri'  => $this->cfg['redirect_uri'],
            'code'          => $code,
        ], '', '&', PHP_QUERY_RFC3986);

        $res = $this->httpGet($url);
        if (empty($res['access_token'])) {
            throw new RuntimeException('Facebook không trả về access_token hợp lệ.');
        }
        return (string)$res['access_token'];
    }

    /**
     * Xác minh access_token qua /debug_token theo tài liệu Meta, sau đó lấy hồ sơ /me với appsecret_proof.
     */
    public function verifyAndFetchProfile(string $userAccessToken): array
    {
        $appToken = $this->cfg['app_id'] . '|' . $this->cfg['app_secret'];
        $debugUrl = $this->cfg['graph_url'] . '/debug_token?' . http_build_query([
            'input_token'  => $userAccessToken,
            'access_token' => $appToken,
        ], '', '&', PHP_QUERY_RFC3986);

        $debug = $this->httpGet($debugUrl);
        $data = $debug['data'] ?? [];
        if (empty($data['is_valid']) || (string)($data['app_id'] ?? '') !== $this->cfg['app_id']) {
            throw new RuntimeException('Access token Facebook không hợp lệ hoặc không thuộc ứng dụng Bloomora.');
        }
        if (!empty($data['expires_at']) && (int)$data['expires_at'] > 0 && (int)$data['expires_at'] < time()) {
            throw new RuntimeException('Phiên xác thực Facebook đã hết hạn.');
        }

        $appSecretProof = hash_hmac('sha256', $userAccessToken, $this->cfg['app_secret']);
        $meUrl = $this->cfg['graph_url'] . '/me?' . http_build_query([
            'fields'          => 'id,name,email,picture.type(large)',
            'access_token'    => $userAccessToken,
            'appsecret_proof' => $appSecretProof,
        ], '', '&', PHP_QUERY_RFC3986);

        $me = $this->httpGet($meUrl);
        $fbId = trim((string)($me['id'] ?? ''));
        if ($fbId === '') {
            throw new RuntimeException('Không thể lấy Facebook User ID hợp lệ.');
        }

        $email = strtolower(trim((string)($me['email'] ?? '')));
        $avatar = trim((string)($me['picture']['data']['url'] ?? ''));

        return [
            'provider'         => 'facebook',
            'provider_user_id' => $fbId,
            'email'            => $email,
            'email_verified'   => $email !== '',
            'name'             => trim((string)($me['name'] ?? 'Khách hàng Bloomora')),
            'avatar'           => $avatar,
        ];
    }

    private function httpGet(string $url): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Lỗi kết nối tới Facebook Graph API: ' . $err);
        }
        $json = json_decode($raw, true);
        if ($code >= 400 || !is_array($json) || !empty($json['error'])) {
            $msg = is_array($json['error'] ?? null) ? (string)($json['error']['message'] ?? 'HTTP ' . $code) : ('HTTP ' . $code);
            throw new RuntimeException('Facebook từ chối yêu cầu: ' . $msg);
        }
        return $json;
    }
}
