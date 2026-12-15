# Plán implementace pokladní aplikace

Stav k 14. 12. 2026. Všechny fáze jsou nezačaté. Repozitář obsahuje analýzu a tento plán.

Tento soubor je živý plán implementace. Při změně rozhodnutí, dokončení kroku nebo nové odchylce se upraví příslušná sekce a přidá řádek do [deníku](#deník-změn). Historický návrh zůstává v [analyza-pokladni-aplikace-v3.md](analyza-pokladni-aplikace-v3.md). Kde se tento plán s analýzou rozchází, platí tento plán.

Legenda úkolů: `[ ]` nezačato, `[~]` rozpracováno, `[x]` hotovo.

## Stav fází

- [ ] 0. Předpoklady mimo kód
- [ ] 1. Kostra, autentizace a firmy
- [ ] 2. Doména dokladů a formulář
- [ ] 3. EET 2.0
- [ ] 4. PDF, e-mail a tisk
- [ ] 5. Go-live k 1. 1. 2027
- [ ] 6. Po spuštění: Money S3 a provozní zralost

Pořadí kódu je **1 → 2 → 3 → 4**. Fáze 0 běží paralelně. Fáze 6 je po vlastním provozu. V analýze (kap. 14) mají tisk a EET čísla 3 a 4 obráceně; tady je EET fáze 3 a tisk fáze 4, protože tržba je release gate a tisk jde až po ní.

## Cíl a termín

Vlastní provoz od **1. 1. 2027** (pilot EET), ostrá evidence od **1. 2. 2027**. Aplikace vystavuje pokladní doklady v CZK pro právnické osoby, posílá tržby do EET 2.0 a umí PDF, e-mail a tisk na 58/80 mm. Evidenční export do Money S3 je až po spuštění, nejpozději před prvním přiznáním k DPH za období od 1. 1. 2027.

Na kritické cestě je jen to, bez čeho nelze vystavit hotovostní doklad a odeslat tržbu: kostra, jedna firma, výpočet, číselná řada, vystavení, SOAP a retry. ARES, více zařízení v UI, e-mail a PWA se staví vedle a nesmí první odeslanou tržbu zdržet. Co k 1. 1. nebude hotové, kryje záložní postup z analýzy kap. 11.6 (aplikace MOJE eet a ruční číselná řada).

## Odchylky od analýzy

### Potvrzení přijaté platby u QR

Zobrazení QR je platební instrukce. U dokladu `bank_transfer` s `is_contact_payment = true` se tržba eviduje až akcí `ConfirmContactPaymentAction`.

1. Vystavení uloží doklad a `eet_submissions.status = awaiting_trigger`. `sale_at` a `deadline_at` jsou prázdné. `payment_status = awaiting`.
2. `PresentPaymentQrAction` je jediná cesta k `spayd_string` (obrazovka, tisk, PDF, e-mail, historie). Zvýší `qr_presented_count` a `qr_last_presented_at`. Stav EET nemění. Náhled a export Money QR nevolají.
3. Pokladní po zaplacení stiskne „Platba přijata“. Akce ukáže částku. V jedné transakci podmíněný `UPDATE` z `awaiting_trigger` zapíše `payment_status = paid`, `paid_at`, `sale_at` (čas serveru), `deadline_at = sale_at + 48 h`, `status = pending_retry`, `next_attempt_at = now`. Při 1 změněném řádku se po commitu zařadí úloha `eet`. Při 0 řádcích už potvrzení proběhlo a akce vrátí původní doklad.
4. `dat_trzby` = `sale_at` = okamžik potvrzení. Lhůta 48 h běží odtud.
5. Storno před potvrzením: původní doklad `voided`, storno `not_applicable`, do EET nic nejde. Storno po potvrzení je záporná tržba (až po `sent` kladné).
6. Doklady v `awaiting_trigger` starší než 24 h jsou v denním přehledu. Pokladní je potvrdí, nebo zruší.
7. `companies.eet_qr_trigger` má ve v1 jedinou hodnotu `payment_confirmed`. Hotovost se eviduje při vystavení. Převod na dálku (`is_contact_payment = false`) má `not_applicable`.

### Položky v celých korunách

Jednotková cena i hrubá částka řádku jsou celé koruny. Součet dokladu je celé koruny. `amount_due = total_amount`. `celk_trzba` v EET je tato částka ve tvaru `123.00`.

- `unit_price` je celé číslo korun uložené jako `decimal(12,2)`.
- `quantity` zůstává `decimal(10,3)`. Součin `quantity * unit_price` musí vyjít na celé koruny, jinak validace doklad odmítne (1,5 × 100 Kč projde, 1,5 × 33 Kč ne).
- Základ DPH a daň se počítají shora ze součtu hrubých částek za sazbu, `ROUND_HALF_UP` na haléře. Základ + daň = hrubá částka. Příklad: 100 Kč při 21 % → daň 17,36 Kč, základ 82,64 Kč.
- Limit 10 000 Kč pro zjednodušený doklad se posuzuje na `total_amount`. Přesně 10 000 Kč je ještě zjednodušený doklad.
- Sloupce a třídy z analýzy pro hotovostní zaokrouhlení se nezakládají: `cash_rounding_enabled`, `rounding_amount`, `cash_rounding_applied`, `CashRoundingPolicy`, `EetAmountResolver`.
- `CHECK` v MariaDB: `amount_due = total_amount` a `amount_due = ROUND(amount_due, 0)`.
- SPAYD `AM` nese celé koruny (`123.00`). PDF řádek „Zaokrouhlení“ nemá. Money S3 souhrn zaokrouhlení nemá.

### Archivace PDF přes prostředí

`ARCHIVE_PDF` (výchozí `false`) se čte v `config/pdf.php` jako `config('pdf.archive')`. Za běhu se nevolá `env()`.

- `false`: zdroj pravdy je neměnný `render_data` a šablona uložená u dokladu. `pdf_path` je cache na 30 dní od posledního použití a do záloh nepatří.
- `true`: první vykreslení se uloží na privátní disk (`storage/app/private/archive/{company_id}/{document_id}.pdf`), drží se 10 let a je součástí zálohy. `pdf_first_hash` se ukládá v obou režimech.

Před ostrým provozem účetní potvrdí, jestli mu při `false` stačí datový záznam.

## Rozsah v1

V rozsahu: hotovost a QR převod, jedna měna CZK, čeština, plátce i neplátce, sazby 21 %, 12 % a 0 % v `vat_rates` s platností od–do, sleva jako záporná položka se stejnou sazbou, jedno plné storno, zjednodušený i běžný daňový doklad, více firem na uživatele, více evidenčních jednotek, zařízení a certifikátů, řady na zařízení, předvyplnění firmy z ARES, role `owner` a `cashier`.

Mimo v1 a v UI nezadatelné: platba kartou, smíšená platba, zálohy, reverse charge, osvobozená plnění, cizí měna, jiné jazyky, částečné storno, dobropis, fyzická osoba jako provozovatel (právní forma 100–108), zahraniční odběratel, OSS, zboží na dálku, tabák, zvláštní režimy, prodejní automaty, SaaS (fakturace, SLA, samoobslužný onboarding).

## Stack a provoz

- Laravel 13, PHP 8.5, `declare(strict_types=1)`, Inertia 3, React 19, TypeScript, MUI 9, Vite.
- Fortify, Argon2id, povinné TOTP pro `owner`. Heslo minimálně 12 znaků a kontrola proti uniklým heslům.
- MariaDB 11.8 (`DB_CONNECTION=mariadb`, nativní UUID), SQLite pro běžné testy, MariaDB v CI pro souběh. UUIDv7 přes `HasUuids`. Částky `decimal`, výpočty `brick/money` `~0.15.0`, bez `float`. Čas v DB v UTC, `dat_trzby` s offsetem `Europe/Prague`.
- Docker Compose na pojmenovaných svazcích. Z internetu jen Nginx Proxy Manager (TLS). Služby: `app` (HTTP + PHP, jediná spouští `migrate --force --isolated`), `horizon`, `scheduler`, `mariadb`, jedna Redis s `noeviction`. Fronty `eet`, `mail`, `exports`.
- Entrypoint `app`: prostředí → `config:cache` → čekání na DB → migrace → teprve potom HTTP. Selhání migrace proces nespustí.
- `TrustProxies` jen na subnet NPM, `trustHosts` na produkční doménu. Session v Redisu, cookie `Secure`, `HttpOnly`, `SameSite=Lax`.

## Architektura

```mermaid
flowchart LR
  browser[iPhone_iPad]
  npm[NginxProxyManager]
  app[app_HTTP]
  horizon[horizon]
  scheduler[scheduler]
  db[(MariaDB)]
  redis[(Redis)]
  fs[EET_SOAP]
  ares[ARES]
  smtp[SMTP]

  browser -->|HTTPS| npm -->|HTTP| app
  app --> db
  app --> redis
  horizon --> redis
  horizon --> db
  horizon --> fs
  horizon --> smtp
  scheduler --> db
  scheduler --> redis
  app --> ares
```

Každý dotaz na data firmy filtruje `company_id` z řádku `company_user`, který middleware načte při požadavku. UUID v URL autorizaci nenahrazuje. Inertia nedostane celý model firmy, materiál certifikátu, heslo k němu ani `two_factor_secret`.

Cílové třídy:

- `App\Actions\Documents\CreateDocumentAction`
- `App\Actions\Documents\StornoDocumentAction`
- `App\Actions\Documents\PresentPaymentQrAction`
- `App\Actions\Documents\ConfirmContactPaymentAction`
- `App\Domain\Vat\VatCalculator`
- `App\Domain\Vat\WholeCrownConstraint`
- `App\Domain\Payments\SpaydBuilder`
- `App\Domain\Eet\EetMessageBuilder`
- `App\Domain\Eet\Eet2SubmissionService`
- `App\Domain\Ares\AresClient`
- `App\Domain\Ares\AresCompanyMapper`
- `App\Domain\Pdf\DocumentPdfRenderer` — `render(renderData, templateVersion)`, nečte aktuální firmu ani `now()`
- po MVP: `App\Domain\MoneyS3\MoneyS3XmlExporter`

## Datový model

Všechna `id` a `*_id` jsou UUID. Finanční částky `decimal(12,2)`. Stavy jsou `string` a PHP backed enum, ne databázové `ENUM`. Podrobné sloupce, které tento plán nemění, jsou v analýze kap. 7.

Úpravy proti kap. 7:

- `companies` bez `cash_rounding_enabled`. `eet_qr_trigger` jen `payment_confirmed`.
- `documents` bez `rounding_amount` a `cash_rounding_applied`. `amount_due` = `total_amount`, obojí celé koruny. `CHECK` viz odchylka výše.
- `pdf_path` je cache, nebo archiv, podle `ARCHIVE_PDF`.

Hlavní tabulky: `users`, `companies`, `company_user`, `eet_units`, `eet_certificates`, `eet_devices`, `document_series`, `documents`, `document_items`, `eet_submissions`, `eet_attempts`, `vat_rates`, `company_assets`, `pdf_template_versions`, `audit_logs`. `money_s3_exports` až ve fázi 6.

`eet_submissions` drží neměnnou identitu tržby (`eic`, `id_jednotky`, `id_pokl`, `porad_cis`, `sale_at`, `amount`). `uuid_zpravy` je nové UUID v4 na každý pokus, ne ID dokladu. Po `sent` se jednou zapíše snapshot certifikátu (`registered_certificate_id`, otisk, sériové číslo, platnost, `registered_signed_at`, `registered_attempt_id`). Aplikační DB účet nemá `DELETE` na `documents`, `document_items`, `eet_submissions` a `eet_certificates`.

## Tok vystavení

```mermaid
flowchart TD
  open[Otevreni_formulare] --> key[Idempotency_key]
  key --> calc[Serverovy_vypocet]
  calc --> tx[Kratka_transakce]
  tx --> lock[lockForUpdate_rady]
  lock --> insert[Doklad_polozky_render_data_eet_submissions]
  insert --> commit[Commit]
  commit --> kind{Platba}
  kind -->|hotovost| soap[Podpis_a_SOAP]
  kind -->|QR_kontaktni| wait[awaiting_trigger]
  kind -->|prevod_na_dalku| na[not_applicable]
  wait --> present[Zobrazeni_QR]
  present --> confirm[Potvrzeni_uspesne_platby]
  confirm --> soap
  soap --> ok{Vysledek}
  ok -->|POK| sent[sent_a_snapshot_certifikatu]
  ok -->|docasna_chyba| retry[pending_retry_do_48h]
  ok -->|trvala_chyba| failed[failed_bez_opakovani]
```

Číslo dokladu, volání EET a PDF jsou tři oddělené kroky. Zámek `document_series` drží jen navýšení `next_number` a insert dokladu, položek, `render_data` a `eet_submissions`.

Idempotence vystavení: unikátní `(company_id, idempotency_key)`. Opakovaný požadavek vrátí původní doklad a nové číslo nepřidělí. Formulář drží stejný klíč i po chybě sítě.

Storno zamkne původní doklad. Částky storna jsou opačné hodnoty původního dokladu. `UNIQUE(storno_of_document_id)` pustí jedno storno. `refund_method = cash` jen u storna hotovostního dokladu.

Výpočet DPH, typ dokladu (neplátce / zjednodušený / běžný) a povinný odběratel nad 10 000 Kč jsou v analýze kap. 4.1 a 4.3. Živý náhled ve formuláři je orientační (zpoždění 200 ms). Uložená čísla, `render_data` a `spayd_string` pocházejí jen ze serveru.

## Fáze 0 — předpoklady mimo kód

Autor, ne aplikace. Běží paralelně s fází 1.

- [ ] Aktivace EET v DIS+, evidenční jednotky, playground i produkční `.p12`
- [ ] Hosting se šifrovaným diskem, druhý stroj na kopii záloh a heartbeat
- [ ] SMTP se SPF, DKIM a DMARC
- [ ] Stažené WSDL, XSD a CA EET do úložiště specifikací (mimo produkční obraz playground)
- [ ] Účetní potvrdí, zda při `ARCHIVE_PDF=false` stačí `render_data`
- [ ] OQ-10: konkrétní model BT tiskárny 58 mm pro Web Share / AirPrint

## Fáze 1 — kostra, autentizace a firmy

- [ ] `laravel new` do tohoto adresáře; analýza a tento plán zůstanou
- [ ] Docker Compose: `app`, `horizon`, `scheduler`, MariaDB 11.8, Redis; entrypoint s izolovanou migrací a healthcheck
- [ ] `TrustProxies`, `trustHosts`, session, bezpečnostní hlavičky, CSP (`connect-src 'self'`), nonce pro Vite a Emotion
- [ ] Fortify a obrazovky MUI: přihlášení, obnova hesla, povinné 2FA vlastníka, záložní kódy
- [ ] Middleware session: cashier 15 min nečinnost a strop 12 h, owner 60 min, obnova ID session po přihlášení a přepnutí firmy, bez `remember` na pokladně
- [ ] Rate limit: přihlášení 5 / účet / 15 min a 30 / IP / 15 min, 2FA 5 / účet / 15 min
- [ ] Scope `BelongsToCompany`, policies podle matice v analýze kap. 3.1
- [ ] Firmy, uživatelé, pozvánka 48 h, audit (`company.created`, `user.role_changed`, …)
- [ ] `eet_units`, `eet_devices`, `eet_certificates`, `document_series`; nahrání `.p12` jen v paměti (strop 256 KB), šifrovaný materiál, kontrola EIČ a expirace
- [ ] Dva DB účty: migrace a aplikace bez `DELETE` na dokladech a certifikátech
- [ ] IČO: doplnění nul, kontrolní součet modulo 11, unikátnost
- [ ] ARES: `POST` lookup, allowlist polí, právnické osoby, zahození fyzických osob bez zápisu údajů, cache, limit, jistič; ruční založení funguje při výpadku ARES
- [ ] CI: Pint, Larastan úroveň 6, Pest, `composer audit`, sken tajemství
- [ ] JSON logy, Laravel Pulse, `ops:watchdog`, health endpoint bez verzí knihoven
- [ ] Zálohy MariaBackup + binlog, kopie mimo hostitele, první zkouška obnovy včetně otevření certifikátu

ARES a plné UI více zařízení nejsou na kritické cestě. Ruční firma s jedním zařízením, certifikátem a řadou stačí pro první tržbu. Tabulky pro více jednotek se zakládají hned, protože doklad na ně má cizí klíč.

## Fáze 2 — doména dokladů a formulář

Nejdřív čisté třídy a testy, potom persistence a UI.

- [ ] `VatCalculator` se zlatými případy (více sazeb, sleva, 10 000 Kč, storno jako opačné hodnoty)
- [ ] `WholeCrownConstraint` a odmítnutí řádku, který nevyjde na celé koruny
- [ ] `SpaydBuilder`: VS z číslic čísla dokladu, `AM` jako celé koruny, limity polí
- [ ] Validátory masek EET z analýzy kap. 5.3
- [ ] `CreateDocumentAction`: zámek řady, idempotence, `supplier_snapshot`, `render_data` + SHA-256, položky, řádek `eet_submissions`
- [ ] Stav po vystavení: hotovost `pending_retry` a `payment_status = paid`; kontaktní QR `awaiting_trigger`; převod na dálku `not_applicable`
- [ ] Neměnnost v Eloquent (`updating`) pro `render_data`, částky, číslo dokladu a identitu EET
- [ ] Roční prefix řady se musí shodovat s rokem `issued_at`
- [ ] `StornoDocumentAction` včetně storna před potvrzením QR
- [ ] Formulář: položky, sazby podle data, přepínač kontaktní QR, odběratel nad 10 000 Kč, výběr zařízení v session
- [ ] Denní stránkovaný seznam, eager load položek a stavu EET
- [ ] Po HTTP 419/401 přihlášení bez ztráty rozepsaného dokladu; osobní údaje odběratele jen v paměti okna

## Fáze 3 — EET 2.0

- [ ] `EetMessageBuilder` skládá XML z uložené šestice, ASCII, validace proti `EETXMLSchema.xsd`, zpráva do 12 kB
- [ ] Podpis `Body` (`xmlseclibs`), ověření podpisu odpovědi, TLS proti produkční CA, zákaz DTD a externích entit
- [ ] `Eet2SubmissionService` po commitu, timeout 3 s; worker dostane UUID dokladu a certifikát otevře až při odeslání
- [ ] Atomické převzetí `pending_retry` → `sending`; plánovač vrací visící `sending` a zmeškané `next_attempt_at`
- [ ] Backoff 1 min, 5 min, 15 min, 1 h, do 48 h od `sale_at`
- [ ] Trvalé kódy 2, 3, 4, 6, 7 → `failed` bez opakování; dočasné chyby a kód −1 → `pending_retry`; kód 8 omezeně, pak `failed`
- [ ] `PresentPaymentQrAction` EET nespouští
- [ ] `ConfirmContactPaymentAction` je jediný spouštěč kontaktní tržby; souběh dvou zařízení nechá jedno `sale_at`
- [ ] Snapshot certifikátu při `sent` a u každého `eet_attempts`
- [ ] Výměna certifikátu až po úspěšném `overeni=true`; čekající tržby se podepíší certifikátem platným při odeslání
- [ ] Ruční odeslání starším certifikátem: jen `replaced`, platný, stejná firma, EIČ a prostředí, čerstvé 2FA a důvod
- [ ] Canary `overeni=true` jednou za 15 min na aktivní certifikát, mimo tabulku tržeb
- [ ] Výstraha vlastníkovi: pod 12 h do `deadline_at`, expirace certifikátu 60/30/7 dní, přechod do `failed`
- [ ] SOAP mock: úspěch, −1, 3, 4, timeout, neplatný podpis odpovědi, `test=true` v produkčním režimu
- [ ] Playground jen v `local` a `staging`; produkční obraz playground CA neobsahuje
- [ ] Denní rekoncilace počtu dokladů a odeslaných tržeb, přehled `awaiting_trigger`
- [ ] Runbooky R1–R5 a záložní postup (MOJE eet, ruční řada, `is_late_entry`)

## Fáze 4 — PDF, e-mail a tisk

Šablona se staví, až je schéma `render_data` zmrazené.

- [ ] `resources/pdf/templates/v1/`, 58 mm a 80 mm, celé koruny, podmnožina fontu s diakritikou, DomPDF `isRemoteEnabled = false`, do 400 KB
- [ ] `pdf_first_hash` při prvním vykreslení
- [ ] `ARCHIVE_PDF` v `config/pdf.php` a `.env.example`; oba režimy pokryté testem
- [ ] Web Share až po `Blob` v paměti; fallback nové okno, stažení, e-mail
- [ ] E-mail ve frontě `mail`, příjemce z `customer_email` na dokladu, limit 5 odeslání dokladu za hodinu a 30 na firmu
- [ ] PWA: `manifest` a ikony, bez service workeru
- [ ] iOS: safe area, `100dvh`, font vstupů alespoň 16 px, `inputmode`, zákaz pull-to-refresh uprostřed formuláře
- [ ] Zkouška na jednom iPhonu, jednom iPadu a jedné tiskárně 58 mm
- [ ] Po MVP: deterministická regrese PDF, ESC/POS, plný audit přístupnosti

## Fáze 5 — go-live k 1. 1. 2027

- [ ] Produkční certifikát a úspěšné `overeni=true` za každé zařízení
- [ ] Zelené mock testy EET a zlaté testy výpočtu
- [ ] Kopie záloh mimo hostitele a zkouška obnovy (certifikát se otevře; při `ARCHIVE_PDF=true` i jedno PDF)
- [ ] Alert P1 a externí heartbeat na druhém stroji
- [ ] Vyzkoušený záložní postup
- [ ] Zkušební QR doklad: zobrazení QR EET neodešle, „Platba přijata“ odešle jednu tržbu
- [ ] `APP_DEBUG=false`, playground v produkční konfiguraci není

## Fáze 6 — po spuštění

- [ ] Money S3: `XMLWriter`, hotovost `PokDokl`, převod `FaktVyd`, `EETOdesl = 2` u `sent`, `3` u `not_applicable` a `voided`
- [ ] Do exportu nejdou `awaiting_trigger`, `pending_retry`, `sending`, `failed` (zůstanou `exported_at IS NULL`)
- [ ] Rozpis po sazbách, bez stavu úhrady a bez párování; `CertEET` ze snapshotu certifikátu
- [ ] Golden file a validace proti XSD Money, zkušební import v agendě napojené na Playground: Money doklad do EET neodešle
- [ ] Retence: `customer_email` po 90 dnech, audit 24 měsíců, materiál certifikátu po `expires_at + 30 dní`
- [ ] Automatická obnova certifikátu přes REST CA EET (do 366 dní, do té doby ruční výměna v DIS+)
- [ ] Dvě Redis instance, profil `monitoring` (Prometheus, Alertmanager, Grafana, Loki)
- [ ] Výkonové a chaos testy, DR cvičení

## Testy, které blokují vydání

- Zlaté případy DPH: celé koruny na řádku, základ a daň na haléře, odmítnutí necelého součinu, limit 10 000 Kč, `CHECK` `amount_due = total_amount`.
- Izolace firem: uživatel firmy A nezíská doklad, PDF ani EET záznam firmy B.
- Matice práv: cashier nevystaví storno, nemění IBAN, nestáhne certifikát, nečte audit.
- Idempotence vystavení, jedno storno, souběh dvou čísel stejné řady na MariaDB.
- Kontrakt EET proti XSD. Zobrazení QR nechá `awaiting_trigger`. Dvě souběžná potvrzení dají jedno `sale_at`. `celk_trzba` končí `.00`.
- Inertia props neobsahují certifikát, heslo ani `two_factor_secret`.
- ARES: DIČ fyzické osoby (rodné číslo) se neobjeví v odpovědi, cache, logu ani auditu.

Definice hotovo funkce: unit a feature test, policy a test izolace, audit událost, log bez osobních údajů a tajemství, migrace rozšiřuje schéma zpětně kompatibilně.

## Rizika, která plán už řeší v návrhu

- Nepotvrzené QR: tržba v EET není, dokud pokladní příjem nepotvrdí. Denní přehled a storno před potvrzením drží doklady, u kterých platba nepřišla. `dat_trzby` je čas potvrzení.
- `ARCHIVE_PDF=false` nechává jako archiv `render_data`. Zapnutí proměnné ukládá originál PDF. Rozhodnutí potvrdí účetní.
- Obnova certifikátu ve v1 je ruční z DIS+. Automatické REST API CA EET je fáze 6, dřív než vyprší prvních 366 dní.
- Jeden hostitel: kopie záloh mimo něj je podmínka go-live.

## Deník změn

- **14. 12. 2026** — založen plán podle analýzy v3 a kap. 14. Odchylky: EET u kontaktního QR až po potvrzení „Platba přijata“; položky a součet dokladu v celých korunách; archivace originálu PDF přes `ARCHIVE_PDF` (výchozí vypnuto).
