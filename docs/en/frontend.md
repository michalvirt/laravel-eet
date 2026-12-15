# Frontend: the 17 browser pages

[Česky](../cs/frontend.md) · [Home](../../README.md) · [HTTP contracts](http-api.md) · [Process flows](process-flows.md)

Laravel selects an Inertia component; no separate client route table or public JSON API drives the UI. `resources/js/app.tsx` resolves `./Pages/**/*.tsx`, mounts React 19, MUI theme/CssBaseline and the `Notices` wrapper, and passes the CSP nonce from the HTML. Use English identifiers in PHP/TypeScript, Czech labels, validation and notices in the UI. Keep database and wire values such as `awaiting_trigger` stable; `features/documents/labels.ts` translates for display.

Pages load on demand. Vite emits a shared React runtime and individual page chunks, so opening the login page does not load every receipt and settings screen.

`HandleInertiaRequests` supplies `auth.user` (id/name/email/2FA confirmation or null), company summary/earliest active certificate expiry, role, memberships, success/error flash and Inertia validation errors; individual pages also have their own props. `Layout` provides the company switch entry, bottom **Dnes / Vystavit**, owner **Export** and owner settings links. `Notices` aggregates form errors into a dialog, shows flash success in a snackbar and provides asynchronous confirmation/error dialogs. Authorization remains server-side. The HTTP inventory includes actions without buttons.

## Page map

Paths under `resources/js/Pages` correspond to the component column (add `.tsx`). “Member” includes both roles in the selected company.

| Component · entry URL | Who | User task and what the page actually does |
|---|---|---|
| `Auth/Login` · `/login` | Guest | **Přihlášení**: email/password to Fortify; registration link. Continues to intended page or 2FA challenge. |
| `Auth/Register` · `/register` | Guest | **Nový účet**: name, email and twice-entered password; displays field errors. Creates a user, not a company. |
| `Auth/ForgotPassword` · `/forgot-password` | Guest | **Obnova hesla**: request a reset link by email. Does not itself reset the password. |
| `Auth/ResetPassword` · `/reset-password/{token}` | Guest | **Nové heslo**: carries route token and email prop into the form; submits password and confirmation. |
| `Auth/ConfirmPassword` · `/user/confirm-password` | Signed in | **Potvrďte heslo**: reconfirm password before sensitive account actions; not a change-password form. |
| `Auth/TwoFactorChallenge` · `/two-factor-challenge` | Pending login | **Ověřovací kód**: submit authenticator code. Fortify also accepts a recovery code, but this form only exposes the authenticator input. |
| `Auth/TwoFactorSetup` · `/two-factor/setup` | Signed in | **Dvoufázové ověření**: uses `enabled,confirmed`; enables if needed, reads QR/recovery codes, asks for password on 423 and resumes, confirms enrollment code. Do not retain codes outside the user's secure recovery store. |
| `Companies/Index` · `/companies` | Signed in | **Firmy**: lists memberships, role, active/archive flags and document count. Switch; owner prompted to delete a document-free company or archive one with documents. |
| `Companies/Create` · `/companies/create` | Allowed to create | **Nová firma**: optionally prefill from ARES, show warnings, allow manual entry and require scope acknowledgement. `icoCheck` describes identifier checking. The submit creates a company and selects it. |
| `Documents/Index` · `/documents` | Member | **Dnešní doklady**: today in Prague, time/number, amount, payment/EET labels and overdue QR count. Open detail or confirm single send. No bulk-send control; server still checks trigger status. |
| `Documents/Create` · `/documents/create` | Member | **Nový doklad**: cash/QR/contact, active device when EET on, editable item/quantity/price, add lines, preview, conditional customer details/email. Load/create/delete company templates separately from issue. |
| `Documents/Show` · `/documents/{document}` | Member | Number, total, lines, EET/POK; owner sees accepted certificate summary. Confirm manual send, show QR and confirm paid for waiting contact transfer, prepare/share PDF; owner may request storno. No receipt email button. |
| `Settings/Company` · `/settings/company` | Owner | **Nastavení firmy**: edit identity/address, VAT, bank, EET and receipt width/footer. IČO read-only. Changing IBAN/EIČ needs password. |
| `Settings/Certificates` · `/settings/certificates` | Owner | **Certifikáty**: view certificate metadata; upload file, label and password as multipart. Does not download the private key or display the password. |
| `Settings/Series` · `/settings/series` | Owner | **Číselné řady**: create/toggle numbered series with year/prefix, next number, kind and optional device; create unit/device and associate certificate. |
| `Exports/Index` · `/exports` | Owner | **Export do Money S3**: create XML and list recent counts/dates. HTTP supports optional date range and a download by ID; the current form does not expose date pickers or history download links. |
| `Audit/Index` · `/audit` | Owner | **Audit**: shows event, Prague time, process/message when present. Receives a paginated subset, not raw request payloads or a cross-tenant log. |

