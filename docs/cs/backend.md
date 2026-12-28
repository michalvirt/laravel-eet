# Backend

[English](../en/backend.md) · [Úvod](../../README.md) · [Nasazení](deployment.md) · [Pracovní postupy](process-flows.md) · [HTTP](http-api.md) · [Frontend](frontend.md)

Laravel 13 a PHP 8.6, Inertia 3 s Reactem 19, Fortify. Databáze je lokálně SQLite, v nasazení MariaDB; relace, cache, zámky i fronty jsou v databázi.

## Spuštění pro vývoj

Potřebujete PHP s rozšířeními podle `composer.lock` (BCMath, OpenSSL, DOM/XML, GD, PDO), Composer a Node 24. V kořeni repozitáře:

```sh
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
npm ci
npm run build
composer run dev
```

`composer run dev` spustí web, Vite, log a worker pro fronty `eet,mail,exports,default`. Plánovač spusťte zvlášť (`php artisan schedule:work`), pokud chcete opakování EET. Do vývojového prostředí nekopírujte produkční klíče, certifikáty, údaje zákazníků ani databáze.

### Vývojové účty

`php artisan migrate:fresh --seed` **smaže celou místní databázi** a s `APP_ENV=local` založí dvě firmy, číselné řady, šablony a účty `jana.novakova@pokladna.test` (administrátor obou firem), `petr.svoboda@pokladna.test` (uživatel v jedné) a `lucie.dvorakova@pokladna.test` (uživatel v obou). Společné heslo je v `database/seeders/DevelopmentSeeder.php`. EET mají firmy vypnuté. Po novém roce doplní `php artisan db:seed` řady pro nový rok. Testovací certifikáty playgroundu patří do `storage/app/private/eet-playground/`, git je ignoruje.

Do produkce se účty nedostanou: seeder mimo `local` skončí chybou, není v Docker image a `app:assert-no-dev-accounts` zastaví start aplikace nad databází, která takový účet obsahuje.

## Účty

- **První administrátor:** `php artisan app:create-admin`. Po přihlášení si založí firmu.
- **Další lidé:** administrátor je zve na `/settings/users`. Nový účet dostane e-mailem dočasné heslo na 48 hodin, které musí hned změnit. Existující účet se jen přiřadí k firmě.
- **Pošta:** pozvánky i doklady posílá worker z fronty `mail`. S `MAIL_MAILER=log` je najdete v `storage/logs/laravel.log` **včetně dočasného hesla**; produkce v tom případě pozvánku odmítne.
- **Nové firmy** smí zakládat administrátor kterékoli firmy a účet založený konzolí nebo registrací.

## Architektura

Požadavek: `routes/web.php` → middleware → controller a policy → akce nebo doménová služba → Eloquent / privátní úložiště. Jde o aplikaci Inertia s přihlášením přes cookie, ne o tokenové API.

| Umístění | Obsah |
|---|---|
| `app/Http/Controllers` | Vstup, autorizace, data pro stránky. |
| `app/Actions` | Zápisové operace: `Documents`, `Exports`, `Users`, `Fortify`. |
| `app/Domain` | Pravidla bez HTTP: `Eet`, `Vat`, `Payments`, `Accounting`, `Certificates`, `Ares`, `Identity`, `Pdf`. |
| `app/Policies` | Oprávnění (`Company`, `Document`, `DocumentTemplate`). |
| `app/Jobs`, `app/Mail`, `app/Console/Commands` | Fronta `eet` a `mail`, e-maily, příkazy. |
| `resources/eet`, `resources/schemas` | XSD EET, certifikáty I.CA; XSD Money S3 a Pohody. |

| Middleware | Úloha |
|---|---|
| `SecurityHeaders` | CSP s nonce, zákaz rámování, `Referrer-Policy: same-origin`. |
| `EnsurePasswordChanged` | S dočasným heslem pustí jen na změnu hesla a odhlášení. |
| `admin.2fa` | Při povinném 2FA pošle administrátora na nastavení. |
| `company` (`EnsureCompany`) | Po přihlášení vynutí výběr firmy, nastaví `CompanyContext` před navázáním modelů, odmítne zápis ze stránky jiné firmy (`X-Company-Id`). |
| `session.limits` | Nečinnost: uživatel 15 minut (celkem nejvýše 12 hodin), ostatní 60 minut. |

