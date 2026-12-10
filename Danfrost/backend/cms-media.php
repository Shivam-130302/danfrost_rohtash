<?php

require_once __DIR__ . '/cms-storage.php';

function cms_media_mime_extensions()
{
    return [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
}

function cms_media_normalize_path($value)
{
    $path = parse_url((string) $value, PHP_URL_PATH);
    if (!is_string($path) || $path === '') {
        return '';
    }
    $path = rawurldecode(str_replace('\\', '/', $path));
    $path = preg_replace('~^(?:\./|/)+~', '', $path);
    if (strpos($path, 'frontend/') === 0) {
        $path = substr($path, strlen('frontend/'));
    }
    return strtolower($path);
}

function cms_media_image_dimensions($width, $height)
{
    return $width > 0 && $height > 0 && $width <= 10000 && $height <= 10000
        && $width * $height <= 40000000;
}

function cms_media_svg_dimensions($root)
{
    $width = preg_match('/\A([0-9]+)(?:px)?\z/i', $root->getAttribute('width'), $matches)
        ? (int) $matches[1]
        : 0;
    $height = preg_match('/\A([0-9]+)(?:px)?\z/i', $root->getAttribute('height'), $matches)
        ? (int) $matches[1]
        : 0;
    if (($width === 0 || $height === 0)
        && preg_match('/\A\s*-?[0-9.]+\s+-?[0-9.]+\s+([0-9.]+)\s+([0-9.]+)\s*\z/', $root->getAttribute('viewBox'), $matches)) {
        $width = (int) ceil((float) $matches[1]);
        $height = (int) ceil((float) $matches[2]);
    }
    return [$width, $height];
}

function cms_media_clean_svg_node($parent, &$elementCount, &$invalid, $depth = 0)
{
    $allowedElements = [
        'svg', 'g', 'path', 'rect', 'circle', 'ellipse', 'line', 'polyline',
        'polygon', 'text', 'tspan', 'defs', 'lineargradient', 'radialgradient',
        'stop', 'clippath', 'mask', 'title', 'desc', 'use',
    ];
    $allowedAttributes = [
        'class', 'clip-path', 'cliprule', 'cx', 'cy', 'd', 'dx', 'dy',
        'fill', 'fill-opacity', 'fill-rule', 'font-family', 'font-size',
        'font-weight', 'gradienttransform', 'gradientunits', 'height', 'href',
        'id', 'letter-spacing', 'mask', 'maskunits', 'offset', 'opacity',
        'points', 'preserveaspectratio', 'r', 'rx', 'ry', 'stop-color',
        'stop-opacity', 'stroke', 'stroke-dasharray', 'stroke-dashoffset',
        'stroke-linecap', 'stroke-linejoin', 'stroke-miterlimit', 'stroke-opacity',
        'stroke-width', 'text-anchor', 'transform', 'version', 'viewbox',
        'width', 'x', 'x1', 'x2', 'y', 'y1', 'y2', 'xmlns',
    ];
    $allowedReferenceAttributes = ['clip-path', 'fill', 'href', 'mask', 'stroke'];
    $cleanAttributes = function ($element) use ($allowedAttributes, $allowedReferenceAttributes) {
        foreach (iterator_to_array($element->attributes) as $attribute) {
            $name = strtolower($attribute->nodeName);
            $value = trim($attribute->value);
            $keep = in_array($name, $allowedAttributes, true)
                && strlen($value) <= 100000
                && !preg_match('/[\x00-\x1f\x7f]/', $value);
            if (strpos($name, 'on') === 0 || $name === 'style'
                || strpos($name, 'xmlns:') === 0) {
                $keep = false;
            } elseif ($name === 'href') {
                $keep = $keep && preg_match('/\A#[A-Za-z_][A-Za-z0-9_.:-]*\z/', $value);
            } elseif (in_array($name, $allowedReferenceAttributes, true)
                && stripos($value, 'url(') !== false) {
                $keep = $keep && preg_match('/\Aurl\(\s*#[A-Za-z_][A-Za-z0-9_.:-]*\s*\)\z/i', $value);
            }
            if (!$keep) {
                $element->removeAttributeNode($attribute);
            }
        }
    };

    if ($parent instanceof DOMElement) {
        $cleanAttributes($parent);
    }

    for ($node = $parent->firstChild; $node !== null;) {
        $next = $node->nextSibling;
        if ($node instanceof DOMComment || $node instanceof DOMProcessingInstruction) {
            $parent->removeChild($node);
        } elseif ($node instanceof DOMElement) {
            $elementCount++;
            $tag = strtolower($node->localName);
            if ($elementCount > 5000 || $depth > 64 || !in_array($tag, $allowedElements, true)) {
                if ($depth > 64) {
                    $invalid = true;
                }
                $parent->removeChild($node);
            } else {
                cms_media_clean_svg_node($node, $elementCount, $invalid, $depth + 1);
            }
        }
        $node = $next;
    }
}

function cms_media_sanitize_svg($contents)
{
    if (strlen($contents) > 1024 * 1024 || preg_match('/<!DOCTYPE|<!ENTITY|<\?xml-stylesheet/i', $contents)) {
        throw new InvalidArgumentException('SVG files must be under 1 MB and cannot include DTDs or external stylesheets.');
    }

    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadXML($contents, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    $root = $document->documentElement;
    if (!$loaded || !$root || strtolower($root->tagName) !== 'svg') {
        throw new InvalidArgumentException('Upload a valid SVG image.');
    }
    if (!$root->hasAttribute('xmlns')) {
        $root->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
    }

    list($width, $height) = cms_media_svg_dimensions($root);
    if (!cms_media_image_dimensions($width, $height)) {
        throw new InvalidArgumentException('SVG images need valid dimensions up to 10,000 pixels per side.');
    }
    $elementCount = 1;
    $invalid = false;
    cms_media_clean_svg_node($root, $elementCount, $invalid);
    if ($invalid || $elementCount === 0 || $elementCount > 5000) {
        throw new InvalidArgumentException('This SVG contains too many image elements.');
    }
    $output = $document->saveXML($root);
    if ($output === false || strlen($output) > 1024 * 1024) {
        throw new InvalidArgumentException('The sanitized SVG is larger than 1 MB.');
    }

    return ['contents' => $output, 'width' => $width, 'height' => $height];
}

function cms_media_validate_upload($file, $expectedMime = null)
{
    if (!isset($file['error'], $file['size'], $file['tmp_name'])
        || $file['error'] !== UPLOAD_ERR_OK
        || !is_uploaded_file($file['tmp_name'])) {
        $error = isset($file['error']) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;
        $message = $error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE
            ? 'The image exceeds the server upload limit.'
            : 'Choose a valid image file to upload.';
        throw new InvalidArgumentException($message);
    }
    $extension = strtolower(pathinfo((string) ($file['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($extension, ['jpg', 'jpeg', 'png', 'webp', 'gif', 'svg'], true)) {
        throw new InvalidArgumentException('Upload a JPG, JPEG, PNG, WebP or SVG image.');
    }
    if ($extension === 'svg') {
        if ((int) $file['size'] < 1 || (int) $file['size'] > 1024 * 1024) {
            throw new InvalidArgumentException('SVG files must be no larger than 1 MB.');
        }
        $contents = file_get_contents($file['tmp_name']);
        if ($contents === false) {
            throw new RuntimeException('The uploaded SVG could not be read.');
        }
        $svg = cms_media_sanitize_svg($contents);
        if ($expectedMime !== null && $expectedMime !== 'image/svg+xml') {
            throw new InvalidArgumentException('Replace this image with a file in the same format.');
        }
        return [
            'mime' => 'image/svg+xml',
            'extension' => 'svg',
            'size' => strlen($svg['contents']),
            'width' => $svg['width'],
            'height' => $svg['height'],
            'contents' => $svg['contents'],
        ];
    }

    $fileSize = (int) $file['size'];
    if ($fileSize < 1 || $fileSize > 4 * 1024 * 1024) {
        throw new InvalidArgumentException('Images must be no larger than 4 MB after optimization for reliable serverless uploads.');
    }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $extensions = cms_media_mime_extensions();
    $expectedMimes = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
        'gif' => 'image/gif',
    ];
    $image = @getimagesize($file['tmp_name']);
    if (!isset($extensions[$mime]) || $image === false || $image['mime'] !== $mime
        || $mime !== $expectedMimes[$extension]
        || !cms_media_image_dimensions((int) $image[0], (int) $image[1])) {
        throw new InvalidArgumentException('Upload a valid JPG, JPEG, PNG, WebP or GIF image with dimensions up to 10,000 pixels per side.');
    }
    if ($expectedMime !== null && $mime !== $expectedMime) {
        throw new InvalidArgumentException('Replace this image with a file in the same format.');
    }

    return [
        'mime' => $mime,
        'extension' => $extensions[$mime],
        'size' => $fileSize,
        'width' => (int) $image[0],
        'height' => (int) $image[1],
        'tmpName' => $file['tmp_name'],
    ];
}

function cms_media_supabase_storage_config()
{
    $url = rtrim(trim((string) getenv('SUPABASE_URL')), '/');
    $token = trim((string) getenv('SUPABASE_SERVICE_ROLE_KEY'));
    $bucket = trim((string) (getenv('SUPABASE_STORAGE_BUCKET') ?: 'cms-media'));
    if ($url === '' || $token === '') {
        if (getenv('VERCEL') === '1') {
            throw new RuntimeException('Configure SUPABASE_URL and SUPABASE_SERVICE_ROLE_KEY for persistent CMS media.');
        }
        return null;
    }
    if (filter_var($url, FILTER_VALIDATE_URL) === false || !preg_match('/\A[a-z0-9][a-z0-9._-]{0,62}\z/i', $bucket)) {
        throw new RuntimeException('Supabase media storage configuration is invalid.');
    }
    return ['url' => $url, 'token' => $token, 'bucket' => $bucket];
}

function cms_media_storage_object_url($key, $public = false)
{
    $config = cms_media_supabase_storage_config();
    if ($config === null) {
        return '';
    }
    $encodedKey = implode('/', array_map('rawurlencode', explode('/', ltrim((string) $key, '/'))));
    return $config['url'] . '/storage/v1/object/' . ($public ? 'public/' : '')
        . rawurlencode($config['bucket']) . '/' . $encodedKey;
}

function cms_media_storage_request($method, $key, $body = null, $mime = null)
{
    $config = cms_media_supabase_storage_config();
    if ($config === null || !function_exists('curl_init')) {
        throw new RuntimeException('Supabase Storage requires the PHP cURL extension and valid storage settings.');
    }
    $encodedKey = implode('/', array_map('rawurlencode', explode('/', ltrim((string) $key, '/'))));
    $endpoint = $config['url'] . '/storage/v1/object/' . rawurlencode($config['bucket']);
    if ($method !== 'DELETE') {
        $endpoint .= '/' . $encodedKey;
    } else {
        $body = json_encode(['prefixes' => [(string) $key]], JSON_UNESCAPED_SLASHES);
    }
    $headers = [
        'apikey: ' . $config['token'],
        'Authorization: Bearer ' . $config['token'],
        'Content-Type: ' . ($mime ?: 'application/json'),
    ];
    if ($method === 'PUT') {
        $headers[] = 'x-upsert: true';
    }
    $handle = curl_init($endpoint);
    curl_setopt_array($handle, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 25,
    ]);
    if ($body !== null) {
        curl_setopt($handle, CURLOPT_POSTFIELDS, $body);
    }
    $response = curl_exec($handle);
    $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
    $error = curl_error($handle);
    curl_close($handle);
    if ($response === false || $status < 200 || $status >= 300) {
        error_log('[Danfrost CMS] Supabase Storage request failed (' . $status . '): ' . $error);
        throw new RuntimeException('The media file could not be saved to Supabase Storage.');
    }
    return $response;
}

function cms_media_storage_delete($key)
{
    if (trim((string) $key) === '') {
        return;
    }
    cms_media_storage_request('DELETE', $key);
}

function cms_media_write_uploaded_file($target, $image, $storageKey = '')
{
    $storage = cms_media_supabase_storage_config();
    if ($storage !== null && $storageKey !== '') {
        $contents = isset($image['contents'])
            ? $image['contents']
            : file_get_contents($image['tmpName']);
        if (!is_string($contents)) {
            throw new RuntimeException('The uploaded image could not be read.');
        }
        cms_media_storage_request('PUT', $storageKey, $contents, $image['mime']);
        return cms_media_storage_object_url($storageKey, true);
    }
    $directory = dirname($target);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The image directory could not be created.');
    }

    $temporary = $directory . DIRECTORY_SEPARATOR . '.cms-' . bin2hex(random_bytes(12)) . '.tmp';
    if (isset($image['contents'])) {
        $written = file_put_contents($temporary, $image['contents'], LOCK_EX);
        if ($written === false || $written !== strlen($image['contents'])) {
            @unlink($temporary);
            throw new RuntimeException('The sanitized image could not be written.');
        }
    } elseif (!move_uploaded_file($image['tmpName'], $temporary)) {
        throw new RuntimeException('The uploaded image could not be staged.');
    }

    $backup = null;
    if (is_file($target)) {
        $backup = $target . '.' . bin2hex(random_bytes(8)) . '.bak';
        if (!rename($target, $backup)) {
            @unlink($temporary);
            throw new RuntimeException('The existing image could not be backed up for replacement.');
        }
    }
    if (!rename($temporary, $target)) {
        @unlink($temporary);
        if ($backup !== null && !rename($backup, $target)) {
            throw new RuntimeException('The replacement failed and the original image could not be restored.');
        }
        throw new RuntimeException('The replacement image could not be installed.');
    }
    if ($backup !== null && !unlink($backup)) {
        throw new RuntimeException('The replacement succeeded, but its temporary backup could not be removed.');
    }
    @chmod($target, 0644);
    return '';
}

function cms_media_apply_storage_replacements($html)
{
    if (!cms_database_enabled()) {
        return $html;
    }
    $records = cms_media_migrate_local_storage_records(cms_read_collection('media'));
    foreach ($records as $record) {
        $source = trim((string) ($record['sourcePath'] ?? ''));
        $key = trim((string) ($record['storageKey'] ?? ''));
        if ($key === '') {
            continue;
        }
        $url = cms_media_storage_object_url($key, true);
        if ($url === '') {
            continue;
        }
        if ($source !== '' && strpos($key, 'replacements/') === 0) {
            $variants = [
                '/' . $source,
                '/frontend/' . $source,
                'frontend/' . $source,
                '../' . $source,
                './' . $source,
            ];
        } elseif (strpos($key, 'uploads/') === 0) {
            $variants = [
                '/uploads/' . basename($key),
                '/frontend/uploads/' . basename($key),
                'frontend/uploads/' . basename($key),
                '../uploads/' . basename($key),
                './uploads/' . basename($key),
            ];
        } else {
            continue;
        }
        $html = str_replace($variants, $url, $html);
    }
    return $html;
}

function cms_media_migrate_local_storage_records($records)
{
    if (!cms_database_enabled()) {
        return $records;
    }
    foreach ($records as $index => $record) {
        if (!empty($record['storageKey'])) {
            continue;
        }
        $target = '';
        $key = '';
        if (!empty($record['sourcePath'])) {
            $target = cms_media_resolve_path($record, true);
            $key = 'replacements/' . ltrim((string) $record['sourcePath'], '/');
        } elseif (preg_match('~\A/uploads/([a-f0-9]{32}\.(?:jpg|png|webp|gif|svg))\z~i', (string) ($record['url'] ?? ''), $matches)) {
            $target = cms_media_resolve_path($record);
            $key = 'uploads/' . $matches[1];
        }
        if ($target === '' || !is_file($target)) {
            continue;
        }
        $contents = file_get_contents($target);
        if (!is_string($contents)) {
            continue;
        }
        $record['storageKey'] = $key;
        $record['url'] = cms_media_storage_object_url($key, true);
        cms_media_storage_request('PUT', $key, $contents, (string) ($record['type'] ?? 'application/octet-stream'));
        cms_save_record('media', $record);
        $records[$index] = $record;
    }
    return $records;
}

function cms_media_read_alt_text()
{
    $altText = [];
    foreach (glob(dirname(__DIR__) . '/frontend/*.html') ?: [] as $path) {
        $html = file_get_contents($path);
        if ($html === false) {
            continue;
        }
        $document = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded) {
            continue;
        }
        foreach ($document->getElementsByTagName('img') as $image) {
            if (!$image instanceof DOMElement || !$image->hasAttribute('src')) {
                continue;
            }
            $relative = cms_media_normalize_path($image->getAttribute('src'));
            if ($relative !== '' && $image->getAttribute('alt') !== '') {
                $altText[$relative] = $image->getAttribute('alt');
            }
        }
    }
    return $altText;
}

function cms_media_static_files()
{
    $frontend = realpath(dirname(__DIR__) . '/frontend');
    if ($frontend === false) {
        throw new RuntimeException('Website media could not be located.');
    }

    $files = [];
    foreach (['images', 'assets'] as $directoryName) {
        $directory = $frontend . DIRECTORY_SEPARATOR . $directoryName;
        if (!is_dir($directory)) {
            continue;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || $file->isLink()
                || !preg_match('/\A(?:jpe?g|png|webp|gif|svg)\z/i', $file->getExtension())) {
                continue;
            }
            $realPath = realpath($file->getPathname());
            if ($realPath === false || strpos($realPath, $frontend . DIRECTORY_SEPARATOR) !== 0) {
                continue;
            }
            $relative = str_replace('\\', '/', substr($realPath, strlen($frontend) + 1));
            $extension = strtolower(pathinfo($realPath, PATHINFO_EXTENSION));
            if ($extension === 'svg') {
                $contents = file_get_contents($realPath);
                if ($contents === false) {
                    continue;
                }
                try {
                    $details = cms_media_sanitize_svg($contents);
                    $mime = 'image/svg+xml';
                    $width = $details['width'];
                    $height = $details['height'];
                } catch (InvalidArgumentException $error) {
                    continue;
                }
            } else {
                $image = @getimagesize($realPath);
                if ($image === false) {
                    continue;
                }
                $mime = $image['mime'];
                $width = (int) $image[0];
                $height = (int) $image[1];
            }
            $files[] = [
                'sourcePath' => $relative,
                'filename' => basename($realPath),
                'url' => '/' . $relative,
                'type' => $mime,
                'size' => (string) filesize($realPath),
                'width' => (string) $width,
                'height' => (string) $height,
                'folder' => $directoryName === 'images' ? 'Website images' : 'Site assets',
            ];
        }
    }
    return $files;
}

