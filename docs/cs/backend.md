# Backend a nasazení

[English](../en/backend.md) · [Úvod](../../README.md) · [Pracovní postupy](process-flows.md) · [HTTP](http-api.md)

## Spuštění pro vývoj

Použijte verzi PHP a rozšíření odpovídající `composer.lock` (kontejner používá PHP 8.5), Composer, Node/npm, PDO pro zvolenou DB, BCMath, OpenSSL, DOM/XML a GD. V kořeni repozitáře spusťte pro **novou místní instalaci**:

```sh
composer install
cp .env.example .env
php artisan key:generate
# Před migrací nastavte v .env místní databázi.
php artisan migrate
npm ci
npm run build
php artisan serve
```

Pro živé změny ve Vite spusťte vedle PHP serveru `npm run dev`. Lokálně lze použít SQLite (`DB_DATABASE` nasměrujte na existující soubor); nasazení používá MariaDB. Pro asynchronní funkce spusťte také níže uvedený worker a plánovač. Do vývojového nebo testovacího prostředí nekopírujte produkční klíče, certifikáty, údaje zákazníků ani databáze.

## Cesta požadavku a vlastnictví dat

`routes/web.php` → middleware relace → controller a autorizační policy → akce/doménová služba → Eloquent/DB nebo privátní úložiště. Jde o aplikaci Inertia s přihlášením přes cookie, ne o tokenové API. Účet spravuje Fortify s guardem `web`. Při vystavení se neposílá ID firmy.

| Záznamy | Co hledat v implementaci |
|---|---|
| `User`, `Company`, `CompanyUser` | Členství s UUID v `company_user` přiděluje `owner` nebo `cashier` **pro konkrétní firmu**. `EnsureCompany` vybere platné členství (náhradou první), bez členství přesměruje na založení firmy. Nastaví `CompanyContext` ještě před navázáním modelů v routě. `BelongsToCompany` filtruje, jen když kontext existuje; úlohy a příkazy mimo požadavek musí záznamy vybírat výslovně. |
| `EetUnit`, `EetDevice`, `EetCertificate`, `DocumentSeries` | Zařízení má jednotku a může mít certifikát; aktivní řada při vystavení odpovídá firmě, druhu a při EET také zařízení. Druh `manual_backup` lze založit, běžné vystavení ale vybírá jen `cash`/`transfer`. |
| `Document`, `DocumentItem`, `DocumentTemplate` | Doklad, seřazené položky, snímek dodavatele a tisku, pražské DUZP a částky vznikají v jedné transakci. Číslo dokladu i klíč opakování jsou jedinečné v rámci firmy; jeden originál má nejvýše jedno storno. Šablona ukládá vstupní hodnoty, nikoli číslo dokladu nebo důkaz o evidenci. |
| `EetSubmission`, `EetAttempt` | Jeden záznam evidence na doklad (i `not_applicable`), zvlášť pokusy včetně UUID zprávy, výsledku, času a údajů o certifikátu. Evidence odkazuje na potvrzený pokus a jeho certifikát. Fiskální stav `failed` **není** totéž co selhaná úloha Laravelu ve `failed_jobs`. |
| `MoneyS3Export`, `AuditLog` | Export propojuje doklady se soukromým XML souborem, počtem, velikostí a SHA-256. Audit ukládá aktéra/kontext, čas, metadata, IP a user agent. `AuditLog::record` odstraní vybrané citlivé klíče na nejvyšší úrovni; neanonymizuje libovolný text. Nelogujte těla požadavků, tajné údaje ani DIČ fyzických osob. |

`database/migrations` určuje unikátní klíče, vazby a shodu celokorunové částky k úhradě s celkem (SQLite trigger, MariaDB CHECK). Tabulky `vat_rates`, `pdf_template_versions` či `company_assets` neznamenají existenci administračního HTTP API. Sazby kalkulátoru a verze tiskové šablony se nyní vybírají v kódu. Přístup vynucují `CompanyPolicy`, `DocumentPolicy` a `DocumentTemplatePolicy`, nikoli skrytá položka menu.

Při aktualizaci `Document` chrání model částky a tisková data vystaveného dokladu; provozní údaje o úhradě, prezentaci QR, e-mailu, cestě k PDF a exportu lze změnit. `EetSubmission` chrání identitu tržby a dovolí čas tržby/lhůtu i údaje o přijatém výsledku zapsat jednou. Tyto kontroly nejsou neměnným souborovým ani databázovým archivem. Navzdory modelu a metodě policy pro členství nemá aplikace routu na pozvání pokladního či správu členů.

