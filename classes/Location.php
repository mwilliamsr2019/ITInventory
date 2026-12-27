<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db_connect.php';

class Location {
    public static function normalize($name): string {
        if (!is_string($name) || !preg_match('//u', $name)) {
            throw new InvalidArgumentException('Location must be a valid UTF-8 string.');
        }
        $name = trim($name);
        if ($name === '' || preg_match('/[\x00-\x1f\x7f]/', $name) || preg_match_all('/./us', $name) > 100) {
            throw new InvalidArgumentException('Location is required and must be at most 100 characters.');
        }
        return $name;
    }

    public static function resolve($name, ?int $allowedInactiveId = null): int {
        $name = self::normalize($name);
        $db = Database::getInstance();
        $stmt = $db->prepare('INSERT INTO locations (name) VALUES (?) ON DUPLICATE KEY UPDATE id = LAST_INSERT_ID(id)');
        $stmt->execute([$name]);
        $id = (int)$db->lastInsertId();
        $stmt = $db->prepare('SELECT id, is_active FROM locations WHERE id = ?');
        $stmt->execute([$id]);
        $location = $stmt->fetch();
        if (!$location || (!(int)$location['is_active'] && $id !== $allowedInactiveId)) {
            throw new InvalidArgumentException('The selected location is inactive.');
        }
        return $id;
    }
}