function cms_ensure_static_media()
{
    $files = cms_media_static_files();
    $altText = cms_media_read_alt_text();
    $records = cms_with_storage_lock(function () use ($files, $altText) {
        $records = cms_read_collection_unlocked('media');
        $knownSources = [];
        foreach ($records as $record) {
            if (!empty($record['sourcePath'])) {
                $knownSources[$record['sourcePath']] = true;
            }
        }

        $changed = false;
        foreach ($files as $file) {
            if (isset($knownSources[$file['sourcePath']])) {
                continue;
            }
            $file['id'] = 'static-' . substr(hash('sha256', $file['sourcePath']), 0, 24);
            $file['alt'] = $altText[cms_media_normalize_path($file['sourcePath'])] ?? '';
            $file['isStatic'] = '1';
            $file['createdAt'] = gmdate('c');
            $file['updatedAt'] = gmdate('c');
            $records[] = $file;
            $knownSources[$file['sourcePath']] = true;
            $changed = true;
        }
        if ($changed) {
            cms_write_collection_unlocked('media', $records);
        }
        return $records;
    });

    $records = cms_media_migrate_local_storage_records($records);
    return cms_database_enabled() ? cms_read_collection('media') : $records;
}

function cms_media_extract_paths($text)
{
    preg_match_all(
        '~(?:\.\./|\.?/|/)*(?:frontend/)?((?:images|assets|uploads)/[A-Za-z0-9._%+\- /]+\.(?:jpe?g|png|webp|gif|svg))~i',
        (string) $text,
        $matches
    );
    return isset($matches[1]) ? $matches[1] : [];
}

