# Danfrost CMS setup

The admin panel is available at `/admin/`. It uses PHP sessions, JSON files for
CMS records and the existing PHP runtime. The PHP DOM extension is required
for importing, sanitizing and rendering editable pages; no database or Composer
packages are required.

## Initial administrator

Configure these environment variables in the hosting control panel (do not put
the password or its hash in a web-accessible file):

- `ADMIN_USERNAME`: the initial administrator's username.
- `ADMIN_PASSWORD_HASH`: a PHP `password_hash()` hash for the initial password.

Generate a hash interactively on a trusted machine:

```sh
php -r '$p = readline("Admin password: "); echo password_hash($p, PASSWORD_DEFAULT), PHP_EOL;'
```

Use a unique password with at least 12 characters. The first configured
administrator can create additional accounts and assign Super Admin, Editor or
Read-only roles. Super Admin is stored as the existing `admin` role for
compatibility. Super Admins can manage users, website settings and enquiries,
upload and replace media, and delete records. Editors can manage website content
but cannot access users, website settings or enquiries, manage media files, or
delete records. Read-only users can view non-sensitive sections and cannot make
changes.

## Storage and deployment

CMS data defaults to `backend/data/`, which is denied by the included Apache
rewrite/access rules. For production, set `CMS_DATA_DIR` to a writable directory
outside the website document root, especially when using a web server that does
not enforce `.htaccess` rules. The PHP process must be able to create files in
that directory. JSON files are written with file locking and restrictive
permissions.

Serve the site over HTTPS. The Media Library supports JPG, JPEG, PNG, WebP,
GIF and sanitized SVG. Local raster images are limited to 5 MB; Vercel uploads
are limited to 4 MB to fit the serverless request size cap. Images are limited
to 10,000 pixels per side (40 megapixels total); SVG files are limited to 1 MB. The admin browser
accepts raster source files up to 15 MB, resizes them to a maximum 2,400-pixel
edge, and uses WebP when that produces a smaller image. GIF and SVG files are
kept in their original formats. Administrators can upload up to 10 files in a
batch; each file is sent and validated separately.

The PHP process needs write access to `frontend/uploads/` and its
`replacements/` subdirectory. Existing images are imported into the library
without copying them. Replacing a bundled image stores an override under
`frontend/uploads/replacements/`, preserving the original file and URL. Editing
an image's alt text also updates matching `<img>` elements in CMS-managed pages.
Deletion is blocked when references are found in pages, products, website
settings or site HTML, CSS and JavaScript.

The included `frontend/uploads/.htaccess` blocks script execution and temporary
files and configures SVG MIME handling. Replacement URLs depend on the root
`.htaccess` rewrite rules, `mod_rewrite`, and enabled `.htaccess` overrides;
verify those requirements on the production Apache host. The files are public
website assets; only authenticated administrators can upload or replace them.

The existing `backend/env` file is tracked by Git. If it contains live values,
remove it from version control and rotate those credentials; `.htaccess` access
rules do not remove values from repository history.

## Mail and CRM environment

The PHP form handlers now read their SMTP, administrator-email and CRM settings
from the server environment. Configure `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`,
`SMTP_PASS`, `SMTP_SECURE`, `ADMIN_EMAIL`, `ENQUIRY_NOTIFICATION_EMAIL`,
`CRM_BASE_URL`, `CRM_USER` and `CRM_PASS` as needed. `ENQUIRY_NOTIFICATION_EMAIL`
accepts a comma- or semicolon-separated list and falls back to `ADMIN_EMAIL`.
Rotate any credentials that were previously stored in source code before
deploying.

Website enquiries submitted through either PHP form handler are saved in the CMS
and appear in the Enquiry / Lead Management section. The active website forms
include customer and optional company details, product/product ID when available,
form source, and the originating page URL. Product detail-page contact links pass
the product context through to the form.

Administrators can search and filter enquiries by status, product, source,
assignee and received date; open a lead to see its details and follow-up history;
assign it to an active CMS user; add timestamped internal notes; mark or unmark
spam; delete records; and export the current filtered results to CSV.

## CMS data scope

Pages, products, categories, navigation groups, SEO entries, site settings,
users, media metadata, enquiries and activity are persisted as JSON records.

## SEO metadata, sitemap and redirects

Each page, product and product category has its own SEO title and description,
canonical URL, index/noindex control, Open Graph title/description/image and
image alt text. Product and category image alt text is available beside the
image field; for page content, select an image in the visual editor and use
**Image alt text** to edit that image's `alt` attribute. Pages, products and
categories also accept optional JSON-LD structured data. Leave it blank to use
the CMS-generated WebPage, Product or CollectionPage schema.

Set `CMS_SITE_URL` to the canonical site origin, for example
`https://danfrost.in`, when deploying to production or a different domain. The
CMS uses this origin for generated canonical URLs, Open Graph URLs and sitemap
entries. It must be an HTTP or HTTPS origin without a path, query or fragment.
The page editor shows the generated canonical URL based on the configured origin
and page slug; leave it unchanged to keep it automatic, or enter a custom URL.
An item's canonical URL must be a unique absolute HTTP(S) URL without a query
or fragment. Pages sharing a URL with an existing product category use the
website page as the canonical route, with the category listing appended.

`/sitemap.xml` is generated from currently published, indexable pages, products
and categories. It omits drafts, deleted items, noindex records, duplicate
canonical URLs, and categories whose listing is already served by a published
page. Since the sitemap is generated from current CMS data, publishing,
unpublishing, changing a slug or deleting content is reflected on the next
request. When a published page, product or category moves to a new published
slug, the CMS retains a 301 redirect from the previous slug to the new URL and
updates older redirects to avoid chains.

## Page management and publishing

The first page listing imports the existing `frontend/*.html` pages into CMS
records without changing their public output. Use Page Management to edit page
text, images, links, metadata and publication status, or to add sections from
the editor toolbar. Changes are saved as CMS-managed HTML; the original source
HTML files remain unchanged. New pages use the shared site header and footer.

Clean URLs and `/` are routed through `backend/public-page.php`. Published
pages are public, while drafts and unpublished pages return a not-found
response. Preview actions in the Pages, Products and Categories lists are
available only in an authenticated session; previews are not cached or indexed
and can show unpublished records. Deleting a page hides it from the site and
CMS lists while retaining its record as a tombstone.

## Header and navigation management

Use Header, Footer & Menu to update the shared header logo, phone and WhatsApp
links, enquiry button, and menu. Menu items can be nested into dropdowns,
reordered, or hidden without deleting them. The footer editor manages the
footer logo, description, social links, up to three link columns, contact
details, business hours and copyright text. Saved header and footer changes are
rendered across CMS-served website, product and category pages; the original
frontend HTML files remain unchanged.

## Product and category management

On first dashboard, product, category or public-page request, the CMS imports
the existing product sections from the site's product pages into editable
product records and creates categories from the existing Product menu,
including its nested links as subcategories. The import is idempotent. Product
edits and publication changes are reflected in their original page sections;
archiving or deleting an imported product removes its section from that page.

Categories support a two-level hierarchy: leave **Parent category** blank for a
main category, or select a main category to create a subcategory. Use **Edit**
to change a category's details or parent. Delete subcategories before deleting
their parent; a parent with published subcategories cannot be unpublished or
archived. A published subcategory requires a published parent. Published main
categories and subcategories automatically appear in the website's nested
Product menu. Use **Header, Footer & Menu** to manage the other menu links and
header settings.

In **Product Management**, choose a main category, then optionally choose one
of its subcategories. If no subcategory is selected, the product is assigned to
the main category. Create and publish categories before publishing products
assigned to them. Products support short and detailed descriptions, one
feature per line, up to 10 ordered image URLs, an optional non-negative price,
and WhatsApp and contact actions. Use Media Library URLs for product and
category imagery. The first product image is used as the listing thumbnail;
reordering the image lines changes the detail-page gallery order.

Published products appear on the Products/Services page and on their published
category page. Product detail pages use the product slug. A category slug may
match an existing website page to add its product listing there; product slugs
cannot collide with page or category URLs. Draft, inactive and archived
products are not shown publicly. Product and category routes use the shared
website header, footer and CMS catalog styles.

The public routes rely on the included Apache rewrite rules. Confirm that
`mod_rewrite` and `.htaccess` overrides are enabled on the hosting provider
before deployment. Back up `CMS_DATA_DIR` and uploaded media as part of the
site backup process.
