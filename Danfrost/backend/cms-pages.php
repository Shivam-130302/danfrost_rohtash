<?php

function cms_page_files()
{
    $files = glob(dirname(__DIR__) . '/frontend/*.html');
    if ($files === false) {
        throw new RuntimeException('Website pages could not be enumerated.');
    }

    return array_values(array_filter($files, function ($file) {
        return !in_array(basename($file), ['header.html', 'footer.html', 'cms-page-template.html'], true);
    }));
}

function cms_page_document($html)
{
    $document = new DOMDocument('1.0', 'UTF-8');
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) {
        throw new RuntimeException('A page template could not be parsed.');
    }
    return $document;
}

function cms_page_source_document($sourceFile)
{
    if (!preg_match('/\A[a-z0-9][a-z0-9-]*\.html\z/i', (string) $sourceFile)) {
        return null;
    }

    $frontend = realpath(dirname(__DIR__) . '/frontend');
    $sourcePath = $frontend === false
        ? false
        : realpath($frontend . DIRECTORY_SEPARATOR . $sourceFile);
    if ($frontend === false || $sourcePath === false
        || strpos($sourcePath, $frontend . DIRECTORY_SEPARATOR) !== 0 || !is_file($sourcePath)) {
        return null;
    }

    $html = file_get_contents($sourcePath);
    if ($html === false) {
        throw new RuntimeException('The original page could not be read for preview styles.');
    }
    return cms_page_document($html);
}

function cms_page_source_stylesheets($page)
{
    $document = cms_page_source_document($page['sourceFile'] ?? '');
    if ($document === null) {
        return [];
    }
    $frontend = realpath(dirname(__DIR__) . '/frontend');
    $cssDirectory = realpath($frontend . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'css');
    if ($cssDirectory === false) {
        return [];
    }

    $stylesheets = [];
    foreach ($document->getElementsByTagName('link') as $link) {
        if (!$link instanceof DOMElement
            || !in_array('stylesheet', preg_split('/\s+/', strtolower(trim($link->getAttribute('rel')))), true)) {
            continue;
        }

        $href = trim($link->getAttribute('href'));
        $url = parse_url($href);
        if ($url === false || isset($url['scheme']) || isset($url['host'])) {
            continue;
        }
        $path = rawurldecode(str_replace('\\', '/', (string) ($url['path'] ?? '')));
        $path = preg_replace('~\A(?:\./|/)+~', '', $path);
        if (strpos($path, 'frontend/') === 0) {
            $path = substr($path, strlen('frontend/'));
        }
        if (!preg_match('~\Aassets/css/[A-Za-z0-9._/-]+\.css\z~i', $path)
            || preg_match('~(?:\A|/)\.\.(?:/|\z)~', $path)) {
            continue;
        }

        $stylesheetPath = realpath($frontend . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path));
        if ($stylesheetPath === false || !is_file($stylesheetPath)
            || strpos($stylesheetPath, $cssDirectory . DIRECTORY_SEPARATOR) !== 0) {
            continue;
        }
        $stylesheets[] = '/frontend/' . $path;
    }

    $cssFiles = glob($cssDirectory . DIRECTORY_SEPARATOR . '*.css');
    if ($cssFiles === false) {
        throw new RuntimeException('Page preview stylesheets could not be enumerated.');
    }
    foreach ($cssFiles as $stylesheetPath) {
        $resolvedPath = realpath($stylesheetPath);
        if ($resolvedPath === false || !is_file($resolvedPath)
            || strpos($resolvedPath, $cssDirectory . DIRECTORY_SEPARATOR) !== 0) {
            continue;
        }
        $stylesheets[] = '/frontend/assets/css/' . rawurlencode(basename($resolvedPath));
    }

    return array_values(array_unique($stylesheets));
}

function cms_page_body_html($document)
{
    $body = $document->getElementsByTagName('body')->item(0);
    if (!$body) {
        return '';
    }

    $html = '';
    foreach ($body->childNodes as $child) {
        $html .= $document->saveHTML($child);
    }
    return $html;
}

function cms_page_remove_shared_chrome($html)
{
    $document = cms_page_document(
        '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>'
    );
    $body = $document->getElementsByTagName('body')->item(0);
    if (!$body) {
        return '';
    }

    $remove = [];
    foreach ($body->getElementsByTagName('*') as $element) {
        if (!$element instanceof DOMElement) {
            continue;
        }
        $id = $element->getAttribute('id');
        $classes = preg_split('/\s+/', trim($element->getAttribute('class')));
        if (in_array($id, ['cms-site-header', 'cms-site-footer'], true)
            || in_array('main-header', $classes, true)
            || in_array('main-footer', $classes, true)) {
            $remove[] = $element;
        }
    }
    foreach ($remove as $element) {
        if ($element->parentNode) {
            $element->parentNode->removeChild($element);
        }
    }

    return cms_page_body_html($document);
}

function cms_ensure_static_pages()
{
    $pageFiles = cms_page_files();
    return cms_with_storage_lock(function () use ($pageFiles) {
        $records = cms_read_collection_unlocked('pages');
        $knownFiles = [];
        foreach ($records as $record) {
            if (!empty($record['sourceFile'])) {
                $knownFiles[$record['sourceFile']] = true;
            }
        }

        $changed = false;
        foreach ($pageFiles as $path) {
            $filename = basename($path);
            if (isset($knownFiles[$filename])) {
                continue;
            }

            $html = file_get_contents($path);
            if ($html === false) {
                throw new RuntimeException('Website page could not be read: ' . $filename);
            }
            $document = cms_page_document($html);
            $titleNode = $document->getElementsByTagName('title')->item(0);
            $title = $titleNode ? trim($titleNode->textContent) : '';
            if ($title === '') {
                $title = ucwords(str_replace('-', ' ', basename($filename, '.html')));
            }
            $description = '';
            foreach ($document->getElementsByTagName('meta') as $meta) {
                if (!$meta instanceof DOMElement) {
                    continue;
                }
                if (strtolower($meta->getAttribute('name')) === 'description') {
                    $description = $meta->getAttribute('content');
                    break;
                }
            }

            $slug = basename($filename, '.html');
            $records[] = [
                'id' => 'static-' . $slug,
                'title' => $title,
                'slug' => $slug,
                'status' => 'published',
                'content' => cms_page_body_html($document),
                'metaTitle' => $title,
                'metaDescription' => $description,
                'sourceFile' => $filename,
                'cmsManaged' => '0',
                'deleted' => '0',
                'createdAt' => gmdate('c'),
                'updatedAt' => gmdate('c'),
            ];
            $knownFiles[$filename] = true;
            $changed = true;
        }

        if ($changed) {
            cms_write_collection_unlocked('pages', $records);
        }
        return $records;
    });
}

function cms_save_page_record($record)
{
    $failure = null;
    $saved = cms_with_storage_lock(function () use ($record, &$failure) {
        $records = cms_read_collection_unlocked('pages');
        $id = isset($record['id']) ? (string) $record['id'] : '';
        $existingIndex = null;
        if ($id !== '') {
            foreach ($records as $index => $candidate) {
                if (($candidate['id'] ?? '') === $id) {
                    $existingIndex = $index;
                    break;
                }
            }
            if ($existingIndex === null || ($records[$existingIndex]['deleted'] ?? '0') === '1') {
                $failure = 'missing';
                return null;
            }
        }

        foreach ($records as $candidate) {
            if (($candidate['deleted'] ?? '0') !== '1'
                && ($candidate['id'] ?? '') !== $id
                && ($candidate['slug'] ?? '') === $record['slug']) {
                $failure = 'duplicate';
                return null;
            }
        }

        $previousSlug = $existingIndex === null
            ? ''
            : (string) ($records[$existingIndex]['slug'] ?? '');
        $previousStatus = $existingIndex === null
            ? ''
            : (string) ($records[$existingIndex]['status'] ?? '');
        $now = gmdate('c');
        $record['id'] = $id !== '' ? $id : bin2hex(random_bytes(8));
        $record['createdAt'] = $existingIndex === null
            ? $now
            : ($records[$existingIndex]['createdAt'] ?? $now);
        $record['updatedAt'] = $now;
        if ($existingIndex === null) {
            array_unshift($records, $record);
        } else {
            $records[$existingIndex] = $record;
        }
        cms_write_collection_unlocked('pages', $records);
        if ($previousStatus === 'published' && ($record['status'] ?? '') === 'published'
            && $previousSlug !== '' && $previousSlug !== (string) ($record['slug'] ?? '')) {
            cms_record_slug_redirect_unlocked(
                $previousSlug,
                (string) ($record['slug'] ?? ''),
                'pages',
                $record['id']
            );
        }
        return $record;
    });

    return ['record' => $saved, 'failure' => $failure];
}

function cms_page_title($document, $title)
{
    $titles = $document->getElementsByTagName('title');
    if ($titles->length > 0) {
        $titleNode = $titles->item(0);
        $titleNode->textContent = $title;
        while ($titles->length > 1) {
            $titles->item(1)->parentNode->removeChild($titles->item(1));
        }
    } else {
        $head = $document->getElementsByTagName('head')->item(0);
        if ($head) {
            $titleNode = $document->createElement('title');
            $titleNode->appendChild($document->createTextNode($title));
            $head->insertBefore($titleNode, $head->firstChild);
        }
    }
}

function cms_page_description($document, $description)
{
    $head = $document->getElementsByTagName('head')->item(0);
    if (!$head) {
        return;
    }

    $matches = [];
    foreach ($document->getElementsByTagName('meta') as $meta) {
        if (!$meta instanceof DOMElement) {
            continue;
        }
        if (strtolower($meta->getAttribute('name')) === 'description') {
            $matches[] = $meta;
        }
    }
    if ($description === '') {
        foreach ($matches as $meta) {
            $meta->parentNode->removeChild($meta);
        }
        return;
    }

    $meta = count($matches) ? array_shift($matches) : $document->createElement('meta');
    $meta->setAttribute('name', 'description');
    $meta->setAttribute('content', $description);
    if (!$meta->parentNode) {
        $head->appendChild($meta);
    }
    foreach ($matches as $duplicate) {
        $duplicate->parentNode->removeChild($duplicate);
    }
}

function cms_site_origin()
{
    $configured = getenv('CMS_SITE_URL');
    $base = $configured === false || trim($configured) === ''
        ? 'https://danfrost.in'
        : trim($configured);
    $parts = parse_url($base);
    if ($parts === false || empty($parts['scheme']) || empty($parts['host'])
        || !in_array(strtolower($parts['scheme']), ['http', 'https'], true)
        || isset($parts['user']) || isset($parts['pass'])
        || isset($parts['query']) || isset($parts['fragment'])
        || isset($parts['path']) && trim($parts['path'], '/') !== '') {
        throw new RuntimeException('CMS_SITE_URL must be an HTTP or HTTPS site origin without a path.');
    }

    $origin = strtolower($parts['scheme']) . '://' . strtolower($parts['host']);
    if (isset($parts['port'])) {
        $origin .= ':' . $parts['port'];
    }
    return rtrim($origin, '/');
}

function cms_site_page_url($slug)
{
    $slug = (string) $slug;
    return cms_site_origin() . ($slug === 'index' ? '/' : '/' . rawurlencode($slug));
}

function cms_site_absolute_url($url)
{
    $url = trim((string) $url);
    if ($url === '') {
        return '';
    }
    if (preg_match('/\Ahttps?:\/\//i', $url)) {
        return $url;
    }
    if (preg_match('/\A[a-z][a-z0-9+.-]*:/i', $url)) {
        return '';
    }
    $normalized = cms_page_normalize_asset_url($url);
    if ($normalized === '' || $normalized[0] !== '/') {
        return '';
    }
    return cms_site_origin() . $normalized;
}

function cms_page_set_meta($document, $attribute, $name, $value)
{
    $head = $document->getElementsByTagName('head')->item(0);
    if (!$head) {
        return;
    }

    $matches = [];
    foreach ($document->getElementsByTagName('meta') as $meta) {
        if ($meta instanceof DOMElement
            && strcasecmp($meta->getAttribute($attribute), $name) === 0) {
            $matches[] = $meta;
        }
    }
    if ($value === '') {
        foreach ($matches as $meta) {
            $meta->parentNode->removeChild($meta);
        }
        return;
    }

    $meta = count($matches) ? array_shift($matches) : $document->createElement('meta');
    $meta->setAttribute($attribute, $name);
    $meta->setAttribute('content', $value);
    if (!$meta->parentNode) {
        $head->appendChild($meta);
    }
    foreach ($matches as $duplicate) {
        $duplicate->parentNode->removeChild($duplicate);
    }
}

