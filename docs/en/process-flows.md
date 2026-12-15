# From onboarding to the accounting export

[Česky](../cs/process-flows.md) · [Home](../../README.md) · [Backend & recovery](backend.md) · [HTTP contracts](http-api.md)

## 1. Prepare the register (owner)

1. Register/log in through Fortify. When required, confirm your password, scan the authenticator QR, keep the recovery codes privately and confirm a TOTP. An account is not a tenant; only membership grants company access.
2. In **Firmy → Nová firma**, enter the IČO. ARES is optional prefill, not proof: review the name, address, VAT status, DIČ and EIČ or enter them manually. `AresClient` normalizes the identifier, uses a fixed endpoint with timeouts, disables redirects, bounds response size, caches found results for a day/404 for an hour and briefly opens a circuit after repeated transport/server failures. Natural persons (legal forms 100–108) **can** be loaded; their DIČ/EIČ may identify an individual. Do not copy it into support tickets. Accept the v1 scope; `CompanyController` creates an owner membership and selects the new company.
3. Use **Firma** for tax status, EIČ, IBAN, print width/footer and EET switch. A regular legal entity normally derives EIČ from `CZ` + IČO; a natural person can use the appropriate DIČ or explicit EIČ. A change to IBAN or submitted EIČ needs the owner's current password. If EET is off, create an active `cash`/`transfer` series for the current Prague year. No device/certificate is needed then.
4. For EET, upload matching non-expired PKCS#12 + password in **Certifikáty**. The inspector reads the certificate and private key, serial, validity, SHA-256 and subject EIČ. Material and password are encrypted on the model, not sent back to the page. Create unit → device with that certificate → current-year series linked to the device. When company EET is enabled, issuance requires an active device, unit and usable matching certificate **even for a non-contact transfer**. Rollover is manual: deactivate obsolete series and prepare the new prefix; do not rely on an automatic year switch.
5. To switch, select a company of which you are a member; the app regenerates the session and clears the active device. Owners can archive or delete. Archiving sets `archived_at`; it is not a write lock. Deletion refuses a company with documents; for an empty company it removes dependent configuration/memberships and detaches audit rows.

## 2. Issue a sale (cashier or owner)

In **Vystavit**, optionally apply a company template, choose cash or transfer/contact and enter lines. The preview calls `VatCalculator` and does not reserve a number. A template is shared within the company; saving it does not issue a receipt. Keep the same `idempotency_key` on a retry of the **same** sale. A previously stored key returns the existing document; it does not check whether a replacement payload matches. A new sale needs a fresh key.

`WholeCrownConstraint` requires integer CZK **unit price and line gross**, not integer quantity: `0.5 × 100` is valid; `0.5 × 99` is not. Quantity must be nonzero, absolute value at most 1,000,000. Negative lines are discounts; the group for a rate cannot be negative and a regular receipt must total at least CZK 1. The amount due equals the gross (no separate cash rounding). For a VAT payer the calculator groups inclusive amounts at 21%, 12%, 0%, extracts VAT from each group rounded half-up to cents and assigns the residual to its last line. Example: one CZK 121 line at 21% → CZK 100 base + CZK 21 VAT. No VAT payer → `non_vat`, zero tax. For a payer CZK 10,000 is still `simplified`; **over** CZK 10,000 → `standard`, customer name **and** address required.

`CreateDocumentAction` locks the current series in a transaction, uses the prefix + sequence padded to at least four digits, advances the sequence, saves the items, supplier/customer and render snapshot with hash, and creates the submission. `issued_at` is UTC, DUZP and daily list use Prague. A transfer requires a valid IBAN: `SpaydBuilder` creates CZK SPAYD with amount, variable symbol from the number (up to ten digits) and sanitized message. It does not initiate a bank transaction.

| Sale | On commit | What happens next |
|---|---|---|
| Cash, EET on | `paid`, `sale_at` at issue, `pending_retry`, 48-hour deadline | **First attempt inline** after transaction. A timeout does not cancel the issued receipt; a due retry is picked up by scheduler/worker. |
| Contact transfer, EET on | `awaiting`, `awaiting_trigger`; no sale timestamp/deadline | Operator verifies receipt of money independently and presses **Platba přijata**. Conditional update under lock sets `paid`, server `sale_at`, deadline +48 h, `pending_retry`, triggering actor; queues `eet` after commit. Repeats do not enqueue again. |
| Remote/non-contact transfer, or EET off | `not_applicable`; cash paid, transfer awaiting | No fiscal send. The confirm action only transitions `awaiting_trigger`; it is not a general “mark transfer paid” endpoint. No bank feed/webhook or card payment flow. |

## 3. Present, print or email (cashier or owner)

