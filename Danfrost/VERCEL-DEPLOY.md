# Deploy Danfrost CMS to Vercel

This project uses PHP. The Vercel configuration uses the community PHP runtime
and sends dynamic website, admin, form and sitemap requests through
`api/index.php`. Vercel does not apply the project's Apache `.htaccess` rules.

## 1. Create Supabase storage

Create a Supabase project and a **public** Storage bucket named `cms-media`.
Public access is needed so the website can display product and library images.
Keep the Supabase service role key private; it is used only by PHP on the
server. The CMS creates its Postgres tables and seeds the initial content from
`backend/data/` on the first request.

For `SUPABASE_DB_URL`, use the Supabase **Transaction pooler** connection string
from **Project Settings → Database → Connection string**. Include
`sslmode=require`. The CMS uses short transactions and row locks, which work
with transaction pooling.

## 2. Add Vercel environment variables

In **Vercel → Project → Settings → Environment Variables**, add these to the
Production environment (and Preview if you use preview deployments):

| Name | Value |
| --- | --- |
| `ADMIN_USERNAME` | The administrator username you choose |
| `ADMIN_PASSWORD_HASH` | A PHP `password_hash()` hash of the password |
| `SUPABASE_DB_URL` | The Supabase Transaction pooler connection URL |
| `SUPABASE_URL` | The Supabase project URL, such as `https://<project-ref>.supabase.co` |
| `SUPABASE_SERVICE_ROLE_KEY` | The server-only Supabase service role key |
| `SUPABASE_STORAGE_BUCKET` | `cms-media` |
| `CMS_SITE_URL` | The deployed site origin, such as `https://danfrost.vercel.app` |

Generate the admin hash on a trusted computer with PHP:

```sh
php -r '$p = readline("Admin password: "); echo password_hash($p, PASSWORD_DEFAULT), PHP_EOL;'
```

Use the original password when signing in; enter only the generated hash in
Vercel. Do not add credentials to PHP files, JSON files or client-side code.

Configure `SMTP_HOST`, `SMTP_PORT`, `SMTP_USER`, `SMTP_PASS`, `SMTP_SECURE`,
`ADMIN_EMAIL`, `ENQUIRY_NOTIFICATION_EMAIL`, `CRM_BASE_URL`, `CRM_USER` and
`CRM_PASS` if you want email and CRM form integrations. Enquiry records are
stored in Supabase even if optional email or CRM delivery is not configured.

## 3. Deploy and check the CMS

Commit the project to the Git provider connected to Vercel, or deploy it with
the Vercel CLI. Redeploy after adding or changing environment variables.
Then check `/`, `/admin`, a clean page URL, `/sitemap.xml`, the login, product
and page edits, an enquiry submission, and an image upload. Uploaded images
must be 4 MB or smaller; this keeps multipart requests within Vercel's function
request limit.

The first request seeds the Supabase collections from the JSON content in the
deployment. Export changes from any earlier live deployment before switching;
only the content files included in this deployment initialize the database.
Local user accounts, enquiries, activity and login-attempt records are not copied;
configure the initial administrator with the environment variables
above. Existing local uploads are copied to Supabase on the first Media Library
or public page load only when their image files are present in the deployment. If you deploy
from Git, ensure any needed local `frontend/uploads/` images are committed, or
upload them again after deployment.

Do not set `CMS_DATA_DIR` on Vercel. The CMS uses Supabase Postgres for records
and sessions, and Supabase Storage for new uploads and image replacements.
Local development continues to use the JSON files and local upload directory.

## Security note

`backend/env` is excluded from Vercel deployments and ignored for future Git
adds. It has existed in the repository, so rotate any credentials in it that
were real, and remove it from Git tracking before making the repository public.
