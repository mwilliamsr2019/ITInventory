<?php
// Basic functionality test script for IT Inventory Management System
require_once __DIR__ . '/includes/session.php';

require_once 'config/database.php';
require_once 'includes/db_connect.php';
require_once 'includes/functions.php';
require_once 'classes/User.php';
require_once 'classes/Inventory.php';
require_once 'classes/AssetIngestion.php';
require_once 'classes/OktaConfig.php';
if (file_exists(__DIR__ . '/vendor/autoload.php')) {
    require_once __DIR__ . '/vendor/autoload.php';
}

echo "IT Inventory Management System - Functionality Test\n";
echo "===================================================\n\n";

$testsPassed = 0;
$testsTotal = 0;

function test($description, $condition) {
    global $testsPassed, $testsTotal;
    $testsTotal++;
    
    if ($condition) {
        echo "✓ $description\n";
        $testsPassed++;
    } else {
        echo "✗ $description\n";
    }
}

function testException($description, $callback) {
    global $testsPassed, $testsTotal;
    $testsTotal++;
    
    try {
        $callback();
        echo "✗ $description (Expected exception)\n";
    } catch (Exception $e) {
        echo "✓ $description (Exception caught as expected)\n";
        $testsPassed++;
    }
}

// Test 1: Database Connection
echo "1. Database Connection Tests\n";
echo "----------------------------\n";
try {
    $db = Database::getInstance();
    test("Database connection established", $db->getConnection() instanceof PDO);
    
    $stmt = $db->prepare("SELECT 1");
    $result = $stmt->execute();
    test("Database query execution", $result === true);
} catch (Exception $e) {
    test("Database connection", false);
    echo "Error: " . $e->getMessage() . "\n";
}
echo "\n";

// Test 2: Configuration Constants
echo "2. Configuration Tests\n";
echo "----------------------\n";
test("Database host configured", defined('DB_HOST') && !empty(DB_HOST));
test("Database name configured", defined('DB_NAME') && !empty(DB_NAME));
test("Session timeout configured", defined('SESSION_TIMEOUT') && SESSION_TIMEOUT > 0);
test("Password minimum length configured", defined('PASSWORD_MIN_LENGTH') && PASSWORD_MIN_LENGTH > 0);
test("Okta sign-in configuration flag defined", defined('OKTA_ENABLED'));
test("Okta configuration class exists", class_exists('OktaConfig'));
test("Okta config enabled check exists", method_exists('OktaConfig', 'isEnabled'));
test("Okta config save method exists", method_exists('OktaConfig', 'save'));
test("Okta OIDC client dependency is installed", class_exists('Jumbojett\\OpenIDConnectClient'));
if (function_exists('ldap_explode_dn')) {
    $normalizeDirectorySettings = new ReflectionMethod(DirectoryConfig::class, 'normalize');
    $mapping = [
        'admin_group_dn' => 'cn=divAdmins,ou=771,dc=example,dc=com',
        'viewer_group_dn' => 'cn=771Users,ou=771,dc=example,dc=com'
    ];
    $normalized = $normalizeDirectorySettings->invoke(null, $mapping);
    test("Directory group mappings are retained", $normalized['admin_group_dn'] === $mapping['admin_group_dn'] && $normalized['viewer_group_dn'] === $mapping['viewer_group_dn']);
    testException("Partial directory group mapping is rejected", fn() => $normalizeDirectorySettings->invoke(null, ['admin_group_dn' => $mapping['admin_group_dn']]));
    testException("Invalid directory group DN is rejected", fn() => $normalizeDirectorySettings->invoke(null, ['admin_group_dn' => 'invalid', 'viewer_group_dn' => $mapping['viewer_group_dn']]));
    testException("Identical directory groups are rejected", fn() => $normalizeDirectorySettings->invoke(null, ['admin_group_dn' => $mapping['admin_group_dn'], 'viewer_group_dn' => strtoupper($mapping['admin_group_dn'])]));
}
echo "\n";

// Test 3: Utility Functions
echo "3. Utility Function Tests\n";
echo "-------------------------\n";
test("sanitizeInput function exists", function_exists('sanitizeInput'));
test("validateEmail function exists", function_exists('validateEmail'));
test("generateCSRFToken function exists", function_exists('generateCSRFToken'));
test("arrayToCsv function exists", function_exists('arrayToCsv'));
test("HTTP-only session cookies", session_get_cookie_params()['httponly'] === true);
test("SameSite=Lax session cookies", session_get_cookie_params()['samesite'] === 'Lax');
test("Strict session mode enabled", ini_get('session.use_strict_mode') === '1');