function cms_page_set_canonical($document, $url)
{
    $head = $document->getElementsByTagName('head')->item(0);
    if (!$head) {
        return;
    }

    $matches = [];
    foreach ($document->getElementsByTagName('link') as $link) {
        if ($link instanceof DOMElement
            && in_array('canonical', preg_split('/\s+/', strtolower(trim($link->getAttribute('rel')))), true)) {
            $matches[] = $link;
        }
    }
    $link = count($matches) ? array_shift($matches) : $document->createElement('link');
    $link->setAttribute('rel', 'canonical');
    $link->setAttribute('href', $url);
    if (!$link->parentNode) {
        $head->appendChild($link);
    }
    foreach ($matches as $duplicate) {
        $duplicate->parentNode->removeChild($duplicate);
    }
}

function cms_page_apply_seo($document, $record, $slug, $preview, $fallbackDescription, $fallbackImage, $schemaType)
{
    $title = trim((string) ($record['metaTitle'] ?? '')) ?: trim((string) ($record['title'] ?? ''));
    $description = trim((string) ($record['metaDescription'] ?? '')) ?: trim((string) $fallbackDescription);
    $canonical = trim((string) ($record['canonicalUrl'] ?? ''));
    if ($canonical === '' || filter_var($canonical, FILTER_VALIDATE_URL) === false
        || !preg_match('/\Ahttps?:\/\//i', $canonical)) {
        $canonical = cms_site_page_url($slug);
    }

    cms_page_title($document, $title);
    cms_page_description($document, $description);
    cms_page_set_canonical($document, $canonical);

    $explicitImage = trim((string) ($record['ogImage'] ?? ''));
    $image = $explicitImage !== '' ? $explicitImage : trim((string) $fallbackImage);
    $imageAlt = trim((string) ($record['ogImageAlt'] ?? ''));
    if ($image === '') {
        $imageRoot = $document->getElementById('cms-page-content');
        if (!$imageRoot) {
            $imageRoot = $document->getElementsByTagName('main')->item(0);
        }
        if (!$imageRoot) {
            $imageRoot = $document->getElementsByTagName('body')->item(0);
        }
        $contentImages = $imageRoot ? $imageRoot->getElementsByTagName('img') : [];
        foreach ($contentImages as $imageNode) {
            if ($imageNode instanceof DOMElement && trim($imageNode->getAttribute('src')) !== '') {
                $image = $imageNode->getAttribute('src');
                if ($imageAlt === '') {
                    $imageAlt = trim($imageNode->getAttribute('alt'));
                }
                break;
            }
        }
    } elseif ($imageAlt === '' && $explicitImage === '') {
        $imageAlt = trim((string) ($record['imageAlt'] ?? ''));
    }
    $absoluteImage = cms_site_absolute_url($image);
    if ($imageAlt === '') {
        $imageAlt = $title;
    }

    cms_page_set_meta($document, 'name', 'robots', $preview
        ? 'noindex, nofollow'
        : (($record['robots'] ?? 'index') === 'noindex' ? 'noindex, follow' : 'index, follow'));
    cms_page_set_meta($document, 'property', 'og:title', trim((string) ($record['ogTitle'] ?? '')) ?: $title);
    cms_page_set_meta($document, 'property', 'og:description', trim((string) ($record['ogDescription'] ?? '')) ?: $description);
    cms_page_set_meta($document, 'property', 'og:url', $canonical);
    cms_page_set_meta($document, 'property', 'og:type', $schemaType === 'Product' ? 'product' : 'website');
    cms_page_set_meta($document, 'property', 'og:site_name', 'Danfrost');
    cms_page_set_meta($document, 'property', 'og:image', $absoluteImage);
    cms_page_set_meta($document, 'property', 'og:image:alt', $absoluteImage !== '' ? $imageAlt : '');
    cms_page_set_meta($document, 'name', 'twitter:card', $absoluteImage !== '' ? 'summary_large_image' : 'summary');
    cms_page_set_meta($document, 'name', 'twitter:title', trim((string) ($record['ogTitle'] ?? '')) ?: $title);
    cms_page_set_meta($document, 'name', 'twitter:description', trim((string) ($record['ogDescription'] ?? '')) ?: $description);
    cms_page_set_meta($document, 'name', 'twitter:image', $absoluteImage);

    $schema = null;
    $schemaJson = trim((string) ($record['schemaJson'] ?? ''));
    if ($schemaJson !== '') {
        $decoded = json_decode($schemaJson);
        if (is_object($decoded)) {
            $schema = $decoded;
        }
    }
    if ($schema === null) {
        $schema = (object) [
            '@context' => 'https://schema.org',
            '@type' => $schemaType,
            'name' => $title,
            'url' => $canonical,
        ];
        if ($description !== '') {
            $schema->description = $description;
        }
        if ($absoluteImage !== '') {
            $schema->image = [$absoluteImage];
        }
        if ($schemaType === 'Product' && !empty($record['id'])) {
            $schema->sku = (string) $record['id'];
        }
    } elseif (!isset($schema->{'@context'})) {
        $schema->{'@context'} = 'https://schema.org';
    }

    $head = $document->getElementsByTagName('head')->item(0);
    if ($head) {
        $existingSchemas = [];
        foreach ($document->getElementsByTagName('script') as $script) {
            if ($script instanceof DOMElement
                && strtolower($script->getAttribute('type')) === 'application/ld+json') {
                $existingSchemas[] = $script;
            }
        }
        foreach ($existingSchemas as $existingSchema) {
            $existingSchema->parentNode->removeChild($existingSchema);
        }
        $script = $document->createElement('script');
        $script->setAttribute('type', 'application/ld+json');
        $encodedSchema = json_encode(
            $schema,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
                | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
        if ($encodedSchema === false) {
            throw new RuntimeException('The page structured data could not be encoded.');
        }
        $script->appendChild($document->createTextNode($encodedSchema));
        $head->appendChild($script);
    }
}

function cms_page_add_base($document)
{
    $head = $document->getElementsByTagName('head')->item(0);
    if (!$head) {
        return;
    }
    foreach ($document->getElementsByTagName('base') as $base) {
        $head->removeChild($base);
    }
    $base = $document->createElement('base');
    $base->setAttribute('href', '/');
    $head->insertBefore($base, $head->firstChild);
}

function cms_page_add_stylesheet($document, $href)
{
    $head = $document->getElementsByTagName('head')->item(0);
    if (!$head) {
        return;
    }
    foreach ($document->getElementsByTagName('link') as $link) {
        if ($link->getAttribute('href') === $href) {
            return;
        }
    }
    $link = $document->createElement('link');
    $link->setAttribute('rel', 'stylesheet');
    $link->setAttribute('href', $href);
    $head->appendChild($link);
}

function cms_page_add_script($document, $src)
{
    $head = $document->getElementsByTagName('head')->item(0);
    if (!$head) {
        return;
    }
    foreach ($document->getElementsByTagName('script') as $script) {
        if ($script->getAttribute('src') === $src) {
            return;
        }
    }
    $script = $document->createElement('script');
    $script->setAttribute('src', $src);
    $script->setAttribute('defer', 'defer');
    $head->appendChild($script);
}

function cms_page_normalize_asset_url($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return $value;
    }
    $parts = parse_url($value);
    if ($parts === false || isset($parts['scheme']) || isset($parts['host'])) {
        return $value;
    }

    $path = str_replace('\\', '/', (string) ($parts['path'] ?? ''));
    $path = preg_replace('~\A(?:(?:\./)|(?:\.\./))+~', '', $path);
    $path = ltrim($path, '/');
    if (strpos($path, 'frontend/') === 0) {
        $path = '/' . $path;
    } elseif (preg_match('~\A(?:assets|images|uploads)/~i', $path)) {
        $path = '/frontend/' . $path;
    } else {
        return $value;
    }

    if (isset($parts['query'])) {
        $path .= '?' . $parts['query'];
    }
    if (isset($parts['fragment'])) {
        $path .= '#' . $parts['fragment'];
    }
    return $path;
}

function cms_page_rewrite_css_asset_urls($css)
{
    return preg_replace_callback(
        '~url\(\s*(["\']?)([^)"\']+)\1\s*\)~i',
        function ($matches) {
            return 'url(' . $matches[1] . cms_page_normalize_asset_url($matches[2]) . $matches[1] . ')';
        },
        $css
    );
}

function cms_page_normalize_asset_urls($document)
{
    foreach ($document->getElementsByTagName('*') as $element) {
        if (!$element instanceof DOMElement) {
            continue;
        }
        foreach (['href', 'src', 'poster', 'data-src', 'data-lazy-src'] as $attributeName) {
            if ($element->hasAttribute($attributeName)) {
                $element->setAttribute(
                    $attributeName,
                    cms_page_normalize_asset_url($element->getAttribute($attributeName))
                );
            }
        }
        if ($element->hasAttribute('srcset')) {
            $candidates = [];
            foreach (explode(',', $element->getAttribute('srcset')) as $candidate) {
                $parts = preg_split('/\s+/', trim($candidate), 2);
                if (!$parts[0]) {
                    continue;
                }
                $url = cms_page_normalize_asset_url($parts[0]);
                $candidates[] = $url . (isset($parts[1]) ? ' ' . $parts[1] : '');
            }
            $element->setAttribute('srcset', implode(', ', $candidates));
        }
        if ($element->hasAttribute('style')) {
            $element->setAttribute(
                'style',
                cms_page_rewrite_css_asset_urls($element->getAttribute('style'))
            );
        }
        if (strtolower($element->tagName) === 'style') {
            $element->textContent = cms_page_rewrite_css_asset_urls($element->textContent);
        }
    }
}

function cms_navigation_default_items($list)
{
    $items = [];
    foreach ($list->childNodes as $child) {
        if (!$child instanceof DOMElement || strtolower($child->tagName) !== 'li'
            || cms_catalog_has_class($child, 'btn-item')) {
            continue;
        }

        $link = null;
        $sublist = null;
        foreach ($child->childNodes as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            if (strtolower($node->tagName) === 'a' && $link === null) {
                $link = $node;
            } elseif (strtolower($node->tagName) === 'ul') {
                $sublist = $node;
            }
        }
        if (!$link) {
            continue;
        }

        $items[] = [
            'label' => trim($link->textContent),
            'url' => trim($link->getAttribute('href')) ?: '#',
            'visible' => true,
            'children' => $sublist ? cms_navigation_default_items($sublist) : [],
        ];
    }
    return $items;
}

function cms_navigation_default_config()
{
    $document = cms_page_source_document('header.html');
    $items = [];
    $logo = '';
    $enquiryLabel = 'Get Enquiry';
    foreach ($document->getElementsByTagName('ul') as $list) {
        if ($list instanceof DOMElement && cms_catalog_has_class($list, 'menu')) {
            $items = cms_navigation_default_items($list);
            break;
        }
    }
    foreach ($document->getElementsByTagName('img') as $image) {
        if ($image instanceof DOMElement && cms_catalog_has_class($image, 'header-logo')) {
            $logo = cms_catalog_image_url($image->getAttribute('src')) ?: '';
            break;
        }
    }
    foreach ($document->getElementsByTagName('*') as $element) {
        if ($element instanceof DOMElement && cms_catalog_has_class($element, 'contact-btn')) {
            $enquiryLabel = trim($element->textContent) ?: $enquiryLabel;
            break;
        }
    }
    return [
        'id' => 'site-header',
        'title' => 'Website header',
        'location' => 'Header',
        'status' => 'published',
        'logoUrl' => $logo,
        'phoneNumber' => '',
        'whatsappNumber' => '',
        'enquiryLabel' => $enquiryLabel,
        'enquiryUrl' => '/contact',
        'menuItems' => $items,
    ];
}

function cms_navigation_active_config()
{
    foreach (cms_read_collection('navigation') as $record) {
        if (($record['id'] ?? '') !== 'site-header' || ($record['status'] ?? '') !== 'published') {
            continue;
        }
        $items = json_decode((string) ($record['menuItems'] ?? ''), true);
        if (is_array($items)) {
            $record['menuItems'] = $items;
            return $record;
        }
    }
    return null;
}

function cms_footer_find_class($element, $className)
{
    if (cms_catalog_has_class($element, $className)) {
        return $element;
    }
    foreach ($element->getElementsByTagName('*') as $candidate) {
        if (cms_catalog_has_class($candidate, $className)) {
            return $candidate;
        }
    }
    return null;
}

function cms_footer_element_text($element)
{
    $text = '';
    foreach ($element->childNodes as $child) {
        if ($child->nodeName === 'br') {
            $text .= "\n";
        } elseif ($child->nodeType === XML_TEXT_NODE) {
            $text .= $child->nodeValue;
        } else {
            $text .= cms_footer_element_text($child);
        }
    }
    return trim(preg_replace('/[ \t]+/', ' ', $text));
}

