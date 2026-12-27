<?php
declare(strict_types=1);

if (getenv('IT_INVENTORY_INGEST_TEST') !== '1') {
    fwrite(STDERR, "Run only against an isolated test database with IT_INVENTORY_INGEST_TEST=1.\n");
    exit(1);
}
require_once __DIR__ . '/../classes/AssetIngestion.php';
require_once __DIR__ . '/../classes/Inventory.php';

function assertIngestion(bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$db = Database::getInstance();
$pdo = $db->getConnection();
$suffix = bin2hex(random_bytes(6));
$location = 'ingest-test-' . $suffix;
$actorId = 0;
try {
    $stmt = $db->prepare("INSERT INTO users (username, password_hash, email, first_name, last_name) VALUES (?, '', ?, 'Test', 'Agent')");
    $stmt->execute(['ingest-' . $suffix, 'ingest-' . $suffix . '@example.invalid']);
    $actorId = (int)$db->lastInsertId();
    $data = [
        'manufacturer' => 'Dell', 'type' => 'Desktop', 'serial_number' => 'serial-' . $suffix,
        'asset_tag' => 'tag-' . $suffix, 'model' => 'Dell', 'use_case' => 'Desktop',
        'location' => $location, 'site' => 'Gaithersburg'
    ];
    $created = AssetIngestion::ingest($data, $actorId);
    assertIngestion($created['result'] === 'created', 'Create failed');
    $stmt = $db->prepare('SELECT make, model, property_number FROM inventory_items WHERE id = ?');
    $stmt->execute([$created['id']]);
    assertIngestion($stmt->fetch()['property_number'] === $data['asset_tag'], 'Dell asset tag was not copied on creation');
    $updated = AssetIngestion::ingest(array_merge($data, ['manufacturer' => 'Updated', 'model' => 'Ignored']), $actorId);
    assertIngestion($updated['id'] === $created['id'] && $updated['result'] === 'updated', 'Duplicate was not updated');
    $stmt->execute([$created['id']]);
    $item = $stmt->fetch();
    assertIngestion($item['make'] === 'Updated' && $item['model'] === 'Dell' && $item['property_number'] === $data['asset_tag'], 'Update changed managed fields');
    $updated = AssetIngestion::ingest(array_merge($data, ['manufacturer' => 'Dell Inc.', 'product_name' => 'OptiPlex 7090']), $actorId);
    $stmt->execute([$created['id']]);
    $item = $stmt->fetch();
    assertIngestion($updated['id'] === $created['id'] && $item['make'] === 'Dell Inc.' && $item['model'] === 'OptiPlex 7090', 'System manufacturer or product name was not updated');
    $updated = AssetIngestion::ingest(array_merge($data, ['product_name' => 'Default string']), $actorId);
    $stmt->execute([$created['id']]);
    assertIngestion($stmt->fetch()['model'] === 'OptiPlex 7090', 'Placeholder product name overwrote model');

    $serialOnly = AssetIngestion::ingest(array_merge($data, ['serial_number' => 'other-' . $suffix, 'asset_tag' => 'Not Specified']), $actorId);
    $tagOnly = AssetIngestion::ingest(array_merge($data, ['serial_number' => 'Unknown', 'asset_tag' => 'other-' . $suffix]), $actorId);
    assertIngestion($serialOnly['id'] !== $tagOnly['id'], 'Single-identifier records collided');
    try {
        AssetIngestion::ingest(array_merge($data, ['serial_number' => 'other-' . $suffix, 'asset_tag' => 'other-' . $suffix]), $actorId);
        throw new RuntimeException('Two different matching records were merged');
    } catch (AssetConflict $expected) {
    }
    try {
        AssetIngestion::ingest(array_merge($data, ['serial_number' => 'Unknown', 'asset_tag' => 'Not Specified']), $actorId);
        throw new RuntimeException('Placeholder-only identifiers were accepted');
    } catch (InvalidArgumentException $expected) {
    }
    $stmt = $db->prepare("SELECT COUNT(*) FROM audit_log WHERE user_id = ? AND table_name = 'inventory_items'");
    $stmt->execute([$actorId]);
    assertIngestion((int)$stmt->fetchColumn() === 6, 'Successful writes were not audited');

    $setProperty = $db->prepare('UPDATE inventory_items SET property_number = ? WHERE id = ?');
    $getProperty = $db->prepare('SELECT property_number FROM inventory_items WHERE id = ?');
    foreach (['dell', 'DeLl InC', 'dElL iNc.', 'DELL TECHNOLOGIES'] as $manufacturer) {
        $setProperty->execute(['old-' . $suffix, $created['id']]);
        AssetIngestion::ingest(array_merge($data, ['manufacturer' => $manufacturer]), $actorId);
        $getProperty->execute([$created['id']]);
        assertIngestion($getProperty->fetchColumn() === $data['asset_tag'], 'Dell update did not replace property number');
    }
    $setProperty->execute(['preserved-' . $suffix, $created['id']]);
    foreach (['', null, 'Default string'] as $missingTag) {
        AssetIngestion::ingest(array_merge($data, ['asset_tag' => $missingTag]), $actorId);
        $getProperty->execute([$created['id']]);
        assertIngestion($getProperty->fetchColumn() === 'preserved-' . $suffix, 'Missing Dell tag changed property number');
    }

    $nonDellData = array_merge($data, ['manufacturer' => 'HP', 'serial_number' => 'hp-' . $suffix, 'asset_tag' => 'hp-tag-' . $suffix]);
    $nonDell = AssetIngestion::ingest($nonDellData, $actorId);
    $getProperty->execute([$nonDell['id']]);
    assertIngestion($getProperty->fetchColumn() === null, 'Non-Dell creation copied asset tag');
    $setProperty->execute(['hp-property-' . $suffix, $nonDell['id']]);
    AssetIngestion::ingest($nonDellData, $actorId);
    $getProperty->execute([$nonDell['id']]);
    assertIngestion($getProperty->fetchColumn() === 'hp-property-' . $suffix, 'Non-Dell update changed property number');
    $getProperty->execute([$serialOnly['id']]);
    assertIngestion($getProperty->fetchColumn() === null, 'Dell creation with missing tag populated property number');
    $setProperty->execute(['serial-property-' . $suffix, $serialOnly['id']]);
    AssetIngestion::ingest(array_merge($data, ['serial_number' => 'other-' . $suffix, 'asset_tag' => 'new-tag-' . $suffix]), $actorId);
    $getProperty->execute([$serialOnly['id']]);
    assertIngestion($getProperty->fetchColumn() === 'new-tag-' . $suffix, 'Newly provided Dell tag did not replace property number');
    $setProperty->execute(['hp-property-' . $suffix, $nonDell['id']]);
    AssetIngestion::ingest(array_merge($nonDellData, ['manufacturer' => 'Dellwood']), $actorId);
    $getProperty->execute([$nonDell['id']]);
    assertIngestion($getProperty->fetchColumn() === 'hp-property-' . $suffix, 'Non-Dell name matched Dell');

    $setProperty->execute(['conflict-' . $suffix, $nonDell['id']]);
    try {
        AssetIngestion::ingest(array_merge($data, ['serial_number' => 'conflict-serial-' . $suffix, 'asset_tag' => 'conflict-' . $suffix]), $actorId);
        throw new RuntimeException('Duplicate property number was accepted');
    } catch (AssetConflict $expected) {
    }
    $_SESSION['user_id'] = $actorId;
    $inventory = new Inventory();
    $item = $inventory->getItemById($tagOnly['id']);
    $item['model'] = 'Edited';
    assertIngestion($inventory->updateItem($tagOnly['id'], $item)['success'], 'Tag-only item cannot be edited');
    echo "Asset ingestion integration tests passed.\n";
} finally {
    if ($actorId) {
        $stmt = $pdo->prepare('DELETE FROM audit_log WHERE user_id = ?');
        $stmt->execute([$actorId]);
        $stmt = $pdo->prepare('DELETE FROM inventory_items WHERE created_by = ?');
        $stmt->execute([$actorId]);
        $stmt = $pdo->prepare('DELETE FROM users WHERE id = ?');
        $stmt->execute([$actorId]);
        $stmt = $pdo->prepare('DELETE FROM locations WHERE name = ?');
        $stmt->execute([$location]);
    }
}