// Test sanitizeInput
$testInput = '<script>alert("xss")</script>';
$sanitized = sanitizeInput($testInput);
test("Input sanitization", $sanitized !== $testInput && strpos($sanitized, '<') === false);

// Test email validation
test("Valid email validation", validateEmail('test@example.com'));
test("Invalid email rejection", !validateEmail('invalid-email'));

// Test CSV generation
$testData = [['Name' => 'Test', 'Value' => '123']];
$csv = arrayToCsv($testData);
test("CSV generation", strpos($csv, 'Name,Value') !== false);
$formulaCsv = arrayToCsv([[
    'Formula' => '=1+1',
    'Whitespace formula' => " \t@SUM(1,1)",
    'Negative number' => '-12.50'
]]);
$formulaRow = str_getcsv(explode("\n", trim($formulaCsv))[1] ?? '');
test("CSV formula cells are neutralized", ($formulaRow[0] ?? null) === "'=1+1" && ($formulaRow[1] ?? null) === "' \t@SUM(1,1)");
test("Negative numeric CSV values remain numeric", ($formulaRow[2] ?? null) === '-12.50');
echo "\n";

// Test 4: User Class
echo "4. User Class Tests\n";
echo "-------------------\n";
test("User class exists", class_exists('User'));
test("User authentication method exists", method_exists('User', 'authenticate'));
test("Okta authentication method exists", method_exists('User', 'authenticateOkta'));
test("User logout method exists", method_exists('User', 'logout'));
test("isLoggedIn method exists", method_exists('User', 'isLoggedIn'));
echo "\n";

// Test 5: Inventory Class
echo "5. Inventory Class Tests\n";
echo "------------------------\n";
test("Inventory class exists", class_exists('Inventory'));
test("addItem method exists", method_exists('Inventory', 'addItem'));
test("searchItems method exists", method_exists('Inventory', 'searchItems'));
test("importFromCsv method exists", method_exists('Inventory', 'importFromCsv'));
test("getItemsForCsv method exists", method_exists('Inventory', 'getItemsForCsv'));
$csvBooleanParser = new ReflectionMethod(Inventory::class, 'parseCsvBoolean');
test("CSV on-site value '1' is imported as true", $csvBooleanParser->invoke(null, '1') === true);
test("CSV on-site value '0' is imported as false", $csvBooleanParser->invoke(null, '0') === false);
test("CSV on-site value 'yes' is imported as true", $csvBooleanParser->invoke(null, 'yes') === true);
test("CSV on-site value 'no' is imported as false", $csvBooleanParser->invoke(null, 'no') === false);
$assetReport = [
    'manufacturer' => 'Dell', 'type' => 'Desktop', 'serial_number' => 'SER-1',
    'asset_tag' => 'Not Specified', 'model' => 'Dell', 'use_case' => 'Desktop',
    'location' => 'BLDG/225', 'site' => 'Gaithersburg'
];
$validatedReport = AssetIngestion::validate($assetReport);
test("Firmware placeholder identifiers are ignored", $validatedReport['asset_tag'] === '' && $validatedReport['serial_number'] === 'SER-1');
testException("Reports without usable identifiers are rejected", fn() => AssetIngestion::validate(array_merge($assetReport, ['serial_number' => 'Unknown'])));
testException("Invalid ingestion use cases are rejected", fn() => AssetIngestion::validate(array_merge($assetReport, ['use_case' => 'Invalid'])));
testException("Non-string ingestion fields are rejected", fn() => AssetIngestion::validate(array_merge($assetReport, ['serial_number' => ['SER-1']])));
try {
    $inventory = new Inventory();
    foreach (['771', '775', '776', ''] as $division) {
        $result = $inventory->addItem(['division' => $division]);
        test("Division '$division' is accepted by validation", !isset($result['errors']['division']));
    }
    foreach (['999', ['771']] as $division) {
        $result = $inventory->addItem(['division' => $division]);
        test("Invalid division is rejected", isset($result['errors']['division']));
    }
} catch (Exception $e) {
    test("Division validation", false);
    echo "Error: " . $e->getMessage() . "\n";
}
echo "\n";

