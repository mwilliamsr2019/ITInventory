<?php
declare(strict_types=1);

if (getenv('IT_INVENTORY_INGEST_TEST') !== '1') {
    fwrite(STDERR, "Run only against an isolated test database with IT_INVENTORY_INGEST_TEST=1.\n");
    exit(1);
}
require_once __DIR__ . '/../classes/Inventory.php';

function assertLocation(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$suffix = bin2hex(random_bytes(6));
$actor = 0;
try {
    $stmt = $db->prepare("INSERT INTO users (username, password_hash, email, first_name, last_name) VALUES (?, '', ?, 'Test', 'Location')");
    $stmt->execute(['location-' . $suffix, 'location-' . $suffix . '@example.invalid']);
    $actor = (int)$db->lastInsertId();
    $_SESSION['user_id'] = $actor;
    $inventory = new Inventory();
    $name = 'Test Lab ' . $suffix;
    $data = [
        'make' => 'Dell', 'model' => 'Test', 'serial_number' => 'loc-' . $suffix,
        'asset_tag' => '', 'property_number' => '', 'use_case' => 'Desktop',
        'location_id' => 0, 'location_name' => '  ' . $name . '  ', 'site' => 'Gaithersburg'
    ];
    $first = $inventory->addItem($data);
    assertLocation($first['success'], 'New location item failed');
    $item = $inventory->getItemById($first['id']);
    assertLocation($item['location_name'] === $name, 'Location was not trimmed');
    $second = $inventory->addItem(array_merge($data, [
        'serial_number' => 'loc-two-' . $suffix, 'location_name' => strtolower($name)
    ]));
    assertLocation($second['success'], 'Case-insensitive reuse failed');
    $secondItem = $inventory->getItemById($second['id']);
    assertLocation($item['location_id'] === $secondItem['location_id'], 'Case variant created a duplicate');

    $invalidName = 'Unused ' . $suffix;
    $invalid = $inventory->addItem(array_merge($data, ['model' => '', 'location_name' => $invalidName]));
    assertLocation(!$invalid['success'], 'Invalid item was accepted');
    $stmt = $db->prepare('SELECT COUNT(*) FROM locations WHERE name = ?');
    $stmt->execute([$invalidName]);
    assertLocation((int)$stmt->fetchColumn() === 0, 'Invalid item created a location');

    $other = 'Other Lab ' . $suffix;
    $updated = $inventory->updateItem($first['id'], array_merge($data, ['location_name' => $other]));
    assertLocation($updated['success'], 'Edit with a new location failed');
    $item = $inventory->getItemById($first['id']);
    assertLocation($item['location_name'] === $other, 'New edit location not saved');
    $stmt = $db->prepare('UPDATE locations SET is_active = 0 WHERE id = ?');
    $stmt->execute([$item['location_id']]);
    $updated = $inventory->updateItem($first['id'], array_merge($data, ['location_name' => strtolower($other)]));
    assertLocation($updated['success'], 'Existing inactive location could not be preserved');
    $rejected = $inventory->addItem(array_merge($data, [
        'serial_number' => 'loc-three-' . $suffix, 'location_name' => $other
    ]));
    assertLocation(!$rejected['success'], 'Inactive location was accepted for a new item');
    echo "Location management integration tests passed.\n";
} finally {
    if ($actor) {
        $stmt = $pdo->prepare('DELETE FROM audit_log WHERE user_id = ?');
        $stmt->execute([$actor]);
        $stmt = $pdo->prepare('DELETE FROM inventory_items WHERE created_by = ?');
        $stmt->execute([$actor]);
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$actor]);
        $stmt = $pdo->prepare('DELETE FROM locations WHERE name IN (?, ?)');
        $stmt->execute(['Test Lab ' . $suffix, 'Other Lab ' . $suffix]);
    }
}
