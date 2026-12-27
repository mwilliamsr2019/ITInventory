<?php
require_once __DIR__ . '/classes/LoginBranding.php';

header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; sandbox");
header('Cache-Control: no-store');
try {
    $image = LoginBranding::image();
    if (!$image) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $image['image_mime']);
    echo $image['image_data'];
} catch (Throwable $e) {
    error_log('Unable to load login branding image.');
    http_response_code(404);
}
