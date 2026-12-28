# Go / no-go před 1. 1. 2027

[English](go-no-go.en.md) · [Nasazení](cs/deployment.md) · [Runbooky](runbooks/R1-R5.md)

## Server

- [ ] Kontejnery sestavené a vyzkoušené na zkušebním serveru, migrace na MariaDB prošly
- [ ] `TRUSTED_HOSTS` (včetně `127.0.0.1`), `TRUSTED_PROXIES`, `SESSION_SECURE_COOKIE=true`, HTTPS
- [ ] `APP_KEY` uložený i mimo server
- [ ] Běží `app`, `worker` i `scheduler`; `/up` odpovídá
- [ ] SMTP ověřené pozvánkou a dokladem zaslaným e-mailem
- [ ] Založen skutečný administrátor; žádné účty `@pokladna.test`
- [ ] Záloha databáze i souborů zkopírovaná mimo server a obnova vyzkoušená; certifikát se po obnově otevře

## EET

- [ ] V DIS+ aktivní EET, evidenční jednotka a produkční certifikát
- [ ] `EET_ENV=production`, `EET_VERIFY_TLS=true`; `EET_ENDPOINT` prázdný nebo produkční
- [ ] `eet:canary`: v **Audit EET** „Ověření v pořádku“ pro každý certifikát přiřazený zařízení
- [ ] První skutečná tržba: **„Potvrzeno“**, ne „Neověřený podpis“
- [ ] `ops:watchdog` nehlásí selhané tržby
- [ ] Na zkušebním QR dokladu zobrazení QR nic neodešle a **Zákazník platbu odeslal** odešle jednu tržbu
- [ ] Někdo sleduje logy a termín obnovy certifikátu je v kalendáři

## Provoz

- [ ] Vyzkoušené na skutečném telefonu, tabletu a tiskárně, QR kód jde naskenovat bankovní aplikací
- [ ] Obsluha zná náhradní postup z runbooku R2
- [ ] Přijata [známá omezení](cs/process-flows.md#12-známá-omezení)
- [ ] Účetní potvrdil režim `ARCHIVE_PDF`
- [ ] Účetní provedl zkušební import do Money S3 nebo Pohody (počty, DPH, storna; program nic neodesílá do EET)
- [ ] Kontroly zelené: `pint --test`, `php artisan test`, `composer audit`, frontendové kontroly a E2E
