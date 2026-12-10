<?php

require_once __DIR__ . '/../backend/cms-storage.php';

$route = isset($_GET['route']) ? (string) $_GET['route'] : '';
$routes = [
    'admin' => __DIR__ . '/../admin/index.php',
    'admin-api' => __DIR__ . '/../backend/admin-api.php',
    'public-page' => __DIR__ . '/../backend/public-page.php',
    'page-editor-styles' => __DIR__ . '/../backend/page-editor-styles.php',
    'sitemap' => __DIR__ . '/../backend/sitemap.php',
    'send' => __DIR__ . '/../backend/send.php',
    'send-email' => __DIR__ . '/../backend/send-email.php',
    'send-otp' => __DIR__ . '/../backend/send-otp.php',
];

if ($route === 'css') {
    $relative = isset($_GET['path']) ? str_replace('\\', '/', (string) $_GET['path']) : '';
    if (!preg_match('~\A(?:frontend/)?assets/css/[A-Za-z0-9._/-]+\.css\z~i', $relative)
        || preg_match('~(?:\A|/)\.\.(?:/|\z)~', $relative)) {
        http_response_code(404);
        exit;
    }
    $relative = preg_replace('~\Afrontend/~i', '', $relative);
    $cssPath = realpath(__DIR__ . '/../frontend/' . $relative);
    $cssRoot = realpath(__DIR__ . '/../frontend/assets/css');
    if ($cssPath === false || $cssRoot === false
        || strpos($cssPath, $cssRoot . DIRECTORY_SEPARATOR) !== 0 || !is_file($cssPath)) {
        http_response_code(404);
        exit;
    }
    require_once __DIR__ . '/../backend/cms-media.php';
    $contents = file_get_contents($cssPath);
    if (!is_string($contents)) {
        http_response_code(500);
        exit;
    }
    header('Content-Type: text/css; charset=utf-8');
    header('Cache-Control: no-store');
    echo cms_media_apply_storage_replacements($contents);
    exit;
}

if (!isset($routes[$route])) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found.';
    exit;
}

require $routes[$route];
