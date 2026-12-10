<?php

require_once __DIR__ . '/cms-storage.php';
require_once __DIR__ . '/cms-pages.php';
require_once __DIR__ . '/cms-media.php';

header('Content-Type: text/html; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$slug = isset($_GET['slug']) ? (string) $_GET['slug'] : '';
if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/i', $slug)) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}

$preview = isset($_GET['preview']) && $_GET['preview'] === '1';
$previewType = $preview && isset($_GET['type']) ? (string) $_GET['type'] : '';
if ($previewType !== '' && !in_array($previewType, ['page', 'product', 'category'], true)) {
    http_response_code(404);
    echo 'Page not found.';
    exit;
}
if ($preview) {
    $isHttps = getenv('VERCEL') === '1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Strict',
        'path' => '/',
    ]);
    cms_start_session();
    if (!isset($_SESSION['cms_user']) || !is_array($_SESSION['cms_user'])) {
        http_response_code(403);
        echo 'Sign in to preview this page.';
        exit;
    }
}

try {
    $catalogImport = cms_ensure_static_catalog();
    $page = null;
    foreach (cms_ensure_static_pages() as $candidate) {
        if (($candidate['slug'] ?? '') === $slug && ($candidate['deleted'] ?? '0') !== '1') {
            $page = $candidate;
            break;
        }
    }

    $products = cms_read_collection('products');
    $categories = cms_read_collection('categories');
    if ($previewType !== 'product' && $previewType !== 'category'
        && $page !== null && ($preview || ($page['status'] ?? '') === 'published')) {
        if ($preview) {
            header('Cache-Control: no-store, private');
        }
        echo cms_media_apply_storage_replacements(cms_render_page(
            $page,
            $preview,
            $products,
            $categories,
            $catalogImport['sourcePageSlugs'] ?? []
        ));
        exit;
    }

    foreach ($products as $product) {
        $productIsPreviewable = $previewType === 'product'
            ? $preview
            : ($previewType === '' && ($product['status'] ?? '') === 'published');
        if ($previewType !== 'category' && $productIsPreviewable
            && ($product['slug'] ?? '') === $slug) {
            if ($preview) {
                header('Cache-Control: no-store, private');
            }
            echo cms_media_apply_storage_replacements(cms_render_product_page($product, $categories, $preview));
            exit;
        }
    }

    $category = null;
    foreach ($categories as $candidate) {
        if (($candidate['slug'] ?? '') === $slug
            && (($candidate['status'] ?? '') === 'published'
                || $preview && $previewType === 'category')) {
            $category = $candidate;
            break;
        }
    }
    $pageIsUnpublished = $page === null || ($page['status'] ?? '') !== 'published';
    $categoryIsPreviewable = $previewType === 'category'
        ? $preview
        : ($previewType === '' && ($category['status'] ?? '') === 'published' && $pageIsUnpublished);
    if ($category !== null && $categoryIsPreviewable) {
        if ($preview) {
            header('Cache-Control: no-store, private');
        }
        echo cms_media_apply_storage_replacements(cms_render_category_page($category, $products, $categories, $preview));
        exit;
    }

    if (!$preview) {
        foreach (cms_read_collection('redirects') as $redirect) {
            if (($redirect['fromSlug'] ?? '') === $slug
                && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', (string) ($redirect['toSlug'] ?? ''))
                && ($redirect['toSlug'] ?? '') !== $slug) {
                header('Location: ' . cms_site_page_url($redirect['toSlug']), true, 301);
                exit;
            }
        }
    }

    http_response_code(404);
    echo 'Page not found.';
} catch (Throwable $error) {
    error_log('[Danfrost CMS] ' . $error->getMessage());
    http_response_code(500);
    echo 'The page could not be displayed.';
}
