<?php
require_once __DIR__ . '/../backend/cms-storage.php';
$route = (string)($_GET['route'] ?? '');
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
    $path = (string)($_GET['path'] ?? '');
    if (!preg_match('~\A(?:frontend/)?assets/css/[A-Za-z0-9._/-]+\.css\z~i', $path) || strpos($path, '..') !== false) { http_response_code(404); exit; }
    $path = preg_replace('~\Afrontend/~i', '', $path);
    $file = realpath(__DIR__ . '/../frontend/' . $path);
    $root = realpath(__DIR__ . '/../frontend/assets/css');
    if (!$file || !$root || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) { http_response_code(404); exit; }
    require_once __DIR__ . '/../backend/cms-media.php';
    header('Content-Type: text/css; charset=utf-8'); header('Cache-Control: no-store');
    echo cms_media_apply_storage_replacements((string)file_get_contents($file)); exit;
}
if (!isset($routes[$route])) { http_response_code(404); exit('Not found.'); }
require $routes[$route];
