CREATE TABLE IF NOT EXISTS authentication_audit_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    action ENUM('login', 'logout', 'password_change') NOT NULL,
    outcome ENUM('success', 'failure') NOT NULL,
    identifier VARCHAR(255) NOT NULL,
    user_id INT NULL,
    auth_type VARCHAR(32) NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent TEXT NOT NULL,
    timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_auth_audit_user (user_id),
    INDEX idx_auth_audit_timestamp (timestamp)
);

UPDATE audit_log
SET old_values = JSON_REMOVE(old_values, '$.password_hash'),
    new_values = JSON_REMOVE(new_values, '$.password_hash')
WHERE table_name = 'users'
  AND (JSON_CONTAINS_PATH(old_values, 'one', '$.password_hash')
       OR JSON_CONTAINS_PATH(new_values, 'one', '$.password_hash'));
