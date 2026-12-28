# Frontend: the 24 browser pages

[Česky](../cs/frontend.md) · [Home](../../README.md) · [HTTP contracts](http-api.md) · [Process flows](process-flows.md)

Laravel selects an Inertia component; no separate client route table or public JSON API drives the UI. `resources/js/app.tsx` resolves `./Pages/**/*.tsx`, mounts React 19, MUI theme/CssBaseline and the `Notices` wrapper, and passes the CSP nonce from the HTML. Use English identifiers in PHP/TypeScript, Czech labels, validation and notices in the UI. Keep database and wire values such as `awaiting_trigger` stable; `features/documents/labels.ts` translates for display.

Pages load on demand. Vite emits a shared React runtime and individual page chunks, so opening the login page does not load every receipt and settings screen.

`HandleInertiaRequests` supplies `auth.user`, the active company, role, memberships, feature switches, the EET queue state, the certificate warning, flash and validation errors. Page props must not reuse a shared prop name.

## Structure

| Folder | Contents |
|---|---|
| `Pages/` | Only composes a screen from components; no navigation or layout. |
| `layouts/` | `AppLayout` (company in the header, bottom navigation **Dnes / Vystavit / Menu**) and `AuthLayout` (no navigation). `app.tsx` assigns them as persistent layouts. |
| `features/<area>/components` | Tables, rows and forms of one area (`documents`, `companies`, `eet`, `users`, `series`, `certificates`, `exports`, `audit`, `auth`, `two-factor`). |
| `components/ui` | Building blocks: `DataTable` and `DataTableRow` (cards on phones, a table from 768 px), `StatusChip`, `Money`, `ConfirmButton`, `FormField`, `CheckboxField`, `Page`, `PageHeader`, `EmptyState`, `Pagination`, `LinkButton`. |

Rules for new screens: link inside the app with Inertia `Link`/`LinkButton`, not `<a href>` (file downloads excepted). Show server amounts with `Money`; never calculate them in React. Confirmed actions use `ConfirmButton`. Mark a table cell `long` only for free text. Report a half-filled form with `useUnsavedDraft` so that switching the company asks first.

## Page map

Paths under `resources/js/Pages` correspond to the component column (add `.tsx`). “Member” includes both roles in the selected company.

| Component · entry URL | Who | User task and what the page actually does |
|---|---|---|
| `Auth/Login` · `/login` | Guest | **Přihlášení**: e-mail and password, **Zapomenuté heslo**, **Založit účet** only with registration on. Continues to the intended page, the 2FA challenge or the password change. |
| `Auth/Register` · `/register` | Guest | **Nový účet**: name, email and twice-entered password; displays field errors. Creates a user, not a company. |
| `Auth/ForgotPassword` · `/forgot-password` | Guest | **Obnova hesla**: request a reset link by email. Does not itself reset the password. |
| `Auth/ResetPassword` · `/reset-password/{token}` | Guest | **Nové heslo**: carries route token and email prop into the form; submits password and confirmation. |
| `Auth/ChangePassword` · `/password/change` | Temporary password | **Zvolte si vlastní heslo**: forced after an invitation. |
| `Auth/ConfirmPassword` · `/user/confirm-password` | Signed in | **Potvrďte heslo**: reconfirm password before sensitive account actions; not a change-password form. |
| `Auth/TwoFactorChallenge` · `/two-factor-challenge` | Pending login | **Ověřovací kód**: authenticator code, or a recovery code after switching. Only with 2FA on. |
| `Auth/TwoFactorSetup` · `/two-factor/setup` | Signed in | **Dvoufázové ověření**: uses `enabled,confirmed`; enables if needed, reads QR/recovery codes, asks for password on 423 and resumes, confirms enrollment code. Do not retain codes outside the user's secure recovery store. |
| `Companies/Select` · `/companies/select` | Signed in | **Výběr firmy**: first screen after sign-in, choice of the default company. |
| `Companies/Index` · `/companies` | Signed in | **Firmy**: table (cards on phones) with role, state and document count; switch, delete an empty company or archive one with documents. |
| `Companies/Create` · `/companies/create` | Allowed to create | **Nová firma**: optionally prefill from ARES, show warnings, allow manual entry and require scope acknowledgement. `icoCheck` describes identifier checking. The submit creates a company and selects it. |
| `Companies/NoAccess` · `/no-access` | No company | Says the account has no company. |
| `Documents/Index` · `/documents` | Member | **Dnešní doklady**: number (link), time, amount, payment, EET state; an administrator can send one. **Hledat starší doklady** by date, number or unconfirmed QR. |
| `Documents/Create` · `/documents/create` | Member | **Nový doklad**: cash/QR/contact, active device when EET on, editable item/quantity/price, add lines, preview, conditional customer details/email; an administrator can enter a sale after the fact. Load/create/delete company templates separately from issue. |
| `Documents/Show` · `/documents/{document}` | Member | Amount, EET state and POK, lines; QR and confirmation for a contact transfer, PDF to print or share, **Poslat e-mailem**; an administrator also sends manually and reverses. |
| `Eet/Queue` · `/eet/queue` | Administrator | **Fronta EET**: sending switch, unsent sales, send one or all. |
| `Eet/Transactions/Index` · `/eet/transactions` | Administrator | **Audit EET**: filtered record of the EET communication. |
| `Eet/Transactions/Show` · `/eet/transactions/{transaction}` | Administrator | One message with all details and both XML documents. |
| `Exports/Index` · `/exports` | Administrator | **Export pro účetní**: program (Money S3, Pohoda), period by tax date, preview count, create, and history with downloads. |
| `Settings/Users` · `/settings/users` | Administrator | **Uživatelé**: invite, set role, resend and remove. |
| `Settings/Company` · `/settings/company` | Administrator | **Nastavení firmy**: edit identity/address, VAT, bank, EET and receipt width/footer. IČO read-only. Changing IBAN/EIČ needs password. |
| `Settings/Series` · `/settings/series` | Administrator | **Číselné řady**: create/toggle numbered series with year/prefix, next number, kind and optional device; create unit/device and associate certificate. |
| `Settings/Certificates` · `/settings/certificates` | Administrator | **Certifikáty**: metadata and state (active, expired, blocked), upload, block, and delete an unused one. The private key cannot be downloaded and the password is never shown. |
| `Audit/Index` · `/audit` | Administrator | **Audit**: shows event, Prague time, process/message when present. Receives a paginated subset, not raw request payloads or a cross-tenant log. |

