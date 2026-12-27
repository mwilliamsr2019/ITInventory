<?php
require_once __DIR__ . '/includes/session.php';
require_once 'includes/functions.php';
require_once 'classes/Inventory.php';
require_once 'classes/User.php';

User::requireLogin();
setSecurityHeaders();
setNoCacheHeaders();

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) {
    $_SESSION['error'] = 'Invalid inventory item.';
    redirect('inventory.php');
}

$item = (new Inventory())->getItemById($id);
if (!$item) {
    $_SESSION['error'] = 'Inventory item not found.';
    redirect('inventory.php');
}

$displayValue = static function ($value): string {
    if ($value === null || $value === '') {
        return '<span class="text-muted">—</span>';
    }

    return sanitizeInput((string)$value);
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Inventory Item - IT Inventory Management</title>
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
                    <h1 class="h2">Inventory Item Details</h1>
                    <div class="btn-toolbar">
                        <a href="inventory.php" class="btn btn-sm btn-secondary me-2">
                            <i class="bi bi-arrow-left"></i> Back to Inventory
                        </a>
                        <?php if ($_SESSION['role'] !== 'viewer'): ?>
                        <a href="edit_item.php?id=<?php echo (int)$item['id']; ?>" class="btn btn-sm btn-warning">
                            <i class="bi bi-pencil"></i> Edit Item
                        </a>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="card shadow mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><?php echo $displayValue(trim($item['make'] . ' ' . $item['model'])); ?></h5>
                    </div>
                    <div class="card-body">
                        <div class="row">
                            <section class="col-lg-6 mb-4">
                                <h6 class="text-uppercase text-muted">Asset information</h6>
                                <dl class="row mb-0">
                                    <dt class="col-sm-5">Make</dt><dd class="col-sm-7"><?php echo $displayValue($item['make']); ?></dd>
                                    <dt class="col-sm-5">Model</dt><dd class="col-sm-7"><?php echo $displayValue($item['model']); ?></dd>
                                    <dt class="col-sm-5">Serial Number</dt><dd class="col-sm-7"><?php echo $displayValue($item['serial_number']); ?></dd>
                                    <dt class="col-sm-5">Property Number</dt><dd class="col-sm-7"><?php echo $displayValue($item['property_number']); ?></dd>
                                    <dt class="col-sm-5">Asset Tag</dt><dd class="col-sm-7"><?php echo $displayValue($item['asset_tag']); ?></dd>
                                    <dt class="col-sm-5">Chassis Type</dt><dd class="col-sm-7"><?php echo $displayValue($item['chassis_type']); ?></dd>
                                    <dt class="col-sm-5">Use Case</dt><dd class="col-sm-7"><?php echo $displayValue($item['use_case']); ?></dd>
                                    <dt class="col-sm-5">Status</dt><dd class="col-sm-7"><?php echo $displayValue(ucfirst($item['status'])); ?></dd>
                                </dl>
                            </section>

                            <section class="col-lg-6 mb-4">
                                <h6 class="text-uppercase text-muted">Location and assignment</h6>
                                <dl class="row mb-0">
                                    <dt class="col-sm-5">Base Site</dt><dd class="col-sm-7"><?php echo $displayValue($item['site']); ?></dd>
                                    <dt class="col-sm-5">Division</dt><dd class="col-sm-7"><?php echo $displayValue($item['division']); ?></dd>
                                    <dt class="col-sm-5">Location</dt><dd class="col-sm-7"><?php echo $displayValue($item['location_name']); ?></dd>
                                    <dt class="col-sm-5">On Site</dt><dd class="col-sm-7"><?php echo !empty($item['on_site']) ? 'Yes' : 'No'; ?></dd>
                                    <dt class="col-sm-5">Assigned To</dt><dd class="col-sm-7"><?php echo $displayValue($item['assigned_to']); ?></dd>
                                </dl>
                            </section>

                            <section class="col-lg-6 mb-4">
                                <h6 class="text-uppercase text-muted">Warranty and purchase</h6>
                                <dl class="row mb-0">
                                    <dt class="col-sm-5">Warranty End</dt><dd class="col-sm-7"><?php echo $displayValue($item['warranty_end_date']); ?></dd>
                                    <dt class="col-sm-5">Excess Date</dt><dd class="col-sm-7"><?php echo $displayValue($item['excess_date']); ?></dd>
                                    <dt class="col-sm-5">Purchase Date</dt><dd class="col-sm-7"><?php echo $displayValue($item['purchase_date']); ?></dd>
                                    <dt class="col-sm-5">Purchase Cost</dt><dd class="col-sm-7"><?php echo $displayValue($item['purchase_cost']); ?></dd>
                                    <dt class="col-sm-5">Vendor</dt><dd class="col-sm-7"><?php echo $displayValue($item['vendor']); ?></dd>
                                </dl>
                            </section>

                            <section class="col-lg-6 mb-4">
                                <h6 class="text-uppercase text-muted">Record details</h6>
                                <dl class="row mb-0">
                                    <dt class="col-sm-5">Created By</dt>
                                    <dd class="col-sm-7"><?php echo $displayValue(trim(($item['created_by_first_name'] ?? '') . ' ' . ($item['created_by_last_name'] ?? '')) ?: ($item['created_by_username'] ?? '')); ?></dd>
                                    <dt class="col-sm-5">Created</dt><dd class="col-sm-7"><?php echo $displayValue($item['created_at']); ?></dd>
                                    <dt class="col-sm-5">Updated</dt><dd class="col-sm-7"><?php echo $displayValue($item['updated_at']); ?></dd>
                                </dl>
                            </section>
                        </div>

                        <h6 class="text-uppercase text-muted">Description</h6>
                        <p class="mb-0"><?php echo nl2br($displayValue($item['description'])); ?></p>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