function cms_media_collect_usage($records)
{
    $pathToId = [];
    $usage = [];
    foreach ($records as $record) {
        $id = (string) ($record['id'] ?? '');
        $usage[$id] = [];
        foreach ([$record['sourcePath'] ?? '', $record['url'] ?? '', $record['storageKey'] ?? ''] as $path) {
            $normalized = cms_media_normalize_path($path);
            if ($normalized !== '') {
                $pathToId[$normalized] = $id;
            }
        }
    }

    $markText = function ($text, $label) use (&$usage, $pathToId) {
        foreach (cms_media_extract_paths($text) as $path) {
            $normalized = cms_media_normalize_path($path);
            if (isset($pathToId[$normalized])) {
                $id = $pathToId[$normalized];
                if (!in_array($label, $usage[$id], true)) {
                    $usage[$id][] = $label;
                }
            }
        }
    };

    foreach (cms_read_collection('pages') as $page) {
        if (($page['deleted'] ?? '0') !== '1') {
            $markText($page['content'] ?? '', 'Page: ' . ($page['title'] ?? 'Untitled'));
        }
    }
    foreach (cms_read_collection('products') as $product) {
        $label = 'Product: ' . ($product['title'] ?? 'Untitled');
        $markText($product['image'] ?? '', $label);
        $markText($product['images'] ?? '', $label);
    }
    foreach (cms_read_collection('categories') as $category) {
        $markText($category['image'] ?? '', 'Category: ' . ($category['title'] ?? 'Untitled'));
    }
    foreach (cms_read_collection('settings') as $settings) {
        foreach (['logo', 'header', 'footer'] as $field) {
            $markText($settings[$field] ?? '', 'Website settings');
        }
    }

    $frontend = dirname(__DIR__) . '/frontend';
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($frontend, FilesystemIterator::SKIP_DOTS)
    );
    foreach ($iterator as $file) {
        if (!$file->isFile() || !in_array(strtolower($file->getExtension()), ['css', 'html', 'js'], true)) {
            continue;
        }
        $contents = file_get_contents($file->getPathname());
        if ($contents !== false) {
            $markText($contents, 'Source file: ' . $file->getFilename());
        }
    }

    return $usage;
}

