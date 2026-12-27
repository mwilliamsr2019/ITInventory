<?php
require_once __DIR__ . '/includes/session.php';
require_once 'includes/functions.php';
require_once 'classes/Inventory.php';
require_once 'classes/User.php';

User::requireRole(['admin', 'manager', 'user']);
setSecurityHeaders();
setNoCacheHeaders();

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id || $id < 1) {
    $_SESSION['error'] = 'Invalid inventory item.';
    redirect('inventory.php');
}

$inventory = new Inventory();
$item = $inventory->getItemById($id);
if (!$item) {
    $_SESSION['error'] = 'Inventory item not found.';
    redirect('inventory.php');
}

$db = Database::getInstance();
$locationsStmt = $db->prepare(
    'SELECT id, name FROM locations WHERE is_active = 1 OR id = ? ORDER BY name'
);
$locationsStmt->execute([$item['location_id']]);
$locations = $locationsStmt->fetchAll();

$formData = $item;
$error = '';
$validationErrors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid request token.';
    } else {
        $postedString = static function (string $key, string $fallback = ''): string {
            $value = $_POST[$key] ?? $fallback;
            return is_string($value) ? sanitizeInput($value) : $fallback;
        };

        $locationId = filter_var($_POST['location_id'] ?? null, FILTER_VALIDATE_INT);
        $data = [
            'make' => $postedString('make', $item['make']),
            'model' => $postedString('model', $item['model']),
            'serial_number' => $postedString('serial_number', $item['serial_number'] ?? ''),
            'property_number' => $postedString('property_number', $item['property_number'] ?? ''),
            'asset_tag' => $postedString('asset_tag', $item['asset_tag'] ?? ''),
            'warranty_end_date' => $postedString('warranty_end_date', $item['warranty_end_date'] ?? ''),
            'excess_date' => $postedString('excess_date', $item['excess_date'] ?? ''),
            'use_case' => $postedString('use_case', $item['use_case']),
            'location_id' => $locationId === false ? 0 : $locationId,
            'site' => $postedString('site', $item['site'] ?? ''),
            'division' => $_POST['division'] ?? ($item['division'] ?? ''),
            'on_site' => isset($_POST['on_site']),
            'description' => $postedString('description', $item['description'] ?? ''),
            'assigned_to' => $postedString('assigned_to', $item['assigned_to'] ?? ''),
            'purchase_date' => $postedString('purchase_date', $item['purchase_date'] ?? ''),
            'purchase_cost' => $postedString('purchase_cost', $item['purchase_cost'] ?? ''),
            'vendor' => $postedString('vendor', $item['vendor'] ?? ''),
            'status' => $postedString('status', $item['status'])
        ];
        if (array_key_exists('location_name', $_POST)) {
            $data['location_name'] = $_POST['location_name'];
        }
        $formData = array_merge($item, $data);

        $result = $inventory->updateItem($id, $data);
        if ($result['success']) {
            $_SESSION['success'] = $result['message'];
            redirect('inventory.php');
        }

        $error = $result['message'];
        $validationErrors = $result['errors'] ?? [];
    }
}

