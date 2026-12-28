# HTTP interface: browser routes, not a public REST API

[Česky](../cs/http-api.md) · [Home](../../README.md) · [Screens](frontend.md) · [Fiscal rules](process-flows.md)

Inventory: `routes/web.php`, `bootstrap/app.php`, `config/fortify.php`, the installed `vendor/laravel/fortify/routes/routes.php`, controllers and responses. Check the effective installation with `php artisan route:list -v` **including vendor routes**. Paths below are relative to the app origin; `GET` includes `HEAD`. No `/api/v1`, bearer token, client-supplied tenant header, or webhook is configured.

## Conventions and errors

- **A** = authenticated app session, administrator-2FA and session-limit middleware; does not require an active company. **C** = A plus membership in the active non-archived company (user or administrator); **O** = C plus administrator policy. Company-list actions authorize the specific company instead. UUID path values identify records, not authorization. `EnsureCompany` picks a non-archived membership before scoped model binding: a foreign document/template/series/export normally looks absent (404), an explicitly forbidden operation returns 403. When the selected company is archived, a mutation redirects back with a `company` error and leaves the selection unchanged. A read moves to another non-archived company, or to `/companies` when none remains.
- `POST /documents` requires `company_id` matching the active company. For other changes in group **C** the server refuses a request whose `X-Company-Id` differs from it.
- **Account state comes first:** with a temporary password every web route leads to `/password/change` (JSON 423); after sign-in **C** routes lead to `/companies/select` until a company is chosen. No membership → `/companies/create`, or `/no-access` when the account may not create companies.
- **Page** = initial HTML or Inertia page object on `X-Inertia` navigation (`component`, `props`, `url`, etc.). Shared account/company/role, memberships, flash and validation errors are described in [frontend](frontend.md). **Back** and `→ path` denote redirects, not success JSON; Inertia follows them (including 303 after non-GET mutations where appropriate). Unless specified, an action takes no body. Never treat a redirect as a POK, delivery confirmation or proof of bank payment.
- Mutations in the `web` group need session and CSRF protection. Forms/Inertia handle it; same-origin JSON fetch uses `Accept: application/json`, `Content-Type: application/json` with a body, and `X-XSRF-TOKEN` from the decoded `XSRF-TOKEN` cookie. For file uploads use multipart, not JSON. No actual cookies, tokens, private keys or customer identities are shown here.
- Guest → login redirect (or 401 for a protected JSON request); expired app session → login. Unconfirmed administrator/non-member when required → `/two-factor/setup`; missing membership on C/O → `/companies/create`. CSRF mismatch typically 419; rate limit 429. Validation exceptions: browser redirects back with field errors, JSON typically 422 `{message,errors}`. Some business branches **explicitly** redirect back with errors/flash even for JSON callers. An invalid calculation on `POST /documents` (for example a price of 121.50 CZK, or a total of 100,000,000 and more) comes back as an error on `lines`; the preview returns 422. Do not assume every DB constraint or invalid value maps to a field-level 422.

## Navigation and companies