function cms_footer_default_config()
{
    $document = cms_page_source_document('footer.html');
    if ($document === null) {
        throw new RuntimeException('The website footer template could not be loaded.');
    }

    $footer = null;
    foreach ($document->getElementsByTagName('footer') as $candidate) {
        if (cms_catalog_has_class($candidate, 'main-footer')) {
            $footer = $candidate;
            break;
        }
    }
    $wrapper = $footer ? cms_footer_find_class($footer, 'footer-wrapper') : null;
    if (!$wrapper instanceof DOMElement) {
        throw new RuntimeException('The website footer template is incomplete.');
    }

    $config = [
        'logoUrl' => '',
        'description' => '',
        'socialLinks' => [],
        'groups' => [],
        'address' => '',
        'phone' => '',
        'email' => '',
        'hours' => '',
        'copyright' => '',
    ];
    $contactInfo = null;

    foreach ($wrapper->childNodes as $column) {
        if (!$column instanceof DOMElement) {
            continue;
        }
        if (cms_catalog_has_class($column, 'footer-brand')) {
            foreach ($column->getElementsByTagName('img') as $image) {
                if (!$image instanceof DOMElement) {
                    continue;
                }
                $config['logoUrl'] = cms_catalog_image_url($image->getAttribute('src')) ?: '';
                break;
            }
            foreach ($column->getElementsByTagName('p') as $paragraph) {
                $config['description'] = cms_footer_element_text($paragraph);
                break;
            }
            $social = cms_footer_find_class($column, 'social-links');
            if ($social instanceof DOMElement) {
                foreach ($social->getElementsByTagName('a') as $link) {
                    if (!$link instanceof DOMElement) {
                        continue;
                    }
                    $label = trim($link->getAttribute('aria-label')) ?: trim($link->getAttribute('title'));
                    $url = trim($link->getAttribute('href'));
                    if ($label !== '' && $url !== '') {
                        $config['socialLinks'][] = ['label' => $label, 'url' => $url];
                    }
                }
            }
            continue;
        }

        $columnContactInfo = cms_footer_find_class($column, 'contact-info');
        if ($columnContactInfo instanceof DOMElement) {
            $contactInfo = $columnContactInfo;
            continue;
        }

        $heading = '';
        foreach ($column->getElementsByTagName('h3') as $title) {
            if (!$title instanceof DOMElement) {
                continue;
            }
            $heading = cms_footer_element_text($title);
            break;
        }
        $links = [];
        foreach ($column->getElementsByTagName('ul') as $list) {
            if (!$list instanceof DOMElement) {
                continue;
            }
            foreach ($list->getElementsByTagName('a') as $link) {
                if (!$link instanceof DOMElement) {
                    continue;
                }
                $label = cms_footer_element_text($link);
                $url = trim($link->getAttribute('href'));
                if ($label !== '' && $url !== '') {
                    if (strcasecmp($label, 'Enquiry Now') === 0 && $url === '#') {
                        $url = '/contact';
                    }
                    $links[] = ['label' => $label, 'url' => $url];
                }
            }
            break;
        }
        if ($heading !== '') {
            $config['groups'][] = ['heading' => $heading, 'links' => $links];
        }
    }

    if ($contactInfo instanceof DOMElement) {
        $contactParagraphs = $contactInfo->getElementsByTagName('p');
        foreach ($contactParagraphs as $paragraph) {
            if (!$paragraph instanceof DOMElement) {
                continue;
            }
            $text = cms_footer_element_text($paragraph);
            foreach ($paragraph->getElementsByTagName('a') as $link) {
                if (!$link instanceof DOMElement) {
                    continue;
                }
                $href = trim($link->getAttribute('href'));
                if (stripos($href, 'tel:') === 0) {
                    $config['phone'] = trim(substr($href, 4)) ?: cms_footer_element_text($link);
                } elseif (stripos($href, 'mailto:') === 0) {
                    $config['email'] = trim(substr($href, 7)) ?: cms_footer_element_text($link);
                }
            }
            if ($config['address'] === '' && strpos($text, '@') === false
                && !preg_match('/\d{7,}/', $text) && $text !== '') {
                $config['address'] = $text;
            } elseif ($config['hours'] === '' && preg_match('/\b(?:am|pm)\b/i', $text)) {
                $config['hours'] = $text;
            }
        }
    }

    $bottom = cms_footer_find_class($footer, 'footer-bottom');
    if ($bottom instanceof DOMElement) {
        $config['copyright'] = cms_footer_element_text($bottom);
    }
    return $config;
}

function cms_footer_active_config()
{
    foreach (cms_read_collection('navigation') as $record) {
        if (($record['id'] ?? '') === 'site-footer' && ($record['status'] ?? '') === 'published') {
            $record['groups'] = json_decode((string) ($record['groups'] ?? ''), true);
            $record['socialLinks'] = json_decode((string) ($record['socialLinks'] ?? ''), true);
            if (!is_array($record['groups']) || !is_array($record['socialLinks'])) {
                throw new RuntimeException('The saved website footer is invalid.');
            }
            return $record;
        }
    }
    return null;
}

function cms_footer_apply_to_document($document)
{
    $config = cms_footer_active_config();
    if ($config === null) {
        return;
    }

    $footer = null;
    foreach ($document->getElementsByTagName('footer') as $candidate) {
        if (cms_catalog_has_class($candidate, 'main-footer')) {
            $footer = $candidate;
            break;
        }
    }
    $wrapper = $footer ? cms_footer_find_class($footer, 'footer-wrapper') : null;
    if (!$wrapper instanceof DOMElement) {
        return;
    }

    $existingSocial = cms_footer_find_class($wrapper, 'social-links');
    $socialIcons = [];
    if ($existingSocial instanceof DOMElement) {
        foreach ($existingSocial->getElementsByTagName('a') as $link) {
            if (!$link instanceof DOMElement) {
                continue;
            }
            $label = trim($link->getAttribute('aria-label')) ?: trim($link->getAttribute('title'));
            if ($label !== '') {
                $socialIcons[strtolower($label)] = $link;
            }
        }
    }
    $existingContact = cms_footer_find_class($wrapper, 'contact-info');
    $contactIcons = [];
    if ($existingContact instanceof DOMElement) {
        foreach ($existingContact->getElementsByTagName('p') as $paragraph) {
            if (!$paragraph instanceof DOMElement) {
                continue;
            }
            foreach ($paragraph->getElementsByTagName('svg') as $icon) {
                if ($icon instanceof DOMElement) {
                    $contactIcons[] = $icon;
                }
                break;
            }
        }
    }

    while ($wrapper->firstChild) {
        $wrapper->removeChild($wrapper->firstChild);
    }

    $brand = $document->createElement('div');
    $brand->setAttribute('class', 'footer-col footer-brand');
    $logoLink = $document->createElement('a');
    $logoLink->setAttribute('href', '/');
    $logo = $document->createElement('img');
    $logoUrl = trim((string) ($config['logoUrl'] ?? ''));
    if ($logoUrl !== '') {
        $logo->setAttribute('src', $logoUrl);
    }
    $logo->setAttribute('alt', 'Danfrost Logo');
    $logoLink->appendChild($logo);
    $brand->appendChild($logoLink);
    $description = $document->createElement('p');
    $description->appendChild($document->createTextNode((string) ($config['description'] ?? '')));
    $brand->appendChild($description);

    $social = $document->createElement('div');
    $social->setAttribute('class', 'social-links');
    $socialLinks = isset($config['socialLinks']) && is_array($config['socialLinks'])
        ? $config['socialLinks']
        : [];
    foreach ($socialLinks as $item) {
        if (!is_array($item)) {
            continue;
        }
        $label = trim((string) ($item['label'] ?? ''));
        $url = trim((string) ($item['url'] ?? ''));
        if ($label === '' || $url === '') {
            continue;
        }
        $link = $document->createElement('a');
        $link->setAttribute('href', $url);
        $link->setAttribute('aria-label', $label);
        $link->setAttribute('title', $label);
        if (isset($socialIcons[strtolower($label)])) {
            $oldLink = $socialIcons[strtolower($label)];
            foreach ($oldLink->childNodes as $child) {
                $link->appendChild($document->importNode($child, true));
            }
        } else {
            $link->appendChild($document->createTextNode($label));
        }
        $social->appendChild($link);
    }
    $brand->appendChild($social);
    $wrapper->appendChild($brand);

    $groups = isset($config['groups']) && is_array($config['groups']) ? $config['groups'] : [];
    foreach ($groups as $index => $group) {
        if (!is_array($group)) {
            continue;
        }
        $heading = trim((string) ($group['heading'] ?? ''));
        if ($heading === '') {
            continue;
        }
        $column = $document->createElement('div');
        $column->setAttribute('class', 'footer-col');
        $title = $document->createElement('h3');
        $title->appendChild($document->createTextNode($heading));
        $column->appendChild($title);
        $list = $document->createElement('ul');
        if ($index === 0) {
            $list->setAttribute('class', 'quick-links');
        }
        $links = isset($group['links']) && is_array($group['links']) ? $group['links'] : [];
        foreach ($links as $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = trim((string) ($item['label'] ?? ''));
            $url = trim((string) ($item['url'] ?? ''));
            if ($label === '' || $url === '') {
                continue;
            }
            $entry = $document->createElement('li');
            $link = $document->createElement('a');
            $link->setAttribute('href', $url);
            $link->appendChild($document->createTextNode($label));
            $entry->appendChild($link);
            $list->appendChild($entry);
        }
        $column->appendChild($list);
        $wrapper->appendChild($column);
    }

    $contact = $document->createElement('div');
    $contact->setAttribute('class', 'footer-col');
    $contactTitle = $document->createElement('h3');
    $contactTitle->appendChild($document->createTextNode('Contact Us'));
    $contact->appendChild($contactTitle);
    $contactDetails = $document->createElement('div');
    $contactDetails->setAttribute('class', 'contact-info');
    $contactValues = [
        ['address', trim((string) ($config['address'] ?? ''))],
        ['phone', trim((string) ($config['phone'] ?? ''))],
        ['email', trim((string) ($config['email'] ?? ''))],
        ['hours', trim((string) ($config['hours'] ?? ''))],
    ];
    foreach ($contactValues as $index => $contactValue) {
        if ($contactValue[1] === '') {
            continue;
        }
        $paragraph = $document->createElement('p');
        if (isset($contactIcons[$index])) {
            $paragraph->appendChild($document->importNode($contactIcons[$index], true));
        }
        if ($contactValue[0] === 'phone' || $contactValue[0] === 'email') {
            $link = $document->createElement('a');
            $link->setAttribute(
                'href',
                ($contactValue[0] === 'phone' ? 'tel:' : 'mailto:') . $contactValue[1]
            );
            $link->appendChild($document->createTextNode($contactValue[1]));
            $paragraph->appendChild($link);
        } else {
            $text = $contactValue[1];
            $lines = preg_split('/\r\n|\r|\n/', $text);
            foreach ($lines as $lineIndex => $line) {
                if ($lineIndex > 0) {
                    $paragraph->appendChild($document->createElement('br'));
                }
                $paragraph->appendChild($document->createTextNode($line));
            }
        }
        $contactDetails->appendChild($paragraph);
    }
    $contact->appendChild($contactDetails);
    $wrapper->appendChild($contact);

    $bottom = cms_footer_find_class($footer, 'footer-bottom');
    if ($bottom instanceof DOMElement) {
        while ($bottom->firstChild) {
            $bottom->removeChild($bottom->firstChild);
        }
        $bottom->appendChild($document->createTextNode((string) ($config['copyright'] ?? '')));
    }
}

function cms_navigation_direct_child($parent, $tagName)
{
    foreach ($parent->childNodes as $child) {
        if ($child instanceof DOMElement && strtolower($child->tagName) === $tagName) {
            return $child;
        }
    }
    return null;
}

function cms_navigation_category_legacy_label($category)
{
    $prefix = 'legacy-category-';
    $id = (string) ($category['id'] ?? '');
    if (strpos($id, $prefix) !== 0) {
        return '';
    }
    return ucwords(str_replace('-', ' ', substr($id, strlen($prefix))));
}

function cms_navigation_category_matches_link($link, $category)
{
    $label = strtolower(trim($link->textContent));
    $categoryTitle = strtolower(trim((string) ($category['title'] ?? '')));
    $legacyTitle = strtolower(cms_navigation_category_legacy_label($category));
    if ($label === $categoryTitle || $legacyTitle !== '' && $label === $legacyTitle) {
        return true;
    }

    $path = (string) parse_url($link->getAttribute('href'), PHP_URL_PATH);
    $pathSlug = preg_replace('/\.html$/i', '', basename(rtrim($path, '/')));
    return $pathSlug !== '' && $pathSlug === strtolower((string) ($category['slug'] ?? ''));
}

