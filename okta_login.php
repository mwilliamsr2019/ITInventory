<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';

setSecurityHeaders();
setNoCacheHeaders();

if (User::isLoggedIn()) {
    redirect('dashboard.php');
}

try {
    require_once __DIR__ . '/classes/OktaOIDC.php';
    OktaOIDC::createClient()->authenticate();
} catch (Throwable $e) {
    error_log('Okta sign-in initiation failed: ' . $e->getMessage());
    logAuthenticationAudit('login', 'failure', '', null, 'okta');
    $_SESSION['auth_error'] = 'Unable to start Okta sign-in. Contact an administrator.';
    redirect('login.php');
}

redirect('login.php');
