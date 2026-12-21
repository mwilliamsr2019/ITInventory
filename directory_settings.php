<?php
require_once __DIR__ . '/includes/session.php';
require_once 'includes/functions.php';
require_once 'classes/User.php';
require_once 'classes/DirectoryConfig.php';

User::requireRole('admin');
setSecurityHeaders();
setNoCacheHeaders();

$error = '';
$success = '';
$testResult = null;
$settings = DirectoryConfig::get();
$formValues = $settings;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request token';
    } else {
        $formValues = array_merge($settings, $_POST);
        $formValues['enabled'] = isset($_POST['enabled']);
        $bindPassword = $_POST['bind_password'] ?? '';

        try {
            if (($_POST['action'] ?? '') === 'test') {
                $testSettings = $formValues;
                $testSettings['bind_password'] = $bindPassword !== ''
                    ? $bindPassword
                    : $settings['bind_password'];
                $testResult = DirectoryConfig::testConnection($testSettings);
                $formValues['bind_password'] = '';
            } elseif (($_POST['action'] ?? '') === 'save') {
                $settings = DirectoryConfig::save($formValues, $bindPassword);
                $formValues = $settings;
                $success = 'Directory settings saved.';
            } else {
                $error = 'Unknown directory settings action.';
            }
        } catch (InvalidArgumentException $e) {
            $error = $e->getMessage();
        } catch (Throwable $e) {
            error_log('Directory settings operation failed: ' . $e->getMessage());
            $error = 'Could not save directory settings. Check the application log and encryption key configuration.';
        }
    }
}

function directoryFormValue(array $values, string $key): string {
    $value = $values[$key] ?? '';
    return is_scalar($value) ? sanitizeInput((string)$value) : '';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Directory Settings - IT Inventory Management</title>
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
                    <h1 class="h2">Directory Settings</h1>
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
                <?php if ($testResult): ?>
                    <div class="alert alert-<?php echo $testResult['success'] ? 'success' : 'warning'; ?>" role="status">
                        <?php echo sanitizeInput($testResult['message']); ?>
                    </div>
                <?php endif; ?>

                <div class="card shadow">
                    <div class="card-body">
                        <p class="text-muted">
                            Configure secure directory authentication here. After enabling it, add directory-backed accounts
                            from <strong>User Management &gt; Add User</strong> by selecting Active Directory / LDAP.
                        </p>

                        <form method="POST">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">

                            <div class="form-check form-switch mb-3">
                                <input class="form-check-input" type="checkbox" id="enabled" name="enabled" value="1"
                                    <?php echo !empty($formValues['enabled']) ? 'checked' : ''; ?>>
                                <label class="form-check-label" for="enabled">Enable directory authentication</label>
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="directory_type" class="form-label">Directory type</label>
                                    <select class="form-select" id="directory_type" name="directory_type">
                                        <option value="active_directory" <?php echo ($formValues['directory_type'] ?? '') === 'active_directory' ? 'selected' : ''; ?>>Microsoft Active Directory</option>
                                        <option value="ldap" <?php echo ($formValues['directory_type'] ?? '') === 'ldap' ? 'selected' : ''; ?>>LDAP</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="transport" class="form-label">Secure transport</label>
                                    <select class="form-select" id="transport" name="transport">
                                        <option value="ldaps" <?php echo ($formValues['transport'] ?? '') === 'ldaps' ? 'selected' : ''; ?>>LDAPS</option>
                                        <option value="starttls" <?php echo ($formValues['transport'] ?? '') === 'starttls' ? 'selected' : ''; ?>>LDAP with StartTLS</option>
                                    </select>
                                </div>
                                <div class="col-md-8 mb-3">
                                    <label for="host" class="form-label">Directory server host</label>
                                    <input class="form-control" id="host" name="host" maxlength="255" value="<?php echo directoryFormValue($formValues, 'host'); ?>" placeholder="dc.example.com">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="port" class="form-label">Port</label>
                                    <input class="form-control" id="port" name="port" type="number" min="1" max="65535" value="<?php echo directoryFormValue($formValues, 'port'); ?>">
                                </div>
                                <div class="col-12 mb-3">
                                    <label for="base_dn" class="form-label">Search base DN</label>
                                    <input class="form-control" id="base_dn" name="base_dn" maxlength="255" value="<?php echo directoryFormValue($formValues, 'base_dn'); ?>" placeholder="DC=example,DC=com">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="bind_dn" class="form-label">Bind account DN</label>
                                    <input class="form-control" id="bind_dn" name="bind_dn" maxlength="255" value="<?php echo directoryFormValue($formValues, 'bind_dn'); ?>" autocomplete="off">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="bind_password" class="form-label">Bind account password</label>
                                    <input class="form-control" id="bind_password" name="bind_password" type="password" autocomplete="new-password">
                                    <div class="form-text">Leave blank to keep the saved password. It is encrypted at rest.</div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="username_attribute" class="form-label">Username attribute</label>
                                    <input class="form-control" id="username_attribute" name="username_attribute" maxlength="64" value="<?php echo directoryFormValue($formValues, 'username_attribute'); ?>" placeholder="sAMAccountName">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="email_attribute" class="form-label">Email attribute</label>
                                    <input class="form-control" id="email_attribute" name="email_attribute" maxlength="64" value="<?php echo directoryFormValue($formValues, 'email_attribute'); ?>" placeholder="mail">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="first_name_attribute" class="form-label">First name attribute</label>
                                    <input class="form-control" id="first_name_attribute" name="first_name_attribute" maxlength="64" value="<?php echo directoryFormValue($formValues, 'first_name_attribute'); ?>" placeholder="givenName">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="last_name_attribute" class="form-label">Last name attribute</label>
                                    <input class="form-control" id="last_name_attribute" name="last_name_attribute" maxlength="64" value="<?php echo directoryFormValue($formValues, 'last_name_attribute'); ?>" placeholder="sn">
                                </div>
                            </div>

                            <h5>Directory group role mapping</h5>
                            <p class="form-text">Enter both group DNs to restrict directory sign-in to direct members. Administrators take precedence if a user belongs to both groups; viewers have read-only inventory access. Roles are refreshed at sign-in. Leave both blank to retain existing directory access behavior.</p>
                            <div class="mb-3">
                                <label for="admin_group_dn" class="form-label">Administrator group DN</label>
                                <input class="form-control" id="admin_group_dn" name="admin_group_dn" maxlength="1024" value="<?php echo directoryFormValue($formValues, 'admin_group_dn'); ?>" placeholder="cn=divAdmins,ou=771,dc=example,dc=com">
                            </div>
                            <div class="mb-3">
                                <label for="viewer_group_dn" class="form-label">Viewer group DN</label>
                                <input class="form-control" id="viewer_group_dn" name="viewer_group_dn" maxlength="1024" value="<?php echo directoryFormValue($formValues, 'viewer_group_dn'); ?>" placeholder="cn=771Users,ou=771,dc=example,dc=com">
                            </div>

                            <div class="alert alert-info">
                                The bind password is encrypted using <code>LDAP_ENCRYPTION_KEY</code>. Generate a key with
                                <code>php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'</code>, put it in your
                                environment or Docker <code>.env</code>, then restart the app before saving credentials.
                                Use LDAPS or StartTLS; TLS certificates must be trusted by the server.
                            </div>

                            <button class="btn btn-outline-primary" type="submit" name="action" value="test">
                                <i class="bi bi-plug"></i> Test connection
                            </button>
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