## Follow an interaction in code

- **Issue:** `Documents/Create` owns the draft and one `crypto.randomUUID()` per mounted form. Components under `features/documents` handle payment fields, lines, customer and templates. Selecting a template replaces inputs but retains the issue key. A newly added line defaults to quantity `1`, unit `ks`, VAT `21`; the editor exposes name, quantity and unit price rather than arbitrary fiscal inputs. `useDocumentPreview` debounces complete input by 200 ms, aborts stale requests and surfaces calculation errors. Never compute the fiscal total in the browser or use the preview as proof of issue.
- **Confirm vs present:** `PaymentQr` renders the screen SVG separately from the confirmation dialog. **Zrušit** must leave the sale waiting. `ReceiptActions` handles send/storno prompts; the server decides what is permitted. `PdfActions` first checks the MIME type and `%PDF-` bytes before enabling **Sdílet / tisk**. It uses file sharing when supported; otherwise it opens the presentation PDF. This is browser handoff, not a printer driver.
- **Enroll:** `features/two-factor` separates enrollment state, password confirmation and scanning. If the QR request is locked after enable, resume it after password confirmation rather than regenerating the secret. Preserve the difference between HTTP/validation errors and a missing recovery-code list.
- **Request handling:** use Inertia forms/router for pages and redirecting actions, `lib/http.ts` for same-origin JSON including CSRF, a binary fetch for PDF and multipart for certificates. `components/CompanyAddressFields.tsx` is shared by create/edit. Do not persist passwords, recovery codes or payment QR/PDF blobs as test artifacts.

## Verification

Use the lockfiles and the checked-in `.npmrc` (install scripts disabled). CI targets Node 24 and PHP 8.5. From the project root:

```sh
composer install
npm ci
npm run format:check
npm run lint
npm run typecheck
npm run test:unit
npm run build
npx --no-install playwright install chromium webkit
npm run test:e2e
```

For Linux CI install browsers **and system dependencies** with `npx --no-install playwright install --with-deps chromium webkit`. Vite must have produced `public/build/manifest.json` before E2E. No developer `.env`, running app, external database or live credentials are required.

Prettier checks formatting; ESLint treats warnings as failures; TypeScript checks without emitting. Vitest/Testing Library runs in jsdom and exercises stale/invalid previews, issue key/template behavior, QR confirmation, PDF readiness/fallback and password-confirmation resume with mocked requests. Playwright's `tests/browser/fixtures.ts` starts a loopback PHP app with a disposable SQLite DB and generated key per test. It exercises real session login, CSRF, routes and rendered pages, **fake EET**, DB session/cache, array mail and synchronous queues. Chromium covers issuance from a template, company isolation, cashier QR/confirmation, role/CSRF failures and PDF navigation. Mobile WebKit covers navigation and PDF/share handoff; the native share UI is stubbed, not a physical printer or bank. These checks complement [the PHP suite](backend.md#verification), not a live fiscal or mail acceptance test.
