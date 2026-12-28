# Process flows

[Česky](../cs/process-flows.md) · [Home](../../README.md) · [Backend](backend.md) · [Deployment](deployment.md) · [HTTP interface](http-api.md)

1. [Sign-in](#1-sign-in)
2. [Invitation](#2-invitation)
3. [Choosing and switching the company](#3-choosing-and-switching-the-company)
4. [Preparing the register](#4-preparing-the-register)
5. [Cash sale](#5-cash-sale)
6. [QR payment](#6-qr-payment)
7. [Print, share and e-mail](#7-print-share-and-e-mail)
8. [Sending to EET and retries](#8-sending-to-eet-and-retries)
9. [Sending switched off](#9-sending-switched-off)
10. [Storno](#10-storno)
11. [Accounting export](#11-accounting-export)
12. [Known limitations](#12-known-limitations)

## 1. Sign-in

```mermaid
flowchart TD
  console["app:create-admin or invitation"] --> signin["Sign in with e-mail and password"]
  signin --> ok{"Password valid?"}
  ok -- no --> signin
  ok -- yes --> twofa{"2FA on for the account?"}
  twofa -- yes --> code["Authenticator or recovery code"]
  twofa -- no --> temp{"Temporary password?"}
  code --> temp
  temp -- yes --> change["Forced password change"]
  temp -- no --> member{"Has a company?"}
  change --> member
  member -- yes --> select["Company selection"]
  member -- no --> founder{"May create companies?"}
  founder -- yes --> create["New company"]
  founder -- no --> noaccess["No access to any company"]
```

- After 5 failed attempts per account (30 per IP) in 15 minutes sign-in is blocked for a while.
- Sign-up from the login page and 2FA exist only with their switches on (`REGISTRATION_ENABLED`, `TWO_FACTOR_ENABLED`); both are off by default.
- Resetting through **Zapomenuté heslo** also ends a temporary password.
- Inactivity signs a user out after 15 minutes (12 hours at the latest), an administrator after 60.

## 2. Invitation

```mermaid
sequenceDiagram
  actor A as Administrator
  participant P as Application
  participant W as Worker
  actor U as Invitee
  A->>P: name, e-mail, role
  alt new account or expired temporary password
    P->>W: encrypted e-mail with a temporary password
    W->>U: invitation, password valid 48 h
    U->>P: sign in with the temporary password
    P->>U: forced password change
  else existing account
    P->>W: notice of the new access
    W->>U: sign in with your own password
  end
```

The password is written neither to the audit nor to a page. An administrator can send the invitation again (with a new password) until the invitee has signed in. Changing the password ends the account's other sessions. Roles can be changed and access removed; a company always keeps at least one administrator. With `MAIL_MAILER=log` production refuses to invite.

## 3. Choosing and switching the company

```mermaid
flowchart TD
  signin["Sign in"] --> select["Company selection, default first"]
  select --> work["Documents of the chosen company"]
  work --> switch["Switcher in the header"]
  switch --> draft{"Unsaved document?"}
  draft -- yes --> confirm["Confirm discarding it"]
  draft -- no --> work
  confirm --> work
```

- After **every** sign-in the first screen is `/companies/select`; company pages redirect there until one is chosen.
- The user sets or clears the default on that screen. Archiving, deleting or removal from the company clears it.
- The switcher offers non-archived companies. From **Vystavit** it stays there with an empty form.
- Mix-up guard: a document carries the form's `company_id`, other changes an `X-Company-Id` header. The server only compares them with the active company and does nothing on a mismatch, typically after switching in another tab.

## 4. Preparing the register

1. The first administrator is created with `app:create-admin` (or by registration, if enabled).
2. **Nová firma:** enter the IČO. ARES only prefills: check name, address, VAT status, DIČ and EIČ. `AresClient` calls a fixed address with timeouts, without redirects and with a size limit; it caches a result for a day, "not found" for an hour, and pauses briefly after repeated failures. A natural person's DIČ and EIČ can identify them; keep them out of support requests.
3. **Nastavení firmy:** VAT status, EIČ, IBAN, receipt width and footer, the EET switch. Changing IBAN or EIČ needs the current password.
4. **Certifikáty:** upload a valid PKCS#12 and its password; the EIČ must match the company. Both are stored encrypted.
5. **Nastavení účetních řad:** evidence unit → register device with the certificate → series for the current year (`cash`, `transfer`). Without EET the series are enough. The new year is set up by hand.
6. **Uživatelé:** invite the staff.

A company with documents can be archived only when it has no unsent or unconfirmed sale. An archived company cannot be selected or changed. Only a company without documents can be deleted.

## 5. Cash sale

```mermaid
flowchart TD
  form["Vystavit: template, lines, preview"] --> send["Submit with an issue key"]
  send --> dup{"Key already used?"}
  dup -- yes --> show["Show the original document"]
  dup -- no --> tx["Transaction: number from series, document, lines, EET record"]
  tx --> need{"EET on?"}
  need -- no --> na["not_applicable"]
  need -- yes --> first["First attempt at once"]
  first --> result["sent, pending_retry or failed"]
  na --> show
  result --> show
```

- The preview (`VatCalculator`) reserves no number. A retry of the **same** sale keeps `idempotency_key` and returns the original document; contents are not compared.
- Unit price and line total must be whole crowns (`0.5 × 100` passes, `0.5 × 99` does not). Negative lines are discounts; a rate group may not be negative and the document must be at least CZK 1.
- For a VAT payer gross amounts are grouped by 21, 12 and 0%; tax is computed per group (half-up) and the remainder goes to its last line. Above CZK 10,000 the customer's name and address are required.
- A timeout on the first attempt does not cancel the issued document.

### Entering a sale after the fact

```mermaid
flowchart TD
  outage["Sale made during an outage"] --> admin["Administrator: Vystavit, late entry"]
  admin --> time["Real sale time and confirmation"]
  time --> valid{"Time valid?"}
  valid -- no --> error["Field error, nothing is issued"]
  valid -- yes --> doc["Document with the tax date of the sale"]
  doc --> send["Send to EET at once with the original time"]
```

- Administrators only, cash or contact payment only (the latter counts as paid).
- The time may not be in the future or before 1 January 2027 (playground 1 July 2026).
- The number comes from the series of the year of the sale; tax date and the 48 h deadline count from the sale, the issue date is today. The document and PDF say it was entered later.
- **Do not use it for a sale already reported to EET another way** (e.g. the MOJE eet app); it would be reported twice.

## 6. QR payment

```mermaid
sequenceDiagram
  actor O as Operator
  participant P as Application
  actor C as Customer
  participant W as Worker
  O->>P: issue a transfer, contact payment
  Note over P: awaiting_trigger, no sale time
  O->>P: Zobrazit QR zákazníkovi
  P->>C: QR code (SPAYD)
  C-->>O: payment sent
  O->>P: Zákazník platbu odeslal
  Note over P: sale_at, 48 h deadline, pending_retry
  P->>W: eet queue
  W->>P: result of sending
```

- **Showing the QR confirms nothing** and starts no deadline.
- The sale happens when the customer sends the payment. The operator does not wait for the money; if it never arrives, the document is reversed.
- A transfer without **Kontaktní platba na místě** is a remote payment: `not_applicable`, never sent to EET.
- There is no bank connection and no card payment. **A card payment made in person is subject to EET** and must be recorded elsewhere.

## 7. Print, share and e-mail

**Dnes** lists today. **Hledat starší doklady** searches by issue date, number (or its start) or unconfirmed QR payments only; a found document can be opened, e-mailed, printed and, by an administrator, reversed.

- **Připravit PDF pro tisk** and **Sdílet / tisk** use the stored snapshot (58 or 80 mm). The presentation PDF of a transfer (`?present=1`) carries the variable symbol and a scannable QR; the plain PDF omits payment details.
- **Poslat e-mailem** queues a job on `mail`. A document keeps the first address given. Limits are 5 an hour per document and 30 per company. The queued message is not proof of delivery.
- `ARCHIVE_PDF=false` stores PDFs in `cache/pdf`, `true` in `archive/{company}`. The retention periods in configuration delete nothing by themselves.

## 8. Sending to EET and retries

```mermaid
stateDiagram-v2
  [*] --> awaiting_trigger: contact transfer
  [*] --> pending_retry: cash
  [*] --> not_applicable: not an EET sale
  awaiting_trigger --> pending_retry: payment confirmed
  awaiting_trigger --> voided: storno
  pending_retry --> sending: attempt
  sending --> sent: verified confirmation
  sending --> pending_retry: temporary error
  sending --> failed: permanent error
  failed --> sending: manual send
  sent --> [*]
```

```mermaid
sequenceDiagram
  participant S as Eet2SubmissionService
  participant D as Database
  participant E as EET server
  S->>D: lock the row, state sending
  S->>S: XML per XSD 4.1 and signature
  S->>D: new eet_transactions row
  S->>E: SOAP
  E-->>S: confirmation or error
  S->>S: verify the confirmation signature
  S->>D: complete the transaction, set the new state
```

| Situation | State and handling |
|---|---|
| Verified confirmation | `sent`, POK, certificate. Production rejects a test-mode answer (`failed`). |
| Unverifiable signature, invalid answer, network, timeout, code `-1` | `pending_retry`; next attempts after 1, 5, 15, then every 60 minutes. |
| Codes `2, 3, 4, 6, 7`; code `8` from the third attempt | `failed`, no automatic retry. |
| More than 48 hours after the sale | Sending **continues**, the document is marked late. The duty does not lapse. |
| Register certificate expired or blocked | Another valid certificate of the same company and EIČ signs. |
| No usable certificate | No EET document is issued; everyone sees a warning. An administrator is warned 60 days ahead. |
| Process died while `sending` | `eet:requeue` returns the row to the queue after a minute. |
| Environment and address mismatch, production without TLS verification | Nothing is sent; the error is stored on the record. |

- A message is at most 12 kB including the SOAP envelope; every attempt has a new UUID and `prvni_zaslani` is `true` only on the first.
- **A confirmation counts only with a verified signature:** it covers the Body that is read, the certificate carries the expected subject of the tax administrator and chains to the authority in `resources/eet/response-ca.pem` (or `EET_RESPONSE_CA_BUNDLE`). CRLs are not checked. Error answers are unsigned.
- Exercised against the playground on 27 December 2026; a production reply not yet.
- **Audit EET** shows every message.

## 9. Sending switched off

```mermaid
flowchart TD
  off["Administrator switches sending off and confirms the warning"] --> issue["Documents are still issued"]
  issue --> queue["Sales wait in the queue, everyone sees a warning"]
  queue --> manual["Fronta EET: send one or all"]
  queue --> on["Administrator switches sending on"]
  manual --> many{"More than 10 sales?"}
  many -- yes --> worker["In the background through the worker"]
  many -- no --> now["At once in the request"]
  on --> auto["The scheduler queues due sales within a minute"]
```

> **Switching off in production without a technical obstacle breaks the sales registration law.** A sale is to be sent no later than it takes place; the 48 hours are for technical trouble.

The switch is per company and stops the first attempt, the worker, the scheduler and verification calls. Manual sending works while it is off. An unconfirmed QR payment is never sent.

## 10. Storno

```mermaid
flowchart TD
  start["Administrator: Storno"] --> once{"Already reversed, or itself a storno?"}
  once -- yes --> refuse["Refused"]
  once -- no --> doc["New negative document from the same series"]
  doc --> state{"State of the original sale"}
  state -- "awaiting_trigger" --> void["Original voided, storno not sent"]
  state -- "not an EET sale" --> none["Storno not sent"]
  state -- "otherwise" --> neg["Negative sale to EET"]
  neg --> how{"Cash?"}
  how -- yes --> inline["First attempt at once"]
  how -- no --> q["eet queue"]
```

The original is neither rewritten nor deleted; it can be reversed once and only as a whole. `refund_method` (`cash`, `bank`, `none`) records how money was returned and moves none; `cash` only for a cash original. The negative sale has its own number and the time of the storno and **is sent independently of the original**.

## 11. Accounting export

```mermaid
flowchart TD
  choose["Program and period"] --> preview["Preview: ready and waiting for EET"]
  preview --> build["Build XML"]
  build --> check{"Passes the vendor schema?"}
  check -- no --> refuse["Error, nothing is marked"]
  check -- yes --> store["Store file, mark documents for that program"]
  store --> download["Download from history"]
```

Documents not yet exported to the chosen program are taken by tax date, only with state `sent`, `not_applicable` or `voided`. Each goes once to Money S3 and once to Pohoda.

| | Money S3 (`MoneyData`, UTF-8) | Pohoda (`dataPack` 2.0, Windows-1250) |
|---|---|---|
| Cash | `PokDokl`, `Vydej=0` | `voucher`, `receipt` |
| Transfer | `FaktVyd` | `invoice`, `issuedInvoice`; reversal `issuedCreditNotice` |
| Rates | 0% `Zaklad0`, 12% `Zaklad5`/`DPH5`, 21% `Zaklad22`/`DPH22` | `priceNone`, `priceLow*`, `priceHigh*` |
| Sent to EET | `EETOdesl=2` with the sale data (cash documents only; an invoice carries the POK in its note) | `stateEET=externally`, POK in the note |
| Not an EET sale | `EETOdesl=3` | `stateEET=notEnter` |

Both values for sent sales mean the accounting program does not report them again. Account assignment, VAT classification and line items are not exported.

**Not verified:** a real import into Money S3 and Pohoda. Do a trial import with the accountant before relying on it. Money does not keep a number longer than 10 characters as the document number (it stays in `EvCisDokl`).

## 12. Known limitations

| Limitation | Consequence |
|---|---|
| No partial storno | Only a whole document can be reversed; handle a partial refund with a storno and a new document. |
| No card payments or bank connection | Record a card payment made in person elsewhere. |
| No deposit drawdown or delegated reporting | Not available. |
| No automatic certificate renewal | Download a new `.p12` from DIS+ and upload it by hand. |
| No e-mail alerts | Warnings appear in the interface and the log. |
