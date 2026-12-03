<?php
declare(strict_types=1);

/**
 * Dịch vụ xử lý tài khoản OAuth (Google & Facebook):
 * - Đăng nhập tài khoản đã liên kết
 * - Tạo tài khoản Customer mới (chỉ khi có email hợp lệ)
 * - Chặn tự động liên kết theo email trùng (bắt buộc xác nhận mật khẩu tài khoản hiện có)
 * - Yêu cầu bổ sung & xác minh email nếu Facebook không trả email
 * - Liên kết / ngắt liên kết tài khoản an toàn (chặn ngắt phương thức đăng nhập cuối cùng)
 */
class SocialAuthService
{
    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        $this->pdo = $pdo ?? getDBConnection();
    }

    /**
     * Xử lý hồ sơ đã xác minh từ Google/Facebook.
     * Trả về:
     *  - ['status' => 'logged_in', 'user' => ...]
     *  - ['status' => 'linked', 'provider' => ...]
     *  - ['status' => 'confirm_link_required', 'email' => ..., 'provider' => ...]
     *  - ['status' => 'email_required', 'provider' => ...]
     */
    public function handleOAuthProfile(array $profile, ?int $loggedInUserId = null): array
    {
        $provider = (string)($profile['provider'] ?? '');
        $providerUserId = trim((string)($profile['provider_user_id'] ?? ''));
        $email = strtolower(trim((string)($profile['email'] ?? '')));
        $emailVerified = !empty($profile['email_verified']) ? 1 : 0;
        $name = trim((string)($profile['name'] ?? 'Khách hàng Bloomora'));
        $avatar = $this->sanitizeAvatarUrl((string)($profile['avatar'] ?? ''));

        if (!in_array($provider, ['google', 'facebook'], true) || $providerUserId === '') {
            throw new RuntimeException('Thông tin nhà cung cấp OAuth không hợp lệ.');
        }

        // Trường hợp 4: Người dùng đang đăng nhập muốn liên kết mạng xã hội vào tài khoản hiện tại
        if ($loggedInUserId !== null && $loggedInUserId > 0) {
            return $this->linkToExistingLoggedInUser($loggedInUserId, [
                'provider'         => $provider,
                'provider_user_id' => $providerUserId,
                'email'            => $email,
                'email_verified'   => $emailVerified,
                'avatar'           => $avatar,
            ]);
        }

        // Trường hợp 2: Tài khoản đã từng liên kết provider + provider_user_id -> đăng nhập ngay
        $st = $this->pdo->prepare("
            SELECT sa.id AS social_id, u.id, u.email, u.full_name, u.phone, u.avatar, u.status, r.name AS role_name
            FROM social_accounts sa
            INNER JOIN users u ON sa.user_id = u.id
            INNER JOIN roles r ON u.role_id = r.id
            WHERE sa.provider = :p AND sa.provider_user_id = :puid
            LIMIT 1
        ");
        $st->execute([':p' => $provider, ':puid' => $providerUserId]);
        $existingLink = $st->fetch();

        if ($existingLink) {
            if (($existingLink['status'] ?? '') !== 'active') {
                throw new RuntimeException('Tài khoản Bloomora của bạn đang bị khóa hoặc chưa kích hoạt.');
            }
            $this->pdo->prepare("
                UPDATE social_accounts
                SET provider_email = COALESCE(NULLIF(:em, ''), provider_email),
                    provider_email_verified = GREATEST(provider_email_verified, :ev),
                    provider_avatar = COALESCE(NULLIF(:av, ''), provider_avatar)
                WHERE id = :id
            ")->execute([
                ':em' => $email,
                ':ev' => $emailVerified,
                ':av' => $avatar,
                ':id' => (int)$existingLink['social_id'],
            ]);

            $this->establishUserSession($existingLink);
            log_activity((int)$existingLink['id'], 'oauth_login', 'auth', (int)$existingLink['id'], 'Đăng nhập qua ' . $provider);
            return ['status' => 'logged_in', 'user' => $this->formatUserPayload($existingLink)];
        }

        // Trường hợp Facebook không trả email: không tạo email giả, yêu cầu bổ sung email
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'status'  => 'email_required',
                'profile' => [
                    'provider'         => $provider,
                    'provider_user_id' => $providerUserId,
                    'name'             => $name,
                    'avatar'           => $avatar,
                ],
            ];
        }

        // Trường hợp 3: Email đã tồn tại trong hệ thống nhưng chưa liên kết provider này -> không tự liên kết
        $stUser = $this->pdo->prepare("SELECT id, email, status FROM users WHERE LOWER(email) = :em LIMIT 1");
        $stUser->execute([':em' => $email]);
        $existingUser = $stUser->fetch();
        if ($existingUser) {
            if (($existingUser['status'] ?? '') !== 'active') {
                throw new RuntimeException('Tài khoản Bloomora gắn với email này đang bị khóa.');
            }
            return [
                'status'  => 'confirm_link_required',
                'email'   => $email,
                'profile' => [
                    'provider'         => $provider,
                    'provider_user_id' => $providerUserId,
                    'email'            => $email,
                    'email_verified'   => $emailVerified,
                    'name'             => $name,
                    'avatar'           => $avatar,
                ],
            ];
        }

        // Trường hợp 1: Người dùng mới -> tạo tài khoản Customer mặc định
        $user = $this->createCustomerAndLink([
            'provider'         => $provider,
            'provider_user_id' => $providerUserId,
            'email'            => $email,
            'email_verified'   => $emailVerified,
            'name'             => $name,
            'avatar'           => $avatar,
        ]);
        $this->establishUserSession($user);
        log_activity((int)$user['id'], 'oauth_register', 'auth', (int)$user['id'], 'Đăng ký mới qua ' . $provider);
        return ['status' => 'logged_in', 'user' => $this->formatUserPayload($user)];
    }

    /**
     * Xác nhận liên kết tài khoản khi email đã tồn tại (bắt buộc nhập đúng mật khẩu tài khoản Bloomora).
     */
    public function confirmLinkWithPassword(array $pendingProfile, string $password): array
    {
        $email = strtolower(trim((string)($pendingProfile['email'] ?? '')));
        $provider = (string)($pendingProfile['provider'] ?? '');
        $providerUserId = trim((string)($pendingProfile['provider_user_id'] ?? ''));

        if ($email === '' || $password === '' || $providerUserId === '') {
            throw new RuntimeException('Thiếu thông tin xác nhận liên kết tài khoản.');
        }

        $st = $this->pdo->prepare("
            SELECT u.id, u.role_id, u.email, u.password_hash, u.full_name, u.phone, u.avatar, u.status, r.name AS role_name
            FROM users u
            INNER JOIN roles r ON u.role_id = r.id
            WHERE LOWER(u.email) = :em
            LIMIT 1
        ");
        $st->execute([':em' => $email]);
        $user = $st->fetch();

        if (!$user || $user['password_hash'] === '' || !password_verify($password, (string)$user['password_hash'])) {
            throw new RuntimeException('Mật khẩu tài khoản Bloomora không chính xác.');
        }
        if (($user['status'] ?? '') !== 'active') {
            throw new RuntimeException('Tài khoản đang bị khóa hoặc chưa kích hoạt.');
        }

        $this->ensureProviderNotLinkedElsewhere($provider, $providerUserId, (int)$user['id']);

        $this->upsertSocialAccount((int)$user['id'], $pendingProfile);
        $this->establishUserSession($user);
        log_activity((int)$user['id'], 'oauth_link_confirmed', 'auth', (int)$user['id'], 'Xác nhận liên kết ' . $provider);

        return $this->formatUserPayload($user);
    }

    /**
     * Hoàn tất đăng ký khi Facebook không trả về email (sau khi khách nhập email và xác minh mã OTP).
     */
    public function completeMissingEmailSignup(array $pendingProfile, string $verifiedEmail): array
    {
        $email = strtolower(trim($verifiedEmail));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Định dạng email không hợp lệ.');
        }

        $stUser = $this->pdo->prepare("SELECT id FROM users WHERE LOWER(email) = :em LIMIT 1");
        $stUser->execute([':em' => $email]);
        if ($stUser->fetch()) {
            throw new RuntimeException('Email này đã có tài khoản Bloomora. Vui lòng đăng nhập và liên kết trong Hồ sơ.');
        }

        $pendingProfile['email'] = $email;
        $pendingProfile['email_verified'] = 1;

        $user = $this->createCustomerAndLink($pendingProfile);
        $this->establishUserSession($user);
        log_activity((int)$user['id'], 'oauth_register_email_verified', 'auth', (int)$user['id'], 'Hoàn tất đăng ký Facebook với email xác minh');

        return $this->formatUserPayload($user);
    }

    public function getUserSocialSummary(int $userId): array
    {
        $stUser = $this->pdo->prepare("SELECT id, password_hash FROM users WHERE id = :id LIMIT 1");
        $stUser->execute([':id' => $userId]);
        $user = $stUser->fetch();
        if (!$user) {
            throw new RuntimeException('Không tìm thấy tài khoản.');
        }

        $st = $this->pdo->prepare("
            SELECT provider, provider_email, provider_email_verified, provider_avatar, created_at
            FROM social_accounts
            WHERE user_id = :uid
        ");
        $st->execute([':uid' => $userId]);
        $rows = $st->fetchAll();

        $accounts = ['google' => null, 'facebook' => null];
        foreach ($rows as $row) {
            $accounts[$row['provider']] = [
                'linked'         => true,
                'email'          => $row['provider_email'],
                'email_verified' => (bool)$row['provider_email_verified'],
                'avatar'         => $row['provider_avatar'],
                'linked_at'      => $row['created_at'],
            ];
        }

        return [
            'has_password' => trim((string)$user['password_hash']) !== '',
            'accounts'     => $accounts,
            'configured'   => [
                'google'   => bloomora_oauth_is_configured('google'),
                'facebook' => bloomora_oauth_is_configured('facebook'),
            ],
        ];
    }

    /**
     * Ngắt liên kết nhà cung cấp OAuth. Chặn nếu đây là phương thức đăng nhập cuối cùng.
     */
    public function unlinkProvider(int $userId, string $provider): void
    {
        if (!in_array($provider, ['google', 'facebook'], true)) {
            throw new RuntimeException('Nhà cung cấp không hợp lệ.');
        }

        $stUser = $this->pdo->prepare("SELECT password_hash FROM users WHERE id = :id LIMIT 1");
        $stUser->execute([':id' => $userId]);
        $user = $stUser->fetch();
        if (!$user) {
            throw new RuntimeException('Không tìm thấy tài khoản.');
        }

        $hasPassword = trim((string)$user['password_hash']) !== '';
        $stCnt = $this->pdo->prepare("SELECT COUNT(*) FROM social_accounts WHERE user_id = :uid");
        $stCnt->execute([':uid' => $userId]);
        $linkedCount = (int)$stCnt->fetchColumn();

        if (!$hasPassword && $linkedCount <= 1) {
            throw new RuntimeException('Không thể ngắt phương thức đăng nhập cuối cùng khi tài khoản chưa có mật khẩu.');
        }

        $del = $this->pdo->prepare("DELETE FROM social_accounts WHERE user_id = :uid AND provider = :p");
        $del->execute([':uid' => $userId, ':p' => $provider]);
        if ($del->rowCount() === 0) {
            throw new RuntimeException('Tài khoản chưa liên kết với ' . ucfirst($provider) . '.');
        }

        log_activity($userId, 'oauth_unlink', 'auth', $userId, 'Ngắt liên kết ' . $provider);
    }

    private function linkToExistingLoggedInUser(int $userId, array $profile): array
    {
        $provider = $profile['provider'];
        $providerUserId = $profile['provider_user_id'];
        $this->ensureProviderNotLinkedElsewhere($provider, $providerUserId, $userId);
        $this->upsertSocialAccount($userId, $profile);
        log_activity($userId, 'oauth_link', 'auth', $userId, 'Liên kết tài khoản ' . $provider);

        return ['status' => 'linked', 'provider' => $provider];
    }

    private function ensureProviderNotLinkedElsewhere(string $provider, string $providerUserId, int $expectedUserId): void
    {
        $st = $this->pdo->prepare("
            SELECT user_id FROM social_accounts WHERE provider = :p AND provider_user_id = :puid LIMIT 1
        ");
        $st->execute([':p' => $provider, ':puid' => $providerUserId]);
        $ownerId = $st->fetchColumn();
        if ($ownerId !== false && (int)$ownerId !== $expectedUserId) {
            throw new RuntimeException('Tài khoản ' . ucfirst($provider) . ' này đã được liên kết với một tài khoản Bloomora khác.');
        }
    }

    private function createCustomerAndLink(array $profile): array
    {
        $this->pdo->beginTransaction();
        try {
            $roleId = (int)($this->pdo->query("SELECT id FROM roles WHERE name='customer' LIMIT 1")->fetchColumn() ?: 3);
            $defaultAvatar = 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?auto=format&fit=crop&w=150&q=80';
            $avatar = $profile['avatar'] !== '' ? $profile['avatar'] : $defaultAvatar;

            $insUser = $this->pdo->prepare("
                INSERT INTO users (role_id, email, password_hash, full_name, phone, avatar, status)
                VALUES (:rid, :em, '', :fn, NULL, :av, 'active')
            ");
            $insUser->execute([
                ':rid' => $roleId,
                ':em'  => $profile['email'],
                ':fn'  => $profile['name'] !== '' ? $profile['name'] : 'Khách hàng Bloomora',
                ':av'  => $avatar,
            ]);
            $userId = (int)$this->pdo->lastInsertId();

            $this->upsertSocialAccount($userId, $profile);
            $this->pdo->commit();

            return [
                'id'        => $userId,
                'email'     => $profile['email'],
                'full_name' => $profile['name'] !== '' ? $profile['name'] : 'Khách hàng Bloomora',
                'phone'     => '',
                'avatar'    => $avatar,
                'role_name' => 'customer',
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    private function upsertSocialAccount(int $userId, array $profile): void
    {
        $st = $this->pdo->prepare("
            INSERT INTO social_accounts (user_id, provider, provider_user_id, provider_email, provider_email_verified, provider_avatar)
            VALUES (:uid, :p, :puid, :em, :ev, :av)
            ON DUPLICATE KEY UPDATE
                provider_email = VALUES(provider_email),
                provider_email_verified = VALUES(provider_email_verified),
                provider_avatar = VALUES(provider_avatar)
        ");
        $st->execute([
            ':uid'  => $userId,
            ':p'    => $profile['provider'],
            ':puid' => $profile['provider_user_id'],
            ':em'   => $profile['email'] !== '' ? $profile['email'] : null,
            ':ev'   => !empty($profile['email_verified']) ? 1 : 0,
            ':av'   => $profile['avatar'] !== '' ? $profile['avatar'] : null,
        ]);
    }

    private function establishUserSession(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['role_name'] = (string)$user['role_name'];
        $_SESSION['full_name'] = (string)$user['full_name'];
        $_SESSION['email'] = (string)$user['email'];
        $_SESSION['phone'] = (string)($user['phone'] ?? '');
    }

    private function formatUserPayload(array $user): array
    {
        return [
            'id'       => (int)$user['id'],
            'email'    => (string)$user['email'],
            'fullName' => (string)$user['full_name'],
            'phone'    => (string)($user['phone'] ?? ''),
            'avatar'   => (string)($user['avatar'] ?? ''),
            'role'     => (string)$user['role_name'],
        ];
    }

    private function sanitizeAvatarUrl(string $url): string
    {
        if ($url === '' || strlen($url) > 490) {
            return '';
        }
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            return '';
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        return in_array($scheme, ['https', 'http'], true) ? $url : '';
    }
}
