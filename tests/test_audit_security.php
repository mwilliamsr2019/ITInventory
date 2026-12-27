<?php
declare(strict_types=1);

if (getenv('IT_INVENTORY_INGEST_TEST') !== '1') {
    fwrite(STDERR, "Run only against an isolated test database with IT_INVENTORY_INGEST_TEST=1.\n");
    exit(1);
}

require_once __DIR__ . '/../includes/session.php';
require_once __DIR__ . '/../classes/User.php';
require_once __DIR__ . '/../classes/Inventory.php';

function assertAuditSecurity(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$suffix = bin2hex(random_bytes(6));
$username = 'audit-test-' . $suffix;
$originalPassword = 'OldPassword!1';
$newPassword = 'NewPassword!2';
$userId = 0;
$auditRenamed = false;
$authRenamed = false;
try {
    $stmt = $db->prepare("INSERT INTO users (username, password_hash, email, first_name, last_name, role) VALUES (?, ?, ?, 'Audit', 'Test', 'admin')");
    $stmt->execute([$username, password_hash($originalPassword, PASSWORD_DEFAULT), $username . '@example.invalid']);
    $userId = (int)$db->lastInsertId();
    $user = new User();

    assertAuditSecurity(!$user->authenticate($username, 'wrong-password')['success'], 'Bad password accepted');
    assertAuditSecurity($user->authenticate($username, $originalPassword)['success'], 'Valid login rejected');
    $stmt = $db->prepare("SELECT COUNT(*) FROM authentication_audit_log WHERE identifier = ? AND action = 'login' AND outcome = ?");
    foreach (['success', 'failure'] as $outcome) {
        $stmt->execute([$username, $outcome]);
        assertAuditSecurity((int)$stmt->fetchColumn() === 1, 'Missing login ' . $outcome . ' audit');
    }

    assertAuditSecurity(!$user->changePassword($userId, $originalPassword, 'aaaaaaaa')['success'], 'Weak password accepted');
    assertAuditSecurity($user->changePassword($userId, $originalPassword, $newPassword)['success'], 'Valid password rejected');
    $stmt = $db->prepare("SELECT COUNT(*) FROM authentication_audit_log WHERE user_id = ? AND action = 'password_change'");
    $stmt->execute([$userId]);
    assertAuditSecurity((int)$stmt->fetchColumn() === 1, 'Password change was not audited');

    assertAuditSecurity(logAudit('users', $userId, 'update',
        ['username' => $username, 'password_hash' => 'old-secret'],
        ['email' => 'new@example.invalid', 'password_hash' => 'new-secret']), 'User audit failed');
    $stmt = $db->prepare("SELECT old_values, new_values FROM audit_log WHERE table_name = 'users' AND record_id = ? ORDER BY id DESC LIMIT 1");
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    assertAuditSecurity(!isset(json_decode($row['old_values'], true)['password_hash']), 'Old password hash was logged');
    assertAuditSecurity(!isset(json_decode($row['new_values'], true)['password_hash']), 'New password hash was logged');

    $stmt = $db->prepare("INSERT INTO audit_log (table_name, record_id, action, old_values, new_values, user_id) VALUES ('users', ?, 'update', ?, ?, ?)");
    $stmt->execute([$userId, '{"username":"legacy","password_hash":"old"}', '{"password_hash":"new","role":"viewer"}', $userId]);
    $legacyId = (int)$db->lastInsertId();
    foreach (explode(';', file_get_contents(__DIR__ . '/../sql/migrations/2026-12-27-authentication-audit.sql')) as $sql) {
        if (trim($sql) !== '') {
            $pdo->exec($sql);
        }
    }
    $stmt = $db->prepare('SELECT old_values, new_values FROM audit_log WHERE id = ?');
    $stmt->execute([$legacyId]);
    $row = $stmt->fetch();
    assertAuditSecurity(json_decode($row['old_values'], true) === ['username' => 'legacy'], 'Migration did not redact old hash');
    assertAuditSecurity(json_decode($row['new_values'], true) === ['role' => 'viewer'], 'Migration did not redact new hash');

    $inventory = new Inventory();
    $data = [
        'make' => 'Dell', 'model' => 'Audit Test', 'serial_number' => 'audit-' . $suffix,
        'use_case' => 'Desktop', 'location_name' => 'Audit Existing ' . $suffix, 'site' => 'Gaithersburg',
    ];
    $created = $inventory->addItem($data);
    assertAuditSecurity($created['success'], 'Inventory setup failed');

    $pdo->exec('RENAME TABLE audit_log TO audit_log_unavailable_test');
    $auditRenamed = true;
    $failed = $inventory->addItem(array_merge($data, [
        'serial_number' => 'audit-failed-' . $suffix, 'location_name' => 'Audit Failed ' . $suffix,
    ]));
    assertAuditSecurity(!$failed['success'], 'Inventory create succeeded without audit');
    assertAuditSecurity(!$inventory->updateItem($created['id'], array_merge($data, ['model' => 'Changed']))['success'], 'Inventory update succeeded without audit');
    assertAuditSecurity(!$inventory->deleteItem($created['id'])['success'], 'Inventory delete succeeded without audit');
    $stmt = $db->prepare("SELECT model FROM inventory_items WHERE id = ?");
    $stmt->execute([$created['id']]);
    assertAuditSecurity($stmt->fetchColumn() === 'Audit Test', 'Inventory changes were not rolled back');
    $stmt = $db->prepare("SELECT COUNT(*) FROM locations WHERE name = ?");
    $stmt->execute(['Audit Failed ' . $suffix]);
    assertAuditSecurity((int)$stmt->fetchColumn() === 0, 'Location was not rolled back');
    $pdo->exec('RENAME TABLE audit_log_unavailable_test TO audit_log');
    $auditRenamed = false;

    $pdo->exec('RENAME TABLE authentication_audit_log TO authentication_audit_log_unavailable_test');
    $authRenamed = true;
    assertAuditSecurity(!$user->changePassword($userId, $newPassword, 'AnotherPassword!3')['success'], 'Password changed without audit');
    $stmt = $db->prepare('SELECT password_hash FROM users WHERE id = ?');
    $stmt->execute([$userId]);
    assertAuditSecurity(password_verify($newPassword, $stmt->fetchColumn()), 'Password change was not rolled back');
    User::logout();
    assertAuditSecurity(empty($_SESSION['user_id']), 'Logout failed during audit outage');
    startSecureSession();
    assertAuditSecurity(!$user->authenticate($username, $newPassword)['success'], 'Login succeeded without audit');
    assertAuditSecurity(empty($_SESSION['user_id']), 'Unaudited login created a session');
    $pdo->exec('RENAME TABLE authentication_audit_log_unavailable_test TO authentication_audit_log');
    $authRenamed = false;

    assertAuditSecurity($user->authenticate($username, $newPassword)['success'], 'Login failed after audit recovery');
    User::logout();
    $stmt = $db->prepare("SELECT COUNT(*) FROM authentication_audit_log WHERE user_id = ? AND action = 'logout'");
    $stmt->execute([$userId]);
    assertAuditSecurity((int)$stmt->fetchColumn() >= 1, 'Logout was not audited');
    echo "Audit and password security integration tests passed.\n";
} finally {
    if ($auditRenamed) {
        $pdo->exec('RENAME TABLE audit_log_unavailable_test TO audit_log');
    }
    if ($authRenamed) {
        $pdo->exec('RENAME TABLE authentication_audit_log_unavailable_test TO authentication_audit_log');
    }
    if ($userId) {
        $stmt = $pdo->prepare('DELETE FROM audit_log WHERE user_id = ?');
        $stmt->execute([$userId]);
        $stmt = $pdo->prepare('DELETE FROM authentication_audit_log WHERE user_id = ? OR identifier = ?');
        $stmt->execute([$userId, $username]);
        $stmt = $pdo->prepare('DELETE FROM inventory_items WHERE created_by = ?');
        $stmt->execute([$userId]);
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$userId]);
        $stmt = $pdo->prepare('DELETE FROM locations WHERE name IN (?, ?)');
        $stmt->execute(['Audit Existing ' . $suffix, 'Audit Failed ' . $suffix]);
    }
}