| Method and path | Access | Input → success; exceptions/effects |
|---|---|---|
| `ANY /` | Public web | Registered redirect, normally `GET /` → `/documents` (302). |
| `GET /up` | Public | Framework health response, 200 on success; not a DB-worker/fiscal acceptance test. |
| `GET /two-factor/setup` | A, permitted during setup | Page `Auth/TwoFactorSetup` with `enabled`, `confirmed`. This route is the app's, not Fortify's. |
| `GET /companies` | A | Page `Companies/Index`: memberships with `id,name,ico,role,archived,document_count,current`. |
| `GET /companies/create` | A + company-create policy | Page `Companies/Create`, `icoCheck`. Create policy requires confirmed 2FA when mandatory. |
| `POST /companies/ares-lookup` | A + same policy, 10/min per user | `ico` string ≤12 → JSON `{outcome,company,warnings}`. `found` includes name, IČO, DIČ, EIČ suggestion, address, legal form, natural-person/VAT flags and source update date. `invalid`, `not_found`, `incomplete`, `ended`, `unavailable` can return 200 with null company, not a 404/502 from this route. Audits result; no company created. |
| `POST /companies` | A + create policy | Company creation fields below → administrator membership, session selects new company and regenerates; → `/documents`. Invalid IČO/EIČ → back with errors. IČO unique in DB. |
| `POST /companies/{company}/switch` | A + target membership | Optional `then=create|list`. Archived company → back with a `company` error. Otherwise sets the active company, clears the device, regenerates the session, audits; → `/documents/create` or `/documents`. |
| `GET /companies/select` | A | `Companies/Select`: `choices` (non-archived, default first), `can_create`. Without a membership it redirects to company creation or `/no-access`. |
| `POST /companies/{company}/default` | A + membership | `default` boolean sets or clears the default company; not an archived one. |
| `POST /companies/{company}/archive` | A + target administrator | Refused while a sale is unsent or unconfirmed. Marks archived, keeps documents and memberships, and clears the selection when that company was active; back. Repeated archive is a no-op. The company can no longer be selected or changed. |
| `DELETE /companies/{company}` | A + target administrator | Empty company only; removes dependent configuration/memberships, detaches audit and clears selected context if needed; → `/companies`. Documents exist → back with `company` error. |
| `GET /password/change`, `POST /password/change` | Signed in with a temporary password | `password`, `password_confirmation` (at least 12 characters, different from the temporary one). Ends the account's other sessions. |
| `GET /no-access` | Signed in | Notice for an account without a company; with one it redirects to documents. |

Creation: `name,ico,street,city,zip,scope_acknowledged` required (accept scope; five-digit ZIP; name/street/city ≤255). Optional `legal_form_code` ≤3, `dic` ≤20, `is_vat_payer` boolean, `iban` ≤34, `ares_source=ares|manual`, `eet_eic` ≤12 (`CZ` + 8–10 digits). `ICO_CHECK=true` normalizes to eight digits and checks checksum; development relaxation is not a new tax identifier format for production.

## Document and template routes

All rows use **C** unless marked O. Fiscal transition details: [process flows](process-flows.md).

| Method and path | Input → success; exceptions/effects |
|---|---|
| `GET /documents` | Optional `page`, `from`, `to` (`YYYY-MM-DD`), `number` (letters and digits, start of the number), `unconfirmed`. Today without filters, all dates with one; 30/page. `Documents/Index`: `documents`, `filters`, `unconfirmed` (older than a day), `eet`, `can_send_eet`. |
| `GET /documents/create` | Page `Documents/Create`: company VAT/EET flags, active devices, rates and company templates. No number allocated. |
| `POST /documents/preview` | `lines` below. Filters incomplete/non-numeric rows; no usable lines → JSON zero totals/null kind/false. Otherwise JSON totals/kind/customer requirement. Invalid fiscal rule → 422 `{message}`. No write. |
| `POST /documents` | Optional `sold_at` (`YYYY-MM-DDTHH:MM`, Prague time, **administrator only**, otherwise 403) for a late entry. `company_id` (must match the active company), `idempotency_key` UUID, `payment_method` (`cash` or `bank_transfer`), `lines`; optional contact/device/customer fields below. → `/documents/{document}`, including replays with same company/key. Missing series/device/IBAN/required customer → error. Cash can attempt EET before response. |
| `GET /documents/{document}` | Page `Documents/Show`: number, amount, payment method and state, customer name and e-mail, lines; `eet.status,pok_code,sale_at,late`; `can_storno`, `can_send_eet`; certificate for administrators only. |
| `POST /documents/{document}/present-qr` | Transfer with SPAYD only; records screen presentation → JSON `{spayd,image,presented_count}` (`image` is SVG). Other documents: `qr` validation error. Does not send EET. |
| `POST /documents/{document}/confirm-payment` | Contact transfer only, otherwise `payment` error. Changes `awaiting_trigger` once, dates payment/sale/deadline, queues `eet`; back. Non-waiting eligible transfer → no state change. |
| `POST /documents/{document}/send` | **O**. Synchronous manual attempt, also while sending is off or after the deadline; back with result. Already sent → no-op; awaiting payment, non-applicable, voided, recent `sending` or unsuccessful attempt → back with `eet` error. |
| `POST /documents/{document}/storno` | **O**. `refund_method` (`cash`, `bank`, `none`) → new negative document, redirect to it. Rejects repeat/reversal-of-reversal or cash refund on non-cash sale. Original not deleted. |
| `GET /documents/{document}/pdf` | Optional boolean `present`. Inline binary `application/pdf`, private/no-store. Renders/saves PDF even on ordinary GET; `?present=1` on a transfer records QR presentation (requires SPAYD), not payment. |
| `POST /documents/{document}/email` | `customer_email` valid, ≤255. Back after queuing PDF on `mail`. Existing recipient is not overwritten. Throttle: 5/hour per document **and** 30/hour per company. |
| `POST /document-templates` | `name` unique in company ≤80, `payment_method`, `lines`; optional `is_contact_payment,eet_device_id,customer_name,customer_address,customer_email`. Device UUID must exist in tenant. Saves defaults, audits, back; no issuance, no idempotency key. |
| `DELETE /document-templates/{template}` | Any member of same company, not just administrator. Delete, audit, back; foreign UUID not found. |
| `PUT /document-templates/{template}` | Any member of the company. Same fields as creation; a foreign UUID is not found. Audited. |

