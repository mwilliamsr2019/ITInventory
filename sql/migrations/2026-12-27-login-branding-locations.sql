-- Back up the database first. Resolve case-insensitive duplicate location names
-- before applying this migration if the ALTER reports a duplicate-key error.
ALTER TABLE locations MODIFY name VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL;

CREATE TABLE IF NOT EXISTS login_branding (
    id TINYINT UNSIGNED PRIMARY KEY,
    banner_text TEXT NOT NULL,
    image_data MEDIUMBLOB NULL,
    image_mime VARCHAR(32) NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

UPDATE locations old_location
LEFT JOIN locations new_location ON new_location.name = 'Remote Office'
SET old_location.name = 'Remote Office'
WHERE old_location.name = 'Remote Office 1' AND new_location.id IS NULL;

INSERT INTO locations (name, description) VALUES ('Remote Office', 'Remote office location')
ON DUPLICATE KEY UPDATE name = 'Remote Office';

UPDATE inventory_items i
JOIN locations old_location ON old_location.id = i.location_id AND old_location.name = 'Remote Office 1'
JOIN locations new_location ON new_location.name = 'Remote Office'
SET i.location_id = new_location.id;

DELETE FROM locations WHERE name = 'Remote Office 1';

UPDATE locations SET is_active = 0 WHERE name = 'Remote Office 2';
DELETE l FROM locations l
LEFT JOIN inventory_items i ON i.location_id = l.id
WHERE l.name = 'Remote Office 2' AND i.id IS NULL;
