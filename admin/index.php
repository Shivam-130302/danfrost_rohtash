<?php
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; script-src 'self'; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'self'");
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Danfrost CMS</title>
    <link rel="stylesheet" href="/admin/admin.css">
    <script src="/admin/admin.js" defer></script>
</head>
<body>
    <main id="login-screen" class="login-screen" hidden>
        <form id="login-form" class="login-card">
            <a class="brand" href="/" aria-label="Danfrost home">
                <img src="/frontend/images/danfrost_header_logo.png" alt="Danfrost">
            </a>
            <p class="eyebrow">CONTENT MANAGEMENT</p>
            <h1>Welcome back</h1>
            <p class="muted">Sign in to manage your Danfrost website.</p>
            <div id="setup-notice" class="notice" hidden>
                CMS sign-in is not configured. Set <code>ADMIN_USERNAME</code> and
                <code>ADMIN_PASSWORD_HASH</code> in the server environment.
            </div>
            <label for="username">Username</label>
            <input id="username" name="username" autocomplete="username" required>
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
            <button class="button button-primary button-wide" type="submit">Sign in</button>
            <p id="login-error" class="error-message" role="alert"></p>
        </form>
    </main>

    <div id="app" class="app-shell" hidden>
        <aside class="sidebar">
            <a class="brand sidebar-brand" href="/" aria-label="Danfrost home">
                <img src="/frontend/images/danfrost_header_logo.png" alt="Danfrost">
                <span>CMS</span>
            </a>
            <p class="nav-caption">WORKSPACE</p>
            <nav id="primary-nav" aria-label="Admin sections"></nav>
            <div class="sidebar-bottom">
                <a class="site-link" href="/" target="_blank" rel="noopener">View website <span aria-hidden="true">↗</span></a>
                <div class="user-summary">
                    <span id="user-avatar" class="avatar">D</span>
                    <span class="user-meta"><strong id="user-name">Admin</strong><small id="user-role">Administrator</small></span>
                    <button id="logout-button" class="icon-button" type="button" aria-label="Sign out" title="Sign out">↪</button>
                </div>
            </div>
        </aside>

        <main class="main-content">
            <header class="topbar">
                <button id="mobile-menu" class="mobile-menu icon-button" type="button" aria-label="Toggle navigation">☰</button>
                <div><p class="eyebrow">DANFROST WEBSITE</p><h1 id="page-title">Dashboard Overview</h1></div>
                <span class="secure-label"><span></span> Secure workspace</span>
            </header>
            <div id="notice-area" class="notice-area" aria-live="polite"></div>
            <section id="page-content" class="page-content" aria-live="polite"></section>
        </main>
    </div>

    <dialog id="record-dialog" class="record-dialog">
        <form id="record-form" method="dialog">
            <div class="dialog-header">
                <div><p id="dialog-eyebrow" class="eyebrow">EDIT ITEM</p><h2 id="dialog-title">New item</h2></div>
                <button id="dialog-close" class="icon-button" type="button" aria-label="Close">×</button>
            </div>
            <div id="dialog-fields" class="dialog-fields"></div>
            <p id="dialog-error" class="error-message" role="alert"></p>
            <div class="dialog-actions">
                <button id="dialog-cancel" class="button button-light" type="button">Cancel</button>
                <button id="dialog-save" class="button button-primary" type="submit">Save changes</button>
            </div>
        </form>
    </dialog>

    <dialog id="page-dialog" class="page-dialog">
        <form id="page-form">
            <div class="page-dialog-header">
                <div><p class="eyebrow">PAGE EDITOR</p><h2 id="page-dialog-title">New page</h2></div>
                <button id="page-dialog-close" class="icon-button" type="button" aria-label="Close">×</button>
            </div>
            <div class="page-editor-controls">
                <div class="page-fields"> 
                    <label class="field"><span>Page title</span><input id="page-title-field" name="title" required maxlength="200"></label>
                    <label class="field"><span>URL slug</span><input id="page-slug-field" name="slug" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="120"></label>
                    <label class="field"><span>SEO title</span><input id="page-meta-title" name="metaTitle" maxlength="200"></label>
                    <label class="field"><span>Publication</span><select id="page-status-field" name="status"><option value="draft">Draft</option><option value="published">Published</option></select></label>
                    <label class="field full"><span>SEO description</span><textarea id="page-meta-description" name="metaDescription" maxlength="2000"></textarea></label>
                    <label class="field"><span>Canonical URL</span><input id="page-canonical-url" name="canonicalUrl" type="url" maxlength="2048" placeholder="Automatically generated from the page URL"></label>
                    <label class="field"><span>Search indexing</span><select id="page-robots" name="robots"><option value="index">Index this page</option><option value="noindex">Noindex this page</option></select></label>
                    <label class="field"><span>Open Graph title</span><input id="page-og-title" name="ogTitle" maxlength="200"></label>
                    <div class="field page-image-field"><span>Open Graph image URL</span><input id="page-og-image" name="ogImage" maxlength="2000"></div>
                    <label class="field full"><span>Open Graph description</span><textarea id="page-og-description" name="ogDescription" maxlength="2000"></textarea></label>
                    <label class="field full"><span>Open Graph image alt text</span><input id="page-og-image-alt" name="ogImageAlt" maxlength="500"></label>
                    <label class="field full"><span>Structured data (JSON-LD, optional)</span><textarea id="page-schema-json" name="schemaJson" maxlength="20000" placeholder='{"@type":"WebPage","name":"Page name"}'></textarea></label>
                </div>
                <div class="page-editor-toolbar" aria-label="Page editing tools">
                    <button class="small-button" type="button" data-format="bold"><strong>B</strong></button>
                    <button class="small-button" type="button" data-format="italic"><em>I</em></button>
                    <button class="small-button" type="button" data-format="insertUnorderedList">Bulleted list</button>
                    <button class="small-button" type="button" data-page-link>Link</button>
                    <button class="small-button" type="button" data-page-image>Choose image</button>
                    <button class="small-button" type="button" data-page-upload-image>Upload image</button>
                    <input id="page-image-upload" data-page-editor-upload type="file" accept=".jpg,.jpeg,.png,.webp,.svg,.gif,image/jpeg,image/png,image/webp,image/svg+xml,image/gif" hidden>
                    <button class="small-button" type="button" data-page-image-alt>Image alt text</button>
                    <span class="toolbar-separator"></span>
                    <label class="section-picker">Add section
                        <select id="section-template">
                            <option value="">Choose…</option>
                            <option value="hero">Hero banner</option>
                            <option value="text">Text</option>
                            <option value="image-text">Image and text</option>
                            <option value="products">Products</option>
                            <option value="faq">FAQs</option>
                            <option value="testimonials">Testimonials</option>
                            <option value="cta">Enquiry call-to-action</option>
                        </select>
                    </label>
                    <button class="small-button" type="button" data-section-move="up">Move up</button>
                    <button class="small-button" type="button" data-section-move="down">Move down</button>
                    <button class="small-button delete" type="button" data-section-remove>Delete section</button>
                </div>
                <div class="editor-help">Click text to edit it. Select an image before choosing or uploading a replacement; click where you want to insert a new image. Select a section before moving or deleting it.</div>
            </div>
            <iframe id="page-editor-frame" title="Editable page content" sandbox="allow-same-origin"></iframe>
            <p id="page-dialog-error" class="error-message" role="alert"></p>
            <div class="page-dialog-actions">
                <a id="page-preview-link" class="button button-light" href="#" target="_blank" rel="noopener" hidden>Open preview</a>
                <button id="page-dialog-cancel" class="button button-light" type="button">Cancel</button>
                <button id="page-save-preview" class="button button-light" type="button">Save &amp; preview</button>
                <button id="page-save" class="button button-primary" type="submit">Save page</button>
            </div>
        </form>
    </dialog>

    <div id="toast" class="toast" role="status" aria-live="polite"></div>
</body>
</html>
