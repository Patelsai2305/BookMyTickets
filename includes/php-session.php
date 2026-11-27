<?php
declare(strict_types=1);

require_once __DIR__ . '/site-cookies.php';

const BMT_PHP_SESSION_TTL = 28800;
const BMT_PHP_SESSION_NAME = 'BMTSESSID';

function bmtConfigurePhpSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
    session_name(BMT_PHP_SESSION_NAME);
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    ini_set('session.gc_maxlifetime', (string) BMT_PHP_SESSION_TTL);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => bmtAppBasePath(),
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

function bmtStartPhpSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    bmtConfigurePhpSession();
    if (!session_start()) {
        throw new RuntimeException('Unable to start the PHP session.');
    }
}

function bmtClearPhpSession(): void
{
    bmtConfigurePhpSession();
    if (!isset($_COOKIE[BMT_PHP_SESSION_NAME])) {
        return;
    }

    bmtStartPhpSession();
    $_SESSION = [];
    $cookieParameters = session_get_cookie_params();
    $cookieCleared = setcookie(BMT_PHP_SESSION_NAME, '', [
        'expires' => time() - 3600,
        'path' => $cookieParameters['path'],
        'secure' => $cookieParameters['secure'],
        'httponly' => $cookieParameters['httponly'],
        'samesite' => $cookieParameters['samesite'] ?? 'Lax',
    ]);

    if (!$cookieCleared || !session_destroy()) {
        throw new RuntimeException('Unable to clear the PHP session.');
    }

    unset($_COOKIE[BMT_PHP_SESSION_NAME]);
}

function bmtIsActivePhpSession(): bool
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new LogicException('The PHP session must be started first.');
    }

    $uid = $_SESSION['firebase_uid'] ?? '';
    $expiresAt = $_SESSION['expires_at'] ?? 0;
    if (
        !is_string($uid)
        || $uid === ''
        || ($_SESSION['email_verified'] ?? false) !== true
        || !is_int($expiresAt)
        || $expiresAt <= time()
    ) {
        bmtClearPhpSession();
        return false;
    }

    $_SESSION['expires_at'] = time() + BMT_PHP_SESSION_TTL;
    return true;
}
