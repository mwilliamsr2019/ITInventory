<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';

setSecurityHeaders([
    'content_security_policy' => "default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline' cdn.jsdelivr.net; font-src 'self' cdn.jsdelivr.net; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'none'; form-action 'self';"
]);
setNoCacheHeaders();
header('Referrer-Policy: no-referrer');
User::requireRole('admin');
$admin = Database::getInstance()->prepare('SELECT role, is_active FROM users WHERE id = ?');
$admin->execute([$_SESSION['user_id']]);
$account = $admin->fetch();
if (!$account || $account['role'] !== 'admin' || !(int)$account['is_active']) {
    http_response_code(403);
    exit('Access denied');
}

$url = getenv('INGEST_API_PUBLIC_URL') ?: '';
$token = '';
$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $csrf = $_POST['csrf_token'] ?? '';
    if (!is_string($csrf) || !validateCSRFToken($csrf)) {
        http_response_code(403);
        $error = 'Invalid request token.';
    } elseif (($_POST['action'] ?? '') === 'reveal') {
        $token = getenv('INGEST_API_TOKEN') ?: '';
        if ($token === '') {
            $error = 'The ingestion token is not configured.';
        }
    } else {
        http_response_code(400);
        $error = 'Unknown action.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inventory API - IT Inventory Management</title>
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
                <div class="pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Inventory API</h1>
                </div>
                <div class="card shadow">
                    <div class="card-body">
                        <p>The token grants access to submit inventory. Reveal and copy it only over HTTPS or a trusted local connection; keep it private.</p>
                        <?php if ($error !== ''): ?>
                            <div class="alert alert-danger" role="alert"><?php echo sanitizeInput($error); ?></div>
                        <?php endif; ?>
                        <div class="mb-3">
                            <label class="form-label" for="api-url">Inventory API URL</label>
                            <?php if ($url !== ''): ?>
                                <input class="form-control" id="api-url" type="text" readonly value="<?php echo sanitizeInput($url); ?>">
                            <?php else: ?>
                                <p id="api-url">Not configured. Set <code>INGEST_API_PUBLIC_URL</code> to the client-facing HTTPS URL and restart the application.</p>
                            <?php endif; ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="api-token">INGEST_API_TOKEN</label>
                            <?php if ($token !== ''): ?>
                                <input class="form-control" id="api-token" type="text" readonly autocomplete="off" value="<?php echo sanitizeInput($token); ?>">
                                <p class="form-text">Set this value as <code>IT_INVENTORY_API_TOKEN</code> on the client.</p>
                                <a href="ingest_settings.php" class="btn btn-outline-secondary">Hide token</a>
                            <?php else: ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                                    <button class="btn btn-outline-primary" id="api-token" type="submit" name="action" value="reveal">Reveal token</button>
                                </form>
                            <?php endif; ?>
                        </div>
                        <p class="mb-0">See the README for instructions to store the URL, token, and collector path in a root-only client configuration file.</p>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <script>
        document.querySelectorAll('button[data-bs-toggle="collapse"]').forEach(function (button) {
            button.addEventListener('click', function () {
                const target = document.querySelector(button.getAttribute('data-bs-target'));
                if (target) {
                    button.setAttribute('aria-expanded', target.classList.toggle('show') ? 'true' : 'false');
                }
            });
        });
        document.getElementById('userDropdown').addEventListener('click', function (event) {
            event.preventDefault();
            this.nextElementSibling.classList.toggle('show');
        });
    </script>
</body>
</html>
