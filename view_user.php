<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';

User::requireRole('admin');
setSecurityHeaders();
setNoCacheHeaders();

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$user = null;
if ($id !== false && $id !== null && $id > 0) {
    $stmt = Database::getInstance()->prepare("
        SELECT u.id, u.username, u.email, u.first_name, u.last_name, u.role,
               u.auth_type, u.is_active, u.last_login, u.created_at,
               GROUP_CONCAT(DISTINCT g.name ORDER BY g.name SEPARATOR ', ') AS groups
        FROM users u
        LEFT JOIN user_groups ug ON u.id = ug.user_id
        LEFT JOIN groups g ON ug.group_id = g.id
        WHERE u.id = ?
        GROUP BY u.id
    ");
    $stmt->execute([$id]);
    $user = $stmt->fetch();
}

if (!$user) {
    http_response_code(404);
}

$displayValue = static function ($value): string {
    if ($value === null || $value === '') {
        return '<span class="text-muted">Not set</span>';
    }

    return sanitizeInput((string)$value);
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>User Details - IT Inventory Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <?php include 'includes/navbar.php'; ?>

    <div class="container-fluid app-container">
        <div class="row">
            <?php include 'includes/sidebar.php'; ?>

            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">User Details</h1>
                    <a href="users.php#user-<?php echo $user ? (int)$user['id'] : ''; ?>" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> Back to User Management
                    </a>
                </div>

                <?php if (!$user): ?>
                    <div class="alert alert-warning" role="alert">User not found.</div>
                <?php else: ?>
                    <div class="card shadow">
                        <div class="card-header">
                            <h2 class="h5 mb-0"><?php echo $displayValue(trim($user['first_name'] . ' ' . $user['last_name'])); ?></h2>
                        </div>
                        <div class="card-body">
                            <dl class="row mb-0">
                                <dt class="col-sm-3">Username</dt>
                                <dd class="col-sm-9"><?php echo $displayValue($user['username']); ?></dd>

                                <dt class="col-sm-3">Email</dt>
                                <dd class="col-sm-9"><?php echo $displayValue($user['email']); ?></dd>

                                <dt class="col-sm-3">Role</dt>
                                <dd class="col-sm-9"><?php echo $displayValue(ucfirst($user['role'])); ?></dd>

                                <dt class="col-sm-3">Authentication type</dt>
                                <dd class="col-sm-9"><?php echo $displayValue(strtoupper($user['auth_type'])); ?></dd>

                                <dt class="col-sm-3">Status</dt>
                                <dd class="col-sm-9"><?php echo !empty($user['is_active']) ? 'Active' : 'Inactive'; ?></dd>

                                <dt class="col-sm-3">Groups</dt>
                                <dd class="col-sm-9"><?php echo $displayValue($user['groups']); ?></dd>

                                <dt class="col-sm-3">Last login</dt>
                                <dd class="col-sm-9"><?php echo $user['last_login'] ? $displayValue(formatDateTime($user['last_login'])) : 'Never'; ?></dd>

                                <dt class="col-sm-3">Created</dt>
                                <dd class="col-sm-9"><?php echo $displayValue(formatDateTime($user['created_at'])); ?></dd>
                            </dl>
                        </div>
                    </div>
                <?php endif; ?>
            </main>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
