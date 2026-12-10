<?php

require_once __DIR__ . '/cms-storage.php';
require_once __DIR__ . '/cms-pages.php';

header('Content-Type: text/css; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$isHttps = getenv('VERCEL') === '1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Strict',
    'path' => '/',
]);
cms_start_session();

if (!isset($_SESSION['cms_user']) || !is_array($_SESSION['cms_user'])) {
    http_response_code(401);
    exit;
}

$sourceFile = isset($_GET['sourceFile']) && is_string($_GET['sourceFile'])
    ? $_GET['sourceFile']
    : '';
$document = cms_page_source_document($sourceFile);
if ($document === null) {
    http_response_code(404);
    exit;
}

foreach ($document->getElementsByTagName('style') as $style) {
    $css = trim($style->textContent);
    if ($css !== '') {
        echo $css . "\n";
    }
}
