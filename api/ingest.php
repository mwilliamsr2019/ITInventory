<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function respond(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    respond(405, ['error' => 'Method not allowed.']);
}
$token = getenv('INGEST_API_TOKEN') ?: '';
$actor = filter_var(getenv('INGEST_API_USER_ID'), FILTER_VALIDATE_INT);
if (strlen($token) < 32 || !$actor || $actor < 1) {
    respond(503, ['error' => 'Ingestion API is not configured.']);
}
$headers = function_exists('getallheaders') ? array_change_key_case(getallheaders(), CASE_LOWER) : [];
$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $headers['authorization'] ?? '';
if (!preg_match('/^Bearer ([A-Za-z0-9._~-]+)$/D', $auth, $matches) || !hash_equals($token, $matches[1])) {
    header('WWW-Authenticate: Bearer');
    respond(401, ['error' => 'Unauthorized.']);
}
if (strtolower(trim(explode(';', $_SERVER['CONTENT_TYPE'] ?? '')[0])) !== 'application/json') {
    respond(415, ['error' => 'Content-Type must be application/json.']);
}
$body = file_get_contents('php://input', false, null, 0, 16385);
if ($body === false || strlen($body) > 16384) {
    respond(413, ['error' => 'Request too large.']);
}
try {
    $input = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($input) || array_is_list($input)) {
        throw new InvalidArgumentException('Expected a JSON object.');
    }
    require_once __DIR__ . '/../classes/AssetIngestion.php';
    $result = AssetIngestion::ingest($input, $actor);
    respond($result['result'] === 'created' ? 201 : 200, $result);
} catch (JsonException | InvalidArgumentException $e) {
    respond(422, ['error' => $e->getMessage()]);
} catch (AssetConflict $e) {
    respond(409, ['error' => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('Asset ingestion failed: ' . $e->getMessage());
    respond(500, ['error' => 'Asset ingestion failed.']);
}
