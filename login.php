<?php
require_once __DIR__ . '/includes/session.php';
require_once 'includes/functions.php';
require_once 'classes/User.php';
require_once 'classes/OktaConfig.php';
require_once 'classes/LoginBranding.php';

// Redirect if already logged in
if (User::isLoggedIn()) {
    redirect('dashboard.php');
}

$oktaEnabled = false;
$branding = ['banner_text' => '', 'has_image' => false];
try {
    $branding = LoginBranding::get();
} catch (Throwable $e) {
    error_log('Unable to load login branding.');
}
$hasBranding = $branding['banner_text'] !== '' || (bool)$branding['has_image'];
try {
    $oktaEnabled = OktaConfig::isEnabled();
} catch (Throwable $e) {
    error_log('Unable to load Okta settings: ' . $e->getMessage());
}

$error = $_SESSION['auth_error'] ?? '';
unset($_SESSION['auth_error']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Validate CSRF token
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request token';
    } else {
        $username = sanitizeInput($_POST['username'] ?? '');
        $password = $_POST['password'] ?? '';
        
        if (empty($username) || empty($password)) {
            logAuthenticationAudit('login', 'failure', $username);
            $error = 'Username and password are required';
        } else {
            $user = new User();
            $result = $user->authenticate($username, $password);
            
            if ($result['success']) {
                redirect('dashboard.php');
            } else {
                $error = $result['message'];
            }
        }
    }
}

setSecurityHeaders();
setNoCacheHeaders();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - IT Inventory Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body class="login-body">
    <?php if ($hasBranding): ?>
        <header class="container pt-3">
            <div class="card shadow">
                <div class="card-body text-center">
                    <?php if ($branding['has_image']): ?>
                        <img src="login_branding_image.php" alt="Organization branding" class="img-fluid mb-3" style="max-height: 160px;">
                    <?php endif; ?>
                    <?php if ($branding['banner_text'] !== ''): ?>
                        <div style="white-space: pre-wrap;"><?php echo htmlspecialchars($branding['banner_text'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); ?></div>
                    <?php endif; ?>
                </div>
            </div>
        </header>
    <?php endif; ?>
    <div class="container">
        <div class="row justify-content-center <?php echo $hasBranding ? 'mt-3 pb-3' : 'align-items-center min-vh-100'; ?>">
            <div class="col-md-6 col-lg-4">
                <div class="card shadow">
                    <div class="card-body p-5">
                        <div class="text-center mb-4">
                            <h2 class="text-primary">IT Inventory</h2>
                            <p class="text-muted">Sign in to your account</p>
                        </div>
                        
                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?php echo sanitizeInput($error); ?></div>
                        <?php endif; ?>
                        
                        <form method="POST" id="loginForm">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            
                            <div class="mb-3">
                                <label for="username" class="form-label">Username</label>
                                <input type="text" class="form-control" id="username" name="username" required autofocus>
                            </div>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="password" name="password" required>
                                    <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                        <i class="bi bi-eye"></i>
                                    </button>
                                </div>
                            </div>
                            
                            <div class="d-grid">
                                <button type="submit" class="btn btn-primary">Sign In</button>
                            </div>
                        </form>

                        <?php if ($oktaEnabled): ?>
                            <div class="d-grid mt-3">
                                <a href="okta_login.php" class="btn btn-outline-primary">Sign in with Okta</a>
                            </div>
                        <?php endif; ?>
                        
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.7.2/font/bootstrap-icons.css"></script>
    <script>
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const type = passwordInput.getAttribute('type') === 'password' ? 'text' : 'password';
            passwordInput.setAttribute('type', type);
            
            const icon = this.querySelector('i');
            icon.classList.toggle('bi-eye');
            icon.classList.toggle('bi-eye-slash');
        });
    </script>
</body>
</html>