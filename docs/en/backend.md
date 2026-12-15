# Backend and deployment

[Česky](../cs/backend.md) · [Home](../../README.md) · [Process flows](process-flows.md) · [HTTP](http-api.md)

## Start a development instance

Use the PHP version/extensions supported by `composer.lock` (the container uses PHP 8.5), Composer, Node/npm, PDO for your DB, BCMath, OpenSSL, DOM/XML and GD. From the repository root, for a **new local instance**:

```sh
composer install
cp .env.example .env
php artisan key:generate
# Configure a local database in .env before migrating.
php artisan migrate
npm ci
npm run build
php artisan serve
```

For Vite hot reload use `npm run dev` alongside the PHP server. SQLite is useful locally (set `DB_DATABASE` to an existing SQLite file); it is not the deployment backend. Start the worker and scheduler below for asynchronous flows. Do not copy production keys, certificates, customer data or DB dumps into a development/test environment.

## Request and data boundaries

`routes/web.php` → session middleware → controller + policy → action/domain service → Eloquent/DB or private storage. This is a cookie-authenticated Inertia application, not a token API. Account operations use Fortify's `web` guard; there is no company ID in receipt creation input.

| Records | What to follow in the implementation |
|---|---|
| `User`, `Company`, `CompanyUser` | UUID membership in `company_user` assigns `owner` or `cashier` **per company**. `EnsureCompany` selects a valid membership (first as fallback); no membership redirects to creation. It sets `CompanyContext` before route-model binding. `BelongsToCompany` filters records when context is set; jobs/commands that work outside a request must select records deliberately. |
| `EetUnit`, `EetDevice`, `EetCertificate`, `DocumentSeries` | A device belongs to a unit and can reference a certificate; issuance uses an active series by company, kind and, for EET, device. The setting `manual_backup` exists but normal issuance selects only `cash`/`transfer`. |
| `Document`, `DocumentItem`, `DocumentTemplate` | Document, ordered items, supplier/render snapshot, Prague tax date and totals are written in one transaction on issue. Unique per company: idempotency key and number. One reversal per original. Templates store reusable inputs, not issued numbers or fiscal evidence. |
| `EetSubmission`, `EetAttempt` | One submission per document (even `not_applicable`), separate attempts with message ID, result, timing and certificate metadata. The accepted attempt and certificate are pinned on the submission. A fiscal `failed` row is **not** a Laravel `failed_jobs` entry. |
| `MoneyS3Export`, `AuditLog` | Export record links documents to a private XML path, count, size and SHA-256. Audit events record actor/context, time, metadata, IP and user agent. `AuditLog::record` strips selected top-level sensitive keys; this is not a general-purpose redactor. Do not log request bodies, secrets or natural persons' tax IDs. |

`database/migrations` defines uniqueness, foreign keys and whole-crown/equal-total constraints (triggers on SQLite, CHECK on MariaDB). Seeded `vat_rates`, `pdf_template_versions` or `company_assets` tables do not imply an administrative HTTP API. The calculator and receipt renderer currently select their rates/template in code. `CompanyPolicy`, `DocumentPolicy` and `DocumentTemplatePolicy` enforce server permissions; the menu is not an access check.

Model update hooks in `Document` protect issued amounts and render data; operational fields such as payment, QR presentation, email, PDF path and export status can still change. `EetSubmission` protects fiscal identity and allows the sale/deadline and accepted-result fields to be written once. These hooks are not an immutable filesystem or database ledger. There is no app route for inviting a cashier or managing members, despite the membership model and policy method.

With `TWO_FACTOR_REQUIRED=true`, owners of **any** company and users without a membership need confirmed 2FA before normal app routes. A cashier-only account can use its company without it but cannot create a company without confirmation. `EnforceSessionLimits` uses the session role: cashier idle limit 15 minutes, absolute 12 hours; others idle 60 minutes. These limits apply on app routes, not every Fortify route. `SecurityHeaders` sets a CSP with script nonces, disallows framing and only extends it for a local loopback Vite hot server.

## Database-only deployment

Run web (PHP-FPM/nginx), **one or more database workers**, a **single scheduler**, and MariaDB. Provide identical application key, DB, mail, filesystem and EET configuration to all application processes. Build and deploy `public/build`, keep `storage/app/private` on persistent storage shared with workers, and expose the web service over HTTPS. “Database-only” describes operational state; it does not move PDFs, XML exports or application logs into the database.

For Compose, supply `APP_KEY`, `DB_PASSWORD` and `DB_ROOT_PASSWORD` through protected **Compose interpolation** (deployment environment or Compose `.env`/`--env-file`). `DB_ROOT_PASSWORD` is for the MariaDB service only: **never put it in `.env.runtime`**. The optional `.env.runtime` supplies app-only values such as `EET_ENDPOINT`, `APP_URL`, trusted hosts and mail settings to application containers; it is **not** the source for `${…}` interpolation. Explicit Compose `environment` values override the runtime file. Keep both files out of version control.

On a new deployment, `docker compose up -d --build` builds assets in the Node stage. Healthy MariaDB → one-shot `migrate` (`php artisan migrate --force`) → successful exit unlocks `app` → healthy `/up` unlocks `worker` and `scheduler`. Use a single deployment migrator, **without `--isolated`**: before the first migration the database cache lock table does not exist. If startup stalls, inspect `docker compose ps -a` and `docker compose logs migrate`; do not start extra migrators. The worker uses one try and a 60-second timeout.

