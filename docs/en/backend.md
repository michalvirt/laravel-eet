# Backend

[Česky](../cs/backend.md) · [Home](../../README.md) · [Deployment](deployment.md) · [Process flows](process-flows.md) · [HTTP](http-api.md) · [Frontend](frontend.md)

Laravel 13 and PHP 8.6, Inertia 3 with React 19, Fortify. The database is SQLite locally and MariaDB when deployed; sessions, cache, locks and queues live in the database.

## Start a development instance

You need PHP with the extensions required by `composer.lock` (BCMath, OpenSSL, DOM/XML, GD, PDO), Composer and Node 24. From the repository root:

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm ci
npm run build
composer run dev
```

`composer run dev` starts the web server, Vite, the log viewer and a worker for the `eet,mail,exports,default` queues. Run the scheduler separately (`php artisan schedule:work`) if you want EET retries. Never copy production keys, certificates, customer data or dumps into a development environment.

### Development accounts

`php artisan migrate:fresh --seed` **wipes the whole local database** and, with `APP_ENV=local`, creates two companies, numbering series, templates and the accounts `jana.novakova@pokladna.test` (administrator of both), `petr.svoboda@pokladna.test` (user in one) and `lucie.dvorakova@pokladna.test` (user in both). The shared password is in `database/seeders/DevelopmentSeeder.php`. EET is off for these companies. After New Year `php artisan db:seed` adds series for the new year. Playground test certificates belong in `storage/app/private/eet-playground/`, which git ignores.

The accounts cannot reach production: the seeder fails outside `local`, it is not in the Docker image, and `app:assert-no-dev-accounts` stops the deployment of a database that holds such an account.

## Accounts

- **First administrator:** `php artisan app:create-admin`. They create a company after signing in.
- **Everyone else:** an administrator invites them at `/settings/users`. A new account receives a temporary password by e-mail, valid for 48 hours, that must be changed at once. An existing account is only linked to the company.
- **Mail:** the worker sends invitations and receipts from the `mail` queue. With `MAIL_MAILER=log` they land in `storage/logs/laravel.log`, **temporary password included**; production refuses to invite in that case.
- **New companies** may be created by an administrator of any company and by an account made from the console or by registration.

## Architecture

A request goes `routes/web.php` → middleware → controller and policy → action or domain service → Eloquent / private storage. This is a cookie-authenticated Inertia application, not a token API.

| Location | Contents |
|---|---|
| `app/Http/Controllers` | Input, authorization, page data. |
| `app/Actions` | Writing operations: `Documents`, `Exports`, `Users`, `Fortify`. |
| `app/Domain` | Rules without HTTP: `Eet`, `Vat`, `Payments`, `Accounting`, `Certificates`, `Ares`, `Identity`, `Pdf`. |
| `app/Policies` | Permissions (`Company`, `Document`, `DocumentTemplate`). |
| `app/Jobs`, `app/Mail`, `app/Console/Commands` | `eet` and `mail` queues, e-mails, commands. |
| `resources/eet`, `resources/schemas` | EET XSD and I.CA certificates; Money S3 and Pohoda XSDs. |

| Middleware | Role |
|---|---|
| `SecurityHeaders` | CSP with nonce, no framing, `Referrer-Policy: same-origin`. |
| `EnsurePasswordChanged` | With a temporary password only the change screen and logout are reachable. |
| `admin.2fa` | With 2FA required, sends an administrator to enrolment. |
| `company` (`EnsureCompany`) | Forces the company selection after sign-in, sets `CompanyContext` before model binding, refuses a write from a page of another company (`X-Company-Id`). |
| `session.limits` | Idle: user 15 minutes (12 hours at most), others 60 minutes. |

**Lock order:** issue and storno lock the numbering series first and only then read documents. Locking a row that does not exist yet before that deadlocks on MariaDB. An export of one program is guarded by a cache lock.

Models using `BelongsToCompany` are filtered only while a company context is set. Jobs and commands outside a request must select records explicitly.

## Data model

```mermaid
erDiagram
  COMPANY ||--o{ COMPANY_USER : "has members"
  USER ||--o{ COMPANY_USER : "belongs"
  COMPANY ||--o{ EET_UNIT : ""
  EET_UNIT ||--o{ EET_DEVICE : ""
  EET_CERTIFICATE |o--o{ EET_DEVICE : ""
  COMPANY ||--o{ DOCUMENT_SERIES : ""
  DOCUMENT_SERIES ||--o{ DOCUMENT : "numbers"
  DOCUMENT ||--o{ DOCUMENT_ITEM : ""
  DOCUMENT |o--o| DOCUMENT : "storno of"
  DOCUMENT ||--|| EET_SUBMISSION : ""
  EET_SUBMISSION ||--o{ EET_TRANSACTION : "attempts"
  ACCOUNTING_EXPORT }o--o{ DOCUMENT : "contains"
  COMPANY ||--o{ FEATURE_TOGGLE : ""
  COMPANY ||--o{ DOCUMENT_TEMPLATE : ""
```

| Table | Holds |
|---|---|
| `users` | Account; default company, temporary password and its expiry, `can_create_companies`. |
| `companies`, `company_user` | Company and membership with role `admin` or `user`. |
| `eet_units`, `eet_devices`, `eet_certificates` | Evidence unit, register device, encrypted certificate and password. |
| `document_series`, `documents`, `document_items` | Numbering series and the immutable document snapshot. Issue key and number are unique per company; an original has at most one storno. |
| `document_templates` | Stored inputs for a new document, shared within the company. |
| `eet_submissions` | One row per document (even `not_applicable`); also the queue with attempt count, state, deadline and POK. |
| `eet_transactions` | One immutable row per message sent. |
| `feature_toggles` | Per-company EET sending switch. |
| `accounting_exports`, `accounting_export_documents` | Export files and which documents have gone to which program. |
| `audit_logs` | Application events. |
| `jobs`, `failed_jobs`, `sessions`, `cache`, `cache_locks` | Laravel state. A fiscal `failed` is **not** a failed job. |

Migrations define uniqueness and the whole-crown, equal-total rule on the amount due (SQLite triggers, MariaDB CHECK). Altering `documents` on SQLite drops the triggers, so they must be recreated. `vat_rates`, `pdf_template_versions` and `company_assets` have no administration UI; rates and template are chosen in code.

## Roles and permissions

A role applies **to one company**. Policies enforce it, not hidden menu items; `PermissionMatrixTest` requires every route to be classified.

| Action | Administrator (`admin`) | User (`user`) |
|---|---|---|
| Issue, print, e-mail, show QR, confirm payment, search documents | yes | yes |
| Enter a sale after the fact | yes | no |
| Templates: create, use, edit, delete | yes | yes |
| Switch company, set the default | yes | yes |
| Storno | yes | no |
| Company settings, series, devices, certificates | yes | no |
| Users and invitations | yes | no |
| EET queue, switch and audit; manual sending | yes | no |
| Accounting export, event log | yes | no |
| Archive or delete a company | yes | no |

A company always keeps at least one administrator. Two-factor sign-in exists only with `TWO_FACTOR_ENABLED=true`; with `TWO_FACTOR_REQUIRED=true` administrators of any company and accounts without a membership must enrol.

## EET

| Class | Responsibility |
|---|---|
| `Eet2SubmissionService` | Row lock, signing, transaction record, outcome, retries. |
| `EetMessageBuilder`, `EetSigner` | XML per XSD 4.1 and the WS-Security signature of the Body (RSA-SHA256). |
| `HttpEetTransport` / `FakeEetTransport` | The call; a stand-in in tests. |
| `EetResponseReader`, `EetResponseVerifier` | Parsing the answer and verifying a signed confirmation. |
| `SigningCertificate` | The register's certificate, or another valid one of the company once expired. |
| `EetSendingSwitch` | The sending switch. |
| `CertificateExpiry` | Warning based on the newest usable certificate (60 days ahead). |
| `SendEetSubmissionJob` | Sending from the `eet` queue. |

`eet_submissions` states: `awaiting_trigger` (waiting for payment confirmation), `pending_retry`, `sending`, `sent`, `failed` (no automatic retry), `not_applicable`, `voided`. Transitions, retries and the deadline are in the [process flows](process-flows.md).

## Audit

| Record | Contents | Where |
|---|---|---|
| `eet_transactions` | The whole exchange of one message: request, response and server times, user and origin, register, certificate, UUID, attempt number, **sent and received XML**, HTTP status, result, signature, POK, error code and message, warnings, `X-Global-Transaction-Id`. | **Audit EET** (`/eet/transactions`) |
| `audit_logs` | Events (user management, company and settings changes, ARES, QR, stornos, exports, EET outcomes, the switch) with metadata, IP and user agent. **Sign-ins and sign-outs are not recorded.** | **Protokol událostí** (`/audit`) |

The transaction row is written **before** sending, completed once, and the model then refuses to change or delete it (direct database access is not prevented). It holds no private key or password. Rows carried over from the older version have no XML. There is no retention purge. `AuditLog::record` strips selected sensitive keys at the top level only; secrets and natural persons' tax IDs do not belong in logs.

## Accounting export

`CreateAccountingExportAction` takes documents not yet exported to the chosen program, builds the XML (`app/Domain/Accounting`), validates it against the vendor XSD and only then stores and marks. Update the XSDs in `resources/schemas` with the program version, and the reference files in `tests/Fixtures/exports`.

## Background work

`SendEetSubmissionJob` uses the `eet` queue, `SendDocumentEmailJob` and invitations use `mail`. Exports run in the request. Scheduled commands (`routes/console.php`): `eet:requeue`, `eet:canary`, `eet:warn`, `ops:watchdog`; cadence and operation are in [deployment](deployment.md#worker-scheduler-and-monitoring).

## Verification

```sh
vendor/bin/pint --test
php artisan test
composer audit
```

Frontend checks are in [frontend](frontend.md#verification). `tests/bootstrap.php` creates a temporary `APP_KEY`; `phpunit.xml` uses in-memory SQLite, the stand-in EET and array mail.

| Suite | What it covers |
|---|---|
| `DocumentFlowTest`, `DocumentTemplateTest` | Issue, idempotency, QR and confirmation, storno, the real database worker, templates. |
| `EetSendingTest`, `EetAccessTest`, `EetResponseReaderTest` | Signature verification (including a recorded playground reply), states and retries, deadline, switch, audit, access. |
| `PermissionMatrixTest`, `InvitationTest`, `SignIn*Test`, `CompanySelectionTest` | Roles, invitations, sign-in switches, company selection. |
| `DocumentInputTest`, `DocumentHistoryTest`, `LateEntryTest` | Invalid input, document search, late entry. |
| `CertificateManagementTest` | Blocking, deletion and the expiry warning. |
| `AccountingExportTest`, `AccountingExporterTest` | Export rules and conformance with the vendor schemas. |
| `AresLookupTest`, `PdfArchiveTest`, `ContentSecurityPolicyTest` and others | ARES, PDF with QR, headers, VAT, signatures. |

**Not verified:** production acceptance and the signature of a production reply, delivery through real SMTP, import into Money S3 and Pohoda, printing. Migrations and simultaneous sales were tried on a local MariaDB 13.1 on 28 December 2026; the deployment uses 11.8. Tests and CI run on SQLite only.
