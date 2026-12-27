<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';
require_once __DIR__ . '/classes/LoginBranding.php';

setSecurityHeaders();
setNoCacheHeaders();
User::requireRole('admin');
$admin = Database::getInstance()->prepare('SELECT role, is_active FROM users WHERE id = ?');
$admin->execute([$_SESSION['user_id']]);
$account = $admin->fetch();
if (!$account || $account['role'] !== 'admin' || !(int)$account['is_active']) {
    http_response_code(403);
    exit('Access denied');
}

$branding = ['banner_text' => '', 'has_image' => false];
$error = '';
$success = '';
try {
    $branding = LoginBranding::get();
    if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
        $csrf = $_POST['csrf_token'] ?? '';
        if (!is_string($csrf) || !validateCSRFToken($csrf)) {
            http_response_code(403);
            $error = 'Invalid request token.';
        } else {
            $banner = $_POST['banner_text'] ?? '';
            if (is_string($banner)) {
                $branding['banner_text'] = $banner;
            }
            LoginBranding::save($banner, is_array($_FILES['image'] ?? null) ? $_FILES['image'] : [], isset($_POST['remove_image']));
            $branding = LoginBranding::get();
            $success = 'Login branding saved.';
        }
    }
} catch (InvalidArgumentException $e) {
    $error = $e->getMessage();
} catch (Throwable $e) {
    error_log('Unable to update login branding.');
    $error = 'Unable to load or save login branding. Check the database migration and application log.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Branding - IT Inventory Management</title>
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
                <div class="pt-3 pb-2 mb-3 border-bottom"><h1 class="h2">Login Branding</h1></div>
                <?php if ($error !== ''): ?>
                    <div class="alert alert-danger" role="alert"><?php echo sanitizeInput($error); ?></div>
                <?php endif; ?>
                <?php if ($success !== ''): ?>
                    <div class="alert alert-success" role="status"><?php echo sanitizeInput($success); ?></div>
                <?php endif; ?>
                <div class="card shadow">
                    <div class="card-body">
                        <p>The banner and optional image appear above the sign-in form. Leave the text empty to hide it.</p>
                        <form method="post" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            <div class="mb-3">
                                <label for="banner_text" class="form-label">Login banner text</label>
                                <textarea class="form-control" id="banner_text" name="banner_text" rows="5" maxlength="4000"><?php echo htmlspecialchars($branding['banner_text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></textarea>
                            </div>
                            <?php if ($branding['has_image']): ?>
                                <div class="mb-3">
                                    <img src="login_branding_image.php" alt="Current branding" class="img-fluid" style="max-height: 160px;">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="remove_image" id="remove_image">
                                        <label class="form-check-label" for="remove_image">Remove current image</label>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div class="mb-3">
                                <label for="image" class="form-label">Branding image (optional)</label>
                                <input class="form-control" type="file" id="image" name="image" accept="image/png,image/jpeg,image/gif,image/webp">
                                <div class="form-text">PNG, JPEG, GIF, or WebP; maximum 1 MB and 4096 pixels per side.</div>
                            </div>
                            <button class="btn btn-primary" type="submit">Save branding</button>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