| Settings | Deployment choice |
|---|---|
| `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_KEY` | `production`, `false`, actual HTTPS URL, securely supplied persistent key. Do not regenerate it on redeploy; the certificate casts depend on it. Configure `TRUSTED_HOSTS`, `TRUSTED_PROXIES` and secure session cookies for the actual proxy/domain. |
| `DB_CONNECTION`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `mariadb`, private DB host, intended database and least-privilege credentials. Configure all processes, not just web. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `QUEUE_FAILED_DRIVER` | `database`, `database`, `database`, `database-uuids`. Migrate `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` **before** switching. Cache-backed limits and locks must use the same MariaDB across processes. |
| `TWO_FACTOR_REQUIRED`, `ICO_CHECK` | Set both `true` for deployment. Disabling checks is a development convenience, not fiscal validation. |
| `EET_ENV`, `EET_ENDPOINT`, `EET_VERIFY_TLS`, `EET_CA_BUNDLE`, `EET_TIMEOUT` | Select environment and authorized SOAP endpoint together. The example endpoint is a placeholder. TLS verification is mandatory in production; supply a trusted CA bundle if needed. Timeout defaults to 3 s. `OPENSSL_BINARY` can select an OpenSSL CLI for legacy PKCS#12. |
| `ARCHIVE_PDF`, `MAIL_MAILER`, `MAIL_*` | Choose private PDF storage mode and actual outbound mail transport/sender. A local `log` mailer does not deliver mail. See [process flows](process-flows.md) for what the PDF records. |

```sh
php artisan queue:work database --queue=eet,mail,exports,default
php artisan schedule:work
```

Supervise and restart long-lived processes on release. Alternatively run `php artisan schedule:run` from cron every minute (not in addition to `schedule:work`). Queue order matters: a busy `eet` queue can delay lower priorities. `SendEetSubmissionJob` uses `eet`; `SendDocumentEmailJob` uses `mail`. No current export action queues a job: `exports` is listened to for compatibility, not evidence of async exports.

| Command (`routes/console.php`) | Cadence | Effect |
|---|---|---|
| `eet:requeue` | Every minute | Restores `sending` older than one minute to `pending_retry`; queues due pending IDs. Service checks state and deadline under a DB row lock. |
| `ops:watchdog` | Every 5 min | DB probe; counts failed submissions, pending with <12 h left and QR waiting >1 day. Nonzero exit for failures/near deadlines; the QR count alone does not fail the check. |
| `eet:canary` | Every 15 min | Sends a signed verification-mode `CANARY` for an eligible certificate/device. Not a receipt; command does not evaluate the returned result as acceptance. |
| `eet:warn` | Hourly | Logs pending deadlines <12 h and active certificates expiring within 60 days. Not a customer email. |

**Cutover from the historical Redis/Horizon installation:** back up MariaDB, keys and private files, and verify a restore away from production. Quiesce writes and old schedule producers; inventory pending, reserved/in-flight, delayed **and failed** jobs in every old queue. Let in-flight jobs finish; reconcile future/delayed and failed work against submission/attempt records and actual mail deliveries. Record what should be retried and where; never blindly replay confirmed sales or mail. Only then stop old workers, migrate/verify state tables, change drivers in **all** processes, refresh cached configuration, and start database workers plus scheduler. Old sessions do not transfer: require re-login; expect cold cache/rate limits. Check queue consumption, failed jobs, deadlines and private file access before reopening traffic. Keep old data and rollback backups until reconciled; **do not delete volumes or use `docker compose down -v`**. Do not run both schedulers. No Redis or Horizon in the target.

Use `php artisan migrate:status`, `php artisan schedule:list`, `php artisan queue:failed` and the watchdog to check a deployment. `/up` is a framework health response, not an end-to-end EET or queue probe. Back up private PDFs/exports separately: inspect `scripts/backup.sh` and `scripts/restore.sh`; a SQL dump alone does not restore files or `APP_KEY`.

## Verification

```sh
vendor/bin/pint --test
php artisan test
composer audit
```

`composer test` also runs the Laravel suite. Focused examples: `php artisan test --filter=DocumentFlowTest` or `php artisan test --filter=AresLookupTest`. Unit tests exercise VAT, locally generated signatures and PKCS#12 handling; feature tests cover tenant access, owner 2FA, companies/settings/templates, EET transitions, PDF storage, XML and CSP. See [frontend checks](frontend.md#verification) for the UI.

| What the checks prove | Boundary |
|---|---|
| Ordinary PHPUnit runs | `tests/bootstrap.php` generates an ephemeral `APP_KEY` for the process; no local `.env` or production key is needed. `phpunit.xml` defaults to SQLite in memory, array sessions/cache/mail and synchronous jobs. |
| Database-backed regressions | `AresLookupTest` selects the database cache and fakes ARES errors to test the circuit opening and expiring. `DocumentFlowTest` selects database session/cache/queue, confirms a contact payment via HTTP, checks the session and `jobs` row, then runs the **actual** `queue:work database --once` consumer on the configured queue list. It observes one fake EET send, `sent`, an empty queue and no failed jobs. |
| Deployment evidence | Migrations, ARES database cache and the queued QR-payment path were also checked on disposable MariaDB 11.8. This is not a concurrency/load test or proof of production delivery. Live ARES/SMTP, real authority acceptance/response authenticity, printing and Money S3 import need separate authorized checks. |
