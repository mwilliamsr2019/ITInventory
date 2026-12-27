<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';

setSecurityHeaders();
setNoCacheHeaders();

try {
    $expectedNonce = $_SESSION['openid_connect_nonce'] ?? '';
    if (!is_string($expectedNonce) || $expectedNonce === '') {
        throw new RuntimeException('Okta authentication state is missing');
    }

    require_once __DIR__ . '/classes/OktaOIDC.php';
    $client = OktaOIDC::createClient();
    if (!$client->authenticate()) {
        throw new RuntimeException('Okta authentication did not complete');
    }

    $claims = $client->getVerifiedClaims();
    if (
        !is_object($claims)
        || !isset($claims->sub, $claims->nonce, $claims->iss, $claims->aud, $claims->exp, $claims->iat, $claims->email)
        || !is_string($claims->sub)
        || $claims->sub === ''
        || !is_string($claims->nonce)
        || !hash_equals($expectedNonce, $claims->nonce)
        || !is_int($claims->exp)
        || $claims->exp <= time()
        || !is_int($claims->iat)
        || $claims->iat > time() + 60
        || !is_string($claims->email)
        || !filter_var($claims->email, FILTER_VALIDATE_EMAIL)
        || ($claims->email_verified ?? false) !== true
    ) {
        throw new RuntimeException('Okta returned incomplete or invalid identity claims');
    }

    $audiences = is_array($claims->aud) ? $claims->aud : [$claims->aud];
    $settings = OktaConfig::get();
    if (!in_array($settings['client_id'], $audiences, true) || $claims->iss !== rtrim($settings['issuer'], '/')) {
        throw new RuntimeException('Okta token issuer or audience did not match configuration');
    }

    $user = new User();
    if (!$user->authenticateOkta($claims->email)) {
        throw new RuntimeException('No active pre-provisioned Okta account matches the verified email');
    }

    redirect('dashboard.php');
} catch (Throwable $e) {
    error_log('Okta callback failed: ' . $e->getMessage());
    logAuthenticationAudit('login', 'failure', '', null, 'okta');
    unset($_SESSION['openid_connect_nonce'], $_SESSION['openid_connect_state']);
    $_SESSION['auth_error'] = 'Okta sign-in failed or this account is not authorized. Contact an administrator.';
    redirect('login.php');
}
