# Go / no-go before 1 January 2027

[Česky](go-no-go.md) · [Deployment](en/deployment.md) · [Runbooks](runbooks/R1-R5.en.md)

## Server

- [ ] Containers built and tried on a staging server, migrations passed on MariaDB
- [ ] `TRUSTED_HOSTS` (including `127.0.0.1`), `TRUSTED_PROXIES`, `SESSION_SECURE_COOKIE=true`, HTTPS
- [ ] `APP_KEY` also stored off the server
- [ ] `app`, `worker` and `scheduler` running; `/up` answers
- [ ] SMTP proven by an invitation and an e-mailed receipt
- [ ] A real administrator created; no `@pokladna.test` accounts
- [ ] Database and file backup copied off the server and a restore rehearsed; the certificate opens afterwards

## EET

- [ ] EET active in DIS+, evidence unit and production certificate
- [ ] `EET_ENV=production`, `EET_VERIFY_TLS=true`; `EET_ENDPOINT` empty or production
- [ ] `eet:canary`: „Ověření v pořádku“ in **Audit EET** for every certificate assigned to a device
- [ ] First real sale: **„Potvrzeno“**, not „Neověřený podpis“
- [ ] `ops:watchdog` reports no failed sales
- [ ] On a test QR document showing the QR sends nothing and **Zákazník platbu odeslal** sends one sale
- [ ] Somebody watches the logs and the certificate renewal is in a calendar

## Operation

- [ ] Tried on a real phone, tablet and printer; a banking app can scan the QR
- [ ] Staff know the fallback in runbook R2
- [ ] [Known limitations](en/process-flows.md#12-known-limitations) accepted
- [ ] The accountant confirmed the `ARCHIVE_PDF` mode
- [ ] The accountant did a trial import into Money S3 or Pohoda (counts, VAT, reversals; the program sends nothing to EET)
- [ ] Checks green: `pint --test`, `php artisan test`, `composer audit`, frontend checks and E2E
