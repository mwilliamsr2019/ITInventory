<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/db_connect.php';
require_once __DIR__ . '/includes/functions.php';

function readSetupInput(string $prompt): string {
    fwrite(STDOUT, $prompt);
    $value = fgets(STDIN);

    if ($value === false) {
        throw new RuntimeException('Unable to read setup input');
    }

    return trim($value);
}

function readSetupSecret(string $prompt): string {
    fwrite(STDOUT, $prompt);

    if (function_exists('stream_isatty') && stream_isatty(STDIN)) {
        if (!function_exists('exec')) {
            throw new RuntimeException('The exec function is required for hidden interactive password input');
        }

        exec('stty -g 2>/dev/null', $terminalState, $status);
        if ($status !== 0 || empty($terminalState[0])) {
            throw new RuntimeException('Unable to configure the terminal for hidden password input');
        }

        exec('stty -echo 2>/dev/null', $output, $status);
        if ($status !== 0) {
            throw new RuntimeException('Unable to disable terminal echo for password input');
        }

        try {
            $value = fgets(STDIN);
            if ($value === false) {
                throw new RuntimeException('Unable to read password input');
            }
        } finally {
            exec('stty ' . escapeshellarg(trim($terminalState[0])) . ' 2>/dev/null', $output, $restoreStatus);
            fwrite(STDOUT, PHP_EOL);
            if ($restoreStatus !== 0) {
                throw new RuntimeException('Unable to restore terminal settings');
            }
        }

        return rtrim($value, "\r\n");
    }

    $value = fgets(STDIN);
    if ($value === false) {
        throw new RuntimeException('Unable to read password input');
    }

    return rtrim($value, "\r\n");
}

function readAndConfirmSetupPassword(): string {
    $password = readSetupSecret('New administrator password: ');
    $confirmation = readSetupSecret('Confirm administrator password: ');

    if ($password !== $confirmation) {
        throw new RuntimeException('Passwords do not match');
    }

    $validation = validatePassword($password);
    if (!$validation['valid']) {
        throw new RuntimeException(implode('; ', $validation['errors']));
    }

    return $password;
}

function createInitialAdministrator(Database $db): void {
    echo "No active administrator account exists. Create the first administrator.\n";

    $username = readSetupInput('Username: ');
    $email = readSetupInput('Email: ');
    $firstName = readSetupInput('First name: ');
    $lastName = readSetupInput('Last name: ');

    if ($username === '' || strlen($username) > 50 || preg_match('/[\x00-\x1F\x7F]/', $username)) {
        throw new RuntimeException('Username must be 1-50 characters and contain no control characters');
    }
    if (!validateEmail($email) || strlen($email) > 100) {
        throw new RuntimeException('Enter a valid email address (maximum 100 characters)');
    }
    if ($firstName === '' || strlen($firstName) > 50 || $lastName === '' || strlen($lastName) > 50) {
        throw new RuntimeException('First and last names must be 1-50 characters');
    }

    $password = readAndConfirmSetupPassword();

    if ($db->fetchOne('SELECT id FROM users WHERE username = ? OR email = ? LIMIT 1', [$username, $email])) {
        throw new RuntimeException('That username or email address is already in use');
    }

    $db->transaction(function (Database $db) use ($username, $email, $firstName, $lastName, $password): void {
        if ($db->fetchOne("SELECT id FROM users WHERE role = 'admin' AND is_active = 1 LIMIT 1")) {
            throw new RuntimeException('An active administrator was created concurrently; no new account was added');
        }

        $group = $db->fetchOne("SELECT id FROM groups WHERE name = 'Administrators' LIMIT 1");
        if (!$group) {
            throw new RuntimeException('The Administrators group is missing from the database schema');
        }

        $db->execute(
            "INSERT INTO users (username, password_hash, email, first_name, last_name, auth_type, role, is_active)
             VALUES (?, ?, ?, ?, ?, 'local', 'admin', 1)",
            [$username, password_hash($password, PASSWORD_DEFAULT), $email, $firstName, $lastName]
        );
        $userId = $db->lastInsertId();
        $db->execute('INSERT INTO user_groups (user_id, group_id) VALUES (?, ?)', [$userId, $group['id']]);
    });

    echo "Initial administrator created. No password was displayed or stored in plaintext.\n";
}

try {
    echo "IT Inventory Management System - Administrator Provisioning\n";
    echo "===========================================================\n\n";
    $db = Database::getInstance();
    $admin = $db->fetchOne("SELECT id, username FROM users WHERE role = 'admin' AND is_active = 1 ORDER BY id LIMIT 1");

    if (!$admin) {
        createInitialAdministrator($db);
    } else {
        echo "An active administrator already exists; no account changes were made.\n";
        if ($admin['username'] === 'admin') {
            echo "If this account predates this version, change its password before exposing the application.\n";
        }
    }

    echo "\nProvisioning complete. Sign in with the administrator account you configured.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Database setup failed: " . $e->getMessage() . PHP_EOL);
    exit(1);
}