$useCases = $inventory->getUseCases();
$statuses = $inventory->getStatuses();
$sites = $inventory->getSites();
$divisions = $inventory->getDivisions();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Inventory Item - IT Inventory Management</title>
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
                    <h1 class="h2">Edit Inventory Item</h1>
                    <a href="inventory.php" class="btn btn-sm btn-secondary">
                        <i class="bi bi-arrow-left"></i> Back to Inventory
                    </a>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger" role="alert">
                        <?php echo sanitizeInput($error); ?>
                        <?php if ($validationErrors): ?>
                            <ul class="mb-0 mt-2">
                                <?php foreach ($validationErrors as $validationError): ?>
                                    <li><?php echo sanitizeInput($validationError); ?></li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <div class="card shadow">
                    <div class="card-body">
                        <form method="POST" action="edit_item.php?id=<?php echo $id; ?>" id="editItemForm">
                            <input type="hidden" name="csrf_token" value="<?php echo generateCSRFToken(); ?>">
                            <div class="row">
                                <div class="col-md-6">
                                    <h5 class="card-title mb-3">Basic Information</h5>
                                    <div class="mb-3">
                                        <label for="make" class="form-label">Make <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="make" name="make" value="<?php echo sanitizeInput($formData['make']); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="model" class="form-label">Model <span class="text-danger">*</span></label>
                                        <input type="text" class="form-control" id="model" name="model" value="<?php echo sanitizeInput($formData['model']); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label for="serial_number" class="form-label">Serial Number</label>
                                        <input type="text" class="form-control" id="serial_number" name="serial_number" value="<?php echo sanitizeInput($formData['serial_number'] ?? ''); ?>">
                                        <div class="form-text">A serial number or asset tag is required.</div>
                                    </div>
                                    <div class="mb-3">
                                        <label for="property_number" class="form-label">Property Number</label>
                                        <input type="text" class="form-control" id="property_number" name="property_number" value="<?php echo sanitizeInput($formData['property_number'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="asset_tag" class="form-label">Asset Tag</label>
                                        <input type="text" class="form-control" id="asset_tag" name="asset_tag" value="<?php echo sanitizeInput($formData['asset_tag'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="use_case" class="form-label">Use Case <span class="text-danger">*</span></label>
                                        <select class="form-select" id="use_case" name="use_case" required>
                                            <option value="">Select Use Case</option>
                                            <?php foreach ($useCases as $useCase): ?>
                                                <option value="<?php echo sanitizeInput($useCase); ?>" <?php echo $formData['use_case'] === $useCase ? 'selected' : ''; ?>>
                                                    <?php echo sanitizeInput($useCase); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label for="status" class="form-label">Status</label>
                                        <select class="form-select" id="status" name="status">
                                            <?php foreach ($statuses as $status): ?>
                                                <option value="<?php echo sanitizeInput($status); ?>" <?php echo $formData['status'] === $status ? 'selected' : ''; ?>>
                                                    <?php echo ucfirst(sanitizeInput($status)); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <h5 class="card-title mb-3">Additional Information</h5>
                                    <div class="mb-3">
                                        <label for="location_id" class="form-label">Location <span class="text-danger">*</span></label>
                                        <input class="form-control" id="location_id" name="location_name" list="location-options"
                                               maxlength="100" required placeholder="Select or enter a location"
                                               value="<?php echo sanitizeInput(is_string($formData['location_name'] ?? null) ? $formData['location_name'] : ''); ?>">
                                        <datalist id="location-options">
                                            <?php foreach ($locations as $location): ?>
                                                <option value="<?php echo sanitizeInput($location['name']); ?>">
                                            <?php endforeach; ?>
                                        </datalist>
                                    </div>
                                    <div class="mb-3">
                                        <label for="site" class="form-label">Base Site <span class="text-danger">*</span></label>
                                        <select class="form-select" id="site" name="site" required>
                                            <option value="">Select Base Site</option>
                                            <?php foreach ($sites as $site): ?>
                                                <option value="<?php echo sanitizeInput($site); ?>" <?php echo ($formData['site'] ?? '') === $site ? 'selected' : ''; ?>>
                                                    <?php echo sanitizeInput($site); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label for="division" class="form-label">Division</label>
                                        <select class="form-select" id="division" name="division">
                                            <option value="">Unassigned</option>
                                            <?php foreach ($divisions as $division): ?>
                                                <option value="<?php echo $division; ?>" <?php echo ($formData['division'] ?? '') === $division ? 'selected' : ''; ?>>
                                                    <?php echo $division; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="mb-3 form-check">
                                        <input class="form-check-input" type="checkbox" id="on_site" name="on_site" <?php echo !empty($formData['on_site']) ? 'checked' : ''; ?>>
                                        <label class="form-check-label" for="on_site">On Site</label>
                                    </div>
                                    <div class="mb-3">
                                        <label for="assigned_to" class="form-label">Assigned To</label>
                                        <input type="text" class="form-control" id="assigned_to" name="assigned_to" value="<?php echo sanitizeInput($formData['assigned_to'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="warranty_end_date" class="form-label">Warranty End Date</label>
                                        <input type="date" class="form-control" id="warranty_end_date" name="warranty_end_date" value="<?php echo sanitizeInput($formData['warranty_end_date'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="excess_date" class="form-label">Excess Date</label>
                                        <input type="date" class="form-control" id="excess_date" name="excess_date" value="<?php echo sanitizeInput($formData['excess_date'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="purchase_date" class="form-label">Purchase Date</label>
                                        <input type="date" class="form-control" id="purchase_date" name="purchase_date" value="<?php echo sanitizeInput($formData['purchase_date'] ?? ''); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="purchase_cost" class="form-label">Purchase Cost</label>
                                        <input type="number" step="0.01" class="form-control" id="purchase_cost" name="purchase_cost" value="<?php echo sanitizeInput((string)($formData['purchase_cost'] ?? '')); ?>">
                                    </div>
                                    <div class="mb-3">
                                        <label for="vendor" class="form-label">Vendor</label>
                                        <input type="text" class="form-control" id="vendor" name="vendor" value="<?php echo sanitizeInput($formData['vendor'] ?? ''); ?>">
                                    </div>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="description" class="form-label">Description</label>
                                <textarea class="form-control" id="description" name="description" rows="3"><?php echo sanitizeInput($formData['description'] ?? ''); ?></textarea>
                            </div>

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save"></i> Save Changes
                            </button>
                            <a href="inventory.php" class="btn btn-secondary">Cancel</a>
                        </form>
                    </div>
                </div>
            </main>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
