<?php
/**
 * YemekKart - Oturum ve Yetkilendirme Yönetimi
 */

require_once __DIR__ . '/helpers.php';

function start_app_session(): void
{
    send_security_headers();

    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('YEMEKKART_SID');
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

start_app_session();

/**
 * Basit oturum bazlı hız sınırlayıcı (brute-force koruması).
 */
function rate_limit_remaining_seconds(string $bucket, int $maxAttempts = 8, int $windowSeconds = 300): int
{
    $now = time();
    $data = $_SESSION['rate_limits'][$bucket] ?? ['count' => 0, 'reset_at' => $now + $windowSeconds];
    if ($now >= ($data['reset_at'] ?? 0)) {
        unset($_SESSION['rate_limits'][$bucket]);
        return 0;
    }
    if (($data['count'] ?? 0) >= $maxAttempts) {
        return max(1, (int) $data['reset_at'] - $now);
    }
    return 0;
}

function rate_limit_hit(string $bucket, int $windowSeconds = 300): void
{
    $now = time();
    $data = $_SESSION['rate_limits'][$bucket] ?? ['count' => 0, 'reset_at' => $now + $windowSeconds];
    if ($now >= ($data['reset_at'] ?? 0)) {
        $data = ['count' => 0, 'reset_at' => $now + $windowSeconds];
    }
    $data['count'] = (int) $data['count'] + 1;
    $_SESSION['rate_limits'][$bucket] = $data;
}

function rate_limit_clear(string $bucket): void
{
    unset($_SESSION['rate_limits'][$bucket]);
}

/**
 * Mevcut giriş yapmış kullanıcıyı döndürür ve DB'deki aktiflik/rol bilgisini doğrular.
 */
function current_user(): ?array
{
    static $verified = false;
    static $cachedUser = null;

    if ($verified) {
        return $cachedUser;
    }
    $verified = true;

    if (empty($_SESSION['user']['id'])) {
        return null;
    }

    try {
        $pdo = get_db();
        $stmt = $pdo->prepare('SELECT id, username, full_name, email, role, is_active FROM users WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => (int) $_SESSION['user']['id']]);
        $row = $stmt->fetch();
        if (!$row || (int) $row['is_active'] !== 1) {
            unset($_SESSION['user']);
            return null;
        }
        $cachedUser = [
            'id'        => (int) $row['id'],
            'username'  => $row['username'],
            'full_name' => $row['full_name'],
            'email'     => $row['email'],
            'role'      => $row['role'],
        ];
        $_SESSION['user'] = $cachedUser;
        return $cachedUser;
    } catch (Throwable $e) {
        $cachedUser = $_SESSION['user'];
        return $cachedUser;
    }
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function is_admin(): bool
{
    $user = current_user();
    return $user !== null && ($user['role'] ?? '') === 'admin';
}

/**
 * Giriş zorunluluğu.
 */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        set_flash('warning', 'Lütfen devam etmek için giriş yapınız.');
        redirect('login.php');
    }
    return $user;
}

/**
 * Yönetici (admin) rolü zorunluluğu.
 */
function require_admin(): array
{
    $user = require_login();
    if (($user['role'] ?? '') !== 'admin') {
        set_flash('error', 'Bu sayfaya erişim yetkiniz bulunmuyor.');
        redirect('kiosk.php');
    }
    return $user;
}

/**
 * Kullanıcı girişini doğrular ve oturumu yeniler.
 */
function attempt_login(string $username, string $password): bool
{
    $pdo = get_db();
    $stmt = $pdo->prepare(
        'SELECT id, username, full_name, email, password_hash, role, is_active
         FROM users WHERE username = :u LIMIT 1'
    );
    $stmt->execute([':u' => trim($username)]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1) {
        return false;
    }

    if (!password_verify($password, $user['password_hash'])) {
        return false;
    }

    session_regenerate_id(true);
    $_SESSION['user'] = [
        'id'        => (int) $user['id'],
        'username'  => $user['username'],
        'full_name' => $user['full_name'],
        'email'     => $user['email'],
        'role'      => $user['role'],
    ];

    $upd = $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id');
    $upd->execute([':id' => $user['id']]);

    return true;
}

/**
 * Güvenli çıkış yapar.
 */
function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
}