function cms_navigation_category_submenu_items($categoryId, $childrenByParent, $existingUrls = [])
{
    $items = [];
    foreach (($childrenByParent[$categoryId] ?? []) as $subcategory) {
        $title = trim((string) ($subcategory['title'] ?? ''));
        $slug = trim((string) ($subcategory['slug'] ?? ''));
        if (($subcategory['status'] ?? '') === 'published'
            && ($subcategory['navigationHidden'] ?? '') !== '1'
            && $title !== '' && $slug !== '') {
            $labelKey = strtolower($title);
            $items[] = [
                'label' => $title,
                'url' => $existingUrls[$labelKey] ?? '/' . ltrim($slug, '/'),
                'visible' => true,
                'children' => [],
            ];
        }
    }
    return $items;
}

function cms_navigation_set_dropdown_class($entry, $hasChildren)
{
    $classes = preg_split('/\s+/', trim($entry->getAttribute('class')));
    $classes = array_values(array_filter($classes, function ($class) {
        return $class !== '' && $class !== 'has-dropdown';
    }));
    if ($hasChildren) {
        $classes[] = 'has-dropdown';
    }
    if ($classes) {
        $entry->setAttribute('class', implode(' ', $classes));
    } else {
        $entry->removeAttribute('class');
    }
}

function cms_navigation_apply_product_categories_to_menu($menu, $categories)
{
    $productsEntry = null;
    foreach ($menu->childNodes as $entry) {
        if (!$entry instanceof DOMElement || strtolower($entry->tagName) !== 'li') {
            continue;
        }
        $link = cms_navigation_direct_child($entry, 'a');
        if (!$link) {
            continue;
        }
        $label = strtolower(trim($link->textContent));
        $path = (string) parse_url($link->getAttribute('href'), PHP_URL_PATH);
        $pathSlug = preg_replace('/\.html$/i', '', basename(rtrim($path, '/')));
        if ($label === 'products' || $pathSlug === 'services' || $pathSlug === 'products') {
            $productsEntry = $entry;
            break;
        }
    }
    if (!$productsEntry) {
        return;
    }

    $document = $menu->ownerDocument;
    $productCategories = cms_navigation_direct_child($productsEntry, 'ul');
    if (!$productCategories) {
        $productCategories = $document->createElement('ul');
        $productCategories->setAttribute('class', 'sub-menu');
        $productsEntry->appendChild($productCategories);
    }

    $rootCategories = [];
    $childrenByParent = [];
    foreach ($categories as $category) {
        if (!is_array($category)) {
            continue;
        }
        $parentId = trim((string) ($category['parentId'] ?? ''));
        if ($parentId === '') {
            $id = trim((string) ($category['id'] ?? ''));
            if ($id !== '' && ($category['navigationHidden'] ?? '') !== '1') {
                $rootCategories[] = $category;
            }
        } else {
            $childrenByParent[$parentId][] = $category;
        }
    }

    $matchedRoots = [];
    $existingEntries = [];
    foreach ($productCategories->childNodes as $entry) {
        $existingEntries[] = $entry;
    }
    foreach ($existingEntries as $entry) {
        if (!$entry instanceof DOMElement || strtolower($entry->tagName) !== 'li') {
            continue;
        }
        $link = cms_navigation_direct_child($entry, 'a');
        if (!$link) {
            continue;
        }

        $matchedCategory = null;
        foreach ($rootCategories as $category) {
            if (cms_navigation_category_matches_link($link, $category)) {
                $matchedCategory = $category;
                break;
            }
        }
        if ($matchedCategory === null) {
            continue;
        }

        $categoryId = (string) $matchedCategory['id'];
        $matchedRoots[$categoryId] = true;
        if (($matchedCategory['status'] ?? '') !== 'published') {
            $productCategories->removeChild($entry);
            continue;
        }

        $title = trim((string) ($matchedCategory['title'] ?? ''));
        $slug = trim((string) ($matchedCategory['slug'] ?? ''));
        if ($title !== '') {
            while ($link->firstChild) {
                $link->removeChild($link->firstChild);
            }
            $link->appendChild($document->createTextNode($title));
        }
        if ($slug !== '') {
            $link->setAttribute('href', '/' . ltrim($slug, '/'));
        }

        if (!array_key_exists($categoryId, $childrenByParent)) {
            continue;
        }

        $oldSubmenu = cms_navigation_direct_child($entry, 'ul');
        $existingUrls = [];
        if ($oldSubmenu) {
            foreach ($oldSubmenu->childNodes as $oldEntry) {
                if (!$oldEntry instanceof DOMElement || strtolower($oldEntry->tagName) !== 'li') {
                    continue;
                }
                $oldLink = cms_navigation_direct_child($oldEntry, 'a');
                if ($oldLink) {
                    $existingUrls[strtolower(trim($oldLink->textContent))] = $oldLink->getAttribute('href');
                }
            }
        }
        $subcategories = cms_navigation_category_submenu_items(
            $categoryId,
            $childrenByParent,
            $existingUrls
        );
        if ($oldSubmenu) {
            $entry->removeChild($oldSubmenu);
        }
        if ($subcategories) {
            $submenu = cms_navigation_render_items($document, $subcategories);
            $entry->appendChild($submenu);
        }
        cms_navigation_set_dropdown_class($entry, (bool) $subcategories);
    }

    foreach ($rootCategories as $category) {
        $categoryId = (string) $category['id'];
        if (isset($matchedRoots[$categoryId]) || ($category['status'] ?? '') !== 'published') {
            continue;
        }

        $subcategories = cms_navigation_category_submenu_items($categoryId, $childrenByParent);

        $entry = $document->createElement('li');
        $link = $document->createElement('a');
        $link->setAttribute('href', '/' . ltrim(trim((string) ($category['slug'] ?? '')), '/'));
        $link->appendChild($document->createTextNode(trim((string) ($category['title'] ?? ''))));
        $entry->appendChild($link);
        if ($subcategories) {
            $entry->setAttribute('class', 'has-dropdown');
            $entry->appendChild(cms_navigation_render_items($document, $subcategories));
        }
        $productCategories->appendChild($entry);
    }
}

function cms_navigation_render_items($document, $items, $root = false)
{
    $list = $document->createElement('ul');
    $list->setAttribute('class', $root ? 'menu' : 'sub-menu');
    foreach ($items as $item) {
        if (!is_array($item) || empty($item['visible'])) {
            continue;
        }
        $label = trim((string) ($item['label'] ?? ''));
        if ($label === '') {
            continue;
        }
        $children = isset($item['children']) && is_array($item['children'])
            ? $item['children']
            : [];
        $entry = $document->createElement('li');
        if ($children) {
            $entry->setAttribute('class', 'has-dropdown');
        }
        $link = $document->createElement('a');
        $link->setAttribute('href', (string) ($item['url'] ?? '#'));
        $link->appendChild($document->createTextNode($label));
        $entry->appendChild($link);
        if ($children) {
            $entry->appendChild(cms_navigation_render_items($document, $children));
        }
        $list->appendChild($entry);
    }
    return $list;
}

function cms_navigation_apply_to_document($document)
{
    $config = cms_navigation_active_config();
    $hasSavedConfig = $config !== null;
    if (!$hasSavedConfig) {
        $config = [];
    }

    $header = null;
    foreach ($document->getElementsByTagName('header') as $candidate) {
        if (cms_catalog_has_class($candidate, 'main-header')) {
            $header = $candidate;
            break;
        }
    }
    if (!$header) {
        return;
    }

    $logoUrl = trim((string) ($config['logoUrl'] ?? ''));
    if ($hasSavedConfig && $logoUrl !== '') {
        foreach ($header->getElementsByTagName('img') as $image) {
            if (cms_catalog_has_class($image, 'header-logo')) {
                $image->setAttribute('src', $logoUrl);
                break;
            }
        }
    }

    $menu = null;
    foreach ($header->getElementsByTagName('ul') as $list) {
        if (cms_catalog_has_class($list, 'menu')) {
            $menu = $list;
            break;
        }
    }
    if (!$menu) {
        return;
    }
    if ($hasSavedConfig) {
        while ($menu->firstChild) {
            $menu->removeChild($menu->firstChild);
        }
        $items = isset($config['menuItems']) && is_array($config['menuItems'])
            ? $config['menuItems']
            : json_decode((string) ($config['menuItems'] ?? ''), true);
        $renderedMenu = cms_navigation_render_items($document, is_array($items) ? $items : [], true);
        // Copy the node list first: moving nodes while looping over a live
        // childNodes list skips items (only "Home" survived on PHP 8.3).
        $renderedItems = [];
        foreach ($renderedMenu->childNodes as $item) {
            $renderedItems[] = $item;
        }
        foreach ($renderedItems as $item) {
            $menu->appendChild($item);
        }
    }
    cms_navigation_apply_product_categories_to_menu($menu, cms_read_collection('categories'));

    if (!$hasSavedConfig) {
        return;
    }

    $phone = trim((string) ($config['phoneNumber'] ?? ''));
    $phoneHref = preg_replace('/[^0-9+]/', '', $phone);
    if ($phone !== '' && $phoneHref !== '') {
        $entry = $document->createElement('li');
        $link = $document->createElement('a');
        $link->setAttribute('href', 'tel:' . $phoneHref);
        $link->appendChild($document->createTextNode($phone));
        $entry->appendChild($link);
        $menu->appendChild($entry);
    }

    $whatsapp = preg_replace('/\D+/', '', (string) ($config['whatsappNumber'] ?? ''));
    if ($whatsapp !== '') {
        $entry = $document->createElement('li');
        $link = $document->createElement('a');
        $link->setAttribute('href', 'https://wa.me/' . $whatsapp);
        $link->setAttribute('target', '_blank');
        $link->setAttribute('rel', 'noopener noreferrer');
        $link->appendChild($document->createTextNode('WhatsApp'));
        $entry->appendChild($link);
        $menu->appendChild($entry);
    }

    $enquiryLabel = trim((string) ($config['enquiryLabel'] ?? ''));
    $enquiryUrl = trim((string) ($config['enquiryUrl'] ?? ''));
    if ($enquiryLabel !== '' && $enquiryUrl !== '') {
        $entry = $document->createElement('li');
        $entry->setAttribute('class', 'btn-item');
        $button = $document->createElement('button');
        $button->setAttribute('type', 'button');
        $button->setAttribute('class', 'contact-btn');
        $button->setAttribute('data-open-enquiry', 'true');
        $button->setAttribute('onclick', 'openPopup()');
        $button->appendChild($document->createTextNode($enquiryLabel));
        $entry->appendChild($button);
        $menu->appendChild($entry);
    }
}

function cms_page_trusted_attributes($document)
{
    $events = [];
    $styles = [];
    foreach ($document->getElementsByTagName('*') as $element) {
        foreach ($element->attributes as $attribute) {
            $name = strtolower($attribute->name);
            if (strpos($name, 'on') === 0) {
                $events[$name . ':' . hash('sha256', $attribute->value)] = true;
            } elseif ($name === 'style') {
                $styles[hash('sha256', trim($attribute->value))] = true;
            }
        }
    }
    foreach ($document->getElementsByTagName('style') as $style) {
        $styles[hash('sha256', trim($style->textContent))] = true;
    }
    return [$events, $styles];
}

function cms_page_safe_url($value)
{
    $value = trim($value);
    if ($value === '' || preg_match('/[\x00-\x20]/', $value)) {
        return $value === '';
    }
    if (preg_match('/^(javascript|vbscript|data|file):/i', $value)
        || strpos($value, '//') === 0) {
        return false;
    }
    return true;
}

function cms_page_safe_srcset($value)
{
    foreach (explode(',', $value) as $candidate) {
        $parts = preg_split('/\s+/', trim($candidate));
        if (!$parts || $parts[0] === '' || count($parts) > 2 || !cms_page_safe_url($parts[0])) {
            return false;
        }
        if (isset($parts[1]) && !preg_match('/\A(?:[1-9][0-9]*w|[0-9]+(?:\.[0-9]+)?x)\z/', $parts[1])) {
            return false;
        }
    }
    return true;
}