- Displaying the bank QR records first/last time, first actor/channel (`screen`, `pdf`, `email`) and presentation count; the JSON screen response includes the SPAYD and SVG. **Presentation is not payment confirmation** and starts no EET deadline. Reopening a presentation PDF can count again.
- `DocumentPdfRenderer` uses the stored render snapshot and local Blade/DomPDF v1, 58/80 mm, remote resources off. Normal PDF withholds payment details; `?present=1` on a transfer records presentation. The present-mode **v1 PDF prints a QR payment label and variable symbol, not a scannable QR image**. The screen QR is separate. The first PDF hash is retained but later renders write the same file path, not immutable versions. `ARCHIVE_PDF=false` → private `cache/pdf`; `true` → `archive/{company_id}`. Configured retention values are not a scheduled purge or legal retention guarantee.
- `POST …/email` queues `SendDocumentEmailJob` on `mail`, not a delivery receipt. The validated address is saved only when none exists; the job uses the persisted recipient, includes a PDF and records QR presentation for transfers with SPAYD. No SMTP delivery, bank settlement or EET send follows merely from seeing “queued.”

## 4. Submit, diagnose and retry (app, worker, scheduler, operator)

`Eet2SubmissionService` locks a due row, changes it to `sending`, then builds schema-v4 `Trzba` XML (local XSD and size/field checks). Each attempt has a new v4 message UUID; `prvni_zaslani` is based on the attempt count. `EetSigner` signs the SOAP Body with RSA-SHA256/WS-Security. `HttpEetTransport` posts it to `EET_ENDPOINT` with TLS. It extracts `pok`, `kod`, `test` and fault text. Confirmed outcome + POK + signature-valid flag → `sent` with accepted attempt and certificate metadata; test-flagged confirmations are accepted in playground, rejected in production.

**Important boundary:** the live parser currently supplies `signatureValid: true`; it does not cryptographically verify the response signature. Signing the outbound message, a passing signer test, an HTTP 200 or a successful canary exit is not proof of an authentic authority response. Use a verified endpoint, chain and independent integration checks before fiscal use.

| Situation | State and operator action |
|---|---|
| Temporary/network/timeout | `pending_retry`; next attempts after 1, 5, 15, then 60 minutes. Missing material/time or waiting for original → retry after 5 minutes. Scheduler queues due IDs. |
| Permanent codes `2,3,4,6,7`, production test flag, or code `8` at ≥3 attempts | `failed`; inspect the error, certificate, endpoint and audit before manual retry. Expired 48-hour deadline → `failed` without sending, even if forced. |
| Worker interrupted while `sending` | Requeue recovers rows older than one minute. Manual single/batch send attempts synchronously; batch takes at most ten oldest pending/failed/stale rows. It never triggers an unconfirmed QR. A new send request is not a new sale. |
| `sent`, `not_applicable`, `voided`, `awaiting_trigger` | No repeat transmission by normal retry. For `awaiting_trigger` verify the payment, not just QR visibility. Watchdog counts those waiting over a day. Owner can inspect audit; successful/failed sends record process and message. |

## 5. Reverse a document (owner only)

`StornoDocumentAction` creates a **new linked negative document**, not an edit/delete of the sale. An original can only be reversed once, never a reversal of a reversal. `refund_method=cash|bank|none` records the method; cash is only valid for an original cash receipt. This does not move funds. Original series supplies the next number. For `awaiting_trigger`, original → `voided`, reversal → `not_applicable` (even if a QR was shown). If the original was not reportable, no negative submission is sent. Otherwise the reversal is reportable: it waits for the original to reach a terminal eligible state before sending; cash first attempt inline, transfer queued. Verify both documents and their attempts.

## 6. Export and reconcile (owner, accountant)

`CreateMoneyS3ExportAction` runs **synchronously**. It locks this company's unexported documents in the optional issue-date range, selects only `sent`, `not_applicable`, `voided`, and rejects an empty selection. `MoneyS3XmlExporter` writes `MoneyData`: cash goes into `SeznamPokDokl` with VAT and `EET/EETOdesl` `2` (sent) or `3` (not reported/voided); transfers go into `SeznamFaktVyd` with variable symbol, VAT and POK in the description if available. The file is stored privately with hash, and documents are marked exported. Re-download the **same export** to repeat the transfer; a new export excludes those documents. Accountant should reconcile counts, VAT and reversals in a trial Money S3 import. This is an evidence export, not a guarantee of correct account assignment, statutory compliance or compatibility with every Money S3 configuration.

**Reversal VAT caveat:** the reversal negates receipt totals and lines, but its loop over `render_data.breakdown` operates on a fallback expression rather than updating the stored array. A reversal PDF or XML can therefore show a positive VAT group alongside a negative total. Reconcile group signs against the original before using the reversal for accounting; the existing negative-line test is not a VAT-group check.
