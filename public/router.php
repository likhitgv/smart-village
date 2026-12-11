<?php
/**
 * Router for the PHP built-in web server.
 * Serves static files directly and routes everything else through the API.
 */

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$file = __DIR__ . $path;

if ($path !== '/' && is_file($file) && !str_ends_with($file, '.php')) {
    return false; // let the built-in server serve the static file
}

if (preg_match('#^/api/#', $path)) {
    $target = dirname(__DIR__) . $path;
    if (is_file($target)) {
        require $target;
        return true;
    }
    http_response_code(404);
    header('Content-Type: application/json');
    echo json_encode(['ok' => false, 'error' => 'Unknown API endpoint.']);
    return true;
}

// Friendly URLs: /report -> /report.html
$page = rtrim($path, '/') ?: '/';
$html = __DIR__ . ($page === '/' ? '/index.html' : $page . '.html');
if (is_file($html)) {
    readfile($html);
    return true;
}

http_response_code(404);
header('Content-Type: text/html; charset=utf-8');
echo '<!doctype html><meta charset="utf-8"><title>Not found</title>'
   . '<p style="font-family:sans-serif;padding:2rem">Page not found. '
   . '<a href="/index.html">Back to Smart Village</a>.</p>';
return true;