function cms_page_clean_nodes($parent, $trustedEvents, $trustedStyles)
{
    $allowed = [
        'a', 'abbr', 'article', 'aside', 'b', 'blockquote', 'br', 'button', 'caption',
        'center', 'cite', 'code', 'dd', 'del', 'details', 'div', 'dl', 'dt', 'em',
        'figcaption', 'figure', 'footer', 'form', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'header', 'hr', 'i', 'img', 'input', 'label', 'li', 'main', 'nav', 'ol',
        'optgroup', 'option', 'p', 'picture', 'pre', 'section', 'select', 'small',
        'source', 'span', 'strong', 'sub', 'summary', 'sup', 'svg', 'path', 'table',
        'tbody', 'td', 'textarea', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul',
    ];
    $removeEntirely = ['iframe', 'object', 'embed', 'applet', 'script'];
    $attributes = [
        'alt', 'aria-hidden', 'aria-label', 'autocomplete', 'checked', 'class',
        'colspan', 'cols', 'data-product', 'decoding', 'disabled', 'fetchpriority', 'fill', 'for',
        'height', 'href', 'id', 'loading', 'method', 'max', 'maxlength', 'min',
        'name', 'placeholder', 'preserveaspectratio', 'rel', 'required', 'role',
        'rows', 'sizes', 'src', 'srcset', 'stroke', 'stroke-linecap', 'stroke-linejoin', 'stroke-width',
        'summary', 'target', 'title', 'type', 'value', 'viewbox', 'width',
    ];

    for ($node = $parent->firstChild; $node !== null;) {
        $next = $node->nextSibling;
        if ($node instanceof DOMComment) {
            $parent->removeChild($node);
        } elseif ($node instanceof DOMElement) {
            $tag = strtolower($node->tagName);
            if ($tag === 'style') {
                if (!isset($trustedStyles[hash('sha256', trim($node->textContent))])) {
                    $parent->removeChild($node);
                }
            } elseif (in_array($tag, $removeEntirely, true)) {
                $parent->removeChild($node);
            } elseif (!in_array($tag, $allowed, true)) {
                cms_page_clean_nodes($node, $trustedEvents, $trustedStyles);
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
            } else {
                foreach (iterator_to_array($node->attributes) as $attribute) {
                    $name = strtolower($attribute->name);
                    $value = $attribute->value;
                    $keep = in_array($name, $attributes, true)
                        || strpos($name, 'aria-') === 0
                        || strpos($name, 'data-') === 0;
                    if (strpos($name, 'on') === 0) {
                        $keep = isset($trustedEvents[$name . ':' . hash('sha256', $value)]);
                    } elseif ($name === 'style') {
                        $keep = isset($trustedStyles[hash('sha256', trim($value))])
                            || !preg_match('/url\s*\(|expression\s*\(|@import|behavior\s*:/i', $value);
                    } elseif (in_array($name, ['href', 'src'], true)) {
                        $keep = $keep && cms_page_safe_url($value);
                    } elseif ($name === 'srcset') {
                        $keep = cms_page_safe_srcset($value);
                    } elseif (in_array($name, ['srcdoc', 'formaction', 'xlink:href'], true)) {
                        $keep = false;
                    }
                    if (!$keep) {
                        $node->removeAttributeNode($attribute);
                    }
                }
                cms_page_clean_nodes($node, $trustedEvents, $trustedStyles);
            }
        }
        $node = $next;
    }
}

function cms_sanitize_page_content($html, $templatePath)
{
    $template = is_file($templatePath) ? file_get_contents($templatePath) : '';
    $templateDocument = cms_page_document($template !== false ? $template : '');
    list($trustedEvents, $trustedStyles) = cms_page_trusted_attributes($templateDocument);

    $wrapped = '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $html . '</body></html>';
    $contentDocument = cms_page_document($wrapped);
    $body = $contentDocument->getElementsByTagName('body')->item(0);
    cms_page_clean_nodes($body, $trustedEvents, $trustedStyles);
    return cms_page_body_html($contentDocument);
}

function cms_page_import_fragment($document, $target, $fragmentPath, $includeStyles)
{
    if (!is_file($fragmentPath)) {
        throw new RuntimeException('A shared website fragment is missing.');
    }
    $fragment = cms_page_document(file_get_contents($fragmentPath));
    $fragmentBody = $fragment->getElementsByTagName('body')->item(0);
    if (!$fragmentBody || !$target->parentNode) {
        return;
    }

    foreach ($fragmentBody->childNodes as $child) {
        $target->parentNode->insertBefore($document->importNode($child, true), $target);
    }
    $target->parentNode->removeChild($target);

    if (!$includeStyles) {
        return;
    }
    $head = $document->getElementsByTagName('head')->item(0);
    $fragmentHead = $fragment->getElementsByTagName('head')->item(0);
    if (!$head || !$fragmentHead) {
        return;
    }
    foreach ($fragmentHead->childNodes as $child) {
        if ($child instanceof DOMElement && $child->tagName === 'style') {
            $head->appendChild($document->importNode($child, true));
        }
    }
}

function cms_render_page($page, $preview = false, $products = [], $categories = [], $catalogSourcePages = [])
{
    $sourceFile = isset($page['sourceFile']) ? (string) $page['sourceFile'] : '';
    $isStatic = preg_match('/\A[a-z0-9-]+\.html\z/i', $sourceFile) === 1;
    $templatePath = $isStatic
        ? dirname(__DIR__) . '/frontend/' . $sourceFile
        : dirname(__DIR__) . '/frontend/cms-page-template.html';
    if (!is_file($templatePath)) {
        throw new RuntimeException('The page template could not be found.');
    }

    $catalogCategory = cms_page_category_for_slug((string) ($page['slug'] ?? ''), $categories);
    $catalogMarkup = '';
    if (($page['slug'] ?? '') === 'services') {
        $catalogMarkup = cms_product_listing_markup($products, $categories, null);
    } elseif ($catalogCategory !== null && ($catalogCategory['status'] ?? '') === 'published') {
        $catalogMarkup = cms_product_listing_markup($products, $categories, $catalogCategory);
    }

    if (($page['cmsManaged'] ?? '0') !== '1' && $isStatic && !$preview) {
        $html = file_get_contents($templatePath);
        if ($html === false) {
            throw new RuntimeException('The website page could not be read.');
        }
        $html = cms_page_sync_legacy_product_sections(
            $html,
            (string) ($page['slug'] ?? ''),
            $products,
            $catalogSourcePages
        );
        if ($catalogCategory !== null && ($catalogCategory['status'] ?? '') === 'published') {
            $catalogProducts = cms_catalog_products_without_legacy_duplicates(
                $products,
                $categories,
                $catalogCategory,
                $html
            );
            $catalogMarkup = cms_product_listing_markup($catalogProducts, $categories, $catalogCategory);
        }
        if ($catalogMarkup !== '') {
            $html = cms_page_append_product_listing($html, $catalogMarkup);
        }
        $document = cms_page_document($html);
        cms_page_apply_seo(
            $document,
            $page,
            (string) ($page['slug'] ?? ''),
            false,
            (string) ($page['description'] ?? ''),
            '',
            'WebPage'
        );
        cms_navigation_apply_to_document($document);
        cms_footer_apply_to_document($document);
        cms_page_normalize_asset_urls($document);
        return '<!doctype html>' . $document->saveHTML($document->documentElement);
    }

    $html = file_get_contents($templatePath);
    if ($html === false) {
        throw new RuntimeException('The page template could not be read.');
    }
    $document = cms_page_document($html);
    $body = $document->getElementsByTagName('body')->item(0);
    if (!$body) {
        throw new RuntimeException('The page template has no body.');
    }

    $trustedScripts = [];
    if ($isStatic) {
        foreach ($body->getElementsByTagName('script') as $script) {
            $trustedScripts[] = $script->cloneNode(true);
        }
    }

    cms_page_add_base($document);
    cms_page_add_stylesheet($document, '/assets/css/cms-page-sections.css');
    cms_page_add_script($document, '/frontend/assets/JS/cms-header-menu.js');

    $content = cms_sanitize_page_content(
        (string) ($page['content'] ?? ''),
        $templatePath
    );
    if ($isStatic) {
        $content = cms_page_sync_legacy_product_sections(
            $content,
            (string) ($page['slug'] ?? ''),
            $products,
            $catalogSourcePages,
            true
        );
        $content = cms_page_remove_shared_chrome($content);
    }

    if ($catalogCategory !== null && ($catalogCategory['status'] ?? '') === 'published') {
        $catalogProducts = cms_catalog_products_without_legacy_duplicates(
            $products,
            $categories,
            $catalogCategory,
            $content
        );
        $catalogMarkup = cms_product_listing_markup($catalogProducts, $categories, $catalogCategory);
    }

    if ($isStatic) {
        while ($body->firstChild) {
            $body->removeChild($body->firstChild);
        }
        $header = $document->createElement('div');
        $header->setAttribute('id', 'cms-site-header');
        $body->appendChild($header);
        $contentRoot = $document->createElement('div');
        $contentRoot->setAttribute('id', 'cms-page-content');
        $contentRoot->setAttribute('class', 'cms-page-content');
        $body->appendChild($contentRoot);
        $footer = $document->createElement('div');
        $footer->setAttribute('id', 'cms-site-footer');
        $body->appendChild($footer);
        cms_page_import_fragment($document, $header, dirname(__DIR__) . '/frontend/header.html', true);
        cms_page_import_fragment($document, $footer, dirname(__DIR__) . '/frontend/footer.html', true);
        $contentDocument = cms_page_document(
            '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $content . '</body></html>'
        );
        $contentBody = $contentDocument->getElementsByTagName('body')->item(0);
        foreach ($contentBody->childNodes as $child) {
            $contentRoot->appendChild($document->importNode($child, true));
        }
        foreach ($trustedScripts as $script) {
            $body->appendChild($document->importNode($script, true));
        }
    } else {
        $header = $document->getElementById('cms-site-header');
        $footer = $document->getElementById('cms-site-footer');
        $main = $document->getElementById('cms-page-content');
        if (!$header || !$footer || !$main) {
            throw new RuntimeException('The new-page template is incomplete.');
        }
        cms_page_import_fragment($document, $header, dirname(__DIR__) . '/frontend/header.html', true);
        cms_page_import_fragment($document, $footer, dirname(__DIR__) . '/frontend/footer.html', true);

        $contentDocument = cms_page_document(
            '<!doctype html><html><head><meta charset="utf-8"></head><body>' . $content . '</body></html>'
        );
        $contentBody = $contentDocument->getElementsByTagName('body')->item(0);
        foreach ($contentBody->childNodes as $child) {
            $main->appendChild($document->importNode($child, true));
        }
    }

    if ($catalogMarkup !== '') {
        cms_page_add_stylesheet($document, '/frontend/assets/css/cms-page-sections.css');
        cms_page_append_product_listing_to_body($document, $body, $catalogMarkup);
    }

    cms_page_apply_seo(
        $document,
        $page,
        (string) ($page['slug'] ?? ''),
        $preview,
        (string) ($page['description'] ?? ''),
        '',
        'WebPage'
    );

    cms_navigation_apply_to_document($document);
    cms_footer_apply_to_document($document);
    cms_page_normalize_asset_urls($document);
    return '<!doctype html>' . $document->saveHTML($document->documentElement);
}

function cms_catalog_escape($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cms_catalog_image_url($value)
{
    $value = trim((string) $value);
    if ($value === '') {
        return '';
    }
    if (preg_match('/[\x00-\x20]/', $value) || strpos($value, '//') === 0) {
        return false;
    }
    if (preg_match('/\Ahttps:\/\/[^\s]+/i', $value)) {
        return $value;
    }

    $path = str_replace('\\', '/', $value);
    $path = preg_replace('~\A(?:\./|/)+~', '', $path);
    $path = preg_replace('~\Afrontend/~i', '', $path);
    if (!preg_match('~\A(?:images|assets|uploads)/[A-Za-z0-9._%+/-]+\z~i', $path)
        || preg_match('~(?:\A|/)\.\.(?:/|\z)~', rawurldecode($path))) {
        return false;
    }
    return '/frontend/' . $path;
}

function cms_catalog_slug($value)
{
    $slug = strtolower(trim((string) $value));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug);
    $slug = trim($slug, '-');
    return $slug !== '' ? $slug : 'product';
}

function cms_catalog_has_class($element, $className)
{
    return $element instanceof DOMElement
        && in_array($className, preg_split('/\s+/', trim($element->getAttribute('class'))), true);
}

function cms_catalog_static_product_navigation()
{
    $headerPath = dirname(__DIR__) . '/frontend/header.html';
    $html = file_get_contents($headerPath);
    if ($html === false) {
        throw new RuntimeException('The product navigation could not be read.');
    }
    $document = cms_page_document($html);
    $categories = [];
    $pages = [];
    $subcategories = [];

    foreach ($document->getElementsByTagName('a') as $link) {
        if (!$link instanceof DOMElement || trim($link->getAttribute('data-product')) === '') {
            continue;
        }
        $href = parse_url($link->getAttribute('href'), PHP_URL_PATH);
        if (!is_string($href) || !preg_match('/\A[a-z0-9][a-z0-9-]*\.html\z/i', basename($href))) {
            continue;
        }
        $groupItem = $link->parentNode && $link->parentNode->parentNode
            ? $link->parentNode->parentNode->parentNode
            : null;
        if (!$groupItem instanceof DOMElement) {
            continue;
        }
        $groupLink = null;
        foreach ($groupItem->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === 'a') {
                $groupLink = $child;
                break;
            }
        }
        $categoryTitle = $groupLink ? trim($groupLink->textContent) : '';
        if ($categoryTitle === '' || $categoryTitle === '#') {
            continue;
        }
        $categorySlug = cms_catalog_slug($categoryTitle);
        $categories[$categorySlug] = $categoryTitle;
        $pageSlug = basename($href, '.html');
        $subcategories[$categorySlug][$pageSlug] = trim($link->getAttribute('data-product'));
        if (!isset($pages[$pageSlug])) {
            $pages[$pageSlug] = [
                'title' => trim($link->getAttribute('data-product')),
                'categorySlug' => $categorySlug,
            ];
        }
    }

    return [
        'categories' => $categories,
        'pages' => $pages,
        'subcategories' => $subcategories,
    ];
}