`lines` for issuance/templates: nonempty array of `{name,quantity,unit_price,vat_rate,unit?}`. Name ≤255, numeric quantity/price/rate, unit ≤16 (default `ks`). Preview accepts partial drafts; saving a template validates input shape, not all issuance rules. On issue, `is_contact_payment` boolean, `eet_device_id` UUID, `customer_name,customer_address,customer_email` ≤255 (email validated), `customer_dic` ≤20, `customer_ico` ≤8 are optional unless the calculated kind requires customer name/address. Decimal **strings** are suitable; amounts in JSON are strings.

Implementation: `App\Http\Requests\DocumentLineRules::RULES` is shared by preview, issue and template creation. The backed enum `App\Domain\Payments\PaymentMethod` defines the accepted payment strings on issue and template creation. It does not change their spelling on the wire or the EET state transitions.

## EET: queue, switch and audit

All rows require **O**.

| Method and path | Input → success; exceptions/effects |
|---|---|
| `GET /eet/queue` | **O**. `Eet/Queue`: `sending_enabled`, unsent sales 30/page (attempts, last error, age, late). |
| `POST /eet/queue/send` | **O**. Sends the whole queue even while sending is off; up to 10 now, more through the worker. Back with counts. |
| `POST /eet/sending` | **O**. `enabled` boolean: the company sending switch. Audited. |
| `GET /eet/transactions` | **O**. Filters `from`, `to` (`YYYY-MM-DD`), `result`, `document`; 30/page. |
| `GET /eet/transactions/{transaction}` | **O**. Detail with sent and received XML; another company 404. |

## Administrator settings, accounting and audit

All rows require **O**. For form-shaped PUT payloads send nullable controls explicitly, as the UI does.

