ALTER TABLE directory_config
    ADD COLUMN IF NOT EXISTS admin_group_dn VARCHAR(1024) NOT NULL DEFAULT '',
    ADD COLUMN IF NOT EXISTS viewer_group_dn VARCHAR(1024) NOT NULL DEFAULT '';

ALTER TABLE users
    MODIFY COLUMN role ENUM('admin', 'manager', 'user', 'viewer') DEFAULT 'user';