Při `TWO_FACTOR_REQUIRED=true` potřebují vlastníci **kterékoli** firmy a účty bez členství před vstupem do aplikace potvrzené 2FA. Samotný pokladní může pracovat bez 2FA, ale bez potvrzení nezaloží firmu. `EnforceSessionLimits` používá roli z relace: nečinnost pokladního 15 minut, celkem nejvýše 12 hodin; ostatní 60 minut nečinnosti. Platí na routách aplikace, ne na každé routě Fortify. `SecurityHeaders` nastavuje CSP s nonce pro skripty, zakazuje vložení do rámce a povoluje vývojový Vite pouze na místní smyčce.

## Nasazení pouze s databází

Provozujte web (PHP-FPM/nginx), **jeden či více databázových workerů**, **jeden plánovač** a MariaDB. Všechny aplikační procesy musí mít shodný klíč, nastavení DB, pošty, úložiště a EET. Sestavte a nasaďte `public/build`, `storage/app/private` umístěte na trvalé úložiště sdílené s workery, web vystavte přes HTTPS. Do databáze patří provozní stav, nikoli PDF, XML soubory či aplikační logy.

Pro Compose předejte `APP_KEY`, `DB_PASSWORD` a `DB_ROOT_PASSWORD` chráněným zdrojem **pro interpolaci Compose** (prostředí nasazení nebo `.env`/`--env-file` pro Compose). `DB_ROOT_PASSWORD` patří pouze službě MariaDB: **nikdy ho nevkládejte do `.env.runtime`**. Volitelný `.env.runtime` předává aplikačním kontejnerům např. `EET_ENDPOINT`, `APP_URL`, důvěryhodné hostitele a poštovní nastavení; **není** zdrojem pro dosazení `${…}` v Compose. Výslovný `environment` v Compose má přednost. Ani jeden soubor neukládejte do gitu.

Při nové instalaci `docker compose up -d --build` sestaví frontend ve fázi s Node. Zdravá MariaDB → jednorázová služba `migrate` (`php artisan migrate --force`) → až po úspěšném ukončení startuje `app` → po úspěšné kontrole `/up` startují `worker` a `scheduler`. Migraci pro nasazení provádí jediný proces **bez `--isolated`**: před první migrací ještě neexistuje databázová tabulka zámků cache. Pokud start nepokračuje, ověřte `docker compose ps -a` a `docker compose logs migrate`; nepouštějte další migrátory. Worker má jeden pokus a timeout 60 sekund.

