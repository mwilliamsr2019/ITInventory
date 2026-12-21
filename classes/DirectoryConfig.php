<?php
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../config/database.php';

class DirectoryConfig {
    private static bool $tableReady = false;

    private static function ensureTable(): void {
        if (self::$tableReady) {
            return;
        }

        Database::getInstance()->getConnection()->exec("
            CREATE TABLE IF NOT EXISTS directory_config (
                id TINYINT UNSIGNED PRIMARY KEY,
                enabled BOOLEAN NOT NULL DEFAULT FALSE,
                directory_type ENUM('active_directory', 'ldap') NOT NULL DEFAULT 'active_directory',
                host VARCHAR(255) NOT NULL DEFAULT '',
                port SMALLINT UNSIGNED NOT NULL DEFAULT 636,
                transport ENUM('ldaps', 'starttls') NOT NULL DEFAULT 'ldaps',
                base_dn VARCHAR(255) NOT NULL DEFAULT '',
                bind_dn VARCHAR(255) NOT NULL DEFAULT '',
                bind_password_encrypted TEXT NULL,
                username_attribute VARCHAR(64) NOT NULL DEFAULT 'sAMAccountName',
                email_attribute VARCHAR(64) NOT NULL DEFAULT 'mail',
                first_name_attribute VARCHAR(64) NOT NULL DEFAULT 'givenName',
                last_name_attribute VARCHAR(64) NOT NULL DEFAULT 'sn',
                admin_group_dn VARCHAR(1024) NOT NULL DEFAULT '',
                viewer_group_dn VARCHAR(1024) NOT NULL DEFAULT '',
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            )
        ");

        $db = Database::getInstance();
        foreach (['admin_group_dn', 'viewer_group_dn'] as $column) {
            if (!$db->fetchOne("SHOW COLUMNS FROM directory_config LIKE '$column'")) {
                try {
                    $db->getConnection()->exec("ALTER TABLE directory_config ADD COLUMN $column VARCHAR(1024) NOT NULL DEFAULT ''");
                } catch (PDOException $e) {
                    if (!$db->fetchOne("SHOW COLUMNS FROM directory_config LIKE '$column'")) {
                        throw $e;
                    }
                }
            }
        }
        $roleColumn = $db->fetchOne("SHOW COLUMNS FROM users LIKE 'role'");
        if ($roleColumn && strpos($roleColumn['Type'], "'viewer'") === false) {
            $db->getConnection()->exec("ALTER TABLE users MODIFY COLUMN role ENUM('admin', 'manager', 'user', 'viewer') DEFAULT 'user'");
        }
        self::$tableReady = true;
    }

    public static function get(): array {
        self::ensureTable();
        $row = Database::getInstance()->fetchOne("SELECT * FROM directory_config WHERE id = 1");

        if (!$row) {
            return self::environmentDefaults();
        }

        $row['enabled'] = (bool)$row['enabled'];
        $row['port'] = (int)$row['port'];
        $row['bind_password'] = $row['bind_password_encrypted']
            ? self::decrypt($row['bind_password_encrypted'])
            : (defined('LDAP_BIND_PASS') ? LDAP_BIND_PASS : '');
        unset($row['bind_password_encrypted'], $row['updated_at'], $row['id']);
        return $row;
    }

    public static function save(array $input, string $password): array {
        self::ensureTable();
        $settings = self::normalize($input);
        $db = Database::getInstance();
        $current = $db->fetchOne("SELECT bind_password_encrypted FROM directory_config WHERE id = 1");
        $encryptedPassword = $current['bind_password_encrypted'] ?? null;

        if ($password !== '') {
            $encryptedPassword = self::encrypt($password);
        }

        if ($settings['enabled'] && !$encryptedPassword) {
            throw new InvalidArgumentException('A bind password is required when directory authentication is enabled.');
        }

        $stmt = $db->prepare("
            INSERT INTO directory_config (
                id, enabled, directory_type, host, port, transport, base_dn, bind_dn,
                bind_password_encrypted, username_attribute, email_attribute,
                first_name_attribute, last_name_attribute, admin_group_dn, viewer_group_dn
            ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                enabled = VALUES(enabled),
                directory_type = VALUES(directory_type),
                host = VALUES(host),
                port = VALUES(port),
                transport = VALUES(transport),
                base_dn = VALUES(base_dn),
                bind_dn = VALUES(bind_dn),
                bind_password_encrypted = VALUES(bind_password_encrypted),
                username_attribute = VALUES(username_attribute),
                email_attribute = VALUES(email_attribute),
                first_name_attribute = VALUES(first_name_attribute),
                last_name_attribute = VALUES(last_name_attribute),
                admin_group_dn = VALUES(admin_group_dn),
                viewer_group_dn = VALUES(viewer_group_dn)
        ");
        $stmt->execute([
            (int)$settings['enabled'],
            $settings['directory_type'],
            $settings['host'],
            $settings['port'],
            $settings['transport'],
            $settings['base_dn'],
            $settings['bind_dn'],
            $encryptedPassword,
            $settings['username_attribute'],
            $settings['email_attribute'],
            $settings['first_name_attribute'],
            $settings['last_name_attribute'],
            $settings['admin_group_dn'],
            $settings['viewer_group_dn']
        ]);

        return self::get();
    }

    public static function testConnection(array $settings): array {
        if (!function_exists('ldap_connect')) {
            return ['success' => false, 'message' => 'The PHP LDAP extension is not installed.'];
        }

        try {
            $settings = self::normalize($settings);
        } catch (InvalidArgumentException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }

        if ($settings['host'] === '' || $settings['bind_dn'] === '' || $settings['bind_password'] === '') {
            return ['success' => false, 'message' => 'Enter the server, bind DN, and bind password before testing.'];
        }

        $scheme = $settings['transport'] === 'ldaps' ? 'ldaps' : 'ldap';
        $connection = @ldap_connect($scheme . '://' . $settings['host'] . ':' . $settings['port']);
        if (!$connection) {
            return ['success' => false, 'message' => 'Could not initialize an LDAP connection.'];
        }

        try {
            ldap_set_option($connection, LDAP_OPT_PROTOCOL_VERSION, 3);
            ldap_set_option($connection, LDAP_OPT_REFERRALS, 0);
            ldap_set_option($connection, LDAP_OPT_NETWORK_TIMEOUT, 5);

            if ($settings['transport'] === 'starttls' && !@ldap_start_tls($connection)) {
                return ['success' => false, 'message' => 'Could not start TLS. Verify the server and certificate configuration.'];
            }

            if (!@ldap_bind($connection, $settings['bind_dn'], $settings['bind_password'])) {
                return ['success' => false, 'message' => 'Directory connection succeeded, but the bind account was rejected.'];
            }

            return ['success' => true, 'message' => 'Secure directory connection and bind succeeded.'];
        } finally {
            @ldap_unbind($connection);
        }
    }

    private static function environmentDefaults(): array {
        $ldapHost = defined('LDAP_HOST') ? LDAP_HOST : '';
        $hostUri = $ldapHost === '' ? '' : (strpos($ldapHost, '://') !== false ? $ldapHost : 'ldap://' . $ldapHost);
        $parts = $hostUri !== '' ? parse_url($hostUri) : [];
        $transport = ($parts['scheme'] ?? 'ldaps') === 'ldaps' ? 'ldaps' : 'starttls';
        $defaultPort = $transport === 'ldaps' ? 636 : 389;

        return [
            'enabled' => defined('LDAP_ENABLED') && LDAP_ENABLED,
            'directory_type' => 'active_directory',
            'host' => $parts['host'] ?? '',
            'port' => isset($parts['port']) ? $parts['port'] : ($hostUri !== '' && defined('LDAP_PORT') ? LDAP_PORT : $defaultPort),
            'transport' => $transport,
            'base_dn' => defined('LDAP_BASE_DN') ? LDAP_BASE_DN : '',
            'bind_dn' => defined('LDAP_BIND_DN') ? LDAP_BIND_DN : '',
            'bind_password' => defined('LDAP_BIND_PASS') ? LDAP_BIND_PASS : '',
            'username_attribute' => (defined('LDAP_ENABLED') && LDAP_ENABLED) ? 'uid' : 'sAMAccountName',
            'email_attribute' => 'mail',
            'first_name_attribute' => 'givenName',
            'last_name_attribute' => 'sn',
            'admin_group_dn' => '',
            'viewer_group_dn' => ''
        ];
    }

    private static function normalize(array $input): array {
        $settings = [
            'enabled' => !empty($input['enabled']),
            'directory_type' => $input['directory_type'] ?? 'active_directory',
            'host' => self::stringValue($input, 'host', ''),
            'port' => filter_var($input['port'] ?? 636, FILTER_VALIDATE_INT),
            'transport' => $input['transport'] ?? 'ldaps',
            'base_dn' => self::stringValue($input, 'base_dn', ''),
            'bind_dn' => self::stringValue($input, 'bind_dn', ''),
            'bind_password' => self::passwordValue($input),
            'username_attribute' => self::stringValue($input, 'username_attribute', 'sAMAccountName'),
            'email_attribute' => self::stringValue($input, 'email_attribute', 'mail'),
            'first_name_attribute' => self::stringValue($input, 'first_name_attribute', 'givenName'),
            'last_name_attribute' => self::stringValue($input, 'last_name_attribute', 'sn'),
            'admin_group_dn' => self::stringValue($input, 'admin_group_dn', ''),
            'viewer_group_dn' => self::stringValue($input, 'viewer_group_dn', '')
        ];

        if (!is_string($settings['directory_type']) || !is_string($settings['transport'])) {
            throw new InvalidArgumentException('Select a supported directory type and secure transport.');
        }
        if (!in_array($settings['directory_type'], ['active_directory', 'ldap'], true)) {
            throw new InvalidArgumentException('Select Active Directory or LDAP.');
        }
        if (!in_array($settings['transport'], ['ldaps', 'starttls'], true)) {
            throw new InvalidArgumentException('Select LDAPS or LDAP with StartTLS.');
        }
        if ($settings['port'] === false || $settings['port'] < 1 || $settings['port'] > 65535) {
            throw new InvalidArgumentException('Enter a valid server port.');
        }
        if ($settings['host'] !== '' &&
            (!preg_match('/^[A-Za-z0-9.-]+$/', $settings['host']) || $settings['host'][0] === '.' || substr($settings['host'], -1) === '.')) {
            throw new InvalidArgumentException('Enter a hostname or IP address without a URL scheme.');
        }
        foreach (['username_attribute', 'email_attribute', 'first_name_attribute', 'last_name_attribute'] as $attribute) {
            if (!preg_match('/^[A-Za-z][A-Za-z0-9-]*$/', $settings[$attribute])) {
                throw new InvalidArgumentException('LDAP attribute names may contain only letters, numbers, and hyphens.');
            }
        }
        if ($settings['enabled'] &&
            ($settings['host'] === '' || $settings['base_dn'] === '' || $settings['bind_dn'] === '')) {
            throw new InvalidArgumentException('Server host, search base DN, and bind account DN are required when directory authentication is enabled.');
        }
        if (($settings['admin_group_dn'] === '') !== ($settings['viewer_group_dn'] === '')) {
            throw new InvalidArgumentException('Enter both administrator and viewer group DNs, or leave both blank.');
        }
        if ($settings['admin_group_dn'] !== '') {
            foreach (['admin_group_dn', 'viewer_group_dn'] as $key) {
                if (strlen($settings[$key]) > 1024 || !function_exists('ldap_explode_dn') || @ldap_explode_dn($settings[$key], 0) === false) {
                    throw new InvalidArgumentException('Enter valid administrator and viewer group DNs.');
                }
            }
            if (strcasecmp($settings['admin_group_dn'], $settings['viewer_group_dn']) === 0) {
                throw new InvalidArgumentException('Administrator and viewer groups must be different.');
            }
        }

        return $settings;
    }

    private static function stringValue(array $input, string $key, string $default): string {
        $value = $input[$key] ?? $default;
        if (!is_string($value)) {
            throw new InvalidArgumentException('Invalid value for ' . str_replace('_', ' ', $key) . '.');
        }
        return trim($value);
    }

    private static function passwordValue(array $input): string {
        $value = $input['bind_password'] ?? '';
        if (!is_string($value)) {
            throw new InvalidArgumentException('Invalid bind password.');
        }
        return $value;
    }

    private static function encryptionKey(): string {
        if (!function_exists('sodium_crypto_secretbox')) {
            throw new RuntimeException('The PHP Sodium extension is required to encrypt directory credentials.');
        }
        $encodedKey = getenv('LDAP_ENCRYPTION_KEY') ?: '';
        $key = base64_decode($encodedKey, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
            throw new RuntimeException('Set LDAP_ENCRYPTION_KEY to a base64-encoded 32-byte key before saving a bind password.');
        }
        return $key;
    }

    private static function encrypt(string $plaintext): string {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = sodium_crypto_secretbox($plaintext, $nonce, self::encryptionKey());
        return base64_encode($nonce . $ciphertext);
    }

    private static function decrypt(string $encoded): string {
        $payload = base64_decode($encoded, true);
        if ($payload === false || strlen($payload) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
            throw new RuntimeException('Stored directory credential is invalid.');
        }
        $nonce = substr($payload, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $ciphertext = substr($payload, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plaintext = sodium_crypto_secretbox_open($ciphertext, $nonce, self::encryptionKey());
        if ($plaintext === false) {
            throw new RuntimeException('Could not decrypt directory credential; verify LDAP_ENCRYPTION_KEY.');
        }
        return $plaintext;
    }
}
