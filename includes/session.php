<?php
require_once __DIR__ . '/../config/database.php';

function isSecureConnection(): bool {
    $https = $_SERVER['HTTPS'] ?? '';
    $httpsEnabled = $https !== '' && strtolower((string)$https) !== 'off';
    $secureCookieEnabled = filter_var(getenv('SESSION_COOKIE_SECURE') ?: false, FILTER_VALIDATE_BOOLEAN);

    return $httpsEnabled || $secureCookieEnabled;
}

function startSecureSession(): void {
    if (session_status() !== PHP_SESSION_NONE) {
        return;
    }

    if (ini_set('session.use_strict_mode', '1') === false) {
        throw new RuntimeException('Unable to enable strict session mode');
    }
    if (!session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isSecureConnection(),
        'httponly' => true,
        'samesite' => 'Lax'
    ])) {
        throw new RuntimeException('Unable to configure secure session cookies');
    }

    if (!session_start()) {
        throw new RuntimeException('Failed to start session');
    }
}

startSecureSession();
