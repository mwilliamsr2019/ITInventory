<?php
require_once __DIR__ . '/../includes/db_connect.php';

class OktaConfig {
    private static bool $tableReady = false;

    private static function ensureTable(): void {
        if (self::$tableReady) {
            return;
        }

        Database::getInstance()->getConnection()->exec("
            CREATE TABLE IF NOT EXISTS okta_config (
                id TINYINT UNSIGNED PRIMARY KEY,
                enabled BOOLEAN NOT NULL DEFAULT FALSE,
                issuer VARCHAR(512) NOT NULL DEFAULT '',
                client_id VARCHAR(255) NOT NULL DEFAULT '',
                client_secret_encrypted TEXT NULL,
                redirect_uri VARCHAR(1024) NOT NULL DEFAULT '',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ");
        self::$tableReady = true;
    }

    public static function isEnabled(): bool {
        self::ensureTable();
        $row = Database::getInstance()->fetchOne("SELECT enabled FROM okta_config WHERE id = 1");
        return $row ? (bool)$row['enabled'] : (defined('OKTA_ENABLED') && OKTA_ENABLED);
    }

    public static function get(): array {
        self::ensureTable();
        $row = Database::getInstance()->fetchOne("SELECT * FROM okta_config WHERE id = 1");
        if (!$row) {
            return self::environmentDefaults();
        }

        return [
            'enabled' => (bool)$row['enabled'],
            'issuer' => $row['issuer'],
            'client_id' => $row['client_id'],
            'client_secret' => $row['client_secret_encrypted']
                ? self::decrypt($row['client_secret_encrypted'])
                : '',
            'redirect_uri' => $row['redirect_uri']
        ];
    }

    public static function getForForm(): array {
        self::ensureTable();
        $row = Database::getInstance()->fetchOne("SELECT * FROM okta_config WHERE id = 1");
        if (!$row) {
            $settings = self::environmentDefaults();
            $settings['client_secret_configured'] = $settings['client_secret'] !== '';
            unset($settings['client_secret']);
            return $settings;
        }

        return [
            'enabled' => (bool)$row['enabled'],
            'issuer' => $row['issuer'],
            'client_id' => $row['client_id'],
            'redirect_uri' => $row['redirect_uri'],
            'client_secret_configured' => !empty($row['client_secret_encrypted'])
        ];
    }

    public static function save(array $input, string $clientSecret): array {
        self::ensureTable();
        if (strlen($clientSecret) > 8192) {
            throw new InvalidArgumentException('The Okta client secret is too long.');
        }

        $settings = self::normalize($input);
        $db = Database::getInstance();
        $current = $db->fetchOne("SELECT client_secret_encrypted FROM okta_config WHERE id = 1");

        if ($clientSecret !== '') {
            $encryptedSecret = self::encrypt($clientSecret);
        } elseif (!empty($current['client_secret_encrypted'])) {
            self::decrypt($current['client_secret_encrypted']);
            $encryptedSecret = $current['client_secret_encrypted'];
        } else {
            $environmentSecret = self::environmentDefaults()['client_secret'];
            $encryptedSecret = $environmentSecret !== '' ? self::encrypt($environmentSecret) : null;
        }

        if ($settings['enabled'] && !$encryptedSecret) {
            throw new InvalidArgumentException('Enter an Okta client secret before enabling sign-in.');
        }

        $stmt = $db->prepare("
            INSERT INTO okta_config (id, enabled, issuer, client_id, client_secret_encrypted, redirect_uri)
            VALUES (1, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled),
                issuer = VALUES(issuer),
                client_id = VALUES(client_id),
                client_secret_encrypted = VALUES(client_secret_encrypted),
                redirect_uri = VALUES(redirect_uri)
        ");
        $stmt->execute([
            (int)$settings['enabled'],
            $settings['issuer'],
            $settings['client_id'],
            $encryptedSecret,
            $settings['redirect_uri']
        ]);

        return self::getForForm();
    }

    private static function environmentDefaults(): array {
        return [
            'enabled' => defined('OKTA_ENABLED') && OKTA_ENABLED,
            'issuer' => defined('OKTA_ISSUER') ? OKTA_ISSUER : '',
            'client_id' => defined('OKTA_CLIENT_ID') ? OKTA_CLIENT_ID : '',
            'client_secret' => defined('OKTA_CLIENT_SECRET') ? OKTA_CLIENT_SECRET : '',
            'redirect_uri' => defined('OKTA_REDIRECT_URI') ? OKTA_REDIRECT_URI : ''
        ];
    }

    private static function normalize(array $input): array {
        $settings = [];
        foreach (['issuer', 'client_id', 'redirect_uri'] as $key) {
            $value = $input[$key] ?? '';
            if (!is_string($value)) {
                throw new InvalidArgumentException('Invalid Okta ' . str_replace('_', ' ', $key) . '.');
            }
            $settings[$key] = trim($value);
        }
        $enabled = $input['enabled'] ?? false;
        if (!is_bool($enabled) && !is_int($enabled) && !is_string($enabled)) {
            throw new InvalidArgumentException('Invalid Okta enabled setting.');
        }
        $enabled = filter_var($enabled, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($enabled === null) {
            throw new InvalidArgumentException('Invalid Okta enabled setting.');
        }
        $settings['enabled'] = $enabled;

        if (strlen($settings['issuer']) > 512 || strlen($settings['client_id']) > 255 || strlen($settings['redirect_uri']) > 1024) {
            throw new InvalidArgumentException('An Okta setting exceeds the allowed length.');
        }
        if ($settings['issuer'] !== '') {
            self::validateHttpsUrl($settings['issuer'], 'issuer');
        }
        if ($settings['redirect_uri'] !== '') {
            self::validateHttpsUrl($settings['redirect_uri'], 'redirect URI');
            $path = parse_url($settings['redirect_uri'], PHP_URL_PATH);
            if (!is_string($path) || basename($path) !== 'okta_callback.php') {
                throw new InvalidArgumentException('The redirect URI must point to okta_callback.php.');
            }
        }
        if ($settings['enabled'] && (
            $settings['issuer'] === ''
            || $settings['client_id'] === ''
            || $settings['redirect_uri'] === ''
        )) {
            throw new InvalidArgumentException('Issuer, client ID, redirect URI, and client secret are required when Okta sign-in is enabled.');
        }

        return $settings;
    }

    private static function validateHttpsUrl(string $url, string $field): void {
        $parts = parse_url($url);
        if (
            $parts === false
            || ($parts['scheme'] ?? '') !== 'https'
            || empty($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])
            || filter_var($url, FILTER_VALIDATE_URL) === false
        ) {
            throw new InvalidArgumentException('The Okta ' . $field . ' must be a valid HTTPS URL without credentials, query, or fragment.');
        }
    }

    private static function encryptionKey(): string {
        if (!function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('The PHP Sodium extension is required to encrypt the Okta client secret.');
        }
        $encodedKey = getenv('OKTA_ENCRYPTION_KEY') ?: '';
        $key = base64_decode($encodedKey, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Set OKTA_ENCRYPTION_KEY to a base64-encoded 32-byte key before saving Okta credentials.');
        }
        return $key;
    }

    private static function encrypt(string $plaintext): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return base64_encode($nonce . sodium_crypto_secretbox($plaintext, $nonce, self::encryptionKey()));
    }

    private static function decrypt(string $encoded): string {
        $payload = base64_decode($encoded, true);
        if ($payload === false || strlen($payload) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('Stored Okta client secret is invalid.');
        }

        $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, self::encryptionKey());
        if ($plaintext === false) {
            throw new RuntimeException('Could not decrypt the Okta client secret; verify OKTA_ENCRYPTION_KEY.');
        }
        return $plaintext;
    }
}