function cms_catalog_product_section_data($section, $fallbackTitle)
{
    $content = $section;
    foreach ($section->getElementsByTagName('div') as $candidate) {
        if (cms_catalog_has_class($candidate, 'product-content')) {
            $content = $candidate;
            break;
        }
    }

    $title = '';
    foreach ($content->getElementsByTagName('*') as $heading) {
        if (!in_array(strtolower($heading->tagName), ['h1', 'h2', 'h3'], true)) {
            continue;
        }
        $title = trim(preg_replace('/\s+/', ' ', $heading->textContent));
        if ($title !== '') {
            break;
        }
    }
    if ($title === '') {
        $title = $fallbackTitle;
    }

    $paragraphs = [];
    foreach ($content->getElementsByTagName('p') as $paragraph) {
        $text = trim(preg_replace('/\s+/', ' ', $paragraph->textContent));
        if ($text !== '' && !in_array($text, $paragraphs, true)) {
            $paragraphs[] = $text;
        }
    }

    $features = [];
    foreach ($content->getElementsByTagName('li') as $item) {
        $text = trim(preg_replace('/\s+/', ' ', $item->textContent));
        if ($text !== '' && !in_array($text, $features, true)) {
            $features[] = $text;
        }
    }

    $imageContainer = null;
    foreach ($section->getElementsByTagName('div') as $candidate) {
        if (cms_catalog_has_class($candidate, 'product-image')) {
            $imageContainer = $candidate;
            break;
        }
    }
    $imageSource = $imageContainer ? $imageContainer : $section;
    $images = [];
    foreach ($imageSource->getElementsByTagName('img') as $image) {
        if (!$image instanceof DOMElement) {
            continue;
        }
        $url = cms_catalog_image_url($image->getAttribute('src'));
        if ($url !== false && $url !== '' && !in_array($url, $images, true)) {
            $images[] = $url;
        }
    }

    $whatsappNumber = '';
    $whatsappLabel = 'WhatsApp';
    $contactLabel = 'Contact Us';
    $contactUrl = '/contact';
    foreach ($content->getElementsByTagName('*') as $action) {
        if (!$action instanceof DOMElement) {
            continue;
        }
        if (cms_catalog_has_class($action, 'btn-whatsapp')
            || cms_catalog_has_class($action, 'whatsapp-btn')) {
            $target = $action->getAttribute('href') . ' ' . $action->getAttribute('onclick');
            if (preg_match('~wa\.me/([0-9+]+)~i', $target, $matches)) {
                $whatsappNumber = preg_replace('/\D+/', '', $matches[1]);
                if (strlen($whatsappNumber) === 10) {
                    $whatsappNumber = '91' . $whatsappNumber;
                }
            }
            $label = trim($action->textContent);
            if ($label !== '') {
                $whatsappLabel = $label;
            }
        }
        if (cms_catalog_has_class($action, 'btn-contact')
            || cms_catalog_has_class($action, 'call-btn')) {
            $target = $action->getAttribute('href');
            if ($target === '' && preg_match('~window\.location\.href\s*=\s*[\'"]([^\'"]+)~i', $action->getAttribute('onclick'), $matches)) {
                $target = $matches[1];
            }
            if (preg_match('/\A([a-z0-9-]+)\.html\z/i', basename($target), $matches)) {
                $target = '/' . strtolower($matches[1]);
            } elseif ($target !== '' && strpos($target, '/') !== 0
                && !preg_match('/\Ahttps?:\/\//i', $target)) {
                $target = '/' . ltrim($target, './');
            }
            if ($target !== '') {
                $contactUrl = $target;
            }
            $label = trim($action->textContent);
            if ($label !== '') {
                $contactLabel = $label;
            }
        }
    }

    return [
        'title' => $title,
        'shortDescription' => isset($paragraphs[0]) ? $paragraphs[0] : '',
        'description' => implode("\n\n", $paragraphs),
        'keyFeatures' => implode("\n", $features),
        'images' => array_slice($images, 0, 10),
        'whatsappNumber' => $whatsappNumber,
        'whatsappLabel' => $whatsappLabel,
        'contactLabel' => $contactLabel,
        'contactUrl' => $contactUrl,
    ];
}

function cms_ensure_static_subcategories($navigation)
{
    $version = 'legacy-header-subcategories-v1';
    foreach (cms_read_collection('migrations') as $migration) {
        if (($migration['id'] ?? '') === $version) {
            return $migration;
        }
    }

    return cms_with_storage_lock(function () use ($version, $navigation) {
        $migrations = cms_read_collection_unlocked('migrations');
        foreach ($migrations as $migration) {
            if (($migration['id'] ?? '') === $version) {
                return $migration;
            }
        }

        $categories = cms_read_collection_unlocked('categories');
        $products = cms_read_collection_unlocked('products');
        $mainCategoryBySlug = [];
        $existingIds = [];
        $existingTitlesByParent = [];
        $occupiedSlugs = [];
        foreach ($categories as $category) {
            $id = (string) ($category['id'] ?? '');
            if ($id !== '') {
                $existingIds[$id] = true;
            }
            if (!empty($category['slug'])) {
                $occupiedSlugs[$category['slug']] = true;
                if (trim((string) ($category['parentId'] ?? '')) === '') {
                    $mainCategoryBySlug[$category['slug']] = $category;
                }
            }
            if (!empty($category['parentId'])) {
                $existingTitlesByParent[(string) $category['parentId']][strtolower(trim((string) ($category['title'] ?? '')))] = true;
            } elseif (strpos($id, 'legacy-category-') === 0) {
                $mainCategoryBySlug[substr($id, strlen('legacy-category-'))] = $category;
            }
        }
        foreach ($products as $product) {
            if (!empty($product['slug'])) {
                $occupiedSlugs[$product['slug']] = true;
            }
        }

        $now = gmdate('c');
        $addedCount = 0;
        foreach (($navigation['subcategories'] ?? []) as $parentSlug => $subcategories) {
            $parent = $mainCategoryBySlug[$parentSlug] ?? null;
            if ($parent === null || ($parent['status'] ?? '') === 'archived') {
                continue;
            }
            $parentId = (string) ($parent['id'] ?? '');
            if ($parentId === '') {
                continue;
            }

            foreach ($subcategories as $sourceSlug => $title) {
                $title = trim((string) $title);
                $sourceSlug = cms_catalog_slug($sourceSlug);
                if ($title === '' || isset($existingTitlesByParent[$parentId][strtolower($title)])) {
                    continue;
                }

                $id = 'legacy-subcategory-' . cms_catalog_slug((string) $parent['slug']) . '-' . $sourceSlug;
                if (isset($existingIds[$id])) {
                    continue;
                }
                $slug = $sourceSlug;
                if (isset($occupiedSlugs[$slug])) {
                    $baseSlug = cms_catalog_slug((string) $parent['slug'] . '-' . $sourceSlug);
                    $slug = $baseSlug;
                    $suffix = 2;
                    while (isset($occupiedSlugs[$slug])) {
                        $slug = $baseSlug . '-' . $suffix;
                        $suffix++;
                    }
                }

                $categories[] = [
                    'id' => $id,
                    'title' => $title,
                    'slug' => $slug,
                    'parentId' => $parentId,
                    'description' => '',
                    'status' => ($parent['status'] ?? '') === 'published' ? 'published' : 'draft',
                    'image' => '',
                    'imageAlt' => '',
                    'metaTitle' => $title,
                    'metaDescription' => '',
                    'createdAt' => $now,
                    'updatedAt' => $now,
                ];
                $existingIds[$id] = true;
                $existingTitlesByParent[$parentId][strtolower($title)] = true;
                $occupiedSlugs[$slug] = true;
                $addedCount++;
            }
        }

        if ($addedCount > 0) {
            cms_write_collection_unlocked('categories', $categories);
        }
        $migration = [
            'id' => $version,
            'subcategoryCount' => $addedCount,
            'completedAt' => $now,
        ];
        $migrations[] = $migration;
        cms_write_collection_unlocked('migrations', $migrations);
        return $migration;
    });
}

function cms_ensure_navigation_product_categories()
{
    $config = cms_navigation_active_config();
    if ($config === null) {
        return;
    }
    $menuItems = $config['menuItems'] ?? [];
    if (!is_array($menuItems)) {
        return;
    }

    $productItems = [];
    foreach ($menuItems as $item) {
        if (!is_array($item)) {
            continue;
        }
        $label = strtolower(trim((string) ($item['label'] ?? '')));
        $urlPath = (string) parse_url((string) ($item['url'] ?? ''), PHP_URL_PATH);
        $urlSlug = strtolower(preg_replace('/\.html$/i', '', basename(rtrim($urlPath, '/'))));
        if ($label === 'products' || in_array($urlSlug, ['products', 'services'], true)) {
            $productItems = isset($item['children']) && is_array($item['children'])
                ? $item['children']
                : [];
            break;
        }
    }
    if (!$productItems) {
        return;
    }

    cms_with_storage_lock(function () use ($productItems) {
        $categories = cms_read_collection_unlocked('categories');
        $products = cms_read_collection_unlocked('products');
        $occupiedSlugs = [];
        foreach ($categories as $category) {
            if (!empty($category['slug'])) {
                $occupiedSlugs[(string) $category['slug']] = true;
            }
        }
        foreach ($products as $product) {
            if (!empty($product['slug'])) {
                $occupiedSlugs[(string) $product['slug']] = true;
            }
        }

        $now = gmdate('c');
        $changed = false;
        foreach ($productItems as $mainItem) {
            if (!is_array($mainItem)
                || trim((string) ($mainItem['label'] ?? '')) === ''
                || trim((string) ($mainItem['url'] ?? '')) !== '#') {
                continue;
            }
            $mainTitle = trim((string) $mainItem['label']);
            $mainSlug = cms_catalog_slug($mainTitle);
            $main = null;
            foreach ($categories as $category) {
                if (trim((string) ($category['parentId'] ?? '')) === ''
                    && (strcasecmp((string) ($category['title'] ?? ''), $mainTitle) === 0
                        || (string) ($category['slug'] ?? '') === $mainSlug)) {
                    $main = $category;
                    break;
                }
            }

            if ($main === null) {
                $baseSlug = $mainSlug;
                $suffix = 2;
                while (isset($occupiedSlugs[$mainSlug])) {
                    $mainSlug = $baseSlug . '-' . $suffix;
                    $suffix++;
                }
                $main = [
                    'id' => 'navigation-category-' . $mainSlug,
                    'title' => $mainTitle,
                    'slug' => $mainSlug,
                    'description' => '',
                    'status' => !empty($mainItem['visible']) ? 'published' : 'draft',
                    'image' => '',
                    'imageAlt' => '',
                    'metaTitle' => $mainTitle,
                    'metaDescription' => '',
                    'createdAt' => $now,
                    'updatedAt' => $now,
                ];
                $categories[] = $main;
                $occupiedSlugs[$mainSlug] = true;
                $changed = true;
            }

            $mainId = (string) ($main['id'] ?? '');
            $children = isset($mainItem['children']) && is_array($mainItem['children'])
                ? $mainItem['children']
                : [];
            foreach ($children as $childItem) {
                if (!is_array($childItem)
                    || trim((string) ($childItem['label'] ?? '')) === ''
                    || trim((string) ($childItem['url'] ?? '')) !== '#') {
                    continue;
                }
                $childTitle = trim((string) $childItem['label']);
                $childSlug = cms_catalog_slug($childTitle);
                $exists = false;
                foreach ($categories as $category) {
                    if ((string) ($category['parentId'] ?? '') === $mainId
                        && (strcasecmp((string) ($category['title'] ?? ''), $childTitle) === 0
                            || (string) ($category['slug'] ?? '') === $childSlug)) {
                        $exists = true;
                        break;
                    }
                }
                if ($exists) {
                    continue;
                }

                $baseSlug = $childSlug;
                $suffix = 2;
                while (isset($occupiedSlugs[$childSlug])) {
                    $childSlug = $baseSlug . '-' . $suffix;
                    $suffix++;
                }
                $categories[] = [
                    'id' => 'navigation-subcategory-' . cms_catalog_slug($mainTitle) . '-' . $childSlug,
                    'title' => $childTitle,
                    'slug' => $childSlug,
                    'parentId' => $mainId,
                    'description' => '',
                    'status' => !empty($mainItem['visible']) && !empty($childItem['visible'])
                        && ($main['status'] ?? '') === 'published' ? 'published' : 'draft',
                    'image' => '',
                    'imageAlt' => '',
                    'metaTitle' => $childTitle,
                    'metaDescription' => '',
                    'createdAt' => $now,
                    'updatedAt' => $now,
                ];
                $occupiedSlugs[$childSlug] = true;
                $changed = true;
            }
        }

        if ($changed) {
            cms_write_collection_unlocked('categories', $categories);
        }
    });
}