**Pořadí zámků:** vystavení i storno zamykají nejdřív číselnou řadu a teprve potom čtou doklady. Zámek na ještě neexistující řádek před tím vede na MariaDB k deadlocku. Export jednoho programu chrání zámek v cache.

Modely s `BelongsToCompany` se filtrují jen tehdy, když je nastavený kontext firmy. Úlohy a příkazy mimo požadavek musí záznamy vybírat výslovně.

## Datový model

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

| Tabulka | Co drží |
|---|---|
| `users` | Účet; výchozí firma, dočasné heslo a jeho expirace, `can_create_companies`. |
| `companies`, `company_user` | Firma a členství s rolí `admin` nebo `user`. |
| `eet_units`, `eet_devices`, `eet_certificates` | Evidenční jednotka, pokladní zařízení, šifrovaný certifikát a heslo. |
| `document_series`, `documents`, `document_items` | Číselná řada a neměnný snímek dokladu. Klíč opakování i číslo jsou jedinečné ve firmě, originál má nejvýše jedno storno. |
| `document_templates` | Uložené vstupy pro nový doklad, společné ve firmě. |
| `eet_submissions` | Jeden záznam na doklad (i `not_applicable`); zároveň fronta s počtem pokusů, stavem, lhůtou a POK. |
| `eet_transactions` | Jeden neměnný řádek na odeslanou zprávu. |
| `feature_toggles` | Vypínač odesílání EET pro firmu. |
| `accounting_exports`, `accounting_export_documents` | Soubory exportů a které doklady už do kterého programu šly. |
| `audit_logs` | Události aplikace. |
| `jobs`, `failed_jobs`, `sessions`, `cache`, `cache_locks` | Provozní stav Laravelu. Fiskální stav `failed` **není** selhaná úloha. |

Migrace určují unikátní klíče a shodu celokorunové částky k úhradě s celkem (SQLite trigger, MariaDB CHECK). Po úpravě tabulky `documents` na SQLite je nutné triggery obnovit. Tabulky `vat_rates`, `pdf_template_versions` a `company_assets` nemají správu v UI; sazby a šablona se vybírají v kódu.

## Role a oprávnění

Role platí **pro konkrétní firmu**. Vynucují je policies, ne skryté položky menu; `PermissionMatrixTest` vyžaduje, aby každá routa byla zařazená.

| Akce | Administrátor (`admin`) | Uživatel (`user`) |
|---|---|---|
| Vystavit, vytisknout, poslat e-mailem, ukázat QR, potvrdit platbu, hledat doklady | ano | ano |
| Dodatečný zápis prodeje | ano | ne |
| Šablony: vytvořit, použít, upravit, smazat | ano | ano |
| Přepnout firmu, nastavit výchozí | ano | ano |
| Storno | ano | ne |
| Nastavení firmy, řady, zařízení, certifikáty | ano | ne |
| Uživatelé a pozvánky | ano | ne |
| Fronta, vypínač a audit EET; ruční odeslání | ano | ne |
| Export pro účetní, protokol událostí | ano | ne |
| Archivovat nebo smazat firmu | ano | ne |

Firma musí mít alespoň jednoho administrátora. Dvoufázové přihlášení existuje jen při `TWO_FACTOR_ENABLED=true`; s `TWO_FACTOR_REQUIRED=true` ho musí mít administrátoři kterékoli firmy a účty bez členství.

## EET

| Třída | Odpovědnost |
|---|---|
| `Eet2SubmissionService` | Zámek záznamu, podpis, zápis transakce, vyhodnocení, opakování. |
| `EetMessageBuilder`, `EetSigner` | XML podle XSD 4.1 a WS-Security podpis těla (RSA-SHA256). |
| `HttpEetTransport` / `FakeEetTransport` | Volání serveru; v testech náhrada. |
| `EetResponseReader`, `EetResponseVerifier` | Parsování odpovědi a ověření podpisu potvrzení. |
| `SigningCertificate` | Certifikát pokladny, po vypršení jiný platný téže firmy. |
| `EetSendingSwitch` | Vypínač odesílání. |
| `CertificateExpiry` | Upozornění podle nejnovějšího použitelného certifikátu (60 dní předem). |
| `SendEetSubmissionJob` | Odeslání z fronty `eet`. |