| Nastavení | Volba pro nasazení |
|---|---|
| `APP_ENV`, `APP_DEBUG`, `APP_URL`, `APP_KEY` | `production`, `false`, skutečná HTTPS adresa a bezpečně předaný trvalý klíč. Při dalším nasazení klíč negenerujte znovu: šifruje i materiál certifikátů. Nastavte `TRUSTED_HOSTS`, `TRUSTED_PROXIES` a bezpečné cookies podle domény a proxy. |
| `DB_CONNECTION`, `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | `mariadb`, privátní hostitel DB, určená databáze a přístup s potřebným minimem oprávnění. Platí i pro worker a plánovač. |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `QUEUE_FAILED_DRIVER` | `database`, `database`, `database`, `database-uuids`. **Před** přepnutím připravte tabulky `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`. Limity i zámky musí ve všech procesech používat stejnou MariaDB. |
| `TWO_FACTOR_REQUIRED`, `ICO_CHECK` | Pro nasazení obě `true`. Vypnutí kontrol slouží vývoji, nenahrazuje ověření fiskálních údajů. |
| `EET_ENV`, `EET_ENDPOINT`, `EET_VERIFY_TLS`, `EET_CA_BUNDLE`, `EET_TIMEOUT` | Zvolte odpovídající prostředí a schválenou SOAP adresu; ukázková adresa je zástupná. Produkce vyžaduje ověřování TLS, případně nastavte důvěryhodný CA bundle. Výchozí timeout je 3 s. `OPENSSL_BINARY` může vybrat CLI pro starší PKCS#12. |
| `ARCHIVE_PDF`, `MAIL_MAILER`, `MAIL_*` | Zvolte způsob uložení PDF, skutečný poštovní transport a odesílatele. Lokální mailer `log` poštu nedoručuje. Obsah PDF popisují [pracovní postupy](process-flows.md). |

```sh
php artisan queue:work database --queue=eet,mail,exports,default
php artisan schedule:work
```

Dohlížejte na běh procesů a po nasazení je restartujte. Namísto `schedule:work` lze každou minutu spouštět z cronu `php artisan schedule:run`, nikoli obojí. Pořadí front určuje prioritu: vytížená `eet` může zpozdit ostatní. `SendEetSubmissionJob` používá `eet`, `SendDocumentEmailJob` používá `mail`. Export nyní nevytváří úlohu: odběr fronty `exports` neznamená asynchronní vytváření XML.

| Příkaz (`routes/console.php`) | Frekvence | Účinek |
|---|---|---|
| `eet:requeue` | Každou minutu | Vrátí `sending` starší minuty do `pending_retry`; zařadí čekající ID s nastalým termínem pokusu. Služba kontroluje stav a lhůtu pod řádkovým zámkem. |
| `ops:watchdog` | Každých 5 min | Ověří DB; spočítá selhání, čekající s lhůtou <12 h a nepotvrzené QR >1 den. Selhání nebo blízká lhůta vrátí nenulový kód, samotný počet QR ne. |
| `eet:canary` | Každých 15 min | Pro způsobilý certifikát se zařízením odešle podepsané ověřovací volání `CANARY`. Nejde o doklad; příkaz nevyhodnotí odpověď jako důkaz přijetí. |
| `eet:warn` | Každou hodinu | Zaloguje čekající lhůty <12 h a aktivní certifikáty expirující do 60 dní. Nejde o e-mail zákazníkovi. |

**Přechod z historického Redis/Horizon:** zazálohujte MariaDB, klíče i soukromé soubory a ověřte obnovu mimo produkci. Pozastavte zápisy a starý plánovač; ve všech původních frontách sepište čekající, rezervované/rozpracované, odložené **i selhané** úlohy. Nechte rozpracované doběhnout; budoucí a selhané porovnejte s evidencí, pokusy a již doručenou poštou. Zaznamenejte, co a kde opakovat; neposílejte naslepo potvrzené tržby ani poštu znovu. Poté zastavte staré workery, proveďte/ověřte migrace tabulek, přepněte ovladače **všech** procesů, obnovte cache konfigurace a spusťte DB workery a plánovač. Staré relace se nepřenášejí: počítejte s novým přihlášením, prázdnou cache a novými počítadly limitů. Před otevřením provozu ověřte odběr úloh, selhání, lhůty a privátní soubory. Staré úložiště a zálohy pro návrat zachovejte do ověření; **nemažte volumes a nepoužívejte `docker compose down -v`**. Nespouštějte dva plánovače. Redis ani Horizon do cílového provozu nepatří.

Nasazení ověřte přes `php artisan migrate:status`, `php artisan schedule:list`, `php artisan queue:failed` a watchdog. `/up` vrací stav frameworku, ne EET či front od začátku do konce. Privátní PDF/exporty zálohujte samostatně: zkontrolujte `scripts/backup.sh` a `scripts/restore.sh`; samotný SQL dump neobnoví soubory ani `APP_KEY`.

## Ověření

```sh
vendor/bin/pint --test
php artisan test
composer audit
```

`composer test` také spustí testy Laravelu. Cíleně např. `php artisan test --filter=DocumentFlowTest` nebo `php artisan test --filter=AresLookupTest`. Jednotkové testy ověřují DPH, místní podpisy a PKCS#12; funkční testy kontrolují izolaci firem, 2FA vlastníka, firmy/nastavení/šablony, stavy EET, PDF, XML a CSP. Pro UI viz [ověření frontendu](frontend.md#ověření).

| Co kontrola ověřuje | Rozsah a omezení |
|---|---|
| Běžný běh PHPUnit | `tests/bootstrap.php` pro proces vytvoří dočasný `APP_KEY`; místní `.env` ani produkční klíč nejsou potřeba. `phpunit.xml` standardně používá SQLite v paměti, relace/cache/poštu v polích a synchronní fronty. |
| Databázové regresní testy | `AresLookupTest` zvolí databázovou cache a simuluje chyby ARES; ověří pozastavení volání a vypršení této ochrany. `DocumentFlowTest` použije databázovou relaci/cache/frontu, přes HTTP potvrdí kontaktní platbu, ověří záznamy relace a `jobs` a spustí **skutečný** odběr `queue:work database --once` se seznamem front. Výsledek: jedno odeslání do náhrady EET, stav `sent`, prázdná fronta a žádná selhaná úloha. |
| Ověření nasazení | Migrace, cache ARES a zpracování kontaktní QR platby workerem byly ověřeny také na jednorázové MariaDB 11.8. Nejde o zátěžový test, test souběhu ani důkaz produkčního doručení. Živý ARES/SMTP, přijetí tržby a pravost odpovědi správce daně, tisk a import do Money S3 vyžadují zvláštní schválené ověření. |
