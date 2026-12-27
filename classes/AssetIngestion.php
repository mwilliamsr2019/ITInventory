<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/functions.php';

class AssetConflict extends RuntimeException {}

class AssetIngestion {
    private const PLACEHOLDERS = [
        'not specified', 'not applicable', 'not available', 'none', 'unknown',
        'default string', 'to be filled by o.e.m.', 'to be filled by oem',
        'system serial number', 'no asset tag', 'n/a', 'na', 'null'
    ];

    public static function validate(array $input): array {
        $limits = [
            'manufacturer' => 100, 'type' => 100, 'serial_number' => 100,
            'asset_tag' => 100, 'model' => 100, 'product_name' => 100, 'use_case' => 50,
            'location' => 100, 'site' => 50
        ];
        $data = [];
        foreach ($limits as $key => $limit) {
            $value = $input[$key] ?? '';
            if (!is_string($value) || !preg_match('//u', $value)) {
                throw new InvalidArgumentException("$key must be a UTF-8 string.");
            }
            $value = trim($value);
            if (preg_match('/[\x00-\x1f\x7f]/', $value) || preg_match_all('/./us', $value) > $limit) {
                throw new InvalidArgumentException("$key has invalid characters or is too long.");
            }
            $data[$key] = $value;
        }
        foreach (['serial_number', 'asset_tag'] as $key) {
            if (in_array(strtolower($data[$key]), self::PLACEHOLDERS, true)) {
                $data[$key] = '';
            }
            if (in_array(strtolower($data['product_name']), self::PLACEHOLDERS, true)) {
                $data['product_name'] = '';
            }
            if ($data['product_name'] !== '') {
                $data['model'] = $data['product_name'];
            }
        }
        if ($data['serial_number'] === '' && $data['asset_tag'] === '') {
            throw new InvalidArgumentException('A usable serial number or asset tag is required.');
        }
        foreach (['manufacturer', 'type', 'model', 'location'] as $key) {
            if ($data[$key] === '' || in_array(strtolower($data[$key]), self::PLACEHOLDERS, true)) {
                throw new InvalidArgumentException("$key is required and must be usable.");
            }
        }
        if (!in_array($data['use_case'], ['Desktop', 'Laptop', 'Server', 'Network Equipment', 'Storage System', 'Development'], true)) {
            throw new InvalidArgumentException('Invalid use case.');
        }
        if (!in_array($data['site'], ['Gaithersburg', 'Boulder', 'NCOE'], true)) {
            throw new InvalidArgumentException('Invalid base site.');
        }
        return $data;
    }

    public static function ingest(array $input, int $actorId): array {
        $data = self::validate($input);
        $db = Database::getInstance();
        $pdo = $db->getConnection();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            try {
                return $db->transaction(function () use ($db, $data, $actorId) {
                    $actor = $db->prepare('SELECT id FROM users WHERE id = ? AND is_active = 1');
                    $actor->execute([$actorId]);
                    if (!$actor->fetch()) {
                        throw new RuntimeException('Ingestion audit user is not active.');
                    }
                    $query = $db->prepare('SELECT * FROM inventory_items WHERE (? IS NOT NULL AND serial_number = ?) OR (? IS NOT NULL AND asset_tag = ?) FOR UPDATE');
                    $serial = $data['serial_number'] === '' ? null : $data['serial_number'];
                    $tag = $data['asset_tag'] === '' ? null : $data['asset_tag'];
                    $dell = in_array(strtolower($data['manufacturer']), ['dell', 'dell inc', 'dell inc.', 'dell technologies'], true);
                    $propertyNumber = $dell ? $tag : null;
                    if ($propertyNumber !== null) {
                        $data['property_number'] = $propertyNumber;
                    }
                    $query->execute([$serial, $serial, $tag, $tag]);
                    $matches = $query->fetchAll();
                    if (count($matches) > 1) {
                        throw new AssetConflict('Serial number and asset tag match different items.');
                    }
                    if ($matches) {
                        $item = $matches[0];
                        if ($item['status'] === 'deleted') {
                            throw new AssetConflict('A matching item is deleted; restore it before ingestion.');
                        }
                        foreach (['serial_number' => $serial, 'asset_tag' => $tag] as $field => $value) {
                            if ($value !== null && $item[$field] !== null && strcasecmp($value, $item[$field]) !== 0) {
                                throw new AssetConflict("The matching item has a different $field.");
                            }
                        }
                        $stmt = $db->prepare('UPDATE inventory_items SET make = ?, model = COALESCE(?, model), chassis_type = ?, serial_number = COALESCE(serial_number, ?), asset_tag = COALESCE(asset_tag, ?), property_number = COALESCE(?, property_number) WHERE id = ?');
                        $stmt->execute([$data['manufacturer'], $data['product_name'] !== '' ? $data['model'] : null, $data['type'], $serial, $tag, $propertyNumber, $item['id']]);
                        $id = (int)$item['id'];
                        $action = 'update';
                    } else {
                        $stmt = $db->prepare('INSERT INTO locations (name) VALUES (?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
                        $stmt->execute([$data['location']]);
                        $locationId = (int)$db->lastInsertId();
                        $stmt = $db->prepare('SELECT id FROM locations WHERE id = ? AND is_active = 1');
                        $stmt->execute([$locationId]);
                        if (!$stmt->fetch()) {
                            throw new AssetConflict('The configured location is inactive.');
                        }
                        $stmt = $db->prepare('INSERT INTO inventory_items (make, model, serial_number, property_number, asset_tag, chassis_type, use_case, location_id, site, created_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
                        $stmt->execute([$data['manufacturer'], $data['model'], $serial, $propertyNumber, $tag, $data['type'], $data['use_case'], $locationId, $data['site'], $actorId]);
                        $id = (int)$db->lastInsertId();
                        $action = 'insert';
                    }
                    if (!logAudit('inventory_items', $id, $action, $matches[0] ?? null, $data, $actorId)) {
                        throw new RuntimeException('Unable to write ingestion audit record.');
                    }
                    return ['id' => $id, 'result' => $action === 'insert' ? 'created' : 'updated'];
                });
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $code = (int)($e->errorInfo[1] ?? 0);
                if (in_array($code, [1062, 1205, 1213], true) && $attempt < 2) {
                    usleep(50000 * ($attempt + 1));
                    continue;
                }
                if ($code === 1062) {
                    throw new AssetConflict('An identifier is already in use.');
                }
                throw $e;
            }
        }
        throw new RuntimeException('Could not complete ingestion.');
    }
}