| Method and path | Input → success; exceptions/effects |
|---|---|
| `GET /settings/company` | Page `Settings/Company`: editable company data, immutable IČO, natural-person flag, VAT, bank, print and EET settings. |
| `PUT /settings/company` | `name,street,city,zip,print_width` required (width `58mm` or `80mm`); `legal_form_code,dic,is_vat_payer,iban,receipt_footer,eet_enabled,eet_eic,eet_exempt_reason,password`. Same identity/address limits as creation, footer/reason ≤255. Correct current password required if compared IBAN/EIČ changes; back with errors or success/audit. No IČO update. |
| `GET /settings/certificates` | Page `Settings/Certificates`: `id,label,serial,expires_at,status,fingerprint` (12-char prefix), no key/password. |
| `POST /settings/certificates` | Multipart `label` ≤80, `password` ≤200, `certificate` file ≤256 KiB. Readable PKCS#12, matching subject EIČ, not expired and not yet stored; failure → back with `certificate` error. Success stores encrypted material/metadata, audits, back. |
| `POST /settings/certificates/{certificate}/revoke` | Blocks the certificate (irreversible), audited. Another company 404. |
| `DELETE /settings/certificates/{certificate}` | Deletes a certificate that signed nothing and unassigns it from registers; otherwise a `certificate` error. |
| `GET /settings/series` | Page `Settings/Series`: series, units, devices, active certificate IDs/labels, two-digit Prague `year`. |
| `POST /settings/series` | `kind` (`cash`, `transfer`, `manual_backup`), `prefix` 2–12 uppercase letters/digits including current two-digit year, `next_number` integer 1–999999, optionally company `eet_device_id`. Creates active series, back; invalid prefix/device → error. |
| `POST /settings/series/{series}/active` | Toggles, not “set active”: two calls restore original state. Back with current state. |
| `POST /settings/units` | `id_jednotky` string of 1–9 digits, first 1–9; `name` ≤255. Creates active unit, back. |
| `POST /settings/devices` | `eet_unit_id`, `name` ≤255, `id_pokl` 1–20 allowed ASCII register characters; `eet_certificate_id` UUID or null. Company references checked; creates active device, back. |
| `GET /exports` | Optional `format` (`money_s3`, default, or `pohoda`), `from`, `to` (`YYYY-MM-DD`). `Exports/Index`: `filters`, `preview.ready/waiting`, newest 30 exports. |
| `POST /exports` | `format` required, `from`, `to` optional; 10/hour per company. Validates the XML against the XSD, stores it, marks the documents for that program; back to `/exports` with a message. Nothing to export or an invalid file → `export` error. |
| `GET /exports/{export}` | Tenant-bound private XML attachment `money-s3-….xml` or `pohoda-….xml`, private/no-store; updates `last_downloaded_at`. Not a new export. |
| `GET /audit` | Optional `page`. Page `Audit/Index`: newest first, 40/page; only `id,event,created_at,process,message`, time in Prague. |
| `GET /settings/users` | **O**. `Settings/Users`: company members, roles and invitation state. |
| `POST /settings/users` | **O**. `name`, `email`, `role` (`admin`, `user`): invitation or linking. Limit 20/h per company and 10/h per account. |
| `PUT /settings/users/{member}` | **O**. `role`. The last administrator cannot be changed. |
| `DELETE /settings/users/{member}` | **O**. Removes access to the company; the last administrator stays. |
| `POST /settings/users/{member}/resend` | **O**. New temporary password, only until the user has signed in. |

## Fortify routes actually registered

These are account-scoped `web` routes, **not** tenant routes and not guarded by the app's administrator gate. **G** = guest; **U** = authenticated `web` account; **P** = U + recent password confirmation (`AUTH_PASSWORD_TIMEOUT`, default 10,800 s). Missing P → browser confirm-password page / JSON 423. Password creation/change/reset requires minimum 12 characters plus confirmation, checked against compromised passwords outside testing. Email verification and passkeys are **not enabled**; profile/password and additional 2FA endpoints exist even without matching menu entries.

The registration routes exist only with `REGISTRATION_ENABLED=true`, the 2FA routes including `/two-factor/setup` only with `TWO_FACTOR_ENABLED=true`; otherwise they return 404.

