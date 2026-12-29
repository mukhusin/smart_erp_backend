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

## GitHub Actions deployment over SSH

Both repositories include `.github/workflows/hostinger.yml`. Pushes to test run focused checks and build the release. GitHub runs Composer, including package discovery, and sends vendor with the backend. The frontend archive contains the compiled browser files including .htaccess. No Node or Composer command runs on Hostinger.

### One-time setup

1. Verify the hosting account supports SSH/SCP, Bash, tar, GNU mv, symlinks and PHP CLI 8.3 with the application's extensions. Run `php -v` over SSH and check the web PHP version too. Confirm the web server can follow symlinks to the release directories. If the plan restricts these paths, resolve that before enabling publishing.
2. Disable the previous Hostinger Git auto-deploy for both sites to avoid two deployers. Preserve existing files, uploads and database backups. Use a dedicated deployment SSH key and install its public key on the test hosting account.
3. On the server run `mkdir -p ~/erp-test/backend/shared`. Place the test Laravel environment file at `~/erp-test/backend/shared/.env` with mode 600 and a persistent APP_KEY. Use the settings above. Copy any existing test storage to `~/erp-test/backend/shared/storage` before the first release. The scripts link this directory automatically. Do not commit credentials.
4. In each repository open Settings → Secrets and variables → Actions. Add these repository secrets.

| Secret | Value |
|---|---|
| HOSTINGER_HOST | SSH hostname or IP from hPanel |
| HOSTINGER_PORT | SSH port from hPanel |
| HOSTINGER_USER | SSH login |
| HOSTINGER_SSH_KEY | Complete private deployment key for unattended SSH |
| HOSTINGER_KNOWN_HOSTS | Verified OpenSSH known_hosts line for the exact host and port, e.g. `[hostname]:port ssh-ed25519 BASE64_PUBLIC_KEY` for a nonstandard port. Verify the fingerprint independently with the hosting provider. |

5. Configure the following document roots using full absolute paths for the SSH user's home. If the panel requires existing directories, publish once, then set the roots and rerun the workflow. The first public check may fail until the roots are connected.

| Domain | Document root |
|---|---|
| erp-api.emrec.co.tz | `$HOME/erp-test/backend/current/public` |
| erp.emrec.co.tz | `$HOME/erp-test/frontend/current` |

For fixed subdomain roots, use hosting-supported directory symlinks to those targets after backing up the existing directories. Never expose the backend project root. Point workers and cron at the backend current directory and restart long-running workers after a release.

6. Add the repository **variable** `HOSTINGER_DEPLOY=true` to enable uploads, backend first. Set `HOSTINGER_MIGRATE=true` on the backend only if reviewed migrations should run automatically against the backed-up test database. Otherwise run `php artisan migrate --force` from the backend current directory when required. A fresh database needs migrations before login.
7. Push to test or rerun the workflow from GitHub Actions. Check that Publish and Verify actually ran. The public checks compare the Angular index and verify the Laravel API URL. Complete the browser checks above. Manual dispatch is available once the workflow exists on the default branch. Select test.

### Recovery

Each release uses a new directory under `~/erp-test/<component>/releases/<run-id>-<attempt>`. The current symlink changes after extraction and preparation. A failed public check occurs after activation. To roll back, select a verified previous release and switch the link from the component directory with `ln -s "$PWD/releases/<previous-id>" rollback-link && mv -Tf rollback-link current`. Check database compatibility separately. Review disk usage and retire obsolete releases periodically, retaining the active and previous working versions. Protect access to old backend releases because cached configuration contains secrets.

### CI scope

The backend runs root API and authentication tests. The frontend runs routing and API interceptor tests. These are smoke checks. A separate local ApiContractTest run flagged eight Facilities operations without declared request bodies. Review those declarations independently of deployment.
