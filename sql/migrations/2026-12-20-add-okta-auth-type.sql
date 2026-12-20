ALTER TABLE users
    MODIFY COLUMN auth_type ENUM('local', 'ldap', 'sssd', 'okta') DEFAULT 'local';