| Method and path | Access | Input → browser result / `Accept: application/json` success |
|---|---|---|
| `GET /login` | G | Page `Auth/Login`. |
| `POST /login` | G | `email,password,remember?` → intended URL (home `/documents`) or `/two-factor-challenge`; JSON 200 `{"two_factor":false}` or `true` (challenge **not completed**). Invalid credentials → email error; limits 5 per lowercased account and 30 per IP per 15 min. An expired temporary password is refused the same way; company selection follows sign-in. |
| `POST /logout` | U | Ends session → `/`; JSON 204. |
| `GET /register` | G | Page `Auth/Register`. |
| `POST /register` | G | `name,email,password,password_confirmation`; name/email ≤255, valid unique email. Creates and signs in → intended/home; JSON 201. No company created. |
| `GET /forgot-password` | G | Page `Auth/ForgotPassword`. |
| `POST /forgot-password` | G | `email` → reset notification if broker succeeds, back with status / JSON 200 `{message}`. Broker failure → email error; broker throttle 60 s. |
| `GET /reset-password/{token}` | G | `?email=…` → Page `Auth/ResetPassword` with token/email. Viewing form is not a reset. |
| `POST /reset-password` | G | `email,token,password,password_confirmation` → login with status / JSON 200 `{message}`; expired/invalid token or invalid password → validation. Reset token lifetime 60 min. |
| `GET /two-factor-challenge` | G | Page `Auth/TwoFactorChallenge` during pending login; otherwise redirects to login. |
| `POST /two-factor-challenge` | G + pending login | `code` TOTP **or** `recovery_code` (used code replaced); authenticates, regenerates session → intended/home / JSON 204. Invalid code → error. 5 attempts per pending login per 15 min. |
| `GET /user/confirm-password` | U | Page `Auth/ConfirmPassword`. |
| `POST /user/confirm-password` | U | `password` → marks recent confirmation, intended/home / JSON 201; wrong password → field error, 6/min. |
| `GET /user/confirmed-password-status` | U | Optional query `seconds` for status check → JSON `{"confirmed":true}` or false. Does not grant recent confirmation. |
| `PUT /user/profile-information` | U | `name,email` valid and unique except self, ≤255 → back with status / JSON 200. Validation bag `updateProfileInformation`. |
| `PUT /user/password` | U | `current_password,password,password_confirmation` → back with status / JSON 200. Wrong current password/error bag `updatePassword`. |
| `POST /user/two-factor-authentication` | P | No input needed (`force` optional boolean regenerates material). Generates secret/recovery codes; **not** yet confirmed. Back with status / JSON 200. |
| `GET /user/two-factor-qr-code` | P | JSON `{svg,url}` for enrollment, or `[]` without secret. Account QR, not payment QR. |
| `GET /user/two-factor-secret-key` | P | JSON `{secretKey}`; 404 if not enabled. Never log the body. |
| `GET /user/two-factor-recovery-codes` | P | JSON string array of recovery codes, or `[]` if not set. Treat as credentials. |
| `POST /user/two-factor-recovery-codes` | P | Replaces codes → back with status / JSON 200; read new codes with GET, not from POST. |
| `POST /user/confirmed-two-factor-authentication` | P | `code` valid for enrolled secret → confirms 2FA, back with status / JSON 200; invalid → `code` error. |
| `DELETE /user/two-factor-authentication` | P | Disables 2FA → back with status / JSON 200; administrator gate applies again on next app visit. |

Framework file service (not a receipt API): `GET /storage/{path}` serves a private local file with a valid relative signed read URL; `PUT /storage/{path}` takes raw bytes with a valid signed upload URL (`upload=true`) → 204. Invalid signatures → 403 outside production / 404 in production; missing read target → 404. Use authenticated document/export routes for normal access. There are no Horizon routes in the database-only deployment.

## Synthetic exchanges

These illustrate shapes, not live calls. Assume an authenticated member, CSRF header and matching test company/series. Do not copy real data into examples.

**Preview → issue:** a VAT payer previews without allocating a number:

```http
POST /documents/preview
Accept: application/json
Content-Type: application/json

{"lines":[{"name":"Sample service","quantity":"1","unit":"ks","unit_price":"121","vat_rate":"21"}]}
```

```json
{"total_amount":"121.00","total_vat":"21.00","total_without_vat":"100.00","document_kind":"simplified","customer_required":false}
```

For `POST /documents` send the same `lines` plus `"company_id":"{uuid-of-the-active-company}"`, `"idempotency_key":"00000000-0000-4000-8000-000000000101"` and `"payment_method":"cash"`. Success: redirect with `Location: /documents/{new-document-uuid}`, **not** JSON with a fiscal code. Changing the unit price in the preview to `"121.50"` instead returns 422 `{"message":"Jednotková cena musí být v celých korunách."}`.

**Other response types:** `POST /companies/ares-lookup` with `{"ico":"bad"}` → 200 `{"outcome":"invalid","company":null,"warnings":[]}` (no external lookup). `POST /documents/{document}/email` with `{"customer_email":"receipt@example.test"}` → back after queueing. `POST /exports` with `{"format":"pohoda","from":"2027-03-01","to":"2027-03-31"}` → redirect to `/exports` with a message; the file is downloaded from the history. `GET /documents/{document}/pdf` returns PDF bytes, not base64 JSON. `POST /user/two-factor-authentication` without recent password confirmation (authenticated JSON client) → 423; confirm via `POST /user/confirm-password`, then repeat enrollment. Do not paste the resulting QR URL, secret or recovery codes into logs.