function cms_ensure_static_catalog()
{
    $version = 'legacy-product-sections-v1';
    foreach (cms_read_collection('migrations') as $migration) {
        if (($migration['id'] ?? '') === $version) {
            cms_ensure_static_subcategories(cms_catalog_static_product_navigation());
            cms_ensure_navigation_product_categories();
            return $migration;
        }
    }

    $navigation = cms_catalog_static_product_navigation();
    $pagePaths = [];
    foreach (cms_page_files() as $path) {
        $pagePaths[basename($path, '.html')] = $path;
    }
    $sourceSections = [];
    foreach ($navigation['pages'] as $slug => $pageInfo) {
        if (!isset($pagePaths[$slug])) {
            continue;
        }
        $html = file_get_contents($pagePaths[$slug]);
        if ($html === false) {
            throw new RuntimeException('A product page could not be read: ' . $slug);
        }
        $document = cms_page_document($html);
        foreach ($document->getElementsByTagName('section') as $section) {
            if (cms_catalog_has_class($section, 'product-section')) {
                $sourceSections[$slug][] = [
                    'categorySlug' => $pageInfo['categorySlug'],
                    'fallbackTitle' => $pageInfo['title'],
                    'section' => $section,
                ];
            }
        }
    }

    $migration = cms_with_storage_lock(function () use ($version, $navigation, $sourceSections) {
        $migrations = cms_read_collection_unlocked('migrations');
        foreach ($migrations as $migration) {
            if (($migration['id'] ?? '') === $version) {
                return $migration;
            }
        }

        $categories = cms_read_collection_unlocked('categories');
        $products = cms_read_collection_unlocked('products');
        $categoryBySlug = [];
        foreach ($categories as $category) {
            if (!empty($category['slug'])) {
                $categoryBySlug[$category['slug']] = $category;
            }
        }

        $now = gmdate('c');
        foreach ($navigation['categories'] as $slug => $title) {
            if (isset($categoryBySlug[$slug])) {
                continue;
            }
            $category = [
                'id' => 'legacy-category-' . $slug,
                'title' => $title,
                'slug' => $slug,
                'description' => '',
                'status' => 'published',
                'image' => '',
                'metaTitle' => $title,
                'metaDescription' => '',
                'createdAt' => $now,
                'updatedAt' => $now,
            ];
            $categories[] = $category;
            $categoryBySlug[$slug] = $category;
        }

        $knownPositions = [];
        $occupiedSlugs = [];
        foreach ($products as $product) {
            if (isset($product['sourcePageSlug'], $product['sourcePosition'])) {
                $knownPositions[$product['sourcePageSlug'] . ':' . $product['sourcePosition']] = true;
            }
            if (!empty($product['slug'])) {
                $occupiedSlugs[$product['slug']] = true;
            }
        }
        foreach ($categories as $category) {
            if (!empty($category['slug'])) {
                $occupiedSlugs[$category['slug']] = true;
            }
        }
        foreach ($navigation['pages'] as $slug => $_pageInfo) {
            $occupiedSlugs[$slug] = true;
        }
        foreach ($sourceSections as $pageSlug => $sections) {
            foreach ($sections as $position => $source) {
                $sourceKey = $pageSlug . ':' . $position;
                if (isset($knownPositions[$sourceKey])) {
                    continue;
                }

                $data = cms_catalog_product_section_data($source['section'], $source['fallbackTitle']);
                $baseSlug = $pageSlug . '-' . cms_catalog_slug($data['title']);
                $slug = $baseSlug;
                $suffix = 2;
                while (isset($occupiedSlugs[$slug])) {
                    $slug = $baseSlug . '-' . $suffix;
                    $suffix++;
                }
                $occupiedSlugs[$slug] = true;
                $category = $categoryBySlug[$source['categorySlug']] ?? null;
                if ($category === null) {
                    throw new RuntimeException('A product category could not be created for ' . $pageSlug . '.');
                }
                $products[] = [
                    'id' => sprintf('legacy-product-%s-%d', $pageSlug, $position + 1),
                    'title' => $data['title'],
                    'slug' => $slug,
                    'category' => $category['id'],
                    'status' => 'published',
                    'shortDescription' => $data['shortDescription'],
                    'description' => $data['description'],
                    'keyFeatures' => $data['keyFeatures'],
                    'images' => implode("\n", $data['images']),
                    'image' => isset($data['images'][0]) ? $data['images'][0] : '',
                    'price' => '',
                    'whatsappNumber' => $data['whatsappNumber'],
                    'whatsappLabel' => $data['whatsappLabel'],
                    'contactLabel' => $data['contactLabel'],
                    'contactUrl' => $data['contactUrl'],
                    'sourcePageSlug' => $pageSlug,
                    'sourcePosition' => (string) $position,
                    'sourceImported' => '1',
                    'createdAt' => $now,
                    'updatedAt' => $now,
                ];
                $knownPositions[$sourceKey] = true;
            }
        }

        cms_write_collection_unlocked('categories', $categories);
        cms_write_collection_unlocked('products', $products);
        $migration = [
            'id' => $version,
            'sourcePageSlugs' => array_keys($sourceSections),
            'productCount' => count($knownPositions),
            'completedAt' => $now,
        ];
        $migrations[] = $migration;
        cms_write_collection_unlocked('migrations', $migrations);
        return $migration;
    });
    cms_ensure_static_subcategories($navigation);
    cms_ensure_navigation_product_categories();
    return $migration;
}

function cms_page_category_for_slug($slug, $categories)
{
    foreach ($categories as $category) {
        if (($category['slug'] ?? '') === $slug && ($category['status'] ?? '') !== 'archived') {
            return $category;
        }
    }
    return null;
}

function cms_product_category_for_record($product, $categories)
{
    $categoryValue = (string) ($product['category'] ?? '');
    foreach ($categories as $category) {
        if (($category['id'] ?? '') === $categoryValue
            || ($category['slug'] ?? '') === $categoryValue
            || ($category['title'] ?? '') === $categoryValue) {
            return $category;
        }
    }
    return null;
}

function cms_product_images($product)
{
    $images = [];
    $storedImages = $product['images'] ?? '';
    if (is_array($storedImages)) {
        $images = $storedImages;
    } elseif (is_string($storedImages) && $storedImages !== '') {
        $decoded = json_decode($storedImages, true);
        $images = is_array($decoded) ? $decoded : preg_split('/\R/', $storedImages);
    }
    if (!$images && !empty($product['image'])) {
        $images[] = $product['image'];
    }

    $result = [];
    foreach ($images as $image) {
        $image = trim((string) $image);
        if ($image !== '' && !in_array($image, $result, true)) {
            $result[] = $image;
        }
    }
    return $result;
}

function cms_render_legacy_product_section($product)
{
    $images = cms_product_images($product);
    $imageMarkup = isset($images[0])
        ? '<div class="product-image"><img src="' . cms_catalog_escape($images[0]) . '" alt="' .
            cms_catalog_escape($product['title'] ?? '') . '"></div>'
        : '';
    $description = trim((string) ($product['description'] ?? ''));
    if ($description === '') {
        $description = trim((string) ($product['shortDescription'] ?? ''));
    }

    $features = [];
    foreach (preg_split('/\R/', (string) ($product['keyFeatures'] ?? '')) as $feature) {
        $feature = trim($feature);
        if ($feature !== '') {
            $features[] = '<li>' . cms_catalog_escape($feature) . '</li>';
        }
    }

    $actions = '<div class="product-actions">';
    $whatsapp = preg_replace('/\D+/', '', (string) ($product['whatsappNumber'] ?? ''));
    if ($whatsapp !== '') {
        $label = trim((string) ($product['whatsappLabel'] ?? '')) ?: 'WhatsApp';
        $actions .= '<a class="btn-whatsapp" href="https://wa.me/' . rawurlencode($whatsapp) .
            '?text=' . rawurlencode('I am interested in ' . ($product['title'] ?? 'this product')) .
            '" target="_blank" rel="noopener noreferrer">' . cms_catalog_escape($label) . '</a>';
    }
    $contactUrl = trim((string) ($product['contactUrl'] ?? '')) ?: '/contact';
    if (!preg_match('/\A(?:https?:\/\/[^\s]+|\/(?!\/)[^\s]*|tel:[0-9+(). -]+|mailto:[^\s@]+@[^\s@]+)\z/i', $contactUrl)) {
        $contactUrl = '/contact';
    }
    $contactLabel = trim((string) ($product['contactLabel'] ?? '')) ?: 'Contact us';
    $actions .= '<a class="btn-contact" href="' . cms_catalog_escape($contactUrl) . '">' .
        cms_catalog_escape($contactLabel) . '</a></div>';

    return '<section class="product-section"><div class="product-container">' . $imageMarkup .
        '<div class="product-content"><h2>' . cms_catalog_escape($product['title'] ?? '') . '</h2>' .
        ($description !== '' ? '<p>' . nl2br(cms_catalog_escape($description)) . '</p>' : '') .
        (!empty($product['price']) ? '<p class="product-price">' . cms_catalog_escape($product['price']) . '</p>' : '') .
        ($features ? '<h3>Key Features</h3><ul>' . implode('', $features) . '</ul>' : '') .
        $actions . '</div></div></section>';
}

function cms_page_sync_legacy_product_sections($html, $pageSlug, $products, $sourcePageSlugs, $fragment = false)
{
    if (!in_array($pageSlug, $sourcePageSlugs, true)) {
        return $html;
    }
    $document = cms_page_document($fragment
        ? '<!doctype html><html><body>' . $html . '</body></html>'
        : $html);
    $sections = [];
    foreach ($document->getElementsByTagName('section') as $section) {
        if (cms_catalog_has_class($section, 'product-section')) {
            $sections[] = $section;
        }
    }

    foreach ($sections as $position => $section) {
        $product = null;
        foreach ($products as $candidate) {
            if (($candidate['sourcePageSlug'] ?? '') === $pageSlug
                && (string) ($candidate['sourcePosition'] ?? '') === (string) $position) {
                $product = $candidate;
                break;
            }
        }
        if ($section->parentNode === null) {
            continue;
        }
        if ($product === null || ($product['status'] ?? '') !== 'published') {
            $section->parentNode->removeChild($section);
            continue;
        }

        $productDocument = cms_page_document(
            '<!doctype html><html><body>' . cms_render_legacy_product_section($product) . '</body></html>'
        );
        $replacement = $productDocument->getElementsByTagName('section')->item(0);
        if ($replacement) {
            $section->parentNode->replaceChild($document->importNode($replacement, true), $section);
        }
    }

    return $fragment
        ? cms_page_body_html($document)
        : '<!doctype html>' . $document->saveHTML($document->documentElement);
}

function cms_catalog_product_identity($title)
{
    $title = html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $title = strtolower(preg_replace('/[^\p{L}\p{N}]+/u', '', $title));
    if ($title === '') {
        return '';
    }

    return $title;
}

function cms_catalog_products_without_legacy_duplicates($products, $categories, $category, $html)
{
    $document = cms_page_document($html);
    $legacyProducts = [];
    foreach ($document->getElementsByTagName('section') as $section) {
        if (!cms_catalog_has_class($section, 'product-section')) {
            continue;
        }

        $data = cms_catalog_product_section_data($section, '');
        $identity = cms_catalog_product_identity($data['title']);
        if ($identity !== '') {
            $legacyProducts[$identity] = true;
        }
    }
    if (!$legacyProducts) {
        return $products;
    }

    $filteredProducts = [];
    foreach ($products as $product) {
        $productCategory = cms_product_category_for_record($product, $categories);
        $identity = cms_catalog_product_identity($product['title'] ?? '');
        if (($productCategory['id'] ?? '') === ($category['id'] ?? '')
            && $identity !== '' && isset($legacyProducts[$identity])) {
            continue;
        }
        $filteredProducts[] = $product;
    }

    return $filteredProducts;
}

