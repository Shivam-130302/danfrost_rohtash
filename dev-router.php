<?php

$projectRoot = __DIR__;
$frontendRoot = realpath($projectRoot . '/frontend');
$path = rawurldecode(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');

if ($path === '/index.html') {
    header('Location: /', true, 301);
    exit;
}

if (preg_match('#^/frontend/([^/]+)\.html$#i', $path, $match)
    && !in_array(strtolower($match[1]), ['header', 'footer', 'cms-page-template'], true)) {
    header('Location: /' . rawurlencode(pathinfo($match[1], PATHINFO_FILENAME)), true, 301);
    exit;
}

if (preg_match('#^/([^/.]+)\.html$#i', $path, $match)) {
    $slug = strtolower($match[1]);
    header('Location: ' . ($slug === 'index' ? '/' : '/' . rawurlencode($slug)), true, 301);
    exit;
}

if ($path === '/sitemap.xml') {
    require $projectRoot . '/backend/sitemap.php';
    return true;
}

if (preg_match('#^/(assets|images|uploads)/(.*)$#', $path, $match)) {
    if ($frontendRoot === false) {
        http_response_code(404);
        exit;
    }
    $assetPath = realpath($frontendRoot . DIRECTORY_SEPARATOR . $match[1] . DIRECTORY_SEPARATOR . $match[2]);
    if ($assetPath === false
        || strpos($assetPath, $frontendRoot . DIRECTORY_SEPARATOR) !== 0
        || !is_file($assetPath)) {
        http_response_code(404);
        exit;
    }
    $assetTypes = [
        'css' => 'text/css; charset=utf-8',
        'js' => 'application/javascript; charset=utf-8',
        'mjs' => 'application/javascript; charset=utf-8',
        'svg' => 'image/svg+xml',
        'html' => 'text/html; charset=utf-8',
        'json' => 'application/json; charset=utf-8',
        'xml' => 'application/xml; charset=utf-8',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
        'ico' => 'image/x-icon',
        'woff' => 'font/woff',
        'woff2' => 'font/woff2',
        'ttf' => 'font/ttf',
        'otf' => 'font/otf',
    ];
    $extension = strtolower(pathinfo($assetPath, PATHINFO_EXTENSION));
    header('Content-Type: ' . ($assetTypes[$extension] ?? (mime_content_type($assetPath) ?: 'application/octet-stream')));
    header('X-Content-Type-Options: nosniff');
    readfile($assetPath);
    return true;
}

if ($path === '/') {
    $_GET['slug'] = 'index';
    require $projectRoot . '/backend/public-page.php';
    return true;
}

if (preg_match('#^/([^/.]+)$#', $path, $match)) {
    $_GET['slug'] = strtolower($match[1]);
    require $projectRoot . '/backend/public-page.php';
    return true;
}

return false;