// Test 6: Database Schema
echo "6. Database Schema Tests\n";
echo "------------------------\n";
try {
    $db = Database::getInstance();
    
    // Check if tables exist
    $tables = ['users', 'groups', 'user_groups', 'locations', 'inventory_items', 'audit_log', 'user_sessions'];
    foreach ($tables as $table) {
        $existingTables = $db->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
        test("Table '$table' exists", in_array($table, $existingTables, true));
    }
    
    $schema = file_get_contents(__DIR__ . '/sql/schema.sql');
    test("Schema does not seed a public default administrator", $schema !== false && strpos($schema, 'INSERT INTO users') === false);
    
    $stmt = $db->prepare("SELECT COUNT(*) FROM locations");
    $stmt->execute();
    $locationCount = $stmt->fetchColumn();
    test("Default locations exist", $locationCount > 0);
    
    $stmt = $db->prepare("SELECT COUNT(*) FROM groups");
    $stmt->execute();
    $groupCount = $stmt->fetchColumn();
    test("Default groups exist", $groupCount > 0);
    
} catch (Exception $e) {
    test("Database schema check", false);
    echo "Error: " . $e->getMessage() . "\n";
}
echo "\n";

// Test 7: Security Features
echo "7. Security Tests\n";
echo "-----------------\n";
test("CSRF token generation", strlen(generateCSRFToken()) > 0);
test("CSRF token validation", validateCSRFToken($_SESSION[CSRF_TOKEN_NAME] ?? ''));
test("Password validation function exists", function_exists('validatePassword'));

// Test password validation
$weakPassword = '123';
$strongPassword = 'StrongP@ssw0rd!';
test("Weak password rejection", !validatePassword($weakPassword)['valid']);
test("Strong password acceptance", validatePassword($strongPassword)['valid']);
echo "\n";

// Test 8: File Structure
echo "8. File Structure Tests\n";
echo "-----------------------\n";
$requiredFiles = [
    'config/database.php',
    'includes/db_connect.php',
    'includes/functions.php',
    'includes/session.php',
    'classes/User.php',
    'classes/Inventory.php',
    'classes/DirectoryConfig.php',
    'classes/OktaConfig.php',
    'classes/OktaOIDC.php',
    'login.php',
    'okta_login.php',
    'okta_callback.php',
    'okta_settings.php',
    'view_user.php',
    'dashboard.php',
    'inventory.php',
    'add_item.php',
    'edit_item.php',
    'view_item.php',
    'import.php',
    'export.php',
    'users.php',
    'directory_settings.php',
    'profile.php',
    'logout.php',
    'setup.php',
    'sql/schema.sql',
    'sql/migrations/2026-12-20-add-okta-auth-type.sql',
    'sql/migrations/2026-12-20-add-okta-config.sql',
    'composer.json',
    'composer.lock',
    'okta_piv.md',
    'assets/css/style.css',
    'README.md'
];

foreach ($requiredFiles as $file) {
    test("File '$file' exists", file_exists($file));
}
echo "\n";

// Test 9: PHP Version and Extensions
echo "9. PHP Environment Tests\n";
echo "------------------------\n";
test("PHP version >= 8.3", PHP_VERSION_ID >= 80300);
test("PDO extension loaded", extension_loaded('pdo'));
test("PDO MySQL extension loaded", extension_loaded('pdo_mysql'));
test("cURL extension loaded", extension_loaded('curl'));
test("Sodium extension loaded", extension_loaded('sodium'));
test("JSON extension loaded", extension_loaded('json'));
test("Session extension loaded", extension_loaded('session'));
echo "\n";

// Summary
echo "Test Summary\n";
echo "============\n";
echo "Tests passed: $testsPassed/$testsTotal\n";
echo "Success rate: " . round(($testsPassed / $testsTotal) * 100, 1) . "%\n";

if ($testsPassed === $testsTotal) {
    echo "\n🎉 All tests passed! The system appears to be properly configured.\n";
    echo "\nNext steps:\n";
    echo "1. Run 'php setup.php' from the CLI to provision the first administrator\n";
    echo "2. Configure your web server to point to this directory\n";
    echo "3. Access the application at https://your-domain/login.php\n";
} else {
    echo "\n⚠️  Some tests failed. Please review the errors above.\n";
    echo "Common issues:\n";
    echo "- Database connection: Check the environment variables or protected environment file\n";
    echo "- Missing files: Ensure all files were uploaded correctly\n";
    echo "- PHP extensions: Install required PHP extensions\n";
    echo "- Database schema: Import sql/schema.sql before provisioning the first administrator\n";
}
?>