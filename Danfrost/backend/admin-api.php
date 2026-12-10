<?php

require_once __DIR__ . '/cms-storage.php';
require_once __DIR__ . '/cms-pages.php';
require_once __DIR__ . '/cms-media.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$isHttps = getenv('VERCEL') === '1' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
ini_set('session.gc_maxlifetime', '1800');
session_set_cookie_params([
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Strict',
    'path' => '/',
]);
cms_start_session();

// Treat the admin session as idle after 30 minutes without an authenticated
// request. The database session handler uses gc_maxlifetime as its TTL too.
$sessionExpired = false;
if (isset($_SESSION['cms_user']) && is_array($_SESSION['cms_user'])) {
    $lastActivity = isset($_SESSION['cms_last_activity']) ? (int) $_SESSION['cms_last_activity'] : 0;
    if ($lastActivity > 0 && time() - $lastActivity >= 1800) {
        unset($_SESSION['cms_user'], $_SESSION['cms_last_activity']);
        session_regenerate_id(true);
        $_SESSION['cms_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['cms_session_expired'] = true;
        $sessionExpired = true;
    } else {
        $_SESSION['cms_last_activity'] = time();
    }
}

function cms_json_response($status, $payload)
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function cms_request_data()
{
    $input = file_get_contents('php://input');
    if ($input === false || strlen($input) > 1024 * 1024) {
        cms_json_response(413, ['error' => 'The request is too large.']);
    }
    $data = json_decode($input, true);
    if (!is_array($data)) {
        cms_json_response(400, ['error' => 'A valid JSON request body is required.']);
    }
    return $data;
}

function cms_require_csrf($data)
{
    if (!empty($GLOBALS['sessionExpired'])) {
        cms_json_response(401, [
            'error' => 'Your session has expired. Please sign in again.',
            'sessionExpired' => true,
            'csrf' => $_SESSION['cms_csrf'] ?? '',
        ]);
    }
    if (!isset($_SESSION['cms_csrf'], $data['csrf'])
        || !is_string($data['csrf'])
        || !hash_equals($_SESSION['cms_csrf'], $data['csrf'])) {
        cms_json_response(403, ['error' => 'Your session token has expired. Refresh and try again.']);
    }
}

function cms_navigation_link_is_safe($url)
{
    $url = trim((string) $url);
    if ($url === '' || strlen($url) > 2048
        || preg_match('/[\x00-\x20]/', $url) || strpos($url, '\\') !== false) {
        return false;
    }
    if (preg_match('/\Ahttps?:\/\//i', $url)) {
        return filter_var($url, FILTER_VALIDATE_URL) !== false;
    }
    if (preg_match('/\Amailto:/i', $url)) {
        return filter_var(substr($url, 7), FILTER_VALIDATE_EMAIL) !== false;
    }
    if (preg_match('/\Atel:/i', $url)) {
        return preg_match('/\Atel:\+?[0-9(). -]{7,24}\z/i', $url) === 1;
    }
    if (strpos($url, '//') === 0 || preg_match('~(?:\A|/)\.\.(?:/|\z)~', rawurldecode($url))) {
        return false;
    }
    if ($url[0] === '/' || $url[0] === '#') {
        return true;
    }
    return preg_match('~\A[a-z0-9][a-z0-9._/-]*(?:[?#][^\r\n]*)?\z~i', $url) === 1;
}

function cms_navigation_sanitize_items($items, $depth, &$count, &$error)
{
    if (!is_array($items) || $depth > 2 && $items !== []) {
        $error = 'Menu items must use no more than three levels.';
        return [];
    }
    if (count($items) > 100) {
        $error = 'A menu can contain no more than 100 items at one level.';
        return [];
    }

    $clean = [];
    foreach ($items as $item) {
        $count++;
        if ($count > 200 || !is_array($item)) {
            $error = 'The menu is too large or contains an invalid item.';
            return [];
        }
        $label = isset($item['label']) && is_string($item['label']) ? trim($item['label']) : '';
        $url = isset($item['url']) && is_string($item['url']) ? trim($item['url']) : '';
        $children = isset($item['children']) ? $item['children'] : [];
        if ($label === '' || strlen($label) > 100 || !cms_navigation_link_is_safe($url)
            || !is_array($children)) {
            $error = 'Each menu item needs a short label and a safe destination URL.';
            return [];
        }
        $visibleValue = array_key_exists('visible', $item) ? $item['visible'] : true;
        if (!is_bool($visibleValue) && !is_string($visibleValue) && !is_int($visibleValue)) {
            $error = 'Menu visibility must be true or false.';
            return [];
        }
        $visible = filter_var($visibleValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($visible === null) {
            $error = 'Menu visibility must be true or false.';
            return [];
        }
        $clean[] = [
            'label' => $label,
            'url' => $url,
            'visible' => $visible,
            'children' => cms_navigation_sanitize_items($children, $depth + 1, $count, $error),
        ];
        if ($error !== '') {
            return [];
        }
    }
    return $clean;
}

function cms_navigation_sync_category_visibility($menuItems)
{
    $productItems = [];
    foreach ($menuItems as $item) {
        if (!is_array($item)) {
            continue;
        }
        $label = strtolower(trim((string) ($item['label'] ?? '')));
        $path = (string) parse_url((string) ($item['url'] ?? ''), PHP_URL_PATH);
        $slug = strtolower(preg_replace('/\.html$/i', '', basename(rtrim($path, '/'))));
        if ($label === 'products' || $slug === 'products' || $slug === 'services') {
            $productItems = !empty($item['visible']) && is_array($item['children'] ?? null)
                ? $item['children']
                : [];
            break;
        }
    }

    $normalize = function ($value) {
        return strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', (string) $value), '-'));
    };
    $matches = function ($item, $category) use ($normalize) {
        if (!is_array($item) || empty($item['visible'])) {
            return false;
        }
        $label = $normalize($item['label'] ?? '');
        $path = (string) parse_url((string) ($item['url'] ?? ''), PHP_URL_PATH);
        $pathSlug = $normalize(preg_replace('/\.html$/i', '', basename(rtrim($path, '/'))));
        $categoryKeys = [
            $normalize($category['title'] ?? ''),
            $normalize($category['slug'] ?? ''),
        ];
        return $label !== '' && in_array($label, $categoryKeys, true)
            || $pathSlug !== '' && in_array($pathSlug, $categoryKeys, true);
    };
    cms_with_storage_lock(function () use ($productItems, $normalize, $matches) {
        $categories = cms_read_collection_unlocked('categories');
        $categoriesById = [];
        foreach ($categories as $category) {
            $categoriesById[(string) ($category['id'] ?? '')] = $category;
        }
        $menuItemByRootId = [];
        foreach ($categories as $category) {
            if (trim((string) ($category['parentId'] ?? '')) !== '') {
                continue;
            }
            foreach ($productItems as $item) {
                if ($matches($item, $category)) {
                    $menuItemByRootId[(string) $category['id']] = $item;
                    break;
                }
            }
        }
        foreach ($categories as $index => $category) {
            $parentId = trim((string) ($category['parentId'] ?? ''));
            if ($parentId === '') {
                $categories[$index]['navigationHidden'] = isset($menuItemByRootId[(string) $category['id']]) ? '0' : '1';
                continue;
            }
            $visible = false;
            $rootItem = $menuItemByRootId[$parentId] ?? null;
            if ($rootItem !== null && isset($categoriesById[$parentId])) {
                foreach (($rootItem['children'] ?? []) as $childItem) {
                    if ($matches($childItem, $category)) {
                        $visible = true;
                        break;
                    }
                }
            }
            $categories[$index]['navigationHidden'] = $visible ? '0' : '1';
        }
        cms_write_collection_unlocked('categories', $categories);
    });
}

function cms_current_user()
{
    return isset($_SESSION['cms_user']) && is_array($_SESSION['cms_user'])
        ? $_SESSION['cms_user']
        : null;
}

function cms_require_user()
{
    $user = cms_current_user();
    if ($user === null) {
        $expired = !empty($GLOBALS['sessionExpired']);
        cms_json_response(401, [
            'error' => $expired ? 'Your session has expired. Please sign in again.' : 'Please sign in to continue.',
            'sessionExpired' => $expired,
            'csrf' => $expired ? ($_SESSION['cms_csrf'] ?? '') : null,
        ]);
    }
    return $user;
}

function cms_require_admin($user)
{
    if ($user['role'] !== 'admin') {
        cms_json_response(403, ['error' => 'Administrator access is required for this action.']);
    }
}

function cms_allowed_fields($collection)
{
    $fields = [
        'pages' => [
            'title', 'slug', 'status', 'content', 'metaTitle', 'metaDescription',
            'canonicalUrl', 'robots', 'ogTitle', 'ogDescription', 'ogImage',
            'ogImageAlt', 'schemaJson',
        ],
        'products' => [
            'title', 'slug', 'category', 'status', 'shortDescription', 'description',
            'keyFeatures', 'image', 'images', 'price', 'whatsappNumber',
            'whatsappLabel', 'contactLabel', 'contactUrl', 'sourcePageSlug',
            'sourcePosition', 'sourceImported', 'imageAlt', 'metaTitle',
            'metaDescription', 'canonicalUrl', 'robots', 'ogTitle', 'ogDescription',
            'ogImage', 'ogImageAlt', 'schemaJson',
        ],
        'categories' => [
            'title', 'slug', 'parentId', 'description', 'status', 'image', 'imageAlt',
            'metaTitle', 'metaDescription', 'canonicalUrl', 'robots', 'ogTitle',
            'ogDescription', 'ogImage', 'ogImageAlt', 'schemaJson', 'navigationHidden',
        ],
        'navigation' => ['title', 'location', 'items', 'status'],
        'enquiries' => [
            'name', 'company', 'email', 'phone', 'subject', 'product', 'productId',
            'message', 'source', 'page', 'pageUrl', 'status', 'assignedTo',
            'isSpam', 'note', 'followUps',
        ],
        'seo' => ['page', 'title', 'description', 'keywords', 'canonical', 'status'],
        'users' => ['name', 'username', 'email', 'role', 'active', 'password'],
        'settings' => ['siteName', 'logo', 'contactEmail', 'phone', 'address', 'header', 'footer'],
        'media' => ['filename', 'url', 'type', 'size', 'alt', 'folder', 'width', 'height', 'sourcePath', 'isStatic', 'storageKey'],
    ];
    return isset($fields[$collection]) ? $fields[$collection] : null;
}

function cms_sanitize_record($collection, $input, $existing)
{
    $fields = cms_allowed_fields($collection);
    if ($fields === null) {
        cms_json_response(400, ['error' => 'This section is not editable.']);
    }

    $record = [];
    foreach ($fields as $field) {
        if ($field === 'password') {
            continue;
        }
        if (array_key_exists($field, $input)) {
            $value = $input[$field];
            if (is_array($value) || is_object($value)) {
                $value = json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            }
            $record[$field] = trim((string) $value);
        } elseif ($existing !== null && array_key_exists($field, $existing)) {
            $record[$field] = $existing[$field];
        } else {
            $record[$field] = '';
        }
    }

    if (isset($record['status']) && $record['status'] === '') {
        $record['status'] = $collection === 'enquiries' ? 'new' : 'draft';
    }

    foreach ($record as $field => $value) {
        $limit = in_array($field, ['content', 'description', 'message', 'note', 'followUps', 'items', 'address', 'header', 'footer'], true)
            ? 200000
            : ($field === 'schemaJson' || $field === 'keyFeatures' || $field === 'images' ? 20000
                : ($field === 'canonicalUrl' ? 2048
                    : (in_array($field, ['imageAlt', 'ogImageAlt'], true) ? 500 : 2000)));
        if (strlen($value) > $limit) {
            cms_json_response(422, ['error' => ucfirst($field) . ' is too long.']);
        }
    }

    $required = [
        'pages' => ['title', 'slug'],
        'products' => ['title', 'slug', 'category'],
        'categories' => ['title', 'slug'],
        'navigation' => ['title', 'location'],
        'enquiries' => ['name', 'email'],
        'seo' => ['page', 'title'],
        'users' => ['name', 'username', 'email', 'role'],
        'settings' => ['siteName'],
        'media' => ['filename', 'url'],
    ][$collection];
    foreach ($required as $field) {
        if ($record[$field] === '') {
            cms_json_response(422, ['error' => ucfirst($field) . ' is required.']);
        }
    }

    if (isset($record['email']) && $record['email'] !== ''
        && !filter_var($record['email'], FILTER_VALIDATE_EMAIL)) {
        cms_json_response(422, ['error' => 'Enter a valid email address.']);
    }

    if (isset($record['status'])) {
        $statuses = $collection === 'enquiries'
            ? ['new', 'pending', 'resolved']
            : (in_array($collection, ['products', 'categories'], true)
                ? ['draft', 'published', 'inactive', 'archived']
                : ['draft', 'published']);
        if (!in_array($record['status'], $statuses, true)) {
            cms_json_response(422, ['error' => 'Select a valid status.']);
        }
    }

    if (in_array($collection, ['pages', 'products', 'categories'], true)) {
        $record['robots'] = $record['robots'] !== '' ? $record['robots'] : 'index';
        if (!in_array($record['robots'], ['index', 'noindex'], true)) {
            cms_json_response(422, ['error' => 'Choose whether search engines may index this item.']);
        }

        if ($record['canonicalUrl'] !== '') {
            $canonicalParts = parse_url($record['canonicalUrl']);
            if (filter_var($record['canonicalUrl'], FILTER_VALIDATE_URL) === false
                || $canonicalParts === false
                || !isset($canonicalParts['scheme'], $canonicalParts['host'])
                || !in_array(strtolower($canonicalParts['scheme']), ['http', 'https'], true)
                || isset($canonicalParts['user']) || isset($canonicalParts['pass'])
                || isset($canonicalParts['query']) || isset($canonicalParts['fragment'])) {
                cms_json_response(422, ['error' => 'Canonical URL must be an absolute HTTP or HTTPS URL without a query or fragment.']);
            }
        }

        $record['ogImage'] = cms_catalog_image_url($record['ogImage']);
        if ($record['ogImage'] === false) {
            cms_json_response(422, ['error' => 'Open Graph image must be a safe local image path or HTTPS URL.']);
        }
        if ($record['schemaJson'] !== '') {
            $schema = json_decode($record['schemaJson']);
            if (!is_object($schema)
                || !isset($schema->{'@type'}) && !isset($schema->{'@graph'})) {
                cms_json_response(422, ['error' => 'Structured data must be a JSON-LD object with @type or @graph.']);
            }
            $record['schemaJson'] = json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($record['schemaJson'] === false) {
                cms_json_response(422, ['error' => 'Structured data could not be encoded.']);
            }
        }
    }

    if ($collection === 'products' || $collection === 'categories') {
        if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $record['slug'])) {
            cms_json_response(422, ['error' => 'Use a lowercase URL slug with letters, numbers and single hyphens.']);
        }
        if ($collection === 'products') {
            $categories = cms_read_collection('categories');
            $category = null;
            foreach ($categories as $candidate) {
                if (($candidate['id'] ?? '') === $record['category']
                    || ($candidate['slug'] ?? '') === $record['category']
                    || ($candidate['title'] ?? '') === $record['category']) {
                    $category = $candidate;
                    break;
                }
            }
            if ($category === null || ($category['status'] ?? '') === 'archived') {
                cms_json_response(422, ['error' => 'Choose an existing, non-archived product category.']);
            }
            if ($record['status'] === 'published' && ($category['status'] ?? '') !== 'published') {
                cms_json_response(422, ['error' => 'Publish the product category before publishing its products.']);
            }
            $record['category'] = (string) $category['id'];
            if ($record['price'] !== '' && !preg_match('/\A[0-9]+(?:\.[0-9]{1,2})?\z/', $record['price'])) {
                cms_json_response(422, ['error' => 'Enter a valid non-negative price or leave it blank.']);
            }

            $images = [];
            $imageValues = json_decode($record['images'], true);
            if (!is_array($imageValues)) {
                $imageValues = preg_split('/\R/', $record['images']);
            }
            foreach ($imageValues as $image) {
                $image = cms_catalog_image_url($image);
                if ($image === false) {
                    cms_json_response(422, ['error' => 'Product images must be safe local image URLs or HTTPS URLs.']);
                }
                if ($image !== '' && !in_array($image, $images, true)) {
                    $images[] = $image;
                }
            }
            if (count($images) > 10) {
                cms_json_response(422, ['error' => 'A product can have no more than 10 images.']);
            }
            if (!$images && $record['image'] !== '') {
                $primaryImage = cms_catalog_image_url($record['image']);
                if ($primaryImage === false) {
                    cms_json_response(422, ['error' => 'The product image URL is invalid.']);
                }
                if ($primaryImage !== '') {
                    $images[] = $primaryImage;
                }
            }
            $record['images'] = implode("\n", $images);
            $record['image'] = isset($images[0]) ? $images[0] : '';

            $record['whatsappNumber'] = preg_replace('/\D+/', '', $record['whatsappNumber']);
            if ($record['whatsappNumber'] !== ''
                && !preg_match('/\A[0-9]{8,15}\z/', $record['whatsappNumber'])) {
                cms_json_response(422, ['error' => 'Enter a WhatsApp number with 8 to 15 digits, including its country code.']);
            }
            $record['whatsappLabel'] = $record['whatsappLabel'] !== '' ? $record['whatsappLabel'] : 'WhatsApp';
            $record['contactLabel'] = $record['contactLabel'] !== '' ? $record['contactLabel'] : 'Contact us';
            $record['contactUrl'] = $record['contactUrl'] !== '' ? $record['contactUrl'] : '/contact';
            if (!preg_match('/\A(?:https?:\/\/[^\s]+|\/(?!\/)[^\s]*|tel:[0-9+(). -]+|mailto:[^\s@]+@[^\s@]+)\z/i', $record['contactUrl'])) {
                cms_json_response(422, ['error' => 'Use a safe HTTPS, internal, telephone or email contact link.']);
            }
        } else {
            $record['image'] = cms_catalog_image_url($record['image']);
            if ($record['image'] === false) {
                cms_json_response(422, ['error' => 'The category image URL is invalid.']);
            }

            $categories = cms_read_collection('categories');
            $parentId = $record['parentId'];
            $parent = null;
            if ($parentId !== '') {
                foreach ($categories as $candidate) {
                    if (($candidate['id'] ?? '') === $parentId) {
                        $parent = $candidate;
                        break;
                    }
                }
                if ($parent === null || ($parent['status'] ?? '') === 'archived') {
                    cms_json_response(422, ['error' => 'Choose an existing, non-archived main category.']);
                }
                if (($existing['id'] ?? '') === $parentId) {
                    cms_json_response(422, ['error' => 'A category cannot be its own parent.']);
                }
                if (($parent['parentId'] ?? '') !== '') {
                    cms_json_response(422, ['error' => 'Subcategories can only be placed under a main category.']);
                }
                if ($record['status'] === 'published' && ($parent['status'] ?? '') !== 'published') {
                    cms_json_response(422, ['error' => 'Publish the main category before publishing its subcategories.']);
                }
            }

            $hasChildren = false;
            $hasPublishedChildren = false;
            if ($existing !== null) {
                foreach ($categories as $candidate) {
                    if (($candidate['parentId'] ?? '') !== $existing['id']) {
                        continue;
                    }
                    $hasChildren = true;
                    if (($candidate['status'] ?? '') === 'published') {
                        $hasPublishedChildren = true;
                    }
                }
            }
            if ($hasChildren && $parentId !== '') {
                cms_json_response(422, ['error' => 'Move or delete this category\'s subcategories before making it a subcategory.']);
            }
            if ($hasChildren && $record['status'] === 'archived') {
                cms_json_response(422, ['error' => 'Move or delete this category\'s subcategories before archiving it.']);
            }
            if ($hasPublishedChildren && $record['status'] !== 'published') {
                cms_json_response(422, ['error' => 'Unpublish this category\'s subcategories before changing its status.']);
            }
        }
    }

    if (in_array($collection, ['pages', 'products', 'categories'], true)
        && $record['canonicalUrl'] !== '') {
        foreach (['pages', 'products', 'categories'] as $seoCollection) {
            $candidates = $seoCollection === 'pages'
                ? cms_ensure_static_pages()
                : cms_read_collection($seoCollection);
            foreach ($candidates as $candidate) {
                if (($candidate['deleted'] ?? '0') === '1'
                    || ($candidate['canonicalUrl'] ?? '') !== $record['canonicalUrl']
                    || $seoCollection === $collection
                        && ($candidate['id'] ?? '') === ($existing['id'] ?? '')) {
                    continue;
                }
                cms_json_response(409, ['error' => 'That canonical URL is already assigned to another page, product or category.']);
            }
        }
    }

    if ($collection === 'users') {
        if (!in_array($record['role'], ['admin', 'editor', 'viewer'], true)) {
            cms_json_response(422, ['error' => 'Select a valid user role.']);
        }
        $record['active'] = isset($input['active'])
            ? (filter_var($input['active'], FILTER_VALIDATE_BOOLEAN) ? '1' : '0')
            : ($existing['active'] ?? '1');
        if (array_key_exists('password', $input) && $input['password'] !== '') {
            $password = (string) $input['password'];
            if (strlen($password) < 12) {
                cms_json_response(422, ['error' => 'Passwords must be at least 12 characters.']);
            }
            $record['passwordHash'] = password_hash($password, PASSWORD_DEFAULT);
        } elseif ($existing === null) {
            cms_json_response(422, ['error' => 'A password is required for a new user.']);
        } else {
            $record['passwordHash'] = $existing['passwordHash'];
        }
    }

    return $record;
}

function cms_safe_user_record($record)
{
    unset($record['passwordHash'], $record['password']);
    return $record;
}

function cms_check_login_rate($recordFailure = false, $reset = false)
{
    $now = time();
    $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : 'unknown';
    $id = hash('sha256', $ip);

    return cms_with_storage_lock(function () use ($now, $id, $recordFailure, $reset) {
        $attempts = cms_read_collection_unlocked('login-attempts');
        $entry = null;
        foreach ($attempts as $index => $candidate) {
            if (($candidate['id'] ?? '') === $id) {
                $entry = $index;
                break;
            }
        }
        $times = $entry === null ? [] : ($attempts[$entry]['times'] ?? []);
        $times = $reset ? [] : array_values(array_filter($times, function ($time) use ($now) {
            return is_int($time) && $time > $now - 900;
        }));
        if ($recordFailure) {
            $times[] = $now;
        }
        if ($entry === null) {
            $attempts[] = ['id' => $id, 'times' => $times];
        } else {
            $attempts[$entry]['times'] = $times;
        }
        cms_write_collection_unlocked('login-attempts', $attempts);
        return count($times) < 5;
    });
}

function cms_handle_upload($data, $user)
{
    cms_require_admin($user);
    cms_require_csrf($data);
    try {
        $image = cms_media_validate_upload($_FILES['file'] ?? []);
    } catch (InvalidArgumentException $error) {
        cms_json_response(422, ['error' => $error->getMessage()]);
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $image['extension'];
    $target = dirname(__DIR__) . '/frontend/uploads/' . $filename;
    $storageKey = 'uploads/' . $filename;
    $storedUrl = cms_media_write_uploaded_file($target, $image, $storageKey);
    $alt = trim((string) ($_POST['alt'] ?? ''));
    $folder = trim((string) ($_POST['folder'] ?? ''));
    if (strlen($alt) > 500 || strlen($folder) > 80) {
        if ($storedUrl !== '') {
            cms_media_storage_delete($storageKey);
        } elseif (is_file($target)) {
            unlink($target);
        }
        cms_json_response(422, ['error' => 'Alt text must be 500 characters or less and folders 80 characters or less.']);
    }

    try {
        $record = cms_save_record('media', [
            'filename' => $filename,
            'url' => $storedUrl !== '' ? $storedUrl : '/uploads/' . $filename,
            'type' => $image['mime'],
            'size' => (string) $image['size'],
            'alt' => $alt,
            'folder' => $folder,
            'width' => (string) $image['width'],
            'height' => (string) $image['height'],
            'storageKey' => $storedUrl !== '' ? $storageKey : '',
        ]);
    } catch (Throwable $error) {
        if ($storedUrl !== '') {
            cms_media_storage_delete($storageKey);
        } elseif (is_file($target)) {
            unlink($target);
        }
        throw $error;
    }
    cms_log_activity($user['username'], 'uploaded', $filename);
    cms_json_response(201, ['record' => $record]);
}

function cms_handle_replace_upload($data, $user)
{
    cms_require_admin($user);
    cms_require_csrf($data);
    $id = isset($_POST['id']) ? (string) $_POST['id'] : '';
    $record = null;
    foreach (cms_ensure_static_media() as $candidate) {
        if (($candidate['id'] ?? '') === $id) {
            $record = $candidate;
            break;
        }
    }
    if ($record === null) {
        cms_json_response(404, ['error' => 'The media item no longer exists.']);
    }

    try {
        $image = cms_media_validate_upload($_FILES['file'] ?? [], (string) $record['type']);
    } catch (InvalidArgumentException $error) {
        cms_json_response(422, ['error' => $error->getMessage()]);
    }
    $target = cms_media_resolve_path($record, !empty($record['sourcePath']));
    $storageKey = !empty($record['sourcePath'])
        ? 'replacements/' . ltrim((string) $record['sourcePath'], '/')
        : (string) ($record['storageKey'] ?? 'uploads/' . $record['filename']);
    $storedUrl = cms_media_write_uploaded_file($target, $image, $storageKey);
    if ($storedUrl !== '') {
        $record['storageKey'] = $storageKey;
        $record['url'] = $storedUrl;
    }
    $record['size'] = (string) $image['size'];
    $record['width'] = (string) $image['width'];
    $record['height'] = (string) $image['height'];
    $record['updatedAt'] = gmdate('c');
    $saved = cms_save_record('media', $record);
    cms_log_activity($user['username'], 'replaced', $record['filename']);
    cms_json_response(200, ['record' => $saved]);
}

function cms_handle_media_update($data, $user)
{
    cms_require_admin($user);
    $id = isset($data['id']) ? (string) $data['id'] : '';
    $alt = isset($data['alt']) ? trim((string) $data['alt']) : '';
    $folder = isset($data['folder']) ? trim((string) $data['folder']) : '';
    if (strlen($alt) > 500 || strlen($folder) > 80) {
        cms_json_response(422, ['error' => 'Alt text must be 500 characters or less and folders 80 characters or less.']);
    }

    foreach (cms_ensure_static_media() as $record) {
        if (($record['id'] ?? '') === $id) {
            $record['alt'] = $alt;
            $record['folder'] = $folder;
            $saved = cms_save_record('media', $record);
            cms_media_update_page_alt_text($saved);
            cms_log_activity($user['username'], 'updated media details', $record['filename']);
            cms_json_response(200, ['record' => $saved]);
        }
    }
    cms_json_response(404, ['error' => 'The media item no longer exists.']);
}

function cms_media_update_page_alt_text($media)
{
    $paths = [];
    foreach ([$media['sourcePath'] ?? '', $media['url'] ?? ''] as $path) {
        $normalized = cms_media_normalize_path($path);
        if ($normalized !== '') {
            $paths[$normalized] = true;
        }
    }
    if (!$paths) {
        return;
    }

    foreach (cms_ensure_static_pages() as $page) {
        if (($page['deleted'] ?? '0') === '1') {
            continue;
        }
        $document = cms_page_document($page['content'] ?? '');
        $changed = false;
        foreach ($document->getElementsByTagName('img') as $image) {
            if (!$image instanceof DOMElement || !$image->hasAttribute('src')
                || !isset($paths[cms_media_normalize_path($image->getAttribute('src'))])) {
                continue;
            }
            if ($image->getAttribute('alt') !== $media['alt']) {
                $image->setAttribute('alt', $media['alt']);
                $changed = true;
            }
        }
        if (!$changed) {
            continue;
        }

        $page['content'] = cms_page_body_html($document);
        $result = cms_save_page_record($page);
        if ($result['failure'] !== null) {
            throw new RuntimeException('Image alt text could not be updated on page ' . ($page['title'] ?? 'Untitled') . '.');
        }
    }
}

try {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        cms_json_response(405, ['error' => 'Use POST for CMS requests.']);
    }

    $action = isset($_GET['action']) ? (string) $_GET['action'] : '';
    if ($action === 'upload') {
        $data = isset($_POST['csrf']) ? ['csrf' => $_POST['csrf']] : [];
        cms_handle_upload($data, cms_require_user());
    }
    if ($action === 'replace') {
        $data = isset($_POST['csrf']) ? ['csrf' => $_POST['csrf']] : [];
        cms_handle_replace_upload($data, cms_require_user());
    }

    $data = cms_request_data();
    if (!isset($_SESSION['cms_csrf'])) {
        $_SESSION['cms_csrf'] = bin2hex(random_bytes(32));
    }

    if ($action === 'bootstrap') {
        $user = cms_current_user();
        $showExpiredWarning = $sessionExpired || !empty($_SESSION['cms_session_expired']);
        unset($_SESSION['cms_session_expired']);
        cms_json_response(200, [
            'csrf' => $_SESSION['cms_csrf'],
            'user' => $user,
            'sessionExpired' => $showExpiredWarning,
            'siteOrigin' => cms_site_origin(),
            'configured' => getenv('ADMIN_USERNAME') !== false
                && getenv('ADMIN_USERNAME') !== ''
                && getenv('ADMIN_PASSWORD_HASH') !== false
                && getenv('ADMIN_PASSWORD_HASH') !== '',
        ]);
    }

    cms_require_csrf($data);

    if ($action === 'login') {
        if (!cms_check_login_rate()) {
            cms_json_response(429, ['error' => 'Too many sign-in attempts. Try again in 15 minutes.']);
        }
        $username = isset($data['username']) ? trim((string) $data['username']) : '';
        $password = isset($data['password']) ? (string) $data['password'] : '';
        $adminUsername = getenv('ADMIN_USERNAME');
        $adminHash = getenv('ADMIN_PASSWORD_HASH');
        $matched = false;
        $role = '';

        if ($adminUsername !== false && $adminHash !== false && $username !== ''
            && hash_equals($adminUsername, $username) && password_verify($password, $adminHash)) {
            $matched = true;
            $role = 'admin';
        } else {
            foreach (cms_read_collection('users') as $storedUser) {
                if (isset($storedUser['username'], $storedUser['passwordHash'])
                    && hash_equals((string) $storedUser['username'], $username)
                    && ($storedUser['active'] ?? '1') === '1'
                    && password_verify($password, $storedUser['passwordHash'])) {
                    $matched = true;
                    $role = $storedUser['role'];
                    break;
                }
            }
        }

        if (!$matched) {
            cms_check_login_rate(true);
            cms_json_response(401, ['error' => 'The username or password is incorrect.']);
        }
        session_regenerate_id(true);
        $_SESSION['cms_csrf'] = bin2hex(random_bytes(32));
        $_SESSION['cms_user'] = ['username' => $username, 'role' => $role];
        $_SESSION['cms_last_activity'] = time();
        unset($_SESSION['cms_login_attempts']);
        cms_check_login_rate(false, true);
        cms_log_activity($username, 'signed in', 'admin dashboard');
        cms_json_response(200, [
            'user' => $_SESSION['cms_user'],
            'csrf' => $_SESSION['cms_csrf'],
            'siteOrigin' => cms_site_origin(),
        ]);
    }

    if ($action === 'logout') {
        $user = cms_require_user();
        cms_log_activity($user['username'], 'signed out', 'admin dashboard');
        unset($_SESSION['cms_user']);
        unset($_SESSION['cms_last_activity']);
        session_regenerate_id(true);
        $_SESSION['cms_csrf'] = bin2hex(random_bytes(32));
        cms_json_response(200, ['success' => true, 'csrf' => $_SESSION['cms_csrf']]);
    }

    $user = cms_require_user();
    if ($action === 'clone-page') {
        if ($user['role'] === 'viewer') {
            cms_json_response(403, ['error' => 'Your role is read-only.']);
        }
        $sourceId = isset($data['id']) ? trim((string) $data['id']) : '';
        if ($sourceId === '') {
            cms_json_response(422, ['error' => 'Choose a page to clone.']);
        }
        $source = null;
        $pages = cms_ensure_static_pages();
        foreach ($pages as $candidate) {
            if (($candidate['id'] ?? '') === $sourceId && ($candidate['deleted'] ?? '0') !== '1') {
                $source = $candidate;
                break;
            }
        }
        if ($source === null) {
            cms_json_response(404, ['error' => 'The page to clone no longer exists.']);
        }

        $baseSlug = rtrim((string) ($source['slug'] ?? ''), '-') . '-copy';
        $slug = $baseSlug;
        $copyNumber = 2;
        $occupiedSlugs = array_fill_keys([
            'admin', 'api', 'assets', 'backend', 'frontend', 'images', 'index', 'uploads',
        ], true);
        foreach ($pages as $candidate) {
            if (($candidate['deleted'] ?? '0') !== '1' && !empty($candidate['slug'])) {
                $occupiedSlugs[(string) $candidate['slug']] = true;
            }
        }
        foreach (cms_read_collection('products') as $product) {
            if (!empty($product['slug'])) {
                $occupiedSlugs[(string) $product['slug']] = true;
            }
        }
        while (isset($occupiedSlugs[$slug])) {
            $slug = $baseSlug . '-' . $copyNumber;
            $copyNumber++;
        }

        $copy = $source;
        unset($copy['id'], $copy['createdAt'], $copy['updatedAt']);
        $copy['title'] = (string) ($source['title'] ?? 'Page') . ' (Copy' . ($copyNumber > 2 ? ' ' . ($copyNumber - 1) : '') . ')';
        $copy['slug'] = $slug;
        $copy['status'] = 'draft';
        $copy['canonicalUrl'] = '';
        $copy['sourceFile'] = (string) ($source['sourceFile'] ?? '');
        $copy['cmsManaged'] = '1';
        $copy['deleted'] = '0';

        $templatePath = preg_match('/\A[a-z0-9-]+\.html\z/i', $copy['sourceFile'])
            ? dirname(__DIR__) . '/frontend/' . $copy['sourceFile']
            : dirname(__DIR__) . '/frontend/cms-page-template.html';
        $copy['content'] = cms_sanitize_page_content((string) ($copy['content'] ?? ''), $templatePath);
        $result = cms_save_page_record($copy);
        if ($result['failure'] !== null) {
            cms_json_response(409, ['error' => 'A page with that URL already exists. Try cloning again.']);
        }
        cms_log_activity($user['username'], 'cloned', 'page ' . $copy['title']);
        cms_json_response(200, ['record' => $result['record']]);
    }

    if ($action === 'dashboard') {
        cms_ensure_static_catalog();
        $enquiries = cms_read_collection('enquiries');
        $pages = array_filter(cms_ensure_static_pages(), function ($item) {
            return ($item['deleted'] ?? '0') !== '1';
        });
        $products = cms_read_collection('products');
        $activity = array_slice(cms_read_collection('activity'), 0, 8);
        $catalogProducts = array_values(array_filter($products, function ($product) {
            return ($product['status'] ?? '') !== 'archived';
        }));
        $recentProducts = array_slice($catalogProducts, 0, 5);
        $new = count(array_filter($enquiries, function ($item) {
            return ($item['status'] ?? 'new') === 'new';
        }));
        $pending = count(array_filter($enquiries, function ($item) {
            return ($item['status'] ?? 'new') === 'pending';
        }));
        $published = count(array_filter($pages, function ($item) {
            return ($item['status'] ?? '') === 'published';
        }));
        cms_json_response(200, [
            'stats' => [
                'enquiries' => count($enquiries),
                'newEnquiries' => $new,
                'pendingEnquiries' => $pending,
                'publishedPages' => $published,
                'products' => count($catalogProducts),
            ],
            'recentProducts' => $recentProducts,
            'activity' => $activity,
        ]);
    }

    if ($action === 'get-navigation') {
        $record = null;
        foreach (cms_read_collection('navigation') as $candidate) {
            if (($candidate['id'] ?? '') === 'site-header') {
                $record = $candidate;
                break;
            }
        }
        if ($record === null) {
            $record = cms_navigation_default_config();
        } else {
            $items = json_decode((string) ($record['menuItems'] ?? ''), true);
            if (!is_array($items)) {
                cms_json_response(500, ['error' => 'The saved header menu is invalid.']);
            }
            $record['menuItems'] = $items;
        }
        cms_json_response(200, ['record' => $record]);
    }

    if ($action === 'get-footer') {
        $record = null;
        foreach (cms_read_collection('navigation') as $candidate) {
            if (($candidate['id'] ?? '') === 'site-footer') {
                $record = $candidate;
                break;
            }
        }
        if ($record === null) {
            $record = cms_footer_default_config();
        } else {
            $record['groups'] = json_decode((string) ($record['groups'] ?? ''), true);
            $record['socialLinks'] = json_decode((string) ($record['socialLinks'] ?? ''), true);
            if (!is_array($record['groups']) || !is_array($record['socialLinks'])) {
                cms_json_response(500, ['error' => 'The saved footer content is invalid.']);
            }
        }
        cms_json_response(200, ['record' => $record]);
    }

    if ($action === 'save-navigation') {
        if ($user['role'] === 'viewer') {
            cms_json_response(403, ['error' => 'Your role is read-only.']);
        }
        $input = isset($data['record']) && is_array($data['record']) ? $data['record'] : [];
        $logoInput = isset($input['logoUrl']) && is_string($input['logoUrl']) ? $input['logoUrl'] : '';
        $logoUrl = cms_catalog_image_url($logoInput);
        if ($logoUrl === false) {
            cms_json_response(422, ['error' => 'Use a safe local image URL or an HTTPS logo URL.']);
        }
        $phoneNumber = isset($input['phoneNumber']) && is_string($input['phoneNumber'])
            ? trim($input['phoneNumber'])
            : '';
        $phoneDigits = preg_replace('/\D+/', '', $phoneNumber);
        if ($phoneNumber !== '' && (strlen($phoneDigits) < 8 || strlen($phoneDigits) > 15
            || !preg_match('/\A\+?[0-9(). -]+\z/', $phoneNumber))) {
            cms_json_response(422, ['error' => 'Enter a valid phone number with 8 to 15 digits.']);
        }
        $whatsappNumber = isset($input['whatsappNumber']) && is_string($input['whatsappNumber'])
            ? preg_replace('/\D+/', '', $input['whatsappNumber'])
            : '';
        if ($whatsappNumber !== '' && !preg_match('/\A[0-9]{8,15}\z/', $whatsappNumber)) {
            cms_json_response(422, ['error' => 'Enter a WhatsApp number with 8 to 15 digits, including its country code.']);
        }
        $enquiryLabel = isset($input['enquiryLabel']) && is_string($input['enquiryLabel'])
            ? trim($input['enquiryLabel'])
            : '';
        $enquiryUrl = isset($input['enquiryUrl']) && is_string($input['enquiryUrl'])
            ? trim($input['enquiryUrl'])
            : '';
        if (strlen($enquiryLabel) > 100 || ($enquiryLabel === '') !== ($enquiryUrl === '')
            || $enquiryUrl !== '' && !cms_navigation_link_is_safe($enquiryUrl)) {
            cms_json_response(422, ['error' => 'Enter a valid enquiry button label and destination URL.']);
        }
        $rawItems = isset($input['menuItems']) ? $input['menuItems'] : null;
        $menuItems = is_string($rawItems) ? json_decode($rawItems, true) : $rawItems;
        if (!is_array($menuItems)) {
            cms_json_response(422, ['error' => 'The menu items could not be read.']);
        }
        $count = 0;
        $menuError = '';
        $cleanItems = cms_navigation_sanitize_items($menuItems, 0, $count, $menuError);
        if ($menuError !== '') {
            cms_json_response(422, ['error' => $menuError]);
        }

        $saved = cms_save_record('navigation', [
            'id' => 'site-header',
            'title' => 'Website header',
            'location' => 'Header',
            'status' => 'published',
            'logoUrl' => $logoUrl,
            'phoneNumber' => $phoneNumber,
            'whatsappNumber' => $whatsappNumber,
            'enquiryLabel' => $enquiryLabel,
            'enquiryUrl' => $enquiryUrl,
            'menuItems' => json_encode($cleanItems, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
        cms_navigation_sync_category_visibility($cleanItems);
        cms_log_activity($user['username'], 'updated', 'website header and navigation');
        $saved['menuItems'] = $cleanItems;
        cms_json_response(200, ['record' => $saved]);
    }

    if ($action === 'save-footer') {
        if ($user['role'] === 'viewer') {
            cms_json_response(403, ['error' => 'Your role is read-only.']);
        }
        $input = isset($data['record']) && is_array($data['record']) ? $data['record'] : [];
        $logoInput = isset($input['logoUrl']) && is_string($input['logoUrl']) ? $input['logoUrl'] : '';
        $logoUrl = cms_catalog_image_url($logoInput);
        if ($logoUrl === false) {
            cms_json_response(422, ['error' => 'Use a safe local image URL or an HTTPS footer logo URL.']);
        }

        $description = isset($input['description']) && is_string($input['description'])
            ? trim($input['description'])
            : '';
        $address = isset($input['address']) && is_string($input['address']) ? trim($input['address']) : '';
        $phone = isset($input['phone']) && is_string($input['phone']) ? trim($input['phone']) : '';
        $email = isset($input['email']) && is_string($input['email']) ? trim($input['email']) : '';
        $hours = isset($input['hours']) && is_string($input['hours']) ? trim($input['hours']) : '';
        $copyright = isset($input['copyright']) && is_string($input['copyright'])
            ? trim($input['copyright'])
            : '';
        $phoneDigits = preg_replace('/\D+/', '', $phone);
        if (strlen($description) > 2000 || strlen($address) > 500 || strlen($phone) > 32
            || $phone !== '' && (strlen($phoneDigits) < 7 || strlen($phoneDigits) > 15
                || !preg_match('/\A\+?[0-9(). -]+\z/', $phone))
            || $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strlen($email) > 254 || strlen($hours) > 200 || strlen($copyright) > 300) {
            cms_json_response(422, ['error' => 'Check the footer description and contact details, then try again.']);
        }

        $socialInput = isset($input['socialLinks']) && is_array($input['socialLinks'])
            ? $input['socialLinks']
            : null;
        if ($socialInput === null || count($socialInput) > 10) {
            cms_json_response(422, ['error' => 'Add no more than 10 footer social links.']);
        }
        $socialLinks = [];
        foreach ($socialInput as $item) {
            $label = is_array($item) && isset($item['label']) && is_string($item['label'])
                ? trim($item['label'])
                : '';
            $url = is_array($item) && isset($item['url']) && is_string($item['url'])
                ? trim($item['url'])
                : '';
            if ($label === '' || strlen($label) > 50 || !cms_navigation_link_is_safe($url)) {
                cms_json_response(422, ['error' => 'Each social link needs a label and a safe destination URL.']);
            }
            $socialLinks[] = ['label' => $label, 'url' => $url];
        }

        $groupsInput = isset($input['groups']) && is_array($input['groups']) ? $input['groups'] : null;
        if ($groupsInput === null || count($groupsInput) > 3) {
            cms_json_response(422, ['error' => 'The footer supports up to three link columns.']);
        }
        $groups = [];
        $linkCount = 0;
        foreach ($groupsInput as $group) {
            $heading = is_array($group) && isset($group['heading']) && is_string($group['heading'])
                ? trim($group['heading'])
                : '';
            $linksInput = is_array($group) && isset($group['links']) && is_array($group['links'])
                ? $group['links']
                : null;
            if ($heading === '' || strlen($heading) > 100 || $linksInput === null || count($linksInput) > 30) {
                cms_json_response(422, ['error' => 'Each footer link column needs a short heading and valid links.']);
            }
            $links = [];
            foreach ($linksInput as $item) {
                $label = is_array($item) && isset($item['label']) && is_string($item['label'])
                    ? trim($item['label'])
                    : '';
                $url = is_array($item) && isset($item['url']) && is_string($item['url'])
                    ? trim($item['url'])
                    : '';
                $linkCount++;
                if ($label === '' || strlen($label) > 100 || !cms_navigation_link_is_safe($url)
                    || $linkCount > 90) {
                    cms_json_response(422, ['error' => 'Each footer link needs a label and a safe destination URL.']);
                }
                $links[] = ['label' => $label, 'url' => $url];
            }
            $groups[] = ['heading' => $heading, 'links' => $links];
        }

        $saved = cms_save_record('navigation', [
            'id' => 'site-footer',
            'title' => 'Website footer',
            'location' => 'Footer',
            'status' => 'published',
            'logoUrl' => $logoUrl,
            'description' => $description,
            'socialLinks' => json_encode($socialLinks, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'groups' => json_encode($groups, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'address' => $address,
            'phone' => $phone,
            'email' => $email,
            'hours' => $hours,
            'copyright' => $copyright,
        ]);
        cms_log_activity($user['username'], 'updated', 'website footer');
        $saved['socialLinks'] = $socialLinks;
        $saved['groups'] = $groups;
        cms_json_response(200, ['record' => $saved]);
    }

    if ($action === 'list') {
        $collection = isset($data['collection']) ? (string) $data['collection'] : '';
        if (cms_allowed_fields($collection) === null) {
            cms_json_response(400, ['error' => 'Unknown CMS section.']);
        }
        if (in_array($collection, ['products', 'categories'], true)) {
            cms_ensure_static_catalog();
        }
        if (in_array($collection, ['users', 'settings'], true)
            || $collection === 'enquiries' && $user['role'] !== 'admin') {
            cms_require_admin($user);
        }
        $records = $collection === 'pages'
            ? cms_ensure_static_pages()
            : ($collection === 'media' ? cms_ensure_static_media() : cms_read_collection($collection));
        if ($collection === 'pages') {
            $records = array_values(array_filter($records, function ($record) {
                return ($record['deleted'] ?? '0') !== '1';
            }));
            $records = array_map(function ($record) {
                unset($record['content']);
                return $record;
            }, $records);
        }
        if ($collection === 'users') {
            $records = array_map('cms_safe_user_record', $records);
        }
        if ($collection === 'media') {
            $records = array_values(array_filter($records, function ($record) {
                return ($record['deleted'] ?? '0') !== '1';
            }));
            $records = cms_media_usage_records($records);
        }
        cms_json_response(200, ['records' => $records]);
    }

    if ($action === 'update-enquiry') {
        cms_require_admin($user);
        $id = isset($data['id']) ? trim((string) $data['id']) : '';
        $status = isset($data['status']) ? (string) $data['status'] : '';
        $assignedTo = isset($data['assignedTo']) ? trim((string) $data['assignedTo']) : '';
        $spamValue = array_key_exists('isSpam', $data) ? $data['isSpam'] : false;
        $isSpamValue = filter_var($spamValue, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        $isSpam = $isSpamValue === true ? '1' : '0';
        $followUpValue = isset($data['followUp']) ? $data['followUp'] : '';
        if (!is_string($followUpValue) || $isSpamValue === null) {
            cms_json_response(422, ['error' => 'Enquiry update values are invalid.']);
        }
        $followUp = trim($followUpValue);
        if ($id === '' || !in_array($status, ['new', 'pending', 'resolved'], true)) {
            cms_json_response(422, ['error' => 'Select a valid enquiry and status.']);
        }
        if (strlen($followUp) > 2000) {
            cms_json_response(422, ['error' => 'Follow-up notes must be 2000 characters or fewer.']);
        }
        if ($assignedTo !== '') {
            $configuredUsername = getenv('ADMIN_USERNAME');
            $configuredAssignee = $configuredUsername !== false && $configuredUsername !== ''
                && hash_equals('configured-admin:' . $configuredUsername, $assignedTo);
            $assigneeExists = $configuredAssignee;
            if (!$configuredAssignee) {
                foreach (cms_read_collection('users') as $candidate) {
                    if (($candidate['id'] ?? '') === $assignedTo && ($candidate['active'] ?? '1') === '1') {
                        $assigneeExists = true;
                        break;
                    }
                }
            }
            if (!$assigneeExists) {
                cms_json_response(422, ['error' => 'Choose an active team member.']);
            }
        }
        $record = cms_update_enquiry($id, [
            'status' => $status,
            'assignedTo' => $assignedTo,
            'isSpam' => $isSpam,
            'updatedBy' => $user['username'],
        ], $followUp);
        if ($record === null) {
            cms_json_response(404, ['error' => 'This enquiry no longer exists.']);
        }
        cms_log_activity($user['username'], 'updated', 'enquiry');
        cms_json_response(200, ['record' => $record]);
    }

    if ($action === 'list-assignees') {
        cms_require_admin($user);
        $members = [];
        foreach (cms_read_collection('users') as $candidate) {
            if (($candidate['active'] ?? '1') === '1') {
                $members[] = cms_safe_user_record($candidate);
            }
        }
        $configuredUsername = getenv('ADMIN_USERNAME');
        if ($configuredUsername !== false && $configuredUsername !== '') {
            $members[] = [
                'id' => 'configured-admin:' . $configuredUsername,
                'name' => 'Super Admin (' . $configuredUsername . ')',
                'username' => $configuredUsername,
                'role' => 'admin',
                'active' => '1',
            ];
        }
        cms_json_response(200, ['records' => $members]);
    }

    if ($action === 'update-media') {
        if ($user['role'] === 'viewer') {
            cms_json_response(403, ['error' => 'Your role is read-only.']);
        }
        cms_handle_media_update($data, $user);
    }

    if ($action === 'get-page') {
        $id = isset($data['id']) ? (string) $data['id'] : '';
        foreach (cms_ensure_static_pages() as $record) {
            if (($record['id'] ?? '') === $id && ($record['deleted'] ?? '0') !== '1') {
                $record['sourceStylesheets'] = cms_page_source_stylesheets($record);
                cms_json_response(200, ['record' => $record]);
            }
        }
        cms_json_response(404, ['error' => 'The page no longer exists.']);
    }

    if ($action === 'save') {
        if ($user['role'] === 'viewer') {
            cms_json_response(403, ['error' => 'Your role is read-only.']);
        }
        $collection = isset($data['collection']) ? (string) $data['collection'] : '';
        if (cms_allowed_fields($collection) === null) {
            cms_json_response(400, ['error' => 'Unknown CMS section.']);
        }
        if ($collection === 'media') {
            cms_json_response(403, ['error' => 'Media items can only be added through image upload.']);
        }
        $existing = null;
        $id = isset($data['record']['id']) ? (string) $data['record']['id'] : '';
        if ($collection === 'users' || $collection === 'settings' || $collection === 'enquiries') {
            cms_require_admin($user);
        }
        $storedRecords = $collection === 'pages'
            ? cms_ensure_static_pages()
            : cms_read_collection($collection);
        foreach ($storedRecords as $record) {
            if ($id !== '' && isset($record['id']) && hash_equals((string) $record['id'], $id)) {
                $existing = $record;
                break;
            }
        }
        if ($collection === 'pages' && $id !== '' && $existing === null) {
            cms_json_response(404, ['error' => 'The page no longer exists.']);
        }
        $input = isset($data['record']) && is_array($data['record']) ? $data['record'] : [];
        if ($collection === 'products' && $existing === null
            && (!isset($input['slug']) || trim((string) $input['slug']) === '')) {
            $baseSlug = cms_catalog_slug($input['title'] ?? '');
            $slug = $baseSlug;
            $suffix = 2;
            $occupiedSlugs = array_fill_keys([
                'admin', 'api', 'assets', 'backend', 'frontend', 'images', 'index', 'uploads',
            ], true);
            foreach ($storedRecords as $candidate) {
                if (!empty($candidate['slug'])) {
                    $occupiedSlugs[$candidate['slug']] = true;
                }
            }
            foreach (cms_ensure_static_pages() as $page) {
                if (($page['deleted'] ?? '0') !== '1' && !empty($page['slug'])) {
                    $occupiedSlugs[$page['slug']] = true;
                }
            }
            foreach (cms_read_collection('categories') as $category) {
                if (!empty($category['slug'])) {
                    $occupiedSlugs[$category['slug']] = true;
                }
            }
            while (isset($occupiedSlugs[$slug])) {
                $slug = $baseSlug . '-' . $suffix;
                $suffix++;
            }
            $input['slug'] = $slug;
        }
        $record = cms_sanitize_record($collection, $input, $existing);
        if ($collection === 'products' || $collection === 'categories') {
            foreach ($storedRecords as $candidate) {
                if (($candidate['id'] ?? '') !== $id
                    && ($candidate['slug'] ?? '') === $record['slug']) {
                    cms_json_response(409, ['error' => 'That URL slug is already in use for this section.']);
                }
            }
            if (in_array($record['slug'], ['admin', 'api', 'assets', 'backend', 'frontend', 'images', 'index', 'uploads'], true)) {
                cms_json_response(422, ['error' => 'Choose a URL slug that does not conflict with a reserved site route.']);
            }
            if ($collection === 'products') {
                foreach (cms_ensure_static_pages() as $page) {
                    if (($page['deleted'] ?? '0') !== '1' && ($page['slug'] ?? '') === $record['slug']) {
                        cms_json_response(409, ['error' => 'That URL is already used by a website page.']);
                    }
                }
                foreach (cms_read_collection('categories') as $category) {
                    if (($category['slug'] ?? '') === $record['slug']) {
                        cms_json_response(409, ['error' => 'That URL is already used by a product category.']);
                    }
                }
            } else {
                foreach (cms_read_collection('products') as $product) {
                    if (($product['slug'] ?? '') === $record['slug']) {
                        cms_json_response(409, ['error' => 'That URL is already used by a product.']);
                    }
                }
            }
        }
        if ($collection === 'pages') {
            if ($existing !== null && ($existing['deleted'] ?? '0') === '1') {
                cms_json_response(404, ['error' => 'The page no longer exists.']);
            }
            if (!preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/', $record['slug'])
                || in_array($record['slug'], ['admin', 'api', 'assets', 'backend', 'frontend', 'images', 'uploads'], true)) {
                cms_json_response(422, ['error' => 'Use a lowercase URL slug with letters, numbers and single hyphens.']);
            }
            foreach ($storedRecords as $candidate) {
                if (($candidate['deleted'] ?? '0') !== '1'
                    && ($candidate['id'] ?? '') !== $id
                    && ($candidate['slug'] ?? '') === $record['slug']) {
                    cms_json_response(409, ['error' => 'That page URL is already in use.']);
                }
            }
            foreach (cms_read_collection('products') as $product) {
                if (($product['slug'] ?? '') === $record['slug']) {
                    cms_json_response(409, ['error' => 'That page URL is already used by a product.']);
                }
            }
            $sourceFile = $existing['sourceFile'] ?? '';
            $templatePath = preg_match('/\A[a-z0-9-]+\.html\z/i', $sourceFile)
                ? dirname(__DIR__) . '/frontend/' . $sourceFile
                : dirname(__DIR__) . '/frontend/cms-page-template.html';
            $record['content'] = cms_sanitize_page_content($record['content'], $templatePath);
            $record['sourceFile'] = $sourceFile;
            $record['cmsManaged'] = '1';
            $record['deleted'] = '0';
        }
        if ($collection === 'users') {
            $configuredUsername = getenv('ADMIN_USERNAME');
            if ($configuredUsername !== false && $record['username'] === $configuredUsername) {
                cms_json_response(409, ['error' => 'That username is reserved for the configured administrator.']);
            }
            foreach (cms_read_collection('users') as $candidate) {
                if (($candidate['username'] ?? '') === $record['username']
                    && ($candidate['id'] ?? '') !== $id) {
                    cms_json_response(409, ['error' => 'That username is already in use.']);
                }
            }
            if ($id !== '' && $existing !== null && $existing['username'] === $user['username']
                && $record['active'] !== '1') {
                cms_json_response(422, ['error' => 'You cannot deactivate your own account.']);
            }
        }
        if ($existing !== null) {
            $record['id'] = $existing['id'];
        }
        if ($collection === 'pages') {
            $result = cms_save_page_record($record);
            if ($result['failure'] === 'duplicate') {
                cms_json_response(409, ['error' => 'That page URL is already in use.']);
            }
            if ($result['failure'] !== null) {
                cms_json_response(404, ['error' => 'The page no longer exists.']);
            }
            $saved = $result['record'];
        } else {
            $saved = cms_save_record($collection, $record);
        }
        cms_log_activity($user['username'], $existing === null ? 'created' : 'updated', $collection);
        cms_json_response(200, ['record' => $collection === 'users' ? cms_safe_user_record($saved) : $saved]);
    }

    if ($action === 'delete') {
        cms_require_admin($user);
        $collection = isset($data['collection']) ? (string) $data['collection'] : '';
        $id = isset($data['id']) ? (string) $data['id'] : '';
        if (!in_array($collection, ['pages', 'products', 'categories', 'navigation', 'seo', 'media', 'users', 'enquiries'], true)
            || $id === '') {
            cms_json_response(400, ['error' => 'This item cannot be deleted.']);
        }
        $records = $collection === 'pages'
            ? cms_ensure_static_pages()
            : ($collection === 'media' ? cms_ensure_static_media() : cms_read_collection($collection));
        $mediaPaths = [];
        $mediaStorageKeys = [];
        if ($collection === 'categories') {
            $category = null;
            foreach ($records as $candidate) {
                if (($candidate['id'] ?? '') === $id) {
                    $category = $candidate;
                    break;
                }
            }
            if ($category === null) {
                cms_json_response(404, ['error' => 'The category no longer exists.']);
            }
            foreach ($records as $candidate) {
                if (($candidate['parentId'] ?? '') === $id) {
                    cms_json_response(409, ['error' => 'Move or delete this category\'s subcategories before deleting it.']);
                }
            }
            foreach (cms_read_collection('products') as $product) {
                if (($product['category'] ?? '') === $id
                    || ($product['category'] ?? '') === ($category['slug'] ?? '')
                    || ($product['category'] ?? '') === ($category['title'] ?? '')) {
                    cms_json_response(409, ['error' => 'Move or delete this category\'s products before deleting it.']);
                }
            }
        }
        if ($collection === 'media') {
            $mediaRecord = null;
            foreach ($records as $candidate) {
                if (($candidate['id'] ?? '') === $id) {
                    $mediaRecord = $candidate;
                    break;
                }
            }
            if ($mediaRecord === null) {
                cms_json_response(404, ['error' => 'The media item no longer exists.']);
            }
            $usage = cms_media_collect_usage($records);
            if (!empty($usage[$id])) {
                cms_json_response(409, [
                    'error' => 'This image is still in use and cannot be deleted.',
                    'usedBy' => $usage[$id],
                ]);
            }
            if (!empty($mediaRecord['storageKey'])) {
                $mediaStorageKeys[] = (string) $mediaRecord['storageKey'];
            }
            if (!empty($mediaRecord['sourcePath'])) {
                $mediaPaths[] = cms_media_resolve_path($mediaRecord, true);
                $mediaPaths[] = cms_media_resolve_path($mediaRecord);
            } else {
                $mediaPaths[] = cms_media_resolve_path($mediaRecord);
            }
        }
        foreach ($records as $record) {
            if (($record['id'] ?? '') === $id && $collection === 'users'
                && ($record['username'] ?? '') === $user['username']) {
                cms_json_response(422, ['error' => 'You cannot delete your own account.']);
            }
        }
        if ($collection === 'pages') {
            $found = cms_with_storage_lock(function () use ($id) {
                $currentPages = cms_read_collection_unlocked('pages');
                foreach ($currentPages as $index => $record) {
                    if (($record['id'] ?? '') === $id && ($record['deleted'] ?? '0') !== '1') {
                        $currentPages[$index]['deleted'] = '1';
                        $currentPages[$index]['status'] = 'draft';
                        $currentPages[$index]['updatedAt'] = gmdate('c');
                        cms_write_collection_unlocked('pages', $currentPages);
                        return true;
                    }
                }
                return false;
            });
        } elseif (!cms_delete_record($collection, $id)) {
            cms_json_response(404, ['error' => 'The item no longer exists.']);
        }
        if ($collection === 'pages' && !$found) {
            cms_json_response(404, ['error' => 'The item no longer exists.']);
        }
        foreach ($mediaPaths as $mediaPath) {
            if (is_file($mediaPath) && !unlink($mediaPath)) {
                throw new RuntimeException('A media file could not be deleted.');
            }
        }
        foreach (array_unique($mediaStorageKeys ?? []) as $storageKey) {
            cms_media_storage_delete($storageKey);
        }
        cms_log_activity($user['username'], 'deleted', $collection);
        cms_json_response(200, ['success' => true]);
    }

    cms_json_response(400, ['error' => 'Unknown CMS action.']);
} catch (Throwable $error) {
    error_log('[Danfrost CMS] ' . $error->getMessage());
    cms_json_response(500, ['error' => 'The CMS request failed. Check the server error log for details.']);
}