function cms_product_listing_markup($products, $categories, $category)
{
    $cards = '';
    $cardCount = 0;
    $defaultWhatsapp = null;
    foreach ($products as $product) {
        if (($product['status'] ?? '') !== 'published') {
            continue;
        }
        if ($category !== null) {
            $productCategory = cms_product_category_for_record($product, $categories);
            if ($productCategory === null
                || ($productCategory['id'] ?? '') !== ($category['id'] ?? '')) {
                continue;
            }
        }

        $images = cms_product_images($product);
        $image = isset($images[0])
            ? '<img src="' . cms_catalog_escape($images[0]) . '" alt="' .
                cms_catalog_escape(trim((string) ($product['imageAlt'] ?? '')) ?: ($product['title'] ?? '')) . '" loading="lazy">'
            : '';
        $description = trim((string) ($product['shortDescription'] ?? ''));
        if ($description === '') {
            $description = trim((string) ($product['description'] ?? ''));
        }
        $features = [];
        foreach (preg_split('/\R/', (string) ($product['keyFeatures'] ?? '')) as $feature) {
            $feature = trim($feature);
            if ($feature !== '') {
                $features[] = '<li>' . cms_catalog_escape($feature) . '</li>';
            }
        }
        $featuresMarkup = $features
            ? '<div class="cms-catalog-features"><h4>Key Features</h4><ul class="cms-product-features">' .
                implode('', $features) . '</ul></div>'
            : '';
        $price = trim((string) ($product['price'] ?? ''));
        if (preg_replace('/\D+/', '', (string) ($product['whatsappNumber'] ?? '')) === ''
            && $defaultWhatsapp === null) {
            $defaultWhatsapp = cms_product_default_whatsapp_number();
        }
        $actions = cms_product_action_markup($product, $defaultWhatsapp);
        $cards .= '<article class="cms-catalog-card">' .
            ($image !== '' ? $image : '<div class="cms-catalog-image-placeholder" aria-hidden="true"></div>') .
            '<div class="cms-catalog-card-content"><h3>' . cms_catalog_escape($product['title'] ?? '') . '</h3>' .
            ($description !== '' ? '<p>' . nl2br(cms_catalog_escape($description)) . '</p>' : '') .
            ($price !== '' ? '<p class="cms-catalog-price">' . cms_catalog_escape($price) . '</p>' : '') .
            $featuresMarkup . $actions . '</div></article>';
        $cardCount++;
    }
    if ($cards === '') {
        return '';
    }

    $heading = $category === null ? 'Our products' : (string) ($category['title'] ?? 'Products');
    $description = $category === null ? '' : trim((string) ($category['description'] ?? ''));
    $sectionHeading = $cardCount === 1
        ? ''
        : '<div class="cms-catalog-heading"><h2>' . cms_catalog_escape($heading) . '</h2>' .
            ($description !== '' ? '<p>' . nl2br(cms_catalog_escape($description)) . '</p>' : '') .
            '</div>';
    return '<section class="cms-catalog-section' . ($cardCount === 1 ? ' cms-catalog-section-single' : '') . '">' . $sectionHeading .
        '<div class="cms-catalog-grid' . ($cardCount === 1 ? ' cms-catalog-grid-single' : '') . '">' .
        $cards . '</div></section>';
}

function cms_page_append_product_listing_to_body($document, $body, $markup)
{
    if ($markup === '') {
        return;
    }
    $fragment = cms_page_document('<!doctype html><html><body>' . $markup . '</body></html>');
    $fragmentBody = $fragment->getElementsByTagName('body')->item(0);
    if (!$fragmentBody) {
        return;
    }
    $footer = $body->getElementsByTagName('footer')->item(0);
    foreach ($fragmentBody->childNodes as $child) {
        $imported = $document->importNode($child, true);
        if ($footer && $footer->parentNode) {
            $footer->parentNode->insertBefore($imported, $footer);
        } else {
            $body->appendChild($imported);
        }
    }
}

function cms_page_append_product_listing($html, $markup)
{
    $document = cms_page_document($html);
    $body = $document->getElementsByTagName('body')->item(0);
    if (!$body) {
        throw new RuntimeException('The website page has no body.');
    }
    cms_page_add_stylesheet($document, '/frontend/assets/css/cms-page-sections.css');
    cms_page_append_product_listing_to_body($document, $body, $markup);
    cms_navigation_apply_to_document($document);
    cms_footer_apply_to_document($document);
    cms_page_normalize_asset_urls($document);
    return '<!doctype html>' . $document->saveHTML($document->documentElement);
}

function cms_page_catalog_document($record, $slug, $content, $preview, $schemaType, $fallbackImage)
{
    $templatePath = dirname(__DIR__) . '/frontend/cms-page-template.html';
    $html = file_get_contents($templatePath);
    if ($html === false) {
        throw new RuntimeException('The product page template could not be read.');
    }
    $document = cms_page_document($html);
    cms_page_add_base($document);

    foreach ($document->getElementsByTagName('link') as $link) {
        if (!$link instanceof DOMElement) {
            continue;
        }
        $href = $link->getAttribute('href');
        if (strpos($href, '/assets/') === 0) {
            $link->setAttribute('href', '/frontend' . $href);
        }
    }
    foreach ($document->getElementsByTagName('script') as $script) {
        if (!$script instanceof DOMElement) {
            continue;
        }
        $src = $script->getAttribute('src');
        if (strpos($src, '/assets/') === 0) {
            $script->setAttribute('src', '/frontend' . $src);
        }
    }

    $header = $document->getElementById('cms-site-header');
    $footer = $document->getElementById('cms-site-footer');
    $main = $document->getElementById('cms-page-content');
    if (!$header || !$footer || !$main) {
        throw new RuntimeException('The product page template is incomplete.');
    }
    cms_page_import_fragment($document, $header, dirname(__DIR__) . '/frontend/header.html', true);
    cms_page_import_fragment($document, $footer, dirname(__DIR__) . '/frontend/footer.html', true);
    cms_page_add_stylesheet($document, '/frontend/assets/css/cms-page-sections.css');

    $contentDocument = cms_page_document('<!doctype html><html><body>' . $content . '</body></html>');
    $contentBody = $contentDocument->getElementsByTagName('body')->item(0);
    foreach ($contentBody->childNodes as $child) {
        $main->appendChild($document->importNode($child, true));
    }
    $description = trim((string) ($record['shortDescription'] ?? ''))
        ?: trim((string) ($record['description'] ?? ''));
    cms_page_apply_seo(
        $document,
        $record,
        $slug,
        $preview,
        $description,
        $fallbackImage,
        $schemaType
    );
    cms_navigation_apply_to_document($document);
    cms_footer_apply_to_document($document);
    cms_page_normalize_asset_urls($document);
    return '<!doctype html>' . $document->saveHTML($document->documentElement);
}

function cms_render_category_page($category, $products, $categories, $preview = false)
{
    $image = !empty($category['image'])
        ? '<img class="cms-category-image" src="' . cms_catalog_escape($category['image']) .
            '" alt="' . cms_catalog_escape(trim((string) ($category['imageAlt'] ?? '')) ?: ($category['title'] ?? '')) . '">'
        : '';
    $description = trim((string) ($category['description'] ?? ''));
    $content = '<section class="cms-category-intro">' . $image . '<div><h1>' .
        cms_catalog_escape($category['title'] ?? '') . '</h1>' .
        ($description !== '' ? '<p>' . nl2br(cms_catalog_escape($description)) . '</p>' : '') .
        '</div></section>' . cms_product_listing_markup($products, $categories, $category);
    return cms_page_catalog_document(
        $category,
        (string) ($category['slug'] ?? ''),
        $content,
        $preview,
        'CollectionPage',
        (string) ($category['image'] ?? '')
    );
}

function cms_product_default_whatsapp_number()
{
    $header = cms_navigation_active_config();
    $number = preg_replace('/\D+/', '', (string) ($header['whatsappNumber'] ?? ''));
    if (preg_match('/\A[0-9]{8,15}\z/', $number)) {
        return $number;
    }

    $footer = cms_footer_active_config();
    if ($footer === null) {
        $footer = cms_footer_default_config();
    }
    $phone = preg_replace('/\D+/', '', (string) ($footer['phone'] ?? ''));
    if ($phone === '') {
        return '';
    }

    foreach (cms_read_collection('products') as $candidate) {
        $candidateNumber = preg_replace('/\D+/', '', (string) ($candidate['whatsappNumber'] ?? ''));
        if (!preg_match('/\A[0-9]{8,15}\z/', $candidateNumber)
            || strlen($candidateNumber) < strlen($phone)
            || substr($candidateNumber, -strlen($phone)) !== $phone) {
            continue;
        }
        return $candidateNumber;
    }

    return '';
}

function cms_product_action_markup($product, $fallbackWhatsapp = null)
{
    $whatsapp = preg_replace('/\D+/', '', (string) ($product['whatsappNumber'] ?? ''));
    if ($whatsapp === '') {
        $whatsapp = $fallbackWhatsapp === null
            ? cms_product_default_whatsapp_number()
            : $fallbackWhatsapp;
    }

    $contactUrl = trim((string) ($product['contactUrl'] ?? '')) ?: '/contact';
    if (!preg_match('/\A(?:https?:\/\/[^\s]+|\/(?!\/)[^\s]*|tel:[0-9+(). -]+|mailto:[^\s@]+@[^\s@]+)\z/i', $contactUrl)) {
        $contactUrl = '/contact';
    }
    $contactPath = parse_url($contactUrl, PHP_URL_PATH);
    $contactHost = parse_url($contactUrl, PHP_URL_HOST);
    $requestHost = preg_replace('/:\d+\z/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    if (($contactHost === null || strcasecmp($contactHost, $requestHost) === 0)
        && in_array($contactPath, ['/contact', '/contact.html', 'contact.html'], true)) {
        $contactQuery = [];
        $existingQuery = parse_url($contactUrl, PHP_URL_QUERY);
        if ($existingQuery !== null) {
            parse_str($existingQuery, $contactQuery);
        }
        $contactQuery['productId'] = (string) ($product['id'] ?? '');
        $contactQuery['product'] = (string) ($product['title'] ?? '');
        $contactQuery['sourcePage'] = '/' . (string) ($product['slug'] ?? '');
        $contactUrl = $contactPath . '?' . http_build_query($contactQuery);
    }

    $actions = '<div class="cms-product-actions">';
    if ($whatsapp !== '') {
        $label = trim((string) ($product['whatsappLabel'] ?? '')) ?: 'WhatsApp';
        $actions .= '<a class="cms-product-button cms-whatsapp-button" href="https://wa.me/' .
            rawurlencode($whatsapp) . '?text=' . rawurlencode('I am interested in ' . ($product['title'] ?? 'this product')) .
            '" target="_blank" rel="noopener noreferrer">' . cms_catalog_escape($label) . '</a>';
    }
    $contactLabel = trim((string) ($product['contactLabel'] ?? '')) ?: 'Contact Us';
    $actions .= '<a class="cms-product-button" href="' . cms_catalog_escape($contactUrl) . '">' .
        cms_catalog_escape($contactLabel) . '</a></div>';

    return $actions;
}

function cms_render_product_page($product, $categories, $preview = false)
{
    $category = cms_product_category_for_record($product, $categories);
    $images = cms_product_images($product);
    $gallery = '';
    foreach ($images as $index => $image) {
        $gallery .= '<img src="' . cms_catalog_escape($image) . '" alt="' .
            cms_catalog_escape($index === 0
                ? (trim((string) ($product['imageAlt'] ?? '')) ?: ($product['title'] ?? ''))
                : ($product['title'] ?? '')) . '" ' .
            ($index === 0 ? 'class="cms-product-main-image"' : 'loading="lazy"') . '>';
    }

    $features = [];
    foreach (preg_split('/\R/', (string) ($product['keyFeatures'] ?? '')) as $feature) {
        $feature = trim($feature);
        if ($feature !== '') {
            $features[] = '<li>' . cms_catalog_escape($feature) . '</li>';
        }
    }
    $shortDescription = trim((string) ($product['shortDescription'] ?? ''));
    $description = trim((string) ($product['description'] ?? ''));
    $price = trim((string) ($product['price'] ?? ''));
    $actions = cms_product_action_markup($product);

    $content = '<article class="cms-product-detail"><div class="cms-product-gallery">' .
        ($gallery !== '' ? $gallery : '<div class="cms-product-no-image">Product image coming soon</div>') .
        '</div><div class="cms-product-copy">' .
        ($category !== null ? '<p class="cms-product-category">' . cms_catalog_escape($category['title'] ?? '') . '</p>' : '') .
        '<h1>' . cms_catalog_escape($product['title'] ?? '') . '</h1>' .
        ($shortDescription !== '' ? '<p class="cms-product-short">' . nl2br(cms_catalog_escape($shortDescription)) . '</p>' : '') .
        ($price !== '' ? '<p class="cms-product-price">' . cms_catalog_escape($price) . '</p>' : '') .
        ($description !== '' ? '<div class="cms-product-description"><p>' .
            nl2br(cms_catalog_escape($description)) . '</p></div>' : '') .
        ($features ? '<h2>Key features</h2><ul class="cms-product-features">' . implode('', $features) . '</ul>' : '') .
        $actions . '</div></article>';
    return cms_page_catalog_document(
        $product,
        (string) ($product['slug'] ?? ''),
        $content,
        $preview,
        'Product',
        isset($images[0]) ? $images[0] : ''
    );
}
