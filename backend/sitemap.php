<?php

require_once __DIR__ . '/cms-storage.php';
require_once __DIR__ . '/cms-pages.php';

header('Content-Type: application/xml; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-cache, no-store, must-revalidate');

function cms_sitemap_entry_url($record, $slug)
{
    $canonical = trim((string) ($record['canonicalUrl'] ?? ''));
    $url = $canonical !== '' ? $canonical : cms_site_page_url($slug);
    if (filter_var($url, FILTER_VALIDATE_URL) === false
        || !preg_match('/\Ahttps?:\/\//i', $url)
        || stripos($url, cms_site_origin() . '/') !== 0) {
        return '';
    }
    return $url;
}

function cms_sitemap_xml_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8');
}

try {
    cms_ensure_static_catalog();
    $pages = cms_ensure_static_pages();
    $products = cms_read_collection('products');
    $categories = cms_read_collection('categories');
    $entries = [];
    $seenUrls = [];

    $addEntry = function ($record, $slug) use (&$entries, &$seenUrls) {
        $url = cms_sitemap_entry_url($record, $slug);
        if ($url === '' || isset($seenUrls[$url])) {
            return;
        }
        $seenUrls[$url] = true;
        $timestamp = strtotime((string) ($record['updatedAt'] ?? ''));
        $entries[] = [
            'url' => $url,
            'lastmod' => $timestamp === false ? '' : gmdate('c', $timestamp),
        ];
    };

    foreach ($pages as $page) {
        if (($page['deleted'] ?? '0') !== '1' && ($page['status'] ?? '') === 'published'
            && ($page['robots'] ?? 'index') !== 'noindex') {
            $addEntry($page, (string) ($page['slug'] ?? ''));
        }
    }

    foreach ($products as $product) {
        if (($product['status'] ?? '') === 'published'
            && ($product['robots'] ?? 'index') !== 'noindex') {
            $addEntry($product, (string) ($product['slug'] ?? ''));
        }
    }

    foreach ($categories as $category) {
        if (($category['status'] ?? '') !== 'published'
            || ($category['robots'] ?? 'index') === 'noindex') {
            continue;
        }
        $hasPublishedPage = false;
        foreach ($pages as $page) {
            if (($page['deleted'] ?? '0') !== '1'
                && ($page['status'] ?? '') === 'published'
                && ($page['slug'] ?? '') === ($category['slug'] ?? '')) {
                $hasPublishedPage = true;
                break;
            }
        }
        if (!$hasPublishedPage) {
            $addEntry($category, (string) ($category['slug'] ?? ''));
        }
    }

    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach ($entries as $entry) {
        $xml .= '<url><loc>' . cms_sitemap_xml_escape($entry['url']) . '</loc>';
        if ($entry['lastmod'] !== '') {
            $xml .= '<lastmod>' . cms_sitemap_xml_escape($entry['lastmod']) . '</lastmod>';
        }
        $xml .= '</url>';
    }
    $xml .= '</urlset>';
    echo $xml;
} catch (Throwable $error) {
    error_log('[Danfrost CMS] Sitemap generation failed: ' . $error->getMessage());
    http_response_code(500);
    echo '<?xml version="1.0" encoding="UTF-8"?><error>Sitemap generation failed.</error>';
}
