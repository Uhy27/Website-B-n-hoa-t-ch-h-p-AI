<?php
declare(strict_types=1);

/**
 * Dịch vụ Google OAuth 2.0 + OpenID Connect (PKCE + Nonce + xác minh chữ ký RS256 JWKS).
 */
class GoogleOAuthService
{
    private array $cfg;

    public function __construct(?array $cfg = null)
    {
        $all = bloomora_oauth_config();
        $this->cfg = $cfg ?? $all['google'];
    }

    public function isConfigured(): bool
    {
        return ($this->cfg['client_id'] ?? '') !== ''
            && ($this->cfg['client_secret'] ?? '') !== ''
            && ($this->cfg['redirect_uri'] ?? '') !== '';
    }

    public function getAuthorizationUrl(string $state, string $codeChallenge, string $nonce): string
    {
        $params = [
            'client_id'             => $this->cfg['client_id'],
            'redirect_uri'          => $this->cfg['redirect_uri'],
            'response_type'         => 'code',
            'scope'                 => 'openid email profile',
            'state'                 => $state,
            'nonce'                 => $nonce,
            'code_challenge'        => $codeChallenge,
            'code_challenge_method' => 'S256',
            'prompt'                => 'select_account',
        ];
        return $this->cfg['auth_url'] . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    }

    public function exchangeCodeForTokens(string $code, string $codeVerifier): array
    {
        $payload = http_build_query([
            'code'          => $code,
            'client_id'     => $this->cfg['client_id'],
            'client_secret' => $this->cfg['client_secret'],
            'redirect_uri'  => $this->cfg['redirect_uri'],
            'grant_type'    => 'authorization_code',
            'code_verifier' => $codeVerifier,
        ], '', '&', PHP_QUERY_RFC3986);

        $res = $this->httpRequest('POST', $this->cfg['token_url'], $payload, [
            'Content-Type: application/x-www-form-urlencoded',
        ]);
        if (empty($res['id_token'])) {
            throw new RuntimeException('Google không trả về id_token hợp lệ.');
        }
        return $res;
    }

    /**
     * Xác minh đầy đủ Google ID Token: cấu trúc JWT, chữ ký RS256 qua JWKS, iss, aud, exp, nonce.
     */
    public function verifyIdToken(string $idToken, string $expectedNonce): array
    {
        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw new RuntimeException('Định dạng Google ID Token không hợp lệ.');
        }
        [$headerB64, $payloadB64, $sigB64] = $parts;
        $header = json_decode($this->base64UrlDecode($headerB64), true);
        $claims = json_decode($this->base64UrlDecode($payloadB64), true);
        $signature = $this->base64UrlDecode($sigB64);

        if (!is_array($header) || !is_array($claims) || $signature === '') {
            throw new RuntimeException('Không thể giải mã Google ID Token.');
        }
        if (($header['alg'] ?? '') !== 'RS256' || empty($header['kid'])) {
            throw new RuntimeException('Thuật toán hoặc khóa ký Google ID Token không hợp lệ.');
        }

        $iss = (string)($claims['iss'] ?? '');
        if (!in_array($iss, ['https://accounts.google.com', 'accounts.google.com'], true)) {
            throw new RuntimeException('Issuer của Google ID Token không hợp lệ.');
        }
        if ((string)($claims['aud'] ?? '') !== $this->cfg['client_id']) {
            throw new RuntimeException('Audience của Google ID Token không khớp Client ID.');
        }
        $now = time();
        if (empty($claims['exp']) || (int)$claims['exp'] <= ($now - 60)) {
            throw new RuntimeException('Google ID Token đã hết hạn.');
        }
        if ($expectedNonce === '' || !hash_equals($expectedNonce, (string)($claims['nonce'] ?? ''))) {
            throw new RuntimeException('Nonce xác thực Google OIDC không khớp.');
        }

        $pem = $this->getGooglePublicKeyPem((string)$header['kid']);
        $pubKey = openssl_pkey_get_public($pem);
        if ($pubKey === false) {
            throw new RuntimeException('Không thể nạp khóa công khai Google JWKS.');
        }
        $ok = openssl_verify($headerB64 . '.' . $payloadB64, $signature, $pubKey, OPENSSL_ALGO_SHA256);
        if ($ok !== 1) {
            throw new RuntimeException('Chữ ký Google ID Token không hợp lệ.');
        }

