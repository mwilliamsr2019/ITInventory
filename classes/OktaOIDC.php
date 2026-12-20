<?php
require_once __DIR__ . '/../vendor/autoload.php';

class OktaOIDC {
    public static function createClient(): \Jumbojett\OpenIDConnectClient {
        if (!OKTA_ENABLED) {
            throw new RuntimeException('Okta sign-in is disabled');
        }

        if (OKTA_CLIENT_ID === '' || OKTA_CLIENT_SECRET === '') {
            throw new RuntimeException('Okta client credentials are not configured');
        }

        $issuer = rtrim(OKTA_ISSUER, '/');
        $issuerParts = parse_url($issuer);
        $redirectParts = parse_url(OKTA_REDIRECT_URI);
        if (
            $issuerParts === false
            || ($issuerParts['scheme'] ?? '') !== 'https'
            || empty($issuerParts['host'])
            || isset($issuerParts['user'])
            || isset($issuerParts['pass'])
            || isset($issuerParts['query'])
            || isset($issuerParts['fragment'])
            || $redirectParts === false
            || ($redirectParts['scheme'] ?? '') !== 'https'
            || empty($redirectParts['host'])
            || isset($redirectParts['user'])
            || isset($redirectParts['pass'])
            || isset($redirectParts['query'])
            || isset($redirectParts['fragment'])
        ) {
            throw new RuntimeException('Okta issuer and redirect URI must be valid HTTPS URLs');
        }

        $client = new \Jumbojett\OpenIDConnectClient($issuer, OKTA_CLIENT_ID, OKTA_CLIENT_SECRET);
        $client->setRedirectURL(OKTA_REDIRECT_URI);
        $client->setCodeChallengeMethod('S256');
        $client->addScope(['email', 'profile']);

        return $client;
    }
}
