# Plán prací · TODO

Stav k 27. 12. 2026. Kde se tento plán liší od [plan-implementace.md](plan-implementace.md) nebo [analýzy](analyza-pokladni-aplikace-v3.md), platí tento plán.

Legenda: `[ ]` nezačato, `[~]` rozpracováno, `[x]` hotovo. Po dokončení kroku se zaškrtne a případná odchylka se zapíše do [deníku](#deník).

**Pořadí:** běžný provoz EET 2.0 je plánován od **1. 1. 2027**. Fáze 0 a 1 jsou proto první.

## Přehled fází

- [x] P. Příprava databáze a vývojových účtů
- [x] 0. Oprava současného stavu (test mobile-webkit neproběhl)
- [x] 1. EET podle specifikace, audit, fronta a vypínač (ověřeno proti playgroundu; produkce zatím ne)
- [x] 2. Přihlášení, registrace, role a pozvánky (odeslání přes skutečný SMTP nevyzkoušeno)
- [x] 3. Výběr a přepínání firmy
- [x] 4. Frontend: komponenty a mobilní ovládání (bez zkoušky na skutečném zařízení a WebKit)
- [~] 5. Export Money S3 a Pohoda (zbývá zkušební import u účetní)
- [x] 6. Dokumentace
- [~] 7. Ověření a nasazení (zbývá server, produkční certifikát, kontejnery a skutečná zařízení)

## Rozhodnutí

| Téma | Rozhodnutí | Zdroj |
|---|---|---|
| Stávající kód | První verze, lze ho libovolně opravovat a přestavovat | zadání |
| Lhůta 48 h | Povinnost odeslat lhůtou nezaniká. Po lhůtě se dál odesílá a doklad se označí jako opožděný | metodický pokyn, kap. 7.3.1 a 10 |
| Storno v EET | Záporná částka, nové pořadové číslo a UUID, čas vrácení peněz, bez vazby na původní zprávu | metodický pokyn, kap. 7.4; popis položek, kap. 4 |
| Podpis odpovědi | Potvrzení (POK) je podepsané a musí se ověřit. Chybová zpráva podepsaná není | popis rozhraní 1.2b, kap. 2.2.2 a 5.3 |
| Role | Platí pro firmu: administrátor (dnes `owner`), uživatel (dnes `cashier`) | potvrzeno 27. 12. 2026 |
| Storno dokladu | Jen administrátor | potvrzeno 27. 12. 2026 |
| Šablony dokladů | Pro každou firmu zvlášť; používá a upravuje je administrátor i uživatel | zadání 27. 12. 2026 |
| První administrátor | Příkaz v konzoli | potvrzeno 27. 12. 2026 |
| Pozvánka | Vygenerované heslo v e-mailu, povinná změna při prvním přihlášení, platnost 48 h | potvrzeno 27. 12. 2026 |
| Výběr firmy | Po každém přihlášení, výchozí předvybraná | potvrzeno 27. 12. 2026 |
| Vypínač EET | Pro každou firmu zvlášť | potvrzeno 27. 12. 2026 |
| 2FA | Ověřovací aplikace (TOTP) | potvrzeno 27. 12. 2026 |
| Audit XML | Veškerá komunikace s EET včetně ověřovacích volání, vidí jen administrátor | potvrzeno 27. 12. 2026 |
| Pohoda | XML dataPack; hotovost jako pokladní doklady, převody jako vydané faktury, bez předkontací | potvrzeno 27. 12. 2026 |

## Pravidla pro každý úkol

- Před prací načíst skilly `receipt-workflow`, `inertia-screen` a `testing-best-practices` podle oblasti.
- Identifikátory anglicky, texty v UI česky. Oprávnění vždy kontroluje server (policy), ne skryté tlačítko.
- Ke každé změně chování test. Po PHP změně `vendor/bin/pint --dirty --format agent`.
- Schéma měnit novými migracemi. Místní databázi lze založit znovu: `php artisan migrate:fresh --seed`.
- Žádné nové závislosti bez schválení. Žádné živé EET ani SMTP bez schválení.

---

## Příprava databáze (před fází 0)

- [x] P.1 Kontrola struktury: odpovídala migracím, chyběly sloupce a tabulky pro plánované funkce
- [x] P.2 Nová migrace: `users.default_company_id`, `must_change_password`, `temporary_password_expires_at`; `eet_submissions.first_attempt_at`; tabulky `feature_toggles` a `eet_transactions`. Kód je začne používat ve fázích 1–3
- [x] P.3 `DevelopmentSeeder` (jen `APP_ENV=local`, mimo Docker image), z `DatabaseSeeder` odstraněn účet `test@example.com`
- [x] P.4 Kontrola `app:assert-no-dev-accounts` ve službě `migrate`
- [x] P.5 Záloha `database/database.sqlite.backup-20261227`, databáze založena znovu a naplněna
- [ ] P.6 Ověřit migrace na MariaDB (Docker na tomto počítači není)

Odloženo k fázím, protože na tom závisí kód: přejmenování rolí (2.5), nahrazení `eet_attempts` (1.18), evidence exportů podle formátu (5.1). Po každé z těchto změn se upraví i seeder.

## Fáze 0 — oprava současného stavu

- [x] 0.1 Sjednotit navigaci s testy (`Layout.tsx`, `features/navigation/layout.test.tsx`): 2 testy teď padají
- [x] 0.2 Vrátit vzhled v `app.tsx` (barva, dotykové cíle nejméně 44 px)
- [x] 0.3 Naformátovat `Layout.tsx`, `CompaniesListRow.tsx`, `Companies/Index.tsx`
- [x] 0.4 Dokončit a otestovat rozdělanou archivaci firem
- [x] 0.5 Zkontrolovat změnu `composer.lock` a `composer audit`: se schválením spuštěn `composer update` (Laravel 13.49.0 a další), audit bez nálezů, lock splňuje PHP 8.5
- [x] 0.6 Projít celou sadu kontrol (viz fáze 7) a zapsat výchozí stav
- [x] 0.7 **Storno:** rozpis DPH musí být záporný. V `StornoDocumentAction` se `foreach` s referencí nad `$render['breakdown'] ?? []` upravuje jen kopii. Testy na PDF, export a `render_data`

**Hotovo, když:** všechny kontroly projdou.

**Stav 27. 12. 2026:**

| Kontrola | Výsledek |
|---|---|
| `pint --test`, `php artisan test` (61) | prošlo |
| `format:check`, `lint`, `typecheck` | prošlo |
| `test:unit` (12), `build` | prošlo |
| `test:e2e` Chromium (3) | prošlo se starším sestavením Chromium 1254; verze 1259 pro aktuální Playwright není stažená |
| `test:e2e` mobile-webkit | neproběhlo, WebKit není stažený |
| `composer audit` | prošlo po `composer update` |

Navigace: zachovány popisky z rozdělané úpravy a jméno uživatele jako odkaz na firmy; doplněn název aktivní firmy a odkazy nastavení jen pro vlastníka.

## Fáze 1 — EET, audit, fronta a vypínač

### 1A. Shoda se specifikací

- [x] 1.1 Porovnat `resources/eet/EETXMLSchema.xsd` s oficiální verzí 4.1
- [x] 1.2 Adresy: playground `https://pg.trzbyeet.gov.cz/eet/services/EETServiceSOAP/v4`, produkce `https://trzbyeet.gov.cz/eet/services/EETServiceSOAP/v4`. Nahradit zástupnou adresu v `.env.example` a `config/eet.php`; produkce nesmí mířit na playground a naopak
- [x] 1.3 **Ověření odpovědi** (dnes je `signatureValid: true` napevno): podpis těla, řetěz certifikátu ke schválené CA (I.CA), subjekt správce daně, platnost, shoda `uuid_zpravy`, formát POK (39 znaků), v produkci odmítnout `test="true"` a POK končící `-ff`
- [x] 1.4 Neověřené potvrzení = dočasná chyba, ne `sent`
- [x] 1.5 Parsovat a ukládat `dat_prij` / `dat_odmit`, `Varovani` s kódy, hlavičku `X-Global-Transaction-Id`
- [x] 1.6 Kódy chyb: `-1` opakovat; `2, 3, 4, 6, 7` neopakovat automaticky; `8` opakovat omezeně; `0` = úspěšné ověřovací volání
- [x] 1.7 Kontrolovat limit 12 kB na **celou podepsanou SOAP zprávu** (dnes se měří jen vnitřní XML)
- [x] 1.8 `prvni_zaslani=false` i po pádu procesu mezi odesláním a zápisem výsledku
- [x] 1.9 **Po 48 h neblokovat.** Odstranit přechod do `failed` po lhůtě, doklad označit „po lhůtě“, dál opakovat i ručně
- [x] 1.10 Mezní doba odezvy `EET_TIMEOUT` nejméně 2 s (výchozí 3 s)
- [x] 1.11 Po vypršení certifikátu pokladny podepsat jiným platným certifikátem téže firmy
- [x] 1.12 Storno odesílat nezávisle na původní tržbě (dnes na ni čeká a může uvíznout)
- [x] 1.13 QR platba: rozhodný čas je vydání příkazu k platbě. Tlačítko přejmenovat na „Zákazník platbu odeslal“, nečekat na připsání peněz; když nedorazí, řeší se stornem
- [x] 1.14 Upozornit, když číslo evidenční jednotky nemá nejméně 2 číslice s poslední 1–4

### 1B. Audit transakcí a počet pokusů (požadavky 6 a 10)

- [x] 1.15 Zapisovat do tabulky `eet_transactions` (tabulka už existuje), **jeden řádek = jedna celá transakce**:
  - časové značky odeslání a odpovědi, doba trvání
  - uživatel a původce (obsluha / worker / plánovač)
  - firma, doklad, id pokladny (`eet_device_id`, `id_pokl`)
  - id certifikátu, sériové číslo
  - **odchozí XML, příchozí XML** (celé SOAP zprávy)
  - výsledek, HTTP stav, POK, **chybový kód a zpráva**, varování
  - UUID zprávy, pořadí pokusu, adresa, výsledek ověření podpisu
- [x] 1.16 Řádek založit **před** odesláním, po odpovědi doplnit; potom neměnný
- [x] 1.17 Zapisovat i ověřovací volání (`eet:canary`); frekvenci snížit z 15 minut na 1× denně
- [x] 1.18 Nahradit `eet_attempts` (přenést existující záznamy)
- [x] 1.19 `eet_submissions` je fronta: `attempts` = počet pokusů potřebných k odeslání, doplnit `first_attempt_at`, `sent_at` už existuje
- [x] 1.20 Hesla ani soukromý klíč se do auditu, logu ani odpovědí UI nedostanou (test)

### 1C. Vypínač odesílání (požadavek 9)

- [x] 1.21 Model nad `feature_toggles` (klíč `eet_sending`), chybějící záznam znamená zapnuto
- [x] 1.22 Kontrola přímo v `Eet2SubmissionService::attempt`, aby ji neobešel první pokus, worker ani plánovač
- [x] 1.23 `eet:requeue` přeskakuje vypnuté firmy; úlohy ve frontě neduplikovat (`ShouldBeUnique`)
- [x] 1.24 Přepnutí jen administrátor, s potvrzením a záznamem do auditu
- [x] 1.25 Varovný pruh pro všechny: „Odesílání EET je vypnuté“, počet čekajících a stáří nejstarší tržby

> **Upozornění:** tržba se má odeslat nejpozději při jejím uskutečnění a 48hodinová lhůta platí pro technické překážky. Vypnutí odesílání v produkci bez takového důvodu je porušení zákona s pokutou až 500 000 Kč. Text varování bude i v potvrzovacím dialogu.

### 1D. Ruční odeslání fronty (požadavek 11)

- [x] 1.26 Policy `sendEet`: jen administrátor (dnes může i pokladní)
- [x] 1.27 Obrazovka „Fronta EET“: doklad, stáří, pokusy, poslední chyba, „po lhůtě“
- [x] 1.28 „Odeslat vše“ a „Odeslat“ u řádku, funkční i při vypnutém odesílání; velkou frontu zpracovat na pozadí s průběhem (dnes nejvýše 10 bez tlačítka)
- [x] 1.29 Obrazovka „Audit EET“: seznam a detail s XML, filtr podle data, výsledku a dokladu
- [x] 1.30 Archivovaná firma s neodeslanými tržbami: nelze se na ni přepnout, takže je nejde odeslat ručně. Upozornit nebo archivaci zablokovat

**Hotovo, když:** testy s náhradním transportem pokryjí potvrzení, neověřený podpis, chybové kódy, timeout, lhůtu, vypínač a ruční odeslání.

**Stav 27. 12. 2026:** hotovo a vyzkoušeno proti playgroundu.

- [x] 1.31 Kořenový a vydávající certifikát I.CA v `resources/eet/response-ca.pem`, použijí se bez dalšího nastavení. Sériová čísla 100000002 a 100001063 odpovídají přístupovým informacím EET
- [x] 1.32 Playground 27. 12. 2026: ověřovací volání, dvě tržby, storno a tržba s varováním 6 prošly; podpisy odpovědí ověřeny
- [x] 1.33 Místní XSD nahrazeno oficiálním 4.1

## Fáze 2 — přihlášení, registrace, role (požadavky 1–3)

- [x] 2.1 `TWO_FACTOR_ENABLED=false` v `.env` a `.env.example`: vypne routy, obrazovky, nabídku i výzvu při přihlášení; `TWO_FACTOR_REQUIRED` působí jen při zapnutém 2FA
- [x] 2.2 Při zapnutém 2FA doplnit zadání záložního kódu
- [x] 2.3 `REGISTRATION_ENABLED=false`: bez rout a odkazu „Založit účet“
- [x] 2.4 Přihlášení e-mailem a heslem a obnova hesla: ověřit testy a české hlášky
- [x] 2.5 Role jako enum `admin` / `user`, migrace z `owner` / `cashier`
- [x] 2.6 Matice oprávnění v policies a test pro každou routu:

| Akce | Administrátor | Uživatel |
|---|---|---|
| Založit firmu, nastavení, řady, pokladny, certifikáty | ano | ne |
| Vystavit, vytisknout, poslat e-mailem, potvrdit QR platbu | ano | ano |
| Šablony dokladů firmy (vytvořit, použít, upravit, smazat) | ano | ano |
| Storno, export, audit, fronta a vypínač EET | ano | ne |
| Pozvat a spravovat uživatele | ano | ne |

- [x] 2.7 Příkaz `app:create-admin`
- [x] 2.8 Obrazovka „Uživatelé“: seznam, pozvání (e-mail, jméno, role), změna role, odebrání, opětovné poslání pozvánky; poslední administrátor firmy nejde odebrat
- [x] 2.9 Pozvánka e-mailem s návodem k přihlášení a vygenerovaným heslem; šifrovaná úloha, heslo mimo logy; existující účet se jen přiřadí k firmě
- [x] 2.10 Vynucená změna hesla při prvním přihlášení, expirace pozvánky, limit odesílání
- [x] 2.11 Uživatel bez firmy vidí „Nemáte přístup k žádné firmě“, ne založení firmy
- [x] 2.12 Šablony dokladů: patří vždy jedné firmě, obě role je používají i upravují. Vytvoření a smazání už funguje, chybí **úprava** existující šablony (route, policy, tlačítko „Uložit změny“, záznam v auditu). Test, že šablonu jiné firmy nelze zobrazit, upravit ani smazat

**Hotovo, když:** oba přepínače mají test ve stavu zapnuto i vypnuto a matice je pokrytá testy.

**Stav 27. 12. 2026:** hotovo (PHP 110, frontend 15, Chromium 6).

## Fáze 3 — výběr a přepínání firmy (požadavky 4 a 5)

- [x] 3.1 `users.default_company_id`
- [x] 3.2 Po přihlášení vždy obrazovka „Výběr firmy“: karty, výchozí nahoře, volba „Nastavit jako výchozí“
- [x] 3.3 Archivovaná, smazaná nebo odebraná výchozí firma se zruší
- [x] 3.4 Přepínač firem v horní liště, dostupný i při vystavování; rozepsaný doklad se před přepnutím potvrdí
- [x] 3.5 **Ochrana proti záměně firmy:** formulář pošle firmu, pro kterou byl otevřen; server ji jen porovná s aktivní a při neshodě doklad nevystaví (např. po přepnutí v druhé záložce)

**Hotovo, když:** testy pokryjí první přihlášení, výchozí firmu, přepnutí a neshodu firmy.

**Stav 27. 12. 2026:** hotovo (PHP 117, frontend 18, Chromium 8).

## Fáze 4 — frontend (požadavky 7 a 8)

- [x] 4.1 Struktura: `components/ui` (mikrokomponenty), `layouts`, `features/<oblast>/components`, stránky jen skládají
- [x] 4.2 Mikrokomponenty: `DataTable`, `DataTableRow`, `StatusChip`, `Money`, `PageHeader`, `ConfirmButton`, `EmptyState`, `Pagination`, `FormField`
- [x] 4.3 Layouty `AppLayout` a `AuthLayout` (trvalé layouty Inertia), `AppBar`, `CompanySwitcher`, `BottomNavigation`
- [x] 4.4 `<Link>` z Inertia místo `<a href>`, které načítá celou stránku
- [x] 4.5 Tabulky: na telefonu karty, od tabletu tabulka (doklady, fronta, audit, uživatelé, firmy, certifikáty, řady, exporty)
- [x] 4.6 Rozdělit velké stránky (`Settings/Series`, `Companies/Create`, `Settings/Company`)
- [x] 4.7 Doklad: tlačítko „Poslat e-mailem“ (route existuje, v UI chybí); skenovatelný QR i v PDF pro převod
- [x] 4.8 Mobil: safe area, `100dvh`, písmo vstupů 16 px, `inputmode`, stavy načítání a chyb
- [x] 4.9 Zkontrolovat v šířkách 375, 390, 768 a 1024 px

**Hotovo, když:** žádná obrazovka nemá vodorovné posouvání a Playwright projde v mobilním i tabletovém profilu.

**Stav 27. 12. 2026:** hotovo (PHP 119, frontend 19, Chromium 12 včetně profilů telefon a tablet). Profily běží v Chromium; WebKit (iPhone) stažený není. Vodorovné posouvání se kontroluje v šířkách 375, 390, 768 a 1024 px.

## Fáze 5 — účetní exporty (požadavek 3)

- [x] 5.1 Export evidovat podle formátu (dnes `exported_at` dovolí doklad exportovat jen jednou, takže Money by zablokovalo Pohodu)
- [x] 5.2 Money S3: ověřit výstup proti oficiálnímu XSD (dosud neověřeno) a opravit
- [x] 5.3 Pohoda: `PohodaXmlExporter` (dataPack, pokladní doklad a vydaná faktura), validace proti oficiálnímu XSD
- [x] 5.4 UI: formát, období, náhled počtu, historie se stažením
- [x] 5.5 Zlaté testovací soubory včetně storna
- [ ] 5.6 Zkušební import u účetní v obou programech *(mimo aplikaci)*

**Stav 27. 12. 2026:** obě XML procházejí schématem výrobce (PHP 128, frontend 22, Chromium 13). Import do skutečného programu nevyzkoušen.

## Fáze 6 — dokumentace (požadavek 12)

Česky v `docs/cs`, anglicky v `docs/en`.

- [x] 6.1 `backend.md`: architektura, datový model, role, EET, audit
- [x] 6.2 `frontend.md`: struktura komponent, mapa obrazovek, pravidla pro nové komponenty
- [x] 6.3 `deployment.md` (nově samostatně): Docker, proměnné prostředí, certifikáty, worker, plánovač, zálohy, přechod do produkce
- [x] 6.4 `http-api.md`: všechny routy, oprávnění, chyby
- [x] 6.5 `process-flows.md` s diagramy: přihlášení, pozvánka, výběr firmy, hotovost, QR, storno, odeslání a opakování, vypnuté odesílání, export
- [x] 6.6 Aktualizovat README, runbooky a `docs/go-no-go.md`

Dokumentaci měněné části upravit vždy v téže fázi; fáze 6 je závěrečná kontrola.

**Stav 27. 12. 2026:** hotovo česky i anglicky, nově `deployment.md`, anglické runbooky a go / no-go. Odkazy a tabulky zkontrolovány; diagramy Mermaid nebyly vykresleny.

### Nalezeno při kontrole a opraveno

- [x] 6.7 `POST /documents` s neplatnou cenou (121,50 Kč) vrací 500 místo hlášky
- [x] 6.8 Přehled jen za dnešek: starší doklad nelze otevřít, stornovat ani znovu poslat
- [x] 6.9 Chybí dodatečné zadání tržby se skutečným časem (výpadek aplikace)
- [x] 6.10 Certifikát nelze v rozhraní zneplatnit ani smazat
- [x] 6.11 Upozornění na konec platnosti certifikátu se v rozhraní nezobrazuje
- [x] 6.12 `scripts/backup.sh` zálohuje jen databázi, soubory ne

## Fáze 7 — ověření a nasazení

- [x] 7.1 `vendor/bin/pint --test`
- [x] 7.2 `php artisan test`
- [x] 7.3 `composer audit`
- [x] 7.4 `npm run format:check`, `lint`, `typecheck`
- [x] 7.5 `npm run test:unit`, `build`, `test:e2e` (Chromium včetně profilů telefon a tablet; WebKit neproběhl)
- [x] 7.6 Zkouška proti playgroundu s testovacím certifikátem (27. a znovu 28. 12. 2026)
- [ ] 7.7 Produkční certifikát, evidenční jednotka, ověřovací volání v produkci *(provede provozovatel)*
- [~] 7.8 Zálohy a zkouška obnovy, `APP_DEBUG=false`, HTTPS, SMTP: nanečisto ověřeno na tomto počítači (produkční režim, MariaDB 13.1, záloha a obnova beze ztrát, SMTP proti místnímu příjemci). Zbývá na skutečném serveru s HTTPS a skutečným SMTP
- [ ] 7.9 Zkouška na skutečném telefonu, tabletu a tiskárně
- [x] 7.10 Kontejnery sestaveny a vyzkoušeny v Podmanu s PHP 8.5 a MariaDB 11.8 (28. 12. 2026)
- [x] 7.12 Nová sestava (PHP 8.6, MariaDB 13.1, migrace při startu, síť Nginx Proxy Manageru) vyzkoušena v Podmanu za napodobeninou NPM (28. 12. 2026); zbývá skutečný server a NPM
- [ ] 7.11 CI testuje jen SQLite; přidat úlohu s MariaDB, aby se chyby souběhu neztratily

---

## Kde jsou jednotlivé požadavky

| Požadavek | Fáze |
|---|---|
| 1 Přihlášení, 2FA | 2 |
| 2 Registrace | 2 |
| 3 Role, pozvánky, doklady, exporty | 2, 4, 5 |
| 4 Výběr a výchozí firma | 3 |
| 5 Přepínání firem | 3 |
| 6 Audit transakcí | 1B, 1D |
| 7 Responzivita | 4 |
| 8 Architektura a komponenty | 4 (pro nové obrazovky už od 1D) |
| 9 Vypínač EET | 1C |
| 10 Počet pokusů | 1B |
| 11 Ruční odeslání | 1D |
| 12 Dokumentace | 6 |
| 13 Plán | tento soubor |

## Co je potřeba od vás

| Kdy | Co |
|---|---|
| Před fází 1 | Souhlas se stažením testovacích certifikátů playgroundu (`CAEET_Playground_2026_v1.zip`, 21 kB, eet.gov.cz) a kořenových certifikátů I.CA (ica.cz) pro ověření podpisu |
| Před 1. 1. | Produkční pokladní certifikát a evidenční jednotka z DIS+, server pro nasazení |
| Před fází 2 | SMTP server pro pozvánky |
| Před fází 5 | Od účetní vzorové importy a případné předkontace pro Money S3 a Pohodu |

## Mimo rozsah

- **Platba kartou:** aplikace ji neumí. Kontaktní platba kartou podléhá evidenci, takže pokud ji přijímáte, musí se evidovat jinde nebo ji do aplikace doplnit.
- Automatická obnova certifikátu přes API CA EET (certifikát platí 366 dnů).
- Zálohy a jejich čerpání (`urceno_cerp_zuct`, `cerp_zuct`), pověření k evidenci.

## Zdroje

- [Dokumenty k EET 2.0](https://eet.gov.cz/cs/o-eet/dokumenty-k-eet-2-0): popis rozhraní 1.2b (16. 12. 2026), popis položek 1.0, metodický pokyn 1.0, přístupové informace 1.2 (produkce a playground), postupy CA EET
- [Harmonogram EET 2.0](https://eet.gov.cz/cs/o-eet/jaky-je-harmonogram-eet-2-0)

## Deník

- **27. 12. 2026:** plán založen.
- **27. 12. 2026:** potvrzena navržená rozhodnutí (role, storno, první administrátor, pozvánka, výběr firmy, vypínač EET, 2FA, audit XML, Pohoda).
- **27. 12. 2026:** šablony dokladů jsou firemní a smí je používat i upravovat obě role; doplněn úkol 2.12.
- **27. 12. 2026:** databáze připravena a založena znovu, přidány vývojové účty (P.1–P.5).
- **27. 12. 2026:** provedena fáze 0 kromě aktualizace závislostí.
- **27. 12. 2026:** aktualizovány PHP závislosti, všechny kontroly znovu prošly (kromě mobile-webkit, který neběžel).
- **27. 12. 2026:** provedena fáze 1 (kroky 1.2–1.30). Odchylky: ověřovací volání 1× denně; archivace firmy s neodeslanou tržbou je zablokovaná; `eet_attempts` nahrazena `eet_transactions`.
- **27. 12. 2026:** se schválením staženy testovací certifikáty, oficiální XSD a certifikáty I.CA; zkouška proti playgroundu prošla (1.31–1.33).
- **27. 12. 2026:** provedena fáze 2. Navíc: odkaz „Zapomenuté heslo“, tlačítko „Odhlásit“, české hlášky v `lang/cs`, `APP_LOCALE=cs`, oprava omezení počtu požadavků (odeslání dokladu e-mailem padalo chybou 500), `composer run dev` nově zpracovává fronty `eet`, `mail` a `exports`.
- **27. 12. 2026:** provedena fáze 3. Navíc: ochrana proti záměně firmy platí pro všechny změny (hlavička `X-Company-Id`), ne jen pro doklad; opraveno, že na obrazovkách „Vystavit“ a „Nastavení firmy“ chyběl v liště název firmy.
- **27. 12. 2026:** provedena fáze 4. Navíc: opraven návrat „zpět“ po akcích (`Referrer-Policy: same-origin` místo `no-referrer`), částky se zobrazují česky („155,00 Kč“), `theme-color` sjednocen s barvou `#3f50b5`.
- **27. 12. 2026:** provedena fáze 5. Staženy XSD Money S3 (11/2026) a Pohody (verze 2), jsou v `resources/schemas`. Dosavadní export pro Money S3 schématu neodpovídal (jiné názvy prvků DPH, pořadí, sleva sazeb bez určení), je přepsaný. Doklad lze nově exportovat do každého programu zvlášť a období se vybírá podle data plnění.
- **27. 12. 2026:** provedena fáze 6. Opraveno při kontrole: `backups/` vyřazeno z gitu i Docker image; komentář k `EET_ENDPOINT` v `.env.example`.
- **27. 12. 2026:** opraveny nálezy 6.7–6.12. Dodatečný zápis prodeje smí jen administrátor (navrženo, nepotvrzeno). Navíc: storno převodu šlo znovu vytisknout až po opravě; opakované nahrání certifikátu padalo chybou 500; částka od 100 000 000 se odmítne; na dokladu je čas v pražském tvaru místo UTC.
- **28. 12. 2026:** fáze 7 nanečisto. Nalezena a opravena vážná chyba: souběžné prodeje končily na MariaDB deadlockem (chyba 500); totéž opakované storno a souběžné exporty. Číselná řada se nyní zamyká jako první. Playground znovu prošel (ověření, prodej, storno, dodatečný zápis, ruční odeslání).
- **28. 12. 2026:** kontejnery. Opraveno: (1) export nad cca 3 000 dokladů by narazil na limit paměti PHP, 6 000 spolehlivě padalo; nyní po dávkách a s `php.ini`; (2) po restartu serveru se nespustily app, databáze a plánovač; (3) nginx z Debianu zahazoval port v adrese. Prošlo: hlavní postupy 43/43, souběžné prodeje s EET, HTTPS za proxy, obnovení po pádu, záloha a obnova.
- **28. 12. 2026:** upřesněné nasazení: Docker server, nejnovější PHP (8.6) a MariaDB (13), HTTPS řeší Nginx Proxy Manager v existující síti, migrace proběhne při startu aplikačního kontejneru (služba `migrate` zrušena).
- **28. 12. 2026:** nová sestava prošla (43/43, souběžné prodeje s EET 8/8, aktualizace s novou migrací, start bez databáze, záloha a obnova beze změny). Oficiální obraz PHP 8.6 neobsahuje `mbstring`; doplněno do `Dockerfile`.