## Follow an interaction in code

`lib/companyHeader.ts` sends the shown company as `X-Company-Id` with changes.

- **Issue:** `Documents/Create` owns the draft and one `crypto.randomUUID()` per mounted form. Components under `features/documents` handle payment fields, lines, customer and templates. Selecting a template replaces inputs but retains the issue key. A newly added line defaults to quantity `1`, unit `ks`, VAT `21`; the editor exposes name, quantity and unit price rather than arbitrary fiscal inputs. `useDocumentPreview` debounces complete input by 200 ms, aborts stale requests and surfaces calculation errors. Never compute the fiscal total in the browser or use the preview as proof of issue.
- **Confirm vs present:** `PaymentQr` renders the screen SVG separately from the confirmation dialog. **Zrušit** must leave the sale waiting. `ReceiptActions` handles send/storno prompts; the server decides what is permitted. `PdfActions` first checks the MIME type and `%PDF-` bytes before enabling **Sdílet / tisk**. It uses file sharing when supported; otherwise it opens the presentation PDF. This is browser handoff, not a printer driver.
- **Enroll:** `features/two-factor` separates enrollment state, password confirmation and scanning. If the QR request is locked after enable, resume it after password confirmation rather than regenerating the secret. Preserve the difference between HTTP/validation errors and a missing recovery-code list.
- **Request handling:** use Inertia forms/router for pages and redirecting actions, `lib/http.ts` for same-origin JSON including CSRF, a binary fetch for PDF and multipart for certificates. `features/companies/components/CompanyAddressFields.tsx` is shared by create and edit. Do not persist passwords, recovery codes or payment QR/PDF blobs as test artifacts.

## Verification

Use the lockfiles and the checked-in `.npmrc` (install scripts disabled). CI targets Node 24 and PHP 8.6. From the project root:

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

Prettier checks formatting, ESLint treats warnings as failures, TypeScript checks without emitting. Vitest and Testing Library in jsdom cover the preview, issue key and templates, QR and confirmation, PDF, navigation by role, the company switcher, the EET queue and exports.

Playwright (`tests/browser/fixtures.ts`) starts a local PHP server per test with a disposable SQLite database, the **stand-in EET** and a synchronous queue; sign-in, CSRF, routes and pages are real.

| Profile | Files | What it checks |
|---|---|---|
| `chromium` | `receipts.spec.ts`, `mobile.spec.ts` | Issue, QR, EET queue and audit, invitations, company selection and switching, export with download. |
| `phone`, `tablet` (Chromium) | `responsive.spec.ts` | Every screen fits at 375/390 and 768/1024 px without sideways scrolling. |
| `mobile-webkit` | `mobile.spec.ts` | Navigation and handing the PDF to sharing; the native share sheet is stubbed. |

These complement [the PHP suite](backend.md#verification), not a trial on a real device, printer, mail server or EET.
