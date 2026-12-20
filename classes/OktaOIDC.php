<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/OktaConfig.php';

class OktaOIDC {
    public static function createClient(): \Jumbojett\OpenIDConnectClient {
        $settings = OktaConfig::get();
        if (!$settings['enabled']) {
            throw new RuntimeException('Okta sign-in is disabled');
        }

        if ($settings['client_id'] === '' || $settings['client_secret'] === '') {
            throw new RuntimeException('Okta client credentials are not configured');
        }

        $issuer = rtrim($settings['issuer'], '/');
        $issuerParts = parse_url($issuer);
        $redirectParts = parse_url($settings['redirect_uri']);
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

        $client = new \Jumbojett\OpenIDConnectClient($issuer, $settings['client_id'], $settings['client_secret']);
        $client->setRedirectURL($settings['redirect_uri']);
        $client->setCodeChallengeMethod('S256');
        $client->addScope(['email', 'profile']);

        return $client;
    }
}