Stavy `eet_submissions`: `awaiting_trigger` (čeká na potvrzení platby), `pending_retry`, `sending`, `sent`, `failed` (automaticky se neopakuje), `not_applicable`, `voided`. Přechody, opakování a lhůtu popisují [pracovní postupy](process-flows.md).

## Audit

| Záznam | Obsah | Kde je vidět |
|---|---|---|
| `eet_transactions` | Celá komunikace jedné zprávy: časy odeslání, odpovědi a serveru, uživatel a původce, pokladna, certifikát, UUID, pořadí pokusu, **odchozí i příchozí XML**, HTTP stav, výsledek, podpis, POK, chybový kód a zpráva, varování, `X-Global-Transaction-Id`. | **Audit EET** (`/eet/transactions`) |
| `audit_logs` | Události (správa uživatelů, změny firem a nastavení, ARES, QR, storna, exporty, výsledky EET, vypínač) s metadaty, IP a user agentem. **Přihlášení a odhlášení se nezaznamenávají.** | **Protokol událostí** (`/audit`) |

Řádek transakce vzniká **před** odesláním, doplní se jednou a potom ho model nedovolí změnit ani smazat (přímý zásah do databáze tomu nezabrání). Neobsahuje soukromý klíč ani heslo. Záznamy převzaté ze starší verze nemají XML. Retenční mazání není. `AuditLog::record` odstraní vybrané citlivé klíče jen na nejvyšší úrovni; do logů nepatří tajné údaje ani daňová čísla fyzických osob.

## Účetní export

`CreateAccountingExportAction` vybere doklady ještě neexportované do zvoleného programu, sestaví XML (`app/Domain/Accounting`), ověří ho proti XSD výrobce a teprve potom uloží a označí. XSD v `resources/schemas` aktualizujte spolu s verzí programu a upravte referenční soubory v `tests/Fixtures/exports`.

## Úlohy na pozadí

`SendEetSubmissionJob` používá frontu `eet`, `SendDocumentEmailJob` a pozvánky frontu `mail`. Export běží v požadavku. Plánované příkazy (`routes/console.php`): `eet:requeue`, `eet:canary`, `eet:warn`, `ops:watchdog`; frekvence a provoz viz [nasazení](deployment.md#worker-plánovač-a-sledování).

## Ověření

```sh
vendor/bin/pint --test
php artisan test
composer audit
```

Frontendové kontroly viz [frontend](frontend.md#ověření). `tests/bootstrap.php` vytvoří dočasný `APP_KEY`, `phpunit.xml` používá SQLite v paměti, náhradní EET a poštu v poli.

| Sada | Co ověřuje |
|---|---|
| `DocumentFlowTest`, `DocumentTemplateTest` | Vystavení, idempotence, QR a potvrzení, storno, skutečný databázový worker, šablony. |
| `EetSendingTest`, `EetAccessTest`, `EetResponseReaderTest` | Ověření podpisu (i nahrané odpovědi playgroundu), stavy a opakování, lhůta, vypínač, audit, přístup. |
| `PermissionMatrixTest`, `InvitationTest`, `SignIn*Test`, `CompanySelectionTest` | Role, pozvánky, přepínače přihlášení, výběr firmy. |
| `DocumentInputTest`, `DocumentHistoryTest`, `LateEntryTest` | Chybné vstupy, hledání dokladů, dodatečný zápis. |
| `CertificateManagementTest` | Zneplatnění, smazání a upozornění na konec platnosti. |
| `AccountingExportTest`, `AccountingExporterTest` | Pravidla exportu a shoda se schématy výrobců. |
| `AresLookupTest`, `PdfArchiveTest`, `ContentSecurityPolicyTest` a další | ARES, PDF s QR, hlavičky, DPH, podpisy. |

**Neověřeno:** produkční přijetí tržby a podpis produkční odpovědi, doručení přes skutečné SMTP, import do Money S3 a Pohody, tisk. Migrace a souběžné prodeje byly 28. 12. 2026 vyzkoušeny na místní MariaDB 13.1; nasazení používá 11.8. Testy i CI běží jen na SQLite.
