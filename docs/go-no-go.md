# Go / no-go před 1. 1. 2027

- [ ] V DIS+ je aktivní EET, evidenční jednotka a produkční certifikát
- [ ] `EET_ENV=production`, `EET_VERIFY_TLS=true`, playground CA v produkčním prostředí není
- [ ] Ověřovací volání `php artisan eet:canary` projde za každé zařízení
- [ ] Testy `php artisan test` jsou zelené
- [ ] Záloha ze `scripts/backup.sh` je zkopírovaná mimo hostitele a `scripts/restore.sh` otevře certifikát
- [ ] `php artisan ops:watchdog` nehlásí selhané tržby
- [ ] Na zkušebním QR dokladu zobrazení QR EET neodešle a „Platba přijata“ odešle jednu tržbu
- [ ] Účetní potvrdil režim `ARCHIVE_PDF`
- [ ] Záložní postup z runbooku R2 je vyzkoušený