        $sub = trim((string)($claims['sub'] ?? ''));
        $email = strtolower(trim((string)($claims['email'] ?? '')));
        if ($sub === '' || $email === '') {
            throw new RuntimeException('Google ID Token thiếu thông tin định danh người dùng.');
        }

        return [
            'provider'       => 'google',
            'provider_user_id' => $sub,
            'email'          => $email,
            'email_verified' => !empty($claims['email_verified']),
            'name'           => trim((string)($claims['name'] ?? $email)),
            'avatar'         => trim((string)($claims['picture'] ?? '')),
        ];
    }

    private function getGooglePublicKeyPem(string $kid): string
    {
        $jwks = $this->fetchJwks(false);
        $jwk = $this->findJwkByKid($jwks, $kid);
        if ($jwk === null) {
            // Thử tải lại JWKS mới nhất phòng trường hợp Google xoay khóa
            $jwks = $this->fetchJwks(true);
            $jwk = $this->findJwkByKid($jwks, $kid);
        }
        if ($jwk === null || empty($jwk['n']) || empty($jwk['e'])) {
            throw new RuntimeException('Không tìm thấy khóa công khai Google phù hợp (kid).');
        }
        return $this->jwkToPem($jwk['n'], $jwk['e']);
    }

    private function fetchJwks(bool $forceRefresh): array
    {
        $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bloomora_google_jwks.json';
        if (!$forceRefresh && is_file($cacheFile) && (time() - filemtime($cacheFile)) < 3600) {
            $cached = json_decode((string)file_get_contents($cacheFile), true);
            if (is_array($cached) && !empty($cached['keys'])) {
                return $cached;
            }
        }
        $jwks = $this->httpRequest('GET', $this->cfg['jwks_url']);
        if (!empty($jwks['keys'])) {
            @file_put_contents($cacheFile, json_encode($jwks));
        }
        return $jwks;
    }

    private function findJwkByKid(array $jwks, string $kid): ?array
    {
        foreach (($jwks['keys'] ?? []) as $key) {
            if (($key['kid'] ?? '') === $kid && ($key['kty'] ?? '') === 'RSA') {
                return $key;
            }
        }
        return null;
    }

    private function jwkToPem(string $nB64, string $eB64): string
    {
        $modulus = $this->base64UrlDecode($nB64);
        $exponent = $this->base64UrlDecode($eB64);
        if (ord($modulus[0]) > 0x7f) {
            $modulus = "\x00" . $modulus;
        }
        if (ord($exponent[0]) > 0x7f) {
            $exponent = "\x00" . $exponent;
        }
        $rsaPublicKey = $this->asn1Sequence(
            $this->asn1Integer($modulus) . $this->asn1Integer($exponent)
        );
        $algorithmIdentifier = hex2bin('300d06092a864886f70d0101010500');
        $bitString = "\x03" . $this->asn1Length(strlen($rsaPublicKey) + 1) . "\x00" . $rsaPublicKey;
        $der = $this->asn1Sequence($algorithmIdentifier . $bitString);

        return "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";
    }

    private function asn1Sequence(string $data): string
    {
        return "\x30" . $this->asn1Length(strlen($data)) . $data;
    }

    private function asn1Integer(string $data): string
    {
        return "\x02" . $this->asn1Length(strlen($data)) . $data;
    }

    private function asn1Length(int $len): string
    {
        if ($len < 0x80) {
            return chr($len);
        }
        $bytes = ltrim(pack('N', $len), "\x00");
        return chr(0x80 | strlen($bytes)) . $bytes;
    }

    private function base64UrlDecode(string $input): string
    {
        $pad = strlen($input) % 4;
        if ($pad > 0) {
            $input .= str_repeat('=', 4 - $pad);
        }
        $decoded = base64_decode(strtr($input, '-_', '+/'), true);
        return $decoded === false ? '' : $decoded;
    }

    private function httpRequest(string $method, string $url, ?string $body = null, array $headers = []): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $err = curl_error($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw === false) {
            throw new RuntimeException('Lỗi kết nối tới Google OAuth: ' . $err);
        }
        $json = json_decode($raw, true);
        if ($code >= 400 || !is_array($json)) {
            $msg = is_array($json) ? (string)($json['error_description'] ?? $json['error'] ?? 'HTTP ' . $code) : ('HTTP ' . $code);
            throw new RuntimeException('Google OAuth từ chối yêu cầu: ' . $msg);
        }
        return $json;
    }
}
