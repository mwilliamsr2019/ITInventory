<?php
require_once __DIR__ . '/includes/session.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/classes/User.php';
require_once __DIR__ . '/classes/OktaConfig.php';

User::requireRole('admin');
setSecurityHeaders();
setNoCacheHeaders();

$error = '';
$success = '';
$formValues = [
    'enabled' => false,
    'issuer' => '',
    'client_id' => '',
    'redirect_uri' => '',
    'client_secret_configured' => false
];

try {
    $formValues = OktaConfig::getForForm();
} catch (Throwable $e) {
    error_log('Unable to load Okta settings: ' . $e->getMessage());
    $error = 'Could not load Okta settings. Check the application log.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request token';
    } elseif (($_POST['action'] ?? '') !== 'save') {
        $error = 'Unknown Okta settings action.';
    } elseif (!is_string($_POST['client_secret'] ?? '')) {
        $error = 'Invalid Okta client secret.';
    } else {
        $formValues = array_merge($formValues, $_POST);
        $formValues['enabled'] = isset($_POST['enabled']);
        unset($formValues['client_secret'], $formValues['csrf_token'], $formValues['action']);

        try {
            $formValues = OktaConfig::save($formValues, $_POST['client_secret']);
            $success = 'Okta settings saved.';
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Okta settings save failed: ' . $e->getMessage());
            $error = 'Could not save Okta settings. Verify OKTA_ENCRYPTION_KEY and check the application log.';
        }
    }
}

function oktaFormValue(array $values, string $key): string {
    $value = $values[$key] ?? '';
    return is_scalar($value) ? sanitizeInput((string)$value) : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Okta Settings - IT Inventory Management</title>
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
                    <h1 class="h2">Okta Settings</h1>
                    <a href="users.php" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i> User Management
                    </a>
                </div>

                <?php if ($success): ?>
                    <div class="alert alert-success" role="status"><?php echo sanitizeInput($success); ?></div>
                <?php endif; ?>
                <?php if ($error): ?>
                    <div class="alert alert-danger" role="alert"><?php echo sanitizeInput($error); ?></div>
                <?php endif; ?>

                <div class="card shadow">
                    <div class="card-body">
                        <p class="text-muted">
                            Configure Okta OIDC sign-in here. When enabled, add active Okta OIDC accounts from
                            <strong>User Management &gt; Add User</strong>. PIV enforcement remains controlled by Okta policy.
                        </p>

                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">

                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" id="enabled" name="enabled" value="1"
                                    <?php echo !empty($formValues['enabled']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="enabled">Enable Okta sign-in</label>
                            </div>

                            <div class="mb-3">
                                <label for="issuer" class="form-label">Okta issuer URL</label>
                                <input class="form-control" id="issuer" name="issuer" type="url" maxlength="512"
                                    value="<?php echo oktaFormValue($formValues, 'issuer'); ?>"
                                    placeholder="https://your-okta-domain/oauth2/default">
                            </div>

                            <div class="mb-3">
                                <label for="client_id" class="form-label">Client ID</label>
                                <input class="form-control" id="client_id" name="client_id" maxlength="255"
                                    value="<?php echo oktaFormValue($formValues, 'client_id'); ?>" autocomplete="off">
                            </div>

                            <div class="mb-3">
                                <label for="client_secret" class="form-label">Client secret</label>
                                <input class="form-control" id="client_secret" name="client_secret" type="password"
                                    maxlength="8192" autocomplete="new-password">
                                <div class="form-text">
                                    <?php echo !empty($formValues['client_secret_configured'])
                                        ? 'A client secret is saved. Leave blank to keep it.'
                                        : 'Enter the client secret from your Okta application.'; ?>
                                    The secret is never displayed and is encrypted before database storage.
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="redirect_uri" class="form-label">Sign-in redirect URI</label>
                                <input class="form-control" id="redirect_uri" name="redirect_uri" type="url" maxlength="1024"
                                    value="<?php echo oktaFormValue($formValues, 'redirect_uri'); ?>"
                                    placeholder="https://inventory.example.com/okta_callback.php">
                                <div class="form-text">Register this exact HTTPS URI in your Okta OIDC application.</div>
                            </div>

                            <div class="alert alert-info">
                                Set <code>OKTA_ENCRYPTION_KEY</code> in the protected environment file or Docker
                                <code>.env</code> before saving a client secret. Generate a key with
                                <code>php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'</code> and keep it backed up
                                separately from the database.
                            </div>

                            <button class="btn btn-primary" type="submit" name="action" value="save">
                                <i class="bi bi-save"></i> Save settings
                            </button>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