function cms_media_resolve_path($record, $replacement = false)
{
    if (!empty($record['storageKey'])) {
        return '';
    }
    $frontend = dirname(__DIR__) . '/frontend';
    if (!empty($record['sourcePath'])) {
        $source = str_replace('\\', '/', (string) $record['sourcePath']);
        if (!preg_match('~\A(?:images|assets)/[A-Za-z0-9._/-]+\.(?:jpe?g|png|webp|gif|svg)\z~i', $source)
            || preg_match('~(?:\A|/)\.\.(?:/|\z)~', $source)) {
            throw new RuntimeException('The source media path is invalid.');
        }
        if ($replacement) {
            return $frontend . '/uploads/replacements/' . $source;
        }
        return $frontend . '/' . $source;
    }

    $filename = (string) ($record['filename'] ?? '');
    if (!preg_match('/\A[a-f0-9]{32}\.(?:jpg|png|webp|gif|svg)\z/i', $filename)) {
        throw new RuntimeException('The uploaded media filename is invalid.');
    }
    return $frontend . '/uploads/' . $filename;
}

function cms_media_usage_records($records)
{
    $usage = cms_media_collect_usage($records);
    foreach ($records as &$record) {
        $usedBy = $usage[$record['id']] ?? [];
        $record['usedBy'] = $usedBy;
        $record['usageCount'] = count($usedBy);
    }
    unset($record);
    return $records;
}
