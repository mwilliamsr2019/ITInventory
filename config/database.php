<?php
// Database configuration. Values may be overridden with environment variables.
if (!defined('DB_HOST')) define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
if (!defined('DB_NAME')) define('DB_NAME', getenv('DB_NAME') ?: 'it_inventory');
if (!defined('DB_USER')) define('DB_USER', getenv('DB_USER') ?: 'inventory_user');
if (!defined('DB_PASS')) define('DB_PASS', getenv('DB_PASS') ?: '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', getenv('DB_CHARSET') ?: 'utf8mb4');

// SSSD/LDAP configuration (optional)
if (!defined('LDAP_ENABLED')) define('LDAP_ENABLED', filter_var(getenv('LDAP_ENABLED') ?: false, FILTER_VALIDATE_BOOLEAN));
if (!defined('LDAP_HOST')) define('LDAP_HOST', getenv('LDAP_HOST') ?: 'ldap://localhost');
if (!defined('LDAP_PORT')) define('LDAP_PORT', (int)(getenv('LDAP_PORT') ?: 389));
if (!defined('LDAP_BASE_DN')) define('LDAP_BASE_DN', getenv('LDAP_BASE_DN') ?: '');
if (!defined('LDAP_BIND_DN')) define('LDAP_BIND_DN', getenv('LDAP_BIND_DN') ?: '');
if (!defined('LDAP_BIND_PASS')) define('LDAP_BIND_PASS', getenv('LDAP_BIND_PASS') ?: '');

// Session configuration
if (!defined('SESSION_TIMEOUT')) define('SESSION_TIMEOUT', 3600);
if (!defined('PASSWORD_MIN_LENGTH')) define('PASSWORD_MIN_LENGTH', 8);

// Application settings
if (!defined('APP_NAME')) define('APP_NAME', 'IT Inventory Management System');
if (!defined('APP_VERSION')) define('APP_VERSION', '1.0.0');
if (!defined('UPLOAD_MAX_SIZE')) define('UPLOAD_MAX_SIZE', 10 * 1024 * 1024);
if (!defined('CSV_MAX_ROWS')) define('CSV_MAX_ROWS', 10000);

// Security settings
if (!defined('CSRF_TOKEN_NAME')) define('CSRF_TOKEN_NAME', 'csrf_token');
if (!defined('MAX_LOGIN_ATTEMPTS')) define('MAX_LOGIN_ATTEMPTS', 5);
if (!defined('LOCKOUT_DURATION')) define('LOCKOUT_DURATION', 900);
?>