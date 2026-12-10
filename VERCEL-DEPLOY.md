# Deploying Danfrost CMS to Vercel

## 1. Create Supabase storage

Create a Supabase project and a **public** Storage bucket named `cms-media` (or choose another name and set `SUPABASE_STORAGE_BUCKET`). Public read access is needed because product and page images are served directly to website visitors. Keep the service-role key private.

Use the Supabase PostgreSQL transaction pooler connection string for `SUPABASE_DB_URL`, including username, password, database, host and port. The CMS creates its tables and enables row-level security on first connection. The database role must be permitted to create tables and enable RLS.

## 2. Configure Vercel environment variables

Set these for Production (and Preview if desired):

- `ADMIN_USERNAME`: admin login name
- `ADMIN_PASSWORD_HASH`: PHP `password_hash()` result, never the plain password
- `SUPABASE_DB_URL`: transaction pooler PostgreSQL URL with SSL
- `SUPABASE_URL`: project URL
- `SUPABASE_SERVICE_ROLE_KEY`: server-only service role key
- `SUPABASE_STORAGE_BUCKET`: `cms-media`
- `CMS_SITE_URL`: deployed public URL, for example `https://danfrost.vercel.app`
- Optional mail/CRM integration: `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE`, `ADMIN_EMAIL`, `ENQUIRY_NOTIFICATION_EMAIL`, `CRM_BASE_URL`, `CRM_USER`, `CRM_PASS`

Generate the password hash locally with PHP:

```sh
php -r '$p = readline("Admin password: "); echo password_hash($p, PASSWORD_DEFAULT), PHP_EOL;'
```

## 3. Deploy and verify

Import the repository into Vercel with the project root directory set to the directory containing `vercel.json`. Add the environment variables, then deploy. On first CMS request the initial pages/products/categories are seeded from `backend/data/*.json`. Existing local user accounts, enquiries and activity history are not migrated; create the Vercel admin credentials and export any records you need before switching.

Verify admin login, create/edit/publish a page and product, upload an image, submit an enquiry, and confirm all records remain after a new deployment. The PHP upload request is limited to 4 MB to stay within Vercel's function request payload limit.

## Security

`backend/env` is local-only and must not be committed or uploaded. Credentials previously present in tracked files should be rotated before deployment. Configure every secret in Vercel Environment Variables.
