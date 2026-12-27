<?php
declare(strict_types=1);

if (getenv('IT_INVENTORY_INGEST_TEST') !== '1') {
    fwrite(STDERR, "Run only against an isolated test database with IT_INVENTORY_INGEST_TEST=1.\n");
    exit(1);
}

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../classes/User.php';

function assertSessionAuthorization(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$username = 'session-' . bin2hex(random_bytes(6));
$password = 'isolated-test-password';
$userId = null;
try {
    $stmt = $db->prepare("INSERT INTO users (username, password_hash, email, first_name, last_name, role) VALUES (?, ?, ?, 'Session', 'Test', 'admin')");
    $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT), $username . '@example.invalid']);
    $userId = (int)$db->lastInsertId();

    $user = new User();
    assertSessionAuthorization($user->authenticate($username, $password)['success'], 'Login failed');
    assertSessionAuthorization(User::isLoggedIn() && $_SESSION['role'] === 'admin', 'Initial session invalid');

    $stmt = $db->prepare("UPDATE users SET role = 'viewer' WHERE id = ?");
    $stmt->execute([$userId]);
    assertSessionAuthorization(User::isLoggedIn() && $_SESSION['role'] === 'viewer', 'Current role was not refreshed');

    $sessionId = session_id();
    $stmt = $db->prepare("UPDATE users SET is_active = 0 WHERE id = ?");
    $stmt->execute([$userId]);
    assertSessionAuthorization(!User::isLoggedIn(), 'Disabled account retained its session');
    $stmt = $db->prepare("SELECT COUNT(*) FROM user_sessions WHERE id = ?");
    $stmt->execute([$sessionId]);
    assertSessionAuthorization((int)$stmt->fetchColumn() === 0, 'Disabled account session was not deleted');

    $stmt = $db->prepare("UPDATE users SET is_active = 1 WHERE id = ?");
    $stmt->execute([$userId]);
    assertSessionAuthorization(!User::isLoggedIn(), 'Reactivation restored a revoked session');
} finally {
    if ($userId !== null) {
        $stmt = $db->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$userId]);
    }
}

echo "Session authorization integration tests passed.\n";
