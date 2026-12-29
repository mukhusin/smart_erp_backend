# Hostinger test deployment

Deploy branch `test` from both repositories. Keep the test database, credentials, uploads and queues separate from production.

## Laravel

Point erp-api.emrec.co.tz at the backend's public directory. Keep .env outside the document root and preserve APP_KEY between releases. Set these values in the server environment alongside the test database and mail settings.

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://erp-api.emrec.co.tz
FRONTEND_URL=https://erp.emrec.co.tz
SANCTUM_STATEFUL_DOMAINS=erp.emrec.co.tz,erp-api.emrec.co.tz
SESSION_DOMAIN=.emrec.co.tz
SESSION_COOKIE=smart_erp_test_session
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax
```

The shared cookie domain requires trusted sibling subdomains. Check for other applications setting a conflicting XSRF-TOKEN cookie. Use a same-origin proxy instead if sibling hosts are untrusted.

Install dependencies with `composer install --no-dev --prefer-dist --optimize-autoloader`. Ensure storage and bootstrap/cache are writable. Create the public storage link once with `php artisan storage:link`. Refresh configuration with `php artisan config:cache` after environment changes. Review migrations and back up the test database before applying pending migrations with `php artisan migrate --force`. Configure the scheduler and workers according to the selected queue driver.

## Angular

Run `npm ci` and `npm run build`. Deploy the contents of `dist/smart-erp-frontend/browser/` including the hidden .htaccess file to erp.emrec.co.tz. The host must honour Apache-compatible rewrite rules. On other web servers configure equivalent redirects for /api/ and /storage/ and an index.html fallback for Angular routes.

## Check after deployment

1. Load https://erp.emrec.co.tz/login and refresh the page. Check branding and images.
2. In browser Network tools verify a 204 from https://erp-api.emrec.co.tz/sanctum/csrf-cookie and a successful POST to https://erp-api.emrec.co.tz/api/v1/auth/login with a test account.
3. Refresh a protected page, save an edit, upload a file, open a PDF and download a CSV. Check that logout ends the session.
