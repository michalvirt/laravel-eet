# Detailní analýza webové aplikace pro vystavování pokladních dokladů, EET 2.0 a export do Money S3

> Historický návrh, nikoli návod k nasazení. Rozhodnutí použít Redis a Horizon bylo nahrazeno databázovými frontami, cache, zámky a relacemi. Aktuální popis najdete v [příručce backendu](docs/cs/backend.md).

> **Verze 3 (stav ke 14. 12. 2026).** Revize verze 2: opravy proti veřejným zdrojům, doplněné provozní a bezpečnostní kapitoly (10–13) a upravená roadmapa (kap. 14). Číslování kapitol 1–9 zůstává; stávající rozhodnutí jsou zachována, pokud není u změny výslovně uvedeno jinak. Přehled změn, seznam neověřeného a otevřené otázky jsou v souboru `analyza-pokladni-aplikace-zmeny.md`.
>
> **Značky:** **[ověřeno]** = ověřeno v oficiálním nebo primárním zdroji (zdroj je uveden v závorce nebo v souboru změn); **[neověřeno]** = zdroj se nepodařilo dohledat nebo je sporný, nutno ověřit před implementací; **[OQ-n]** = otevřená otázka pro autora (viz soubor změn), odpověď mění návrh. Nic z tohoto dokumentu není právní poradenství; právní výklad (DPH, EET, GDPR) před ostrým provozem potvrdí daňový poradce nebo právník.
>
> **Revize z 14. 12. 2026 (večer):** zapracována rozhodnutí autora k OQ-1 (multi-tenant připravený na SaaS, ale SaaS mimo MVP), OQ-3 (EET při zobrazení QR kódu, kap. 4.2.1), OQ-8 (MVP pro vlastní použití od 1. 1. 2027, kap. 14), OQ-12 (úložiště = Docker svazky, kap. 2.5, 10.4, 11.5) a OQ-15 (PDF se negeneruje do archivu, archivuje se datový záznam, kap. 6.3). Místa změn jsou označena **[rozhodnutí autora]**.
>
> **Upřesnění autora z 14. 12. 2026 (noc):** (1) zaokrouhlení jen u hotovosti, u QR převodu nikdy (kap. 4.1, schéma `documents` s kontrolními omezeními); (2) export do Money S3 nese příznak „tržba již evidována v EET z aplikace“ (`EET/EETOdesl = 2`, ověřeno v XSD Money S3, kap. 8); (3) u každé evidované tržby se neměnně ukládá certifikát, kterým byla registrována (kap. 5.7, schéma `eet_certificates`, `eet_submissions`, `eet_attempts`).
>
> **Revize z 14. 12. 2026 (pozdě večer):** zapracována rozhodnutí autora k OQ-2, 4, 5, 6, 7, 9, 11, 13, 14 a 16 (rozsah v1, hotovostní zaokrouhlení, více jednotek/zařízení/certifikátů, evidenční export do Money S3, self-hosted monitoring) a nový požadavek na **předvyplnění údajů nové firmy z ARES** (kap. 3.3). Otevřená zůstává jen OQ-10 (tiskárny a verze iOS/iPadOS) s výchozím předpokladem.

## 1. Přehled projektu a cíle

Cílem projektu je vytvořit moderní, bezpečnou a mobilně přívětivou webovou aplikaci (optimalizovanou primárně pro **iPhone a iPad**) pro rychlé vystavování dokladů za platby v hotovosti i bankovním převodem (včetně QR platby). Aplikace podporuje správu více firem (plátců i neplátců DPH), odesílá tržby v reálném čase do systému **EET 2.0**, umožňuje okamžité odeslání PDF e-mailem či tisk na 58mm/80mm Bluetooth termotiskárně a zajišťuje bezduplicitní dávkový XML export do účetního programu **Money S3**.

Produkční provoz je daný takto:

* Aplikace běží v Dockeru společně s databází MariaDB. Ve stejné interní síti běží i Redis pro session, cache a fronty. Porty aplikace, databáze a Redisu nejsou vystavené do internetu.
* Z internetu je aplikace dostupná výhradně přes **Nginx Proxy Manager**, který ukončuje HTTPS/SSL. Prohlížeč mluví šifrovaně s proxy; kontejner aplikace přijímá na interní síti obyčejné HTTP (obsahuje tedy vlastní HTTP server, viz 2.5; PHP-FPM samo HTTP nemluví).
* Při každém startu kontejneru aplikace se nejdřív spustí databázové migrace a teprve po jejich úspěchu startuje proces Laravelu (včetně workerů front). Selhání migrace proces Laravelu nespustí. Migraci spouští jen jeden kontejner (`app`), s `--isolated`, a musí být zpětně kompatibilní s předchozí verzí kódu (kap. 10.3).

### Legislativní rámec

* **EET 2.0 (zákon č. 180/2026 Sb., o evidenci tržeb, účinný od 1. 1. 2027)** **[ověřeno: zákon 180/2026 Sb. na zakonyprolidi.cz a eet.gov.cz]**:
  * Evidenci podléhá **kontaktní platba** (§ 5, § 6): hotovost a bezhotovostní platba (karta, QR, převod, poukázka) uskutečněná při osobním kontaktu v provozovně či dopravním prostředku poplatníka. Převod z domova nebo kanceláře ani platba přes platební bránu evidenci nepodléhá.
  * Údaje se odesílají datovou zprávou podepsanou pokladním certifikátem **při uskutečnění tržby** (§ 16), tedy ne dávkově. Mezní doba odezvy je nastavena na **nejméně 2 sekundy** (§ 19); po jejím překročení se údaje odešlou bezodkladně po odpadnutí příčiny, nejpozději do **48 hodin** od uskutečnění tržby (§ 20).
  * Zákon nevyžaduje tisk EET kódů (FIK/BKP/PKP) ani vystavení účtenky; kód POK na dokladu uvádět nemusíte. Storno a oprava jsou **záporná tržba** (§ 8), výjimky z evidence jsou v § 11–13, pokuty až **500 000 Kč**.
  * **Termíny:** od 1. 11. 2026 lze v DIS+ aktivovat EET, založit evidenční jednotky a vygenerovat certifikát; **leden 2027 je pilotní období**, **ostrý provoz od 1. 2. 2027** **[ověřeno: eet.gov.cz, tisková zpráva MF z listopadu 2026; přesný režim pilotu (bez sankcí) je dle FAQ informativní]**. **[rozhodnutí autora, OQ-8 uzavřeno]** První verze je určena pro vlastní použití od 1. 1. 2027, tedy už v pilotním období. Rozsah MVP a pořadí fází jsou v kap. 14; prvky potřebné jen pro prodej služby dalším subjektům jsou odložené.
* **Zákon o DPH (č. 235/2004 Sb.):** Rozlišení mezi neplátcem DPH (zákaz uvádění DPH), zjednodušeným daňovým dokladem (§ 30, § 30a; celková částka **nejvýše 10 000 Kč vč. DPH**) a běžným daňovým dokladem (§ 29) **[ověřeno: zákon o DPH, znění účinné od 1. 1. 2026]**. Zjednodušený doklad nelze použít u přenesené daňové povinnosti, prodeje zboží na dálku, dodání zboží do jiného členského státu a u vybraných tabákových výrobků (§ 30). U běžného dokladu se vyžaduje označení odběratele a jeho DIČ, je-li přiděleno; **IČO odběratele zákon o DPH nevyžaduje**. Od 1. 1. 2027 nabývají účinnosti další novely (mj. úpravy sazeb u vybraných položek), jejich dopad na doklady **[neověřeno]**, proto jsou sazby konfigurovatelné s platností od-do (kap. 4.1).
* **Občanský zákoník (§ 435) a zákon o ochraně spotřebitele:** Povinné identifikační údaje podnikatele (jméno/firma, sídlo, IČO, zápis v OR/ŽR) a popis zboží/služby. Spotřebitel má nárok na doklad o koupi na požádání **[ověřeno částečně: sekundární zdroje, přesné ustanovení ověřit]**; aplikace ho vždy umí vystavit/vytisknout i při nulovém zájmu EET.
* **Archivace a GDPR:** Daňové doklady podléhají zákonné archivační lhůtě (10 let dle zákona o DPH), což je zákonný důvod zpracování osobních údajů odběratelů. Technické auditní záznamy (IP adresa, user agent) mají vlastní dobu uchování **24 měsíců** a po ní se mažou. Desetiletá lhůta dokladů se na ně nevztahuje. Úplná retenční tabulka a GDPR procesy jsou v kap. 12. Povinnosti podle zákona o účetnictví (č. 563/1991 Sb.) a § 35 zákona o DPH k uchování dokladů ověřit s účetním **[neověřeno: nevyhledáno v primárním zdroji]**.
* **Další předpisy:** Zákon č. 424/2023 Sb. o požadavcích na přístupnost produktů (EAA) se na B2B nástroj pro podnikatele pravděpodobně nevztahuje (mikropodniky mají výjimku, spotřebitelská pokladna na straně prodejce není „produkt pro spotřebitele“), nicméně **přístupnost WCAG 2.2 AA je cílová kvalita** (kap. 2.2) **[neověřeno: právní výklad rozsahu]**. Zpracování osobních údajů řeší kap. 12.

### Rozsah verze 1 a hranice systému

Aby návrh zůstal konzistentní, je výslovně stanoveno, co aplikace ve verzi 1 **umí** a co **blokuje** (UI neumožní zadat; ne tiše špatně spočítat):

* **V rozsahu:** hotovost a převod/QR; jedna měna (CZK); plátce i neplátce DPH; sazby 21 %, 12 % a 0 % (konfigurovatelné s platností); slevy na položku jako záporná/procentní položka se stejnou sazbou; jedno storno celého dokladu; zjednodušený i běžný daňový doklad do domácích tuzemských plnění; EET odeslání, retry, výstrahy; evidenční export do Money S3 (po MVP, kap. 8 a 14); více firem na jednoho uživatele; **více evidenčních jednotek, pokladních zařízení a certifikátů na firmu** **[rozhodnutí autora, OQ-6]**; hotovostní zaokrouhlení na celé koruny **[rozhodnutí autora, OQ-5]**; předvyplnění údajů nové firmy z ARES po zadání IČO (kap. 3.3).
* **Mimo rozsah (blokováno nebo samostatné rozhodnutí):** platba kartou, smíšená platba a další způsoby platby kromě hotovosti a QR převodu **[rozhodnutí autora, OQ-2]**; zálohové faktury a zálohy; režim přenesené daňové povinnosti a reverse charge; osvobozená plnění s nárokem na odpočet a ostatní B2B speciality **[rozhodnutí autora, OQ-7]**; cizí měna a EUR, jiné jazyky než čeština **[rozhodnutí autora, OQ-14]**; částečné storno, dobropis a opravný doklad (jen plné storno) **[rozhodnutí autora, OQ-4]**; **fyzické osoby jako provozovatelé firem** (OSVČ, jejich rodná čísla a EIČ z nich odvozené) **[rozhodnutí autora, OQ-16]**; zahraniční odběratelé a OSS; zboží na dálku; tabákové výrobky; doklady v režimu zvláštní úpravy (cestovní služby, použité zboží); prodejní automaty; **SaaS prvky** (fakturace služby, SLA, samoobslužné zakládání cizích zákazníků, smlouvy o zpracování) **[rozhodnutí autora, OQ-1]**. U plátce DPH s takovým plněním aplikace nemá doklad vydávat.
* **Zákaznický profil:** primárně spotřebitelé v provozovně (B2C). Odběratel se zadává ručně (název/jméno, adresa, DIČ je-li přiděleno) a je povinný jen u dokladu nad 10 000 Kč; další B2B speciality ve v1 nejsou **[rozhodnutí autora, OQ-7]**. Odběratel může být i fyzická osoba (omezení OQ-16 se týká jen firmy-provozovatele).

### Rozhodnutí autora a výchozí předpoklady (stav 14. 12. 2026)

| ID | Stav | Rozhodnutí nebo výchozí předpoklad | Kde |
| --- | --- | --- | --- |
| OQ-1 | **Uzavřeno** | Aplikace je primárně pro vlastní firmy autora; v budoucnu možná komerční služba. Návrh zůstává multi-tenant (izolace firem, role správce/zpracovatel) a SaaS prvky jsou jen poznámky mimo MVP | 1 (níže), 11.8, 12.1 |
| OQ-3 | **Uzavřeno, s rizikem** | EET u převodu s kontaktní QR platbou se odesílá při (prvním) zobrazení QR kódu, i zpětně v historii; `dat_trzby` = okamžik prvního zobrazení | 4.2.1, 5.1, 5.6, 7 |
| OQ-8 | **Uzavřeno** | První verze pro vlastní použití od 1. 1. 2027; MVP rozsah a pořadí fází upraveny, SaaS prvky odloženy | 14 |
| OQ-12 | **Uzavřeno, s rizikem** | Hosting a úložiště: pojmenované Docker svazky na jednom hostiteli; zálohy, RPO a RTO upraveny (nutná kopie mimo hostitele) | 2.5, 10.4, 11.4–11.6 |
| OQ-15 | **Uzavřeno, s právním rizikem** | PDF se generuje podle potřeby a nearchivuje se 10 let; archivuje se neměnný datový záznam (`render_data`) a verzovaná šablona | 6.1, 6.3, 7, 12.3 |
| OQ-2 | **Uzavřeno** | Ve v1 jen **hotovost a QR převod**, bez karet a smíšených plateb (aplikace nepokrývá evidenci kartových plateb poplatníka; to musí zajistit jinak) | 4.2, 7 |
| OQ-4 | **Uzavřeno** | Ve v1 jen **plné storno** celého dokladu; bez částečného storna, dobropisu a opravného dokladu | 4.3 |
| OQ-5 | **Uzavřeno, s rizikem** | **Jen hotovost** se zaokrouhluje na celé koruny (`rounding_amount`, `amount_due`, `celk_trzba` = přijatá částka); **QR/převod nikdy** (vynuceno kontrolními omezeními DB) | 4.1, 4.3, 7, 8 |
| OQ-6 | **Uzavřeno** | **Více evidenčních jednotek, pokladních zařízení a certifikátů** na firmu; vlastní tabulky, řady na zařízení, výběr zařízení při vystavení; u každé tržby se neměnně eviduje certifikát, kterým byla registrována (kap. 5.7) | 3.2, 5, 7 |
| OQ-7 | **Uzavřeno** | Ve v1 jen **základní prodej** (plátce/neplátce, sazby, limit 10 000 Kč, odběratel nad limit); bez reverse charge, osvobozených plnění, záloh a B2B specialit | 4.1 |
| OQ-9 | **Uzavřeno, s ověřením u účetního** | Money S3 v nejnovější verzi; export je **evidenční** (registrace pro daňové přiznání), bez EET z Money a bez párování plateb; doklady nesou příznak „EET odesláno z aplikace“ (`EET/EETOdesl = 2`); po MVP | 8, 14 |
| OQ-10 | Otevřeno | Výchozí předpoklad: tisk přes Web Share/AirPrint na jednom modelu BT tiskárny 58 mm, který určí autor; podpora dvou posledních hlavních verzí iOS/iPadOS; test na aspoň jednom iPhonu a iPadu; ESC/POS až později | 6.2, 13.2 |
| OQ-11 | **Uzavřeno** | **Interní monitoring bez SaaS a bez Sentry** (self-hosted logy, metriky, alerting); podzpracovatelé se zmenšují | 11, 12.2 |
| OQ-13 | **Uzavřeno** | Role `owner` a `cashier` stačí; bez nových rolí, PIN a passkeys ve v1 | 3.1 |
| OQ-14 | **Uzavřeno** | Ve v1 jen čeština a CZK | 2.2 |
| OQ-16 | **Uzavřeno** | Ve v1 **bez fyzických osob** (jen právnické osoby); rodná čísla jsou mimo rozsah | 3.2, 3.3, 9, 12.1 |
| ARES | **Nový požadavek (zapracováno)** | Při zakládání firmy lze po zadání IČO předvyplnit údaje z ARES (jen server, předvyplnění k potvrzení, FO se odmítnou) | 3.3, 7, 13 |

### Cílový model provozu a příprava na SaaS (mimo MVP)

**[rozhodnutí autora, OQ-1]** Aplikace slouží primárně vlastním firmám autora. Pokud se později nabídne jako komerční služba, nemá se měnit datový model. Proto platí:

* **Do MVP patří levná příprava:** každá tabulka s daty firmy má `company_id` a přístup přes jednotný scope/trait (žádné dotazy napříč firmami mimo explicitní provozní příkazy); veškeré nastavení (řady, EET, certifikát, Money, tisk) je per firma, nikoli globální konfigurace; audit, logy a limity (rate limiting) nesou `company_id`; testy izolace firem (kap. 9.1, 13.1) jsou součástí MVP; export všech dat jedné firmy je proveditelný; žádné natvrdo zapsané údaje „vlastní“ firmy v kódu.
* **Odloženo (poznámka do budoucna, ne MVP):** fakturace a předplatné; smlouvy o službě a SLA; GDPR role **provozovatel = zpracovatel**, zákazník = správce, smlouva o zpracování podle čl. 28 a seznam podzpracovatelů pro zákazníky (kap. 12); nadřazená entita účet/organizace nad firmami (vlastník fakturace, více firem jednoho zákazníka) místo současného `company_user`; samoobslužné zakládání zákazníků a onboarding; kvóty a limity na zákazníka; šifrovací klíče na zákazníka (envelope encryption místo jediného `APP_KEY`, kap. 9.2); přístup podpory k datům zákazníka s auditem; stavová stránka; ukončení smlouvy a výmaz dat; externí penetrační test; právní posouzení odpovědnosti za EET.
* **Riziko pro budoucí SaaS:** poskytovatel by držel **pokladní certifikáty cizích poplatníků** a odesílal za ně tržby. To je výrazně vyšší odpovědnost než u vlastních firem (kap. 9.2, 9.5, 11.8) a před nabídkou služby ji musí posoudit právník a pojistitel.

---

## 2. Technologický stack a architektonické best practices

### 2.1 Backend (Laravel / PHP)

* **Verze:** **Laravel 13** (vyšel 17. 3. 2026; opravy chyb do Q3 2027, bezpečnostní opravy do 17. 3. 2028) na **PHP 8.5** (Laravel 13 podporuje PHP 8.3–8.5) **[ověřeno: laravel.com/docs/13.x/releases]**. Formulace „Laravel 11+“ z v2 je zastaralá: Laravel 11 je od 12. 3. 2026 bez podpory a Laravel 12 má už jen bezpečnostní opravy do 24. 2. 2027. PHP 8.3 má jen bezpečnostní opravy do 31. 12. 2027; PHP 8.4 má aktivní podporu končící 31. 12. 2026, proto se pro nový projekt doporučuje **PHP 8.5** **[ověřeno: php.net/supported-versions, shoda se sekundárními zdroji; kompatibilitu všech knihoven s 8.5 ověřit v CI]**. Laravel 14 se očekává v Q1 2027 (vyžaduje PHP 8.4+) **[neověřeno: dle sekundárních zdrojů]**, upgrade se plánuje v roce 2027 (kap. 10.6). Zůstává moderní adresářová struktura, PHP Enumy a `declare(strict_types=1)`.
* **Architektura aplikace:**
  * **Tenké kontrolery (Thin Controllers):** Validace v dedikovaných třídách `FormRequest`, byznysová logika oddělená do **Action / Service tříd** (např. `CreateDocumentAction`, `StornoDocumentAction`, `Eet2SubmissionService`, `MoneyS3XmlExporter`).
  * **Autorizace:** Veškerý přístup k datům řízen výhradně přes **Laravel Policies** a middleware pro ověření aktivní firmy. Middleware při každém požadavku znovu načte řádek `company_user` a z něj roli. Role uložená jen v session se nepoužívá, takže odebrání práva platí od dalšího požadavku.
* **Přesné finanční výpočty:**
  * **Zákaz používání `float` pro peněžní částky** (riziko zaokrouhlovacích chyb IEEE 754).
  * Pro výpočty DPH, mezisoučtů a zaokrouhlování použít na backendu knihovnu **`brick/money`** (řada 0.15.x, před verzí 1.0, takže minor verze mohou lámat API → verze `~0.15.0` a testy výpočtů jako guard; knihovna běží nad `brick/math` s GMP/BCMath) nebo PHP rozšíření **`ext-bcmath`** **[ověřeno: packagist.org/packages/brick/money]**. Přesná pravidla výpočtu a zaokrouhlení jsou v kap. 4.1. Frontend provádí výpočty pouze orientačně pro živý náhled a překresluje je se zpožděním 200 ms, aby starší iPhone nepřekresloval celý formulář na každou číslici. Autoritativní výpočet vždy provádí backend při uložení a uložené součty, základ daně i `spayd_string` berou jen z tohoto výpočtu a z IBAN firmy. Částky a SPAYD řetězec z požadavku klienta se neukládají.
* **Asynchronní zpracování:** Tři oddělené fronty v Redisu — `eet`, `mail`, `exports`. Fronta `eet` má vlastní workery a přednost před e-mailem a exportem, aby velký PDF e-mail nebo XML export neodsadily doposlání tržby. Laravel Horizon běží v nasazení, jeho rozhraní není vystavené přes Nginx Proxy Manager a vyžaduje samostatné provozní přihlášení. Pokladní ani běžná session vlastníka na iPadu Horizon neotevírá. Redis má heslo a trvalý zápis (AOF), aby pád paměti nesmazal naplánované úlohy. Povinnost doposlat tržbu je zároveň v tabulce `eet_submissions`, takže ani ztráta úlohy v Redisu lhůtu 48 hodin nesmaže. Databázový driver fronty zůstává přípustná náhrada Redisu pro frontu `eet`.
* **Horizon, plánovač a Redis v provozu:**
  * **Horizon** 5.x vyžaduje Redis (ne Redis Cluster) a běží pod `horizon` procesem vlastního kontejneru; `php artisan horizon:snapshot` v plánovači plní metriky; při nasazení se volá `horizon:terminate` a kontejner má `stop_grace_period` delší než nejdelší úloha **[ověřeno: laravel.com/docs/horizon]**.
  * **Plánovač** (`schedule:work`, nebo cron s `schedule:run` každou minutu) je samostatná služba. v2 ho vyžaduje (zvedání ztracených řádků EET, mazání auditu, výstrahy), ale v návrhu kontejnerů chyběl (kap. 2.5).
  * **Redis `maxmemory-policy`:** výchozí `noeviction` je správně pro frontu a session; pro cache s TTL ale není vhodná. Doporučení: **dvě instance (nebo dvě logická oddělení s různou politikou)**: `redis-state` (fronty, session, zámky; AOF, `noeviction`) a `redis-cache` (cache; `allkeys-lru`, bez persistence). Jinak plná paměť zablokuje zápisy do fronty. `requirepass` a vypnuté nebezpečné příkazy (`FLUSHALL`, `CONFIG`) viz kap. 10.4 **[best practice, ne konkrétní oficiální zdroj]**.
  * **Ztráta Redisu není ztráta tržby:** zdroj pravdy je `eet_submissions`; plánovač znovu zařadí úlohy (v2, zachováno).

### 2.2 Frontend (Inertia.js + React + Material UI)

* **Verze (stav k 12/2026):** **Inertia 3** (vyžaduje React 19+; bez závislosti na Axios), **MUI 9.x**, aktuální stabilní TypeScript a Vite **[ověřeno: inertiajs.com, mui.com/versions; čísla verzí TypeScriptu a Vite neověřena, zafixovat lockfilem]**. Stack z v2 platí beze změny, jen se nezačíná starší major verzí. Při plánování upgradu Inertie počítat s Laravel adaptérem `inertiajs/inertia-laravel` (major 3).

* **Propojení:** **Inertia.js** (monolitická architektura bez nutnosti udržovat oddělené REST API a tokeny; sdílená session autentizace a CSRF ochrana). Veřejné CORS se nezapíná. Do prohlížeče jdou jen připravené objekty, nikdy celý model `Company` nebo `User`.
* **React + TypeScript:** TypeScript pro typovou bezpečnost sdílených Inertia props a formulářů (prevence chyb při práci s režimy DPH a položkami).
* **Material UI (MUI) a mobilní UX (iOS/iPadOS):**
  * Design dle principu *Mobile-First* s dotykovými prvky o velikosti minimálně **44 × 44 px** (Apple Human Interface Guidelines).
  * Podpora **PWA (Progressive Web App)** je `manifest.json` a ikony, aby šla aplikace přidat na plochu iPhonu/iPadu bez adresního řádku. Service worker se nenasazuje. Kdyby později přibyl, ukládá jen statické soubory s hashem v názvu. Autentizované HTML, data dokladů a PDF se necachují.
  * Produkční frontend je sestavení Vite. Obrazovka vystavení dokladu se načítá odděleně od exportu a auditu. Soubory s hashem v názvu mají dlouhou cache; HTML odpovědi se necachují.
  * `useForm` z Inertia.js drží stav odesílání a brání dvojímu kliknutí v jednom okně. Samotné to opakované vystavení nezastaví: server vyžaduje idempotenční klíč (bod 4.3).
  * **Přístupnost (WCAG 2.2 AA):** cílová úroveň; kontrast ≥ 4,5:1, cíl dotyku ≥ 24 px (kritérium 2.5.8) a návrhově 44 px, viditelný focus, popisky polí vázané na vstup, chybové zprávy spojené s polem (`aria-describedby`, `role=alert`), nepoužívat samotnou barvu jako nositele stavu (stav EET: ikona + text), respektovat `prefers-reduced-motion` a dynamickou velikost textu iOS. Testy: `axe-core` v E2E (kap. 13) a ruční průchod s VoiceOver na iPhonu **[ověřeno: W3C WCAG 2.2 Recommendation z října 2023]**.
  * **Lokalizace (i18n):** rozhraní v češtině, texty v překladových souborech (`lang/cs`), ne natvrdo v komponentách; formátování částek, dat a čísel přes `Intl` (`cs-CZ`, měna CZK, desetinná čárka), na serveru `Carbon` s `Europe/Prague` jen pro zobrazení, ukládání v UTC (kap. 2.3). **[rozhodnutí autora, OQ-14]** ve v1 jen čeština a CZK, žádné další jazyky ani měny; šablona PDF má jazyk jako parametr, aby se doklady dalo později vydávat dvojjazyčně.
  * **iOS/iPadOS UX (pokladna):** `<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">` a `env(safe-area-inset-*)` pro spodní lištu s tlačítkem „Vystavit“ (notch, home indicator); výška přes `100dvh` místo `100vh` (adresní řádek Safari); `font-size ≥ 16 px` ve vstupech (jinak Safari při fokusu zoomuje stránku); `inputmode="decimal"` pro částky a množství, `inputmode="numeric"` pro VS, `autocomplete`/`autocapitalize`/`autocorrect="off"` u kódů; po otevření klávesnice nesmí pevná lišta zakrýt aktivní pole (`visualViewport`, `scroll-margin`); zákaz náhodného „pull-to-refresh“ uprostřed formuláře (`overscroll-behavior`); orientace na iPadu na výšku i na šířku; PWA standalone režim nemá adresní řádek ani tlačítko zpět, proto vlastní navigace; ve standalone režimu iOS **nesdílí cookies ani session se Safari** (po přidání na plochu je nutné se znovu přihlásit) **[ověřeno částečně: obecně známé chování WebKitu, ověřit na testovacích zařízeních]**.
  * **Odolnost proti ztrátě spojení a vypršení session:** pokladna je *online-first*: bez serveru se doklad nevystaví (v1 bez offline režimu, EET to nepřipouští bez odeslání/odložení a číselná řada je serverová). Frontend ale musí: (1) při odeslání zobrazit stav a zablokovat dvojklik (idempotenční klíč drží stejný při opakování), (2) při chybě sítě ponechat vyplněný formulář a nabídnout opakování se stejným klíčem, (3) při HTTP 419/401 (session vypršela) zobrazit přihlášení v modalu bez ztráty rozepsaného dokladu (`useRemember`; data odběratele jen v paměti okna, nikdy v `localStorage`), (4) při pádu PWA po přepnutí aplikace (iOS ji uvolňuje z paměti) obnovit rozepsaný doklad z `sessionStorage` jen bez osobních údajů odběratele nebo vůbec. **Offline vystavení (např. výpadek internetu v provozovně)** je akceptované omezení; provozní řešení (záložní postup) viz kap. 11.6; pro vlastní provoz od 1. 1. 2027 je toto omezení akceptováno **[rozhodnutí autora, OQ-8]**.

### 2.3 Databáze (MariaDB produkce / SQLite lokálně)

* **UUIDv7 pro veškeré entity:** Všechny primární klíče (`id`) i cizí klíče (`*_id`) v celé aplikaci budou ukládány jako **UUID**. Od **Laravelu 12** generuje trait `Illuminate\Database\Eloquent\Concerns\HasUuids` časově řaditelné **UUIDv7** (dříve „ordered UUID“ v4-like; trait `HasVersion7Uuids` byl sloučen do `HasUuids`, původní chování zůstává jako `HasVersion4Uuids`), které výrazně omezují fragmentaci B-Tree indexů **[ověřeno: laravel.com/docs/13.x/eloquent#uuid-and-ulid-keys a upgrade guide 12.x]**. V migracích používat `$table->uuid('id')->primary()` a `$table->foreignUuid('...')`. Tvrzení z v2 platilo jen pro Laravel 12+; v Laravel 11 byl `HasUuids` jiný.
  * **MariaDB a nativní typ `uuid`:** Používat připojení s driverem `mariadb` (`DB_CONNECTION=mariadb`), ne `mysql`; Laravel pak pro `uuid()` použije nativní typ `UUID` (16 B) z **MariaDB ≥ 10.7**, jinak `char(36)`. Nativní typ MariaDB řadí UUIDv7 správně až od **10.11.5**, proto je minimem **MariaDB 10.11.x LTS, doporučeno 11.8 LTS** (10.6 je po konci podpory; aktuální LTS řady 10.11, 11.4, 11.8, 12.3) **[ověřeno: mariadb.org/about/#maintenance-policy, MariaDB KB UUID; chování `uuid()` v migracích driveru `mariadb` ověřit na vlastní verzi]**. Text „textová podoba UUID rozšiřuje indexy“ platí jen u `char(36)`; u nativního typu je 16 B a odpadá.
  * **UUID pro EET (`uuid_zpravy`) není stejné UUID jako ID dokladu:** specifikace EET vyžaduje UUID verze 1–5 (v7 ho neprojde), proto se pro každou datovou zprávu generuje samostatné UUID v4 (kap. 5.1) **[ověřeno: EET_popis_polozek_datove_zpravy]**. Textová podoba UUID indexy rozšiřuje; dotazy proto zůstávají na složených indexech níže a seznamy jsou stránkované. Typ primárního klíče se kvůli tomu nemění (přenositelnost na SQLite).
* **MariaDB v produkci:** Kontejner používá `utf8mb4` a přísný režim včetně `STRICT_TRANS_TABLES`, aby se přetečené číslo dokladu neořízlo potichu. InnoDB buffer pool je nastavený explicitně na polovinu paměťového limitu kontejneru databáze, aby dnešní doklady, čítače řad a nevyřízené řádky EET zůstaly v paměti. Desetiletá historie může ležet na disku; denní seznam pokladny ji nečte. Port MariaDB je jen na interní docker síti.
* **Čas:** v databázi a v logu vždy **UTC** (`config('app.timezone') = 'UTC'`), převod na `Europe/Prague` jen při zobrazení a při tvorbě `dat_trzby` pro EET (formát ISO 8601 s offsetem; přechod na letní/zimní čas se testuje, kap. 13). Čas, který je právně relevantní („okamžik uskutečnění tržby“, `issued_at`), se bere z hodin serveru, nikdy z prohlížeče.
* **Verzování schématu:** každá migrace je zpětně kompatibilní s předchozím nasazeným kódem (expand/contract, kap. 10.3); `down()` migrace se v produkci nepoužívají, rollback = nasazení předchozího obrazu.
* **Přenositelnost MariaDB ↔ SQLite:**
  * Nepoužívat databázově specifické `ENUM` sloupce (použít `string` + PHP Backed Enums v Eloquent modelech).
  * Finanční částky ukládat jako `decimal(12, 2)`.
  * Přidat explicitní indexy na všechny cizí klíče, stavové sloupce a složené indexy uvedené ve schématu v kapitole 7.
* **Atomické generování číselných řad (ochrana proti souběhu):**
  * Číslo dokladu vzniká v krátké transakci. Zámek `DocumentSeries::whereKey($seriesId)->lockForUpdate()->first()` (řádek řady přiřazené pokladnímu zařízení, kap. 7) drží jen při navýšení `next_number`, insertu dokladu, položek a řádku `eet_submissions`. Pak se transakce commitne. Volání EET a generování PDF do této transakce nepatří. Dvě souběžné účtenky téže řady tak nedostanou stejné číslo a zároveň na sebe nečekají po dobu sítě Finanční správy; pokladní zařízení s vlastními řadami se vzájemně nezdržují **[rozhodnutí autora, OQ-6]**.
  * Pořadí vystavení:
    1. Krátká transakce: zámek řady zařízení, nové číslo, insert dokladu, položek a neměnného záznamu pro vykreslení (`render_data`, kap. 6.3), insert `eet_submissions` ve stavu k odeslání (hotovost) nebo `awaiting_trigger` (převod s kontaktní QR platbou, kap. 4.2.1), commit.
    2. Až po commitu podpis a SOAP s timeoutem 3 sekundy.
    3. Druhý krátký update výsledku (`sent` a POK, nebo `pending_retry`).
    4. PDF vzniká až po commitu z uloženého záznamu `render_data` a drží se jen v krátkodobé cache; archivuje se datový záznam, ne PDF (kapitola 6.3).
  * Storno má stejné pořadí: nejdřív zámek původního dokladu a uložení záporného dokladu, potom teprve EET.

### 2.4 Generování PDF, QR a XML

* **PDF:** `barryvdh/laravel-dompdf` se zakázaným načítáním externích zdrojů (`isRemoteEnabled => false` jako ochrana proti SSRF) a vloženým fontem podporujícím českou diakritiku. Do tiskového PDF jde podmnožina fontu (DejaVu Sans nebo Roboto), ne celý řez, a logo zmenšené už při nahrání. Běžná účtenka 58 mm / 80 mm zůstává do 400 KB, aby ji Web Share na iPhonu předal tiskárně svižně. Souběžně běží nejvýš dva procesy DomPDF; další tisk bere krátkodobou cache, nebo se PDF znovu vyrenderuje (kap. 6.3). Generování PDF nesdílí procesní strop s workery fronty `eet`. Aktuální řada `dompdf/laravel-dompdf` je 3.1.x, `dompdf/dompdf` 3.x **[ověřeno: packagist.org]**; DomPDF má dlouhou historii CVE, proto je `isRemoteEnabled=false` povinné, `chroot` omezit na adresář s fonty a šablonami, HTML pochází jen z vlastní Blade šablony s escapovanými vstupy (nikdy surové uživatelské HTML), a verze se drží aktuální (kap. 10.5). **Archivace a kapacita [rozhodnutí autora, OQ-15]:** PDF se **neukládá na 10 let**. Archivuje se neměnný datový záznam dokladu (`documents`, `document_items`, `render_data`) a PDF se z něj podle potřeby znovu vykreslí verzovanou šablonou (kap. 6.3). Úložiště tedy neroste podle počtu PDF; krátkodobá cache PDF (např. 30 dní od posledního použití) slouží jen proti zbytečnému opakovanému renderování. Odhad objemu dat v databázi je v kap. 11.4.
* **QR kódy (SPAYD):** `chillerlan/php-qrcode` nebo `simplesoftwareio/simple-qrcode` (výstup jako inline SVG nebo Base64 PNG přímo do HTML/PDF šablony). Řetězec SPAYD skládá server z vypočtené částky a IBAN firmy. Omezení formátu: `ACC` IBAN (≤ 46 znaků), `AM` částka s tečkou a max. dvěma desetinnými místy (≤ 10 znaků), `X-VS` jen číslice a **nejvýše 10 číslic**, `MSG` ≤ 60 znaků a bez znaku `*` (oddělovač polí; nepřípustné znaky se z textu odstraní nebo escapují); diakritiku v `MSG` a `RN` je rozumné odstranit kvůli kompatibilitě bankovních aplikací **[neověřeno]**; `RN` (jméno příjemce) ≤ 35 znaků **[ověřeno: qr-platba.cz/pro-vyvojare/specifikace-formatu]**. **Důsledek pro návrh:** číslo dokladu typu `FV27000123` se do `X-VS` nevejde ani není číselné, proto se variabilní symbol odvozuje z číslic čísla dokladu (např. `27000123`, unikátní v rámci firmy a řady) a `document_number` se uvádí do `MSG`. QR kód se renderuje s opravou chyb úrovně M a na termopapíru minimálně 25 mm čtverec; skenování s iPhone/iPad se testuje.
* **XML pro Money S3:** Generovat výhradně pomocí PHP **`XMLWriter`** (zápis rovnou na disk po dávkách, ne načtení celé historie do paměti). `DOMDocument` je přípustný jen u malé dávky, která se vejde do paměti. XML se neskládá spojováním řetězců ani Blade šablonou. Tím je dané escapování znaků a ochrana proti XML injection.

### 2.5 Docker, start kontejneru a Nginx Proxy Manager

Aplikace, MariaDB a Redis běží v jednom Docker Compose na společné interní síti. **[rozhodnutí autora, OQ-12]** Úložiště tvoří **pojmenované Docker svazky na jednom hostiteli** (např. `mariadb_data`, `app_storage` pro `storage/app/private`, `redis_state_data`, `backups`, `binlogs`); svazky leží na šifrovaném disku hostitele. Pravidla práce se svazky (práva pro uživatele bez root, zákaz `down -v`, zálohování přes MariaBackup místo kopie živého datadiru) jsou v kap. 10.4 a 11.5. Jeden hostitel znamená, že ztráta hostitele je ztrátou svazků, proto je kopie záloh mimo hostitele podmínkou ostrého provozu (kap. 11.5). Obraz aplikace se skládá s OPcache, `composer install --no-dev --optimize-autoloader` a produkčním sestavením Vite. Vývojové balíčky, vypisování chyb a playground CA EET v obraze nejsou.

**Služby v Docker Compose** (jeden obraz aplikace, různé příkazy; podrobný hardening v kap. 10.4):

| Služba | Obsah | Poznámka |
| --- | --- | --- |
| `app` | HTTP server (Nginx nebo Caddy/FrankenPHP) + PHP-FPM, uživatel bez root | Jediná služba připojená k síti proxy. Spouští migrace. NPM nemůže mluvit FastCGI s PHP-FPM, proto je v kontejneru HTTP server; v2 mluvila jen o „PHP-FPM“, což je nesrovnalost |
| `horizon` | `php artisan horizon` | Workery front `eet`, `mail`, `exports`; startuje až po zdravé `app` |
| `scheduler` | `php artisan schedule:work` | Zvedání ztracených EET úloh, retence, výstrahy, `horizon:snapshot` |
| `mariadb` | MariaDB 11.8 LTS (nebo 10.11) | Jen interní síť, svazek na šifrovaném disku |
| `redis-state` / `redis-cache` | Redis | Viz kap. 2.1; interní síť, heslo |
| *(volitelně)* `backup` | MariaBackup + binlog + šifrování + upload | Kap. 11.5 |
| *(profil `monitoring`, po MVP)* `prometheus`, `alertmanager`, `grafana`, `loki` + sběrač logů, exportéry | Self-hosted monitoring **[rozhodnutí autora, OQ-11]** | Kap. 11.1–11.2; jen interní síť; Loki a kontrola dostupnosti raději na druhém stroji |

**Pořadí při každém startu kontejneru aplikace:**

1. Kontejner dostane produkční prostředí: `APP_KEY`, přístup k databázi, produkční URL EET, produkční CA. `APP_DEBUG=false`.
2. Z tohoto prostředí se sestaví cache konfigurace (`config:cache`). Cache rout a views je v obraze, případně se doplní ve stejném kroku. Cache se neskládá při buildu obrazu, protože v té chvíli ještě nejsou tajemství ani produkční adresy. Výsledná cache obsahuje produkční endpoint EET a produkční CA a neobsahuje playground.
3. Kontejner počká, až MariaDB přijímá spojení.
4. Spustí se `php artisan migrate --force`.
5. Teprve po úspěšných migracích startuje webový proces aplikace (HTTP server + PHP-FPM); služby `horizon` a `scheduler` čekají na zdravý stav `app` (`depends_on: condition: service_healthy`). Selže-li migrace, proces se nespustí a kontejner skončí chybou.

Upřesnění ke kroku 4 (rozhodnutí z v2 „migrace při startu“ zůstává): migrace spouští **pouze `app`** (ne `horizon`/`scheduler`), příkaz je `php artisan migrate --force --isolated` (atomický zámek v cache/DB proti souběžným migracím; vyžaduje cache driver sdílený mezi kontejnery) **[ověřeno: laravel.com/docs/migrations#running-migrations]**. Dlouhé migrace nad velkou tabulkou (`ALTER` na desítkách tisíc dokladů) drží kontejner ve stavu „startuje“, proto Compose healthcheck má `start_period` dostatečně dlouhý a rozdělení migrací (kap. 10.3) hlídá, aby žádná neblokovala déle než jednotky sekund.

Čas hostitele je synchronizovaný přes NTP (chrony nebo systemd-timesyncd). Kontejnery používají hodiny hostitele. Datová zpráva EET nese datum a čas tržby; rozjeté hodiny kazí podpis i lhůtu 48 hodin.

**Nginx Proxy Manager** je jediný vstup z internetu:

* Ukončuje TLS. Veřejný virtual host nabízí TLS 1.3 a nepovolí verzi starší než TLS 1.2. HTTP přesměruje na HTTPS.
* HSTS (`Strict-Transport-Security`, `max-age=15552000`) posílá proxy na veřejné HTTPS odpovědi, protože prohlížeč TLS končí na proxy.
* Na aplikaci uvnitř docker sítě posílá obyčejné HTTP a přepíše `X-Forwarded-Proto`, `X-Forwarded-For` a `Host` podle skutečného klienta. Hlavičky od klienta z internetu se dál nepředávají.
* Hlavičky, které sestaví Laravel (CSP, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`), proxy předá beze změny.
* Přes proxy jde jen aplikace. MariaDB, Redis a Horizon proxy nepublikuje.
* **Administrace NPM:** rozhraní NPM (port 81) není dostupné z internetu (jen přes VPN/SSH tunel nebo z adresy správce), účet správce má silné heslo a 2FA, NPM je pod správou aktualizací (je to jediný vstup, kap. 10.5).
* **Limity a timeouty:** `client_max_body_size` se zvýší nad výchozí 1 MB nginx (nahrání loga má strop 1 MB, ale multipart režie jej překročí; nastavit 2–3 MB); `proxy_read_timeout` ≥ 60 s kvůli exportu a PDF; u download endpointu zapnout streaming (`proxy_buffering off`), aby se export nevyrovnával do paměti proxy. Rate limiting na úrovni NPM (`limit_req` v „Advanced“) doplňuje aplikační limity z 3.1 a chrání před hrubou silou ještě před PHP **[best practice]**.
* **Identifikace požadavku:** NPM přidá `X-Request-Id` (nebo ho vygeneruje aplikace); aplikace ho zapisuje do každého logu (kap. 11.1).

Laravel důvěřuje jen adrese Nginx Proxy Manageru na docker síti (`TrustProxies`; v Laravelu 11+ `->trustProxies(at: [...])` v `bootstrap/app.php`; síť proxy má v Compose **pevně zadaný subnet**, jinak se adresa proxy mezi restarty mění, a pak je buď `X-Forwarded-*` ignorováno, nebo se důvěřuje příliš široké sadě adres). Povolená `Host` hlavička se omezí (`->trustHosts(at: [...])` na produkční doménu) proti host-header útokům. `X-Forwarded-*` odjinud ignoruje. V produkci skládá URL jako `https` podle `APP_URL` a `X-Forwarded-Proto`. Session cookie má `Secure`, protože prohlížeč je na HTTPS, i když PHP vidí na poslední míli HTTP. Bez tohoto nastavení by Laravel považoval požadavek za nezabezpečený a mohl by poslat cookie bez `Secure` nebo vygenerovat odkaz na `http`.

Veřejný healthcheck pro Docker neobsahuje verze knihoven ani ladicí výpis. `APP_DEBUG` je vypnutý a chybová stránka neukazuje SQL ani cesty k souborům.

---

## 3. Uživatelé, autentizace a správa firem

### 3.1 Autentizace, role a multi-tenancy

* **Autentizace:** **Laravel Fortify** (headless backend + vlastní React/MUI obrazovky). Breeze a Jetstream už nedostávají nové funkce a pro nový projekt se nedoporučují; starter kity Laravelu pro React jsou postavené na Fortify **[ověřeno: laravel.com/docs/starter-kits, laravel.com/docs/fortify]**. Hashování hesel algoritmem **Argon2id** (`HASH_DRIVER=argon2id`; parametry nastavit podle hardwaru hostitele a změřit, ASVS 5.0 doporučuje paměťově náročnou KDF). **2FA (TOTP) je pro roli `owner` povinné**: Fortify povinnost nevynucuje, proto vlastní middleware přesměruje vlastníka bez `two_factor_confirmed_at` na nastavení 2FA a před ním nepustí nic jiného než odhlášení; zapnout `confirm: true` (aktivace až po potvrzení kódem z aplikace) a `confirmPassword` **[ověřeno: Fortify docs, funkce `twoFactorAuthentication`]**. Záložní kódy jsou jednorázové; ve Fortify leží **šifrované** (reverzibilně), ne hashované, ve sloupci `two_factor_recovery_codes` (opraveno oproti v2, která psala „hashe“; chování je dané Fortify; hash by znemožnil zobrazit kódy uživateli při generování, což je akceptované). Obnova hesla 2FA nevypíná. Změna hesla odhlásí ostatní session téhož účtu (`logoutOtherDevices` / vlastní invalidace Redis session).
* **Politika hesel:** minimálně 12 znaků, kontrola proti uniklým heslům (`Password::min(12)->uncompromised()`), bez vynucené periodické změny a bez pravidel složitosti, dle NIST SP 800-63B a ASVS **[ověřeno: laravel.com/docs/validation#validating-passwords; zásady NIST/ASVS obecně známé]**. **[rozhodnutí autora, OQ-13]** Ve v1 existují jen role `owner` a `cashier`. Žádné další role, žádný PIN pro rychlé přepnutí pokladního na sdíleném iPadu a žádné passkeys/WebAuthn; případné rozšíření je až po v1.
* **Sdílená pokladna (iPhone / iPad):** U role `cashier` session vyprší po **15 minutách** nečinnosti a nejpozději po **12 hodinách**. Laravel `SESSION_LIFETIME` je jedna globální hodnota nečinnosti; rozlišení podle role a absolutní strop 12 hodin vyžaduje vlastní middleware (čas přihlášení v session, role z `company_user`), nejde to nastavit konfigurací. Trvalé přihlášení (`remember_token`) se na pokladně nezapíná. U vlastníka vyprší session po **60 minutách** nečinnosti; 2FA platí vždy. Po přihlášení i po přepnutí firmy se identifikátor session obnoví. `active_company_id` se zapíše až poté, co middleware ověří členství v `company_user`.
* **Přepínání firem:** Uživatel může patřit k více firmám (vazba M:N přes `company_user`). Po přihlášení zvolí aktivní firmu; její UUID je uloženo v serverové session (`active_company_id`). Seznam firem uživatele používá index na `company_user.user_id`.
* **Správa uživatelů:** Účet a pozvánku zakládá vlastník. Pokladní uživatele nezakládá. Pozvánka nebo jednorázové nastavení hesla platí **48 hodin** a jde použít jednou. Založení, změna role a odebrání se zapisují do auditu.
* **Limity pokusů** se počítají na účet i na IP (skutečnou IP z důvěryhodné proxy, ne IP Nginx Proxy Manageru). Samotná IP by v provozovně za jednou veřejnou adresou zastavila všechny pokladny:
  * přihlášení: 5 pokusů na účet za 15 minut a 30 pokusů na IP za 15 minut,
  * 2FA: 5 pokusů na účet za 15 minut,
  * e-mail dokladu: 5 odeslání jednoho dokladu za hodinu a 30 na firmu za hodinu,
  * export: 10 požadavků na firmu za hodinu.
* **Role v rámci firmy** (záporná práva jsou součást návrhu, testují se spolu s izolací firem):

| Akce | Vlastník | Pokladní |
| --- | --- | --- |
| Vystavení dokladu, tisk, e-mail, náhled dokladů své firmy | ano | ano |
| Storno, export Money S3, stažení XML | ano | ne |
| Údaje firmy, DIČ, IBAN, číselné řady, EET, certifikát, uživatelé, audit | ano | ne |
| Ruční doposlání EET záznamu ve stavu `failed` | ano | ne |
| Čtení materiálu certifikátu nebo hesla k němu | ne | ne |
| Doklad, export nebo EET záznam jiné firmy | ne | ne |

* Výměna certifikátu a změna IBAN vyžadují znovu heslo nebo čerstvé 2FA (ověření není starší než 10 minut). IBAN vstupuje do SPAYD QR; ukradená session pokladny ho nesmí umět přepsat.

### 3.2 Nastavení firmy

* **Identifikace:** obchodní firma (název) **právnické osoby**, IČO (osmimístné, s kontrolním součtem modulo 11, unikátní v aplikaci), právní forma (`legal_form_code`; nabízí se jen právnické osoby, fyzické osoby 100–108 se nepřijmou, **[rozhodnutí autora, OQ-16]**), ulice, město, PSČ, zápis v rejstříku (OR/ŽR). Údaje lze předvyplnit z ARES (kap. 3.3) a vždy se potvrzují uživatelem.
* **Daňový režim:** `is_vat_payer` (boolean), DIČ (povinné u plátce DPH); `vat_status_valid_from` (datum změny režimu: firma se stane plátcem uprostřed roku; doklady před datem jsou neplátcovské, po datu plátcovské, a snapshot dokladu to zachycuje); plátce DPH, který se stane **identifikovanou osobou** nebo **nespolehlivým plátcem**, je mimo rozsah v1 **[rozhodnutí autora, OQ-7]**; vlastník při založení firmy potvrdí rozsah v1 (kap. 4.1).
* **Bankovní spojení:** Číslo účtu, IBAN (validovaný dle ISO 13616 pro SPAYD QR kódy). Měnit je smí vlastník po opětovném ověření.
* **Nastavení tisku:** Výchozí šířka termorole (`58mm` výchozí, volitelně `80mm`), volitelné logo, patička účtenky. Logo se ukládá na soukromý disk. Nahrání má strop **1 MB**. Backend obrázek přeuloží jako nový PNG (delší strana nejvýš 600 px) a původní soubor zahodí. SVG se nepřijímá. Z loga se neslouží původní bajty.
* **Číselné řady (oddělené od Money S3) [rozhodnutí autora, OQ-6]:**
  * Řady jsou samostatná entita (`document_series`, kap. 7) a každé pokladní zařízení má vlastní hotovostní a vlastní převodní řadu (např. `PH27A-` a `FV27A-` pro zařízení A, `PH27B-` pro zařízení B). Firma bez EET nebo s jediným zařízením má řady jen jedno. Řada nese prefix a čítač `next_number`; zámek při vystavení je na řádku řady, ne na firmě (kap. 2.3), takže více pokladen nečeká jedna na druhou.
  * Prefix řady je unikátní v rámci firmy, a protože `UNIQUE(company_id, document_number)` je platné, nemůže se dvěma zařízením stát stejné číslo. Pro `porad_cis` (EET) platí totéž; identita tržby navíc obsahuje `id_pokl` (kap. 5.1).
  * **Roční přechod řady:** prefix `PH27` obsahuje rok. Čítač se na přelomu roku nenuluje „skokem“ mimo kontrolu: vlastník v UI nastaví novou řadu (nový prefix, počátek na 1) před prvním dokladem nového roku; aplikace při vystavení zkontroluje, že rok v prefixu odpovídá roku `issued_at` (jinak blokuje a nabídne přechod), aby se `UNIQUE(company_id, document_number)` nikdy nepotkal s kolizí a řady zůstaly souvislé. Formát: jen znaky `A–Z0–9`, délka čísla ≤ 20 (účtenka, `porad_cis` EET ≤ 25 znaků, kap. 5.3), VS z číslic čísla (kap. 2.4). Zatím nepoužité/„přeskočené“ číslo (např. po rollbacku transakce) se dokumentuje; zákon o DPH vyžaduje jedinečné evidenční číslo, **nikoli** bezmezernou řadu **[neověřeno: výklad k souvislosti řady, ověřit s poradcem]**.
* **Konfigurace EET 2.0 (firma, evidenční jednotky, pokladní zařízení, certifikáty) [rozhodnutí autora, OQ-6]:**
  * **Firma:** `eet_enabled`, `eet_eic` (EIČ poplatníka ve tvaru `CZ` + IČO; ve v1 jen právnické osoby, **[rozhodnutí autora, OQ-16]**; předvyplní se z IČO a kontroluje se proti certifikátu při jeho nahrání **[neověřeno: tvar EIČ právnické osoby potvrdit v DIS+]**), příznak `eet_exempt_reason` pro **výjimky z evidence** (§ 11–13; konkrétní výčet výjimek tento dokument nerozepisuje **[neověřeno: projít zákon a eet.gov.cz]**) a `eet_qr_trigger` (kap. 4.2.1). Firma s výjimkou má EET vypnuté a UI to zobrazuje, ne tiše ignoruje.
  * **Evidenční jednotky** (`eet_units`): firma jich může mít více. Každá nese `id_jednotky` (z DIS+), popis provozovny a příznak aktivní. `id_jednotky` jde po prvním použití na dokladu jen deaktivovat, nikoli změnit nebo smazat.
  * **Pokladní zařízení** (`eet_devices`): na jednotce jich může být více. Každé má `id_pokl` (unikátní v rámci jednotky, ASCII ≤ 20 znaků, kap. 5.3), název pro obsluhu (např. „Pokladna 1 – iPad“), přiřazený certifikát a vlastní číselné řady. `id_pokl` se po prvním použití nemění.
  * **Certifikáty** (`eet_certificates`): firma jich může mít více a každý má vlastní expiraci, stav a šifrovaný materiál. Zařízení odkazuje na certifikát; jeden certifikát může obsluhovat více zařízení, pokud to tak v DIS+ vznikne **[neověřeno: zda je pokladní certifikát vázán na EIČ, jednotku, nebo zařízení; model obojí unese]**. Nahrání ověří, že EIČ v certifikátu odpovídá `eet_eic`.
  * **Výběr zařízení při vystavení:** pokladní po přihlášení (a při změně v záhlaví) vybere pokladní zařízení; nabízí se jen aktivní zařízení s platným certifikátem a aktivní řadou. Volba se drží v serverové session (ne v `localStorage`) a po novém přihlášení se zařízení vybírá znovu; firma s jediným použitelným zařízením je vybere automaticky. Doklad ukládá `eet_device_id` a `series_id` a při vystavení se do `eet_submissions` zapíše `id_jednotky` a `id_pokl` (neměnné). Zařízení s vypršelým certifikátem se pro nové doklady nenabízí, takže vznik neodeslatelné tržby je vyloučen; výstrahy 60/30/7 dní předem mají takový stav předejít.
  * **Správa:** jednotky, zařízení, certifikáty a řady spravuje jen vlastník (kap. 3.1); změny se auditují a platí od okamžiku změny. Zařízení se nemažou, jen deaktivují. Staré tržby se odesílají s `id_jednotky` a `id_pokl` z doby vystavení (kap. 5.1) a s **aktuálním certifikátem zařízení v okamžiku odeslání**; k potvrzené tržbě se neměnně uloží, kterým certifikátem byla registrována (kap. 5.7).
  * **Onboarding firmy:** kontrolní seznam v UI: (1) aktivace EET v DIS+ (od 1. 11. 2026), (2) založení evidenční jednotky (a případně dalších), (3) vygenerování certifikátu, (4) nahrání `.p12`, (5) založení pokladního zařízení s `id_pokl`, přiřazení certifikátu a řad, (6) zkušební volání v ověřovacím módu (`overeni=true`) tlačítkem „Otestovat připojení“ za každé zařízení, (7) potvrzení rozsahu v1 (kap. 4.1) a potvrzení vlastníkem. Teprve pak lze zapnout `eet_enabled`.
  * **Certifikát:** šifrovaný pokladní certifikát (`.p12` / `.pfx`), šifrované heslo a datum expirace v `eet_certificates`. Pokladní certifikát má platnost **366 dní** (po vypršení se vydává nový). V UI je **za každý certifikát zvlášť** výstraha 60, 30 a 7 dní před vypršením a **automatická obnova je funkční požadavek (ne jen „příprava“)**: obnova přes REST API CA EET (autentizace JWT RS256 podepsaným stávajícím certifikátem) vytvoří nový certifikát, ověří ho zkušebním voláním v ověřovacím módu a teprve potom ho přiřadí zařízením; ručně lze certifikát vyměnit i z DIS+ **[ověřeno: CAEET_postupy_zadost_certifikat_v2.pdf; detaily REST API v `caeetapi_jwt.zip` neověřeny]**. Při kompromitaci nebo ztrátě certifikátu je povinností poplatníka **bez zbytečného odkladu oznámit** zneužití správci daně (§ 14 odst. 4) a certifikát zneplatnit v DIS+ (runbook R5, kap. 11.7) **[ověřeno: zákon 180/2026 Sb.; přesné znění odstavce před implementací projít]**.
  * Nahrání má strop **256 KB**, čte se jen v paměti (`openssl_pkcs12_read`) a dočasný soubor po pokusu nezůstává. Do Inertia jde příznak, že certifikát je nahraný, a datum expirace. Materiál certifikátu a heslo v odpovědi nejsou.
  * Vlastník dostane výstrahu i tehdy, když je tržba pořád `pending_retry` a do konce lhůty 48 hodin zbývá méně než 12 hodin, a když záznam přejde do `failed`.

### 3.3 Založení firmy a předvyplnění z ARES

Při zakládání nové firmy může uživatel s právem `company.create` (ve v1 provozovatel/vlastník) zadat IČO a tlačítkem „Načíst z ARES“ předvyplnit formulář. **ARES je jen pomůcka:** ruční vyplnění je vždy možné a ARES nikdy není podmínkou založení firmy.

**Ověřeno 14. 12. 2026** (dokumentace Ministerstva financí a živé volání z prostředí tohoto projektu; číslo verze rozhraní 1.4.0 uvádí neoficiální web ares.cz, u MF je oficiální Katalog veřejných služeb ve verzi 1.40 **[ověřeno částečně]**):

* **Endpoint:** `GET https://ares.gov.cz/ekonomicke-subjekty-v-be/rest/ekonomicke-subjekty/{ico}` (REST, JSON, bez registrace a bez klíče). Hledání podle jiných kritérií (`POST …/vyhledat`) aplikace nepoužívá. Číselníky (`POST …/ciselniky-nazevniky/vyhledat`, např. `PravniForma`) se stahují jednou týdně a ukládají se do cache. **[ověřeno: mf.gov.cz, data.mf.gov.cz/api/ares.html, živé volání]**
* **Podmínky a limity:** MF si vyhrazuje omezit přístup uživateli, který pošle **více než 500 dotazů za minutu**, opakovaně posílá chybné nebo stejné dotazy, má mnoho souběžných automatizovaných dotazů, obchází limity z více IP nebo prohledává databázi náhodnými údaji; denní limit REST API není; ARES neposílá hlavičky se zbývajícím limitem ani `Retry-After`; obnovení přístupu po zákazu jen na základě písemných záruk. Údaje mají **informativní charakter** a nelze je použít jako průkazný podklad. Kontakt pro dotazy: aresmfcr@mfcr.cz. **[ověřeno: mf.gov.cz/cs/ministerstvo/informacni-systemy/ares]**
* **Chyby:** tělo `{kod, popis, subKod}`; rozhoduje se podle `subKod`: HTTP 400 `VSTUP_NEVALIDNI_FORMAT_ICO` (IČO nemá přesně 8 číslic), HTTP 404 `VYSTUP_SUBJEKT_NENALEZEN` (IČO v ARES není, i při chybném kontrolním součtu; ARES kontrolní součet **neověřuje**), HTTP 500 `OBECNA_CHYBA`. Odpověď je typicky v řádu desetin sekundy. **[ověřeno: živá volání 14. 12. 2026 a ares.cz]**
* **Formát dat (pole, která aplikace čte):** `ico`; `obchodniJmeno`; `sidlo` (`kodStatu`, `nazevUlice`, `cisloDomovni`, `cisloOrientacni`, `cisloOrientacniPismeno`, `nazevObce`, `nazevCastiObce`, `psc` jako **číslo**, `textovaAdresa` jako hotový řetězec k zobrazení); `pravniForma` a `pravniFormaRos` (kód právní formy, např. 112 s.r.o., 121 a.s., 101 fyzická osoba podnikající dle živnostenského zákona; názvy z číselníku); `dic` (jen pokud je subjekt registrovaný k DPH; tvar `CZ` + číslice); `datumVzniku`, `datumZaniku` (u aktivních chybí), `datumAktualizace`; `seznamRegistraci` (`stavZdrojeRos`, `stavZdrojeRes`, `stavZdrojeVr`, `stavZdrojeDph` s hodnotami `AKTIVNI`/`ZANIKLY`/`NEEXISTUJICI`); `financniUrad`, `czNace*` a `dalsiUdaje` se nepoužívají. Pole se čtou defenzivně, neznámá se ignorují (rozhraní se mění, např. verze 1.4.0 z 30. 9. 2026 zrušila některá pole ve VR).
* **Plátce DPH:** ARES vrací `dic` a `stavZdrojeDph`, ale **ne spolehlivost plátce** ani bankovní účty. Ta je v registru plátců DPH (ADIS/ADISREG).

**Pravidla načtení (návrh):**

1. **Validace IČO:** vstup se zbaví mezer, doplní nulami zleva na 8 číslic (např. `177041` → `00177041`) a ověří se **kontrolní součet modulo 11** (váhy 8 až 2 nad prvními sedmi číslicemi, `S`, `r = S mod 11`, kontrolní číslice `(11 − r) mod 10`; příklad: `27074358` → `S = 135`, `r = 3`, číslice 8). Neplatné IČO se do ARES **vůbec neodešle** (šetří limit a nevyvolává „chybné dotazy“); stejnou kontrolu dělá klient pro pohodlí a server ji opakuje a je rozhodující. Tutéž validaci a unikátnost IČO vynucuje i ruční založení firmy.
2. **Jen ze serveru:** prohlížeč volá pouze vlastní endpoint `POST /companies/ares-lookup` (autentizace, CSRF, policy `company.create`); ARES sice posílá `Access-Control-Allow-Origin: *`, ale CSP `connect-src 'self'` volání z prohlížeče blokuje a klíč ani údaje třetí strany se tak nedostanou do klienta mimo normalizovaný výstup.
3. **SSRF a síť:** základní URL je pevná konfigurace (`ares.gov.cz`), IČO se do cesty vkládá až po validaci `^[0-9]{8}$`; HTTP klient má allowlist hostitele, **zakázaná přesměrování**, ověřování TLS, žádné cookies ani autorizační hlavičky, timeout **2 s na spojení a 5 s celkem**, strop odpovědi **256 KB**, kontrolu `Content-Type: application/json` a dekódování s `JSON_THROW_ON_ERROR` a omezenou hloubkou. Odchozí provoz kontejneru `app` je firewallem omezen na potřebné cíle (ARES, FS EET, SMTP), aby případný SSRF nedosáhl na interní síť.
4. **Cache:** normalizovaný výstup (ne surová odpověď) v Redis cache: nalezeno 24 hodin, 404 jednu hodinu (ARES doporučuje cacheovat i 404), marker „fyzická osoba“ 24 hodin; chyby 5xx a timeouty se necacheují, jen krátce otevírají jistič. Souběžné dotazy na totéž IČO se slučují zámkem (`Cache::lock`).
5. **Rate limit:** na uživatele **10 dotazů za minutu a 60 za hodinu**, globálně nejvýš **120 za minutu** (zhruba čtvrtina limitu 500 dotazů za minutu, tedy pod doporučenou polovinou); dotazy obsluhované z cache a nevalidní IČO se do globálního limitu nepočítají, do limitu uživatele ano (ochrana proti zneužití).
6. **Výpadek ARES:** jeden opakovaný pokus po 1 s v rámci celkového rozpočtu 6 s, poté chyba „ARES není dostupný, vyplňte údaje ručně“; **jistič** po 3 selháních za minutu na 60 s odpovídá okamžitě. Formulář zůstává plně použitelný a nic se neztrácí. Výpadek ARES nikdy neblokuje vystavování dokladů (ARES se při vystavení nevolá).
7. **Pouze předvyplnění:** server vrací DTO s navrženými hodnotami a upozorněními; formulář je označí „z ARES, zkontrolujte“, uživatel je může upravit a firma vznikne až jeho potvrzením (kap. 4.1: potvrzení rozsahu v1). Aplikace nepovažuje ARES za právně závaznou (informativní charakter) a při uložení vyžaduje, aby uživatel odsouhlasil správnost údajů.
8. **Mapování polí:** `obchodniJmeno` → název; `ico` → IČO; ulice = `nazevUlice` (jinak `nazevCastiObce`) + `cisloDomovni` + `/cisloOrientacni` + písmeno; město = text za PSČ v `textovaAdresa` (např. „Praha 4“), jinak `nazevObce`; PSČ = `psc` doplněné nulami na 5 číslic; `pravniForma` → `legal_form_code`; `dic` → DIČ. **`is_vat_payer` se jen navrhne** (`dic` je vyplněné a `stavZdrojeDph = AKTIVNI`), uživatel ho potvrdí; `vat_status_valid_from` ARES nedodá a uživatel ho doplní u plátce. `eet_eic` se z ARES nepřebírá (návrh `CZ` + IČO se potvrzuje a ověřuje proti certifikátu, kap. 3.2). Sídlo mimo ČR (`kodStatu` ≠ `CZ`) se označí upozorněním a vyžaduje ruční kontrolu.
9. **Fyzické osoby (rozhodnutí OQ-16):** ARES vrací i podnikající fyzické osoby, u kterých je v `dic` obvykle **rodné číslo** (tvar `CZ` + 9–10 číslic). Server proto jako první krok zkontroluje `pravniForma` a `pravniFormaRos` v rozsahu **100–108** (fyzické osoby) a pak **zahodí celou odpověď**: klientovi vrací jen výsledek `unsupported_natural_person` s textem „Aplikace ve verzi 1 obsluhuje jen právnické osoby“, do cache jde jen marker bez jakýchkoli údajů, do logu a auditu se nezapisuje ani IČO, ani `dic`, ani jméno. Mapper pracuje s allowlistem polí a surová odpověď se nikdy neloguje. Kód `000` („zatím neurčeno“) nebo chybějící právní forma → bez předvyplnění, ruční zadání.
10. **Zaniklé subjekty:** `datumZaniku` vyplněné nebo `stavZdrojeRos = ZANIKLY` → chybová hláška bez předvyplnění (ruční založení zůstává možné, ale s varováním a zápisem do auditu).
11. **Validace výstupu:** vše z ARES je nedůvěryhodný vstup: odstranění řídicích a bidi znaků, strop délek (název 255 znaků), PSČ 5 číslic, DIČ `^CZ[0-9]{8,10}$` (DIČ s 9–10 číslicemi u právnické osoby se zobrazí s upozorněním a nikdy se nezapisuje do logů), výstup se escapuje jako každý jiný (React, CSP).
12. **Nepřepisuje existující doklady:** údaje z ARES jdou jen do formuláře nové firmy. Doklady drží neměnný `supplier_snapshot` a `render_data` (kap. 4.3, 6.3), takže pozdější změna údajů firmy minulé doklady neovlivní. Případné „porovnat s ARES“ u existující firmy je po MVP, jen čte, zobrazuje rozdíl a mění údaje firmy až po potvrzení vlastníkem (změna sídla/DIČ platí od data změny a nové doklady ji převezmou do snapshotu).
13. **Audit:** `company.ares_lookup` (uživatel, výsledek `found` / `not_found` / `cache_hit` / `ended` / `unsupported_natural_person` / `rate_limited` / `unavailable`, doba; IČO jen u právnických osob; bez obsahu odpovědi), `company.created` (zdroj `ares` nebo `manual`, seznam polí, která uživatel po předvyplnění upravil, bez hodnot). Na firmě se uloží `ares_source`, `ares_fetched_at` a `ares_record_updated_at` (`datumAktualizace`).
14. **Volitelná poznámka o spolehlivosti plátce (ADIS), po MVP:** pokud firma je plátce (`dic` vyplněné), může aplikace při onboardingu volitelně zobrazit poznámku „nespolehlivý plátce: ano/ne/nenalezeno“ z registru plátců DPH (SOAP `getStatusNespolehlivyPlatce`, vstup DIČ bez `CZ`, 1 až 100 DIČ; rozšířená operace odlišuje plátce a identifikovanou osobu). Limity služby: **2 000 požadavků za hodinu, 10 000 za 24 hodin, nejvýš 4 souběžné**, aktualizace dat každý den v 0:00 až 0:10 (v té době služba hlásí odstávku). Je to **jen informativní poznámka**: výsledek nic neblokuje, nenastavuje `is_vat_payer` a při výpadku se mlčky vynechá. **[ověřeno: portál MOJE daně, dokumentace webových služeb spolehlivosti plátců]**

**Schéma:** `companies.ico` (unikátní), `legal_form_code`, `ares_source`, `ares_fetched_at`, `ares_record_updated_at`, `scope_acknowledged_at/by` (kap. 7). **Testy:** kap. 13.1. **Roadmapa:** kap. 14, fáze 1.
---

## 4. Dynamický formulář a byznysová logika dokladů

### 4.1 Režim DPH a položky dokladu

* **Neplátce DPH:**
  * Neomezený počet položek (název, množství, jednotka, jednotková cena, celkem).
  * Pole pro sazby DPH jsou skryta; na výstupu je vždy uvedeno **„Neplátce DPH“** a žádná daň se nevyčísluje.
* **Plátce DPH:**
  * Neomezený počet položek s volbou sazby DPH u každé položky (**21 %**, **12 %**, **0 %**). Sazby nejsou zadrátované: tabulka `vat_rates` (kód, sazba, `valid_from`, `valid_to`) a doklad si sazbu uloží do položky; **od 1. 1. 2027 se podle zákona mění zařazení některých plnění do snížené sazby (např. nealkoholické nápoje)**, takže zařazení položky do sazby nesmí být natvrdo v kódu **[neověřeno: konkrétní znění novely a zařazení zboží; ověřit u daňového poradce]**.
  * Automatický přepočet základu daně, DPH a celkové částky vč. DPH, v prohlížeči se zpožděním 200 ms. Uložená čísla spočítá server.
  * **Kontrola limitu 10 000 Kč vč. DPH:**
    * *Do 10 000 Kč:* Zjednodušený daňový doklad (odběratel volitelný; na dokladu se pro přehlednost zobrazí souhrn základ / DPH / celkem).
    * *Nad 10 000 Kč:* Běžný daňový doklad – formulář automaticky vyžaduje údaje odběratele (název/jméno, adresa/sídlo, DIČ je-li přiděleno; IČO se doporučuje uvádět, ale zákon o DPH ho nevyžaduje). Částka přesně 10 000 Kč je ještě zjednodušený doklad; nad limitem je doklad běžný a **limit se posuzuje na celkové částce dokladu vč. DPH po slevách a před hotovostním zaokrouhlením (`total_amount`), ne na součtu položek před slevou**. Změna položek, která limit překročí, mění typ dokladu (i číselnou řadu a povinná pole) ještě před vystavením, ne po něm.

#### Výpočet, zaokrouhlení a slevy (závazná pravidla)

* **Metoda výpočtu DPH:** jedna konzistentní metoda pro celou aplikaci. Zákon o DPH povoluje výpočet daně **shora** (z ceny s daní koeficientem) nebo **zdola**; zaokrouhlení daně je na dokladu pevně dané. Doporučení: *u plátce se zadává cena s DPH* (spotřebitelský prodej), celková cena dokladu se sečte z řádků s DPH a **daň se vyčíslí ze součtu za sazbu** (shora, ne po řádcích), aby součet rozpisu DPH sedělo s celkem **[ověřeno: ZDPH § 37 (výpočet daně), § 36 odst. 5 (zaokrouhlení v prospěch státu/mimo základ); doporučená metoda je návrh, ne předpis]**.
* **Zaokrouhlení:** základ daně i daň se zaokrouhlují na haléře (**ROUND_HALF_UP**), `Money::of(..., RoundingMode::HALF_UP)`; zaokrouhlení celkové částky při platbě **hotově** na celé koruny (haléřové vyrovnání) se vede jako samostatné pole `rounding_amount` (ne jako položka s DPH), nemění základ ani DPH (§ 36 odst. 5 ZDPH) a **do EET jde skutečně přijatá částka** (`celk_trzba` = `amount_due`), ne teoretická **[ověřeno: ZDPH § 36; EET výkladově na eet.gov.cz; zaokrouhlování v EET před ostrým provozem potvrdit u FS]**. Hotovost se zaokrouhluje na celé koruny **[rozhodnutí autora, OQ-5]** (podrobnosti níže); bezhotovostní platba (QR/převod) se nezaokrouhluje.
* **Slevy:** sleva na položku nebo na celý doklad se modeluje jako záporná položka se **stejnou sazbou DPH** jako zlevněné zboží (u více sazeb rozpuštěná poměrně); nikdy se nesnižuje cena „bokem“ bez promítnutí do základu a DPH. Sleva do záporného součtu je zakázaná.
* **Množství a ceny:** `quantity decimal(10,3)`, `unit_price decimal(12,2)`; součin se zaokrouhluje na haléře před součtem. Velké částky (`decimal(12,2)` ≈ 10^10) stačí, ale validace `max` na řádek (např. 9 999 999,99) a na celý doklad brání nesmyslům i SPAYD limitu `AM ≤ 10 znaků`.
* **Testy** (kap. 13): sada zlatých případů (tabulka vstup → očekávané základy/DPH/celkem), včetně hraničních případů 10 000 Kč, poměrného rozpuštění slevy, více sazeb v jednom dokladu, zaokrouhlení .005.

#### Hotovostní zaokrouhlení na celé koruny (rozhodnutí autora, OQ-5)

**Upřesnění autora:** zaokrouhluje se **pouze platba v hotovosti**. Platba QR kódem (převod) se nikdy nezaokrouhluje a nese přesnou částku s haléři. Závazná matice:

| Situace | `payment_method` | Zaokrouhlení | `rounding_amount` | `amount_due` | `celk_trzba` v EET | SPAYD `AM` | Řádek „Zaokrouhlení“ na dokladu | Money S3 |
| --- | --- | --- | --- | --- | --- | --- | --- | --- |
| Hotovost, `cash_rounding_enabled` zapnuto | `cash` | **ano**, na celé Kč | −0,49 až +0,50 | celé Kč | = `amount_due` | není | ano, je-li nenulové | `PokDokl` |
| Hotovost, příznak vypnut | `cash` | ne | 0 | = `total_amount` | = `total_amount` (s haléři) | není | ne | `PokDokl` |
| QR převod (kontaktní platba) | `bank_transfer` | **nikdy** | 0 | = `total_amount` | = `total_amount` (s haléři) | `total_amount` s haléři | ne | `FaktVyd` |
| Převod na dálku (bez kontaktní platby) | `bank_transfer` | **nikdy** | 0 | = `total_amount` | nepodléhá EET (`not_applicable`) | `total_amount` s haléři | ne | `FaktVyd` |
| Storno hotovostního dokladu | `cash` (z původního) | ne, opačné hodnoty původního | − původní | − původní `amount_due` | − původní `amount_due` | není | ano, zrcadlově | záporný `PokDokl` |
| Storno QR dokladu | `bank_transfer` (z původního) | ne | 0 | − původní `total_amount` | − původní `total_amount` | není | ne | záporný `FaktVyd` |

* **Pravidlo:** zaokrouhluje se **jen platba `cash`** na celé koruny matematicky (`RoundingMode::HALF_UP`, `Money::of(...)->toScale(0, RoundingMode::HALF_UP)`; 0,50 nahoru). Firemní příznak `cash_rounding_enabled` je výchozí zapnutý a vypnout ho smí jen vlastník (audit `company.updated`). Změna platí jen pro nové doklady.
* **Pole dokladu:** `total_amount` = cena vč. DPH před zaokrouhlením (součet rozpisu DPH), `rounding_amount` = `amount_due − total_amount` (od −0,49 do +0,50), `amount_due` = částka k úhradě. U `bank_transfer` je `rounding_amount = 0` a `amount_due = total_amount`; QR/SPAYD `AM` nese **přesnou částku s haléři** (`amount_due`), převod se nezaokrouhluje.
* **DPH rozpis:** základ a daň po sazbách se nemění a zaokrouhlení do nich nevstupuje; součet rozpisu odpovídá `total_amount`. Zaokrouhlení je samostatný řádek mimo základ a DPH (§ 36 odst. 5 ZDPH, viz výše; výklad potvrdit u poradce).
* **EET:** `celk_trzba` a `eet_submissions.amount` = `amount_due`, tedy skutečně přijatá hotovost (např. 123,00 při `total_amount` 123,40). Že Finanční správa akceptuje takto zaokrouhlenou `celk_trzba`, je **[neověřeno u FS]**; pravidlo je na jednom místě (`EetAmountResolver`), změna nezasáhne zbytek.
* **Validace:** `amount_due` musí být ≥ 1,00 Kč (doklad, který by se zaokrouhlil na 0, se nevystaví); `celk_trzba` musí projít maskou z kap. 5.3.
* **Vynucení pravidla na jednom místě a v databázi:** rozhodnutí, zda se zaokrouhluje, dělá jediná třída (`CashRoundingPolicy`: zaokrouhlí jen když `payment_method = 'cash'` a `companies.cash_rounding_enabled`), kterou volá vystavení dokladu, náhled ve formuláři i generátor SPAYD a `EetAmountResolver`. Výsledek se uloží na doklad včetně příznaku `cash_rounding_applied`, takže pozdější změna nastavení firmy staré doklady neovlivní. Kontrolní omezení (`CHECK`) v MariaDB zakazují nekonzistentní stav (kap. 7, `documents`): `rounding_amount` je nenulové jen u hotovosti, `amount_due = total_amount + rounding_amount`, u zaokrouhlené platby je `amount_due` celé číslo. Shoda `eet_submissions.amount` s `documents.amount_due` se hlídá v transakci vystavení, denní rekoncilací (kap. 11.4) a testem.
* **Vratka u storna QR dokladu:** protože QR doklad nemá zaokrouhlení, nelze jeho stornovat „vrácením hotovosti“ (vratka by měla haléře, které se v hotovosti nevyplácejí). Ve v1 UI u storna dokladu `bank_transfer` nabídne jen `refund_method = 'bank'` nebo `'none'` (nezaplacený QR); `'cash'` je povolen jen u storna hotovostního dokladu (kontrola při vystavení storna). Zda a jak vracet hotovostí platbu přijatou převodem, je **[neověřeno: výklad k vratce v EET ověřit u poradce]**.
* **Storno (plné):** storno doklad dostane `total_amount`, `rounding_amount` i `amount_due` jako **opačné hodnoty původního dokladu** (nepřepočítává se znovu); EET záporná tržba je `−amount_due`, tedy přesně vrácená hotovost. Storno QR/převodního dokladu zaokrouhlení nemá.
* **Tisk a PDF:** na dokladu jsou řádky „Celkem s DPH“, „Zaokrouhlení“ (jen je-li nenulové) a „K úhradě“, vše uložené v `render_data` (kap. 6.3); doklad za QR/převod řádek zaokrouhlení nemá.
* **Money S3:** u hotovostního `PokDokl` se zaokrouhlení přenáší tak, jak je popsáno v kap. 8 (XSD Money pro pokladní doklad nemá samostatný element zaokrouhlení, **[ověřeno v XSD z 11/2026]**); `FaktVyd` pro QR převod zaokrouhlení nikdy nenese.
* **Testy:** zlaté případy hotovosti 123,49 → 123,00; 123,50 → 124,00; 0,49 (blokace); 0,50 → 1,00; 9 999,50 → 10 000,00 (limit se posuzuje na `total_amount`, doklad zůstane zjednodušený); 10 000,40 → `amount_due` 10 000,00, ale běžný doklad; více sazeb; sleva; storno; **platba QR (převod) stejných částek se nezaokrouhluje**: `total_amount` 123,40 → `rounding_amount` 0, `amount_due` 123,40, `celk_trzba` 123,40, SPAYD `AM:123.40`, PDF bez řádku zaokrouhlení, export `FaktVyd` bez zaokrouhlení; vlastnostní test (náhodné částky a sazby): pro `bank_transfer` je vždy `rounding_amount = 0` a `amount_due = total_amount`, pro `cash` je `amount_due` celé číslo a `|rounding_amount| < 1`; `cash_rounding_enabled = false` (hotovost bez zaokrouhlení); změna příznaku firmy neovlivní vystavený doklad; storno hotovosti i QR dokladu (opačné hodnoty, QR bez zaokrouhlení, zákaz `refund_method = 'cash'` u QR); `celk_trzba` v EET zprávě pro obě platby; test, že databáze odmítne `UPDATE`/`INSERT` porušující `CHECK`.

#### Pokrytí situací DPH ve verzi 1 (rozhodnutí autora, OQ-7)

Ve v1 je **jen základní prodej**: tuzemské zdanitelné plnění za hotovost nebo QR převodem. Co zůstává a co je mimo:

| Situace | Postup ve v1 |
| --- | --- |
| Neplátce DPH | **Zůstává:** doklad s textem „Neplátce DPH“, bez daně |
| Plátce DPH, tuzemské zdanitelné plnění, sazby 21 %/12 %/0 % (konfigurovatelné s platností, kap. `vat_rates`) | **Zůstává** |
| Zjednodušený daňový doklad do 10 000 Kč vč. DPH | **Zůstává:** odběratel volitelný, souhrn základ/DPH/celkem |
| Běžný daňový doklad nad 10 000 Kč vč. DPH | **Zůstává:** povinné údaje odběratele (název/jméno, adresa/sídlo, DIČ je-li přiděleno; IČO doporučeno), limit se posuzuje na `total_amount` před hotovostním zaokrouhlením |
| Slevy jako záporná položka se stejnou sazbou, hotovostní zaokrouhlení, jedno plné storno | **Zůstává** |
| Neplátce, který se stane plátcem uprostřed roku | **Zůstává** (`vat_status_valid_from`, kap. 3.2) |
| Přenesená daňová povinnost (reverse charge), zboží na dálku, dodání do EU, OSS | **Blokovat** (zjednodušený doklad je zde nepřípustný, § 30) |
| Plnění osvobozená od daně (s nárokem i bez nároku na odpočet), mimo předmět daně | **Mimo rozsah:** aplikace pro ně nevystavuje doklady; plátce s takovými plněními ji nepoužije (potvrzuje vlastník při založení firmy, `scope_acknowledged_at`) |
| Zálohy, zálohová faktura, daňový doklad k přijaté platbě | Mimo rozsah (v1 = prodej při platbě) |
| B2B speciality: kontrola spolehlivosti plátce u odběratele, podklady pro kontrolní hlášení, objednávky, splatnosti, částečné úhrady | Mimo rozsah; ve v1 se nevytváří |
| Opravný doklad, dobropis, částečné storno | Mimo rozsah, jen plné storno **[rozhodnutí autora, OQ-4]** |
| Cizí měna | Mimo rozsah: ve v1 jen CZK **[rozhodnutí autora, OQ-14]** |
| Identifikovaná osoba, nespolehlivý plátce, zvláštní režimy (použité zboží, cestovní služby), tabákové výrobky, prodejní automaty | Mimo rozsah (kap. 1) |

**Onboarding firmy** vyžaduje potvrzení rozsahu: vlastník při založení firmy výslovně potvrdí, že firma prodává výhradně běžná zdanitelná plnění v rozsahu v1, a potvrzení se uloží (`scope_acknowledged_at`, `scope_acknowledged_by`, audit). Aplikace nemá způsob, jak zadat osvobozené plnění nebo režim přenesené daňové povinnosti, takže jejich blokace je technická a ne jen organizační.

### 4.2 Způsoby platby

1. **Hotově (`cash`):** Příjmový pokladní doklad; podléhá EET 2.0 (pokud má firma EET aktivní a není vyňata z evidence, kap. 3.2). Hotovost je kontaktní platbou vždy (výjimka: dobírka zprostředkovaná poštovní službou) **[ověřeno: zákon 180/2026 Sb. § 5, § 6]**.
2. **Převodem (`bank_transfer`):**
   * Automatické generování **SPAYD QR kódu** na serveru (`SPD*1.0*ACC:{IBAN}*AM:{CASTKA}*CC:CZK*X-VS:{VS}*MSG:{POPIS}`). IBAN je účet firmy, částka je výpočet serveru.
   * Přepínač **„Kontaktní platba na místě (QR)“** (`is_contact_payment`):
     * *Zapnuto:* Podléhá EET 2.0 → odeslání tržby na Finanční správu v okamžiku uskutečnění tržby (viz „Stav zaplacení“ níže).
     * *Vypnuto:* Běžný bezhotovostní převod na dálku → nepodléhá EET 2.0.
   * **Stav zaplacení a EET:** převodní doklad má `payment_status` (`awaiting` → `paid` | `cancelled`; informativní, pokladní ho potvrzuje ručně a **nespouští** jím EET). **[rozhodnutí autora, OQ-3]** U kontaktní QR platby se tržba do EET odesílá **při zobrazení QR kódu** (kap. 4.2.1), ne při vystavení dokladu a ne při potvrzení platby. Výklad zákona a metodiky Finanční správy k tomuto okamžiku **[neověřeno]**, rizika jsou popsána v 4.2.1.
   * **[rozhodnutí autora, OQ-9]** Párování plateb s bankou není: aplikace nemá napojení na bankovní API a export do Money S3 stav úhrady nepřenáší; `variable_symbol` slouží jen k ruční identifikaci platby.
3. **Karty, smíšená platba a další způsoby:** ve v1 **mimo rozsah** **[rozhodnutí autora, OQ-2]**; podporované jsou jen hotovost a QR převod. Bezhotovostní kontaktní platba je podle zákona evidovaná stejně jako hotovost, takže u poplatníka, který přijímá i karty, musí tržbu z karet odesílat jiný evidenční systém (např. terminál). UI to výslovně uvede při založení firmy a v nastavení platby a aplikace nesmí vyvolat dojem, že pokrývá všechny kontaktní platby poplatníka. Schéma s kartami nepočítá (`payment_method` jen `cash` a `bank_transfer`); pozdější rozšíření by vyžadovalo samostatné rozhodnutí a změnu modelu plateb.

#### 4.2.1 Odeslání EET při zobrazení QR kódu (rozhodnutí autora, OQ-3)

**Pravidlo.** U dokladu `bank_transfer` s `is_contact_payment = true` se EET odešle ve chvíli, kdy je zákazníkovi poprvé **předvedena platební instrukce (QR)**. Hotovost zůstává beze změny (EET při vystavení) a převod na dálku (`is_contact_payment = false`) EET nepodléhá.

1. **Vystavení:** doklad vznikne s `eet_submissions.status = awaiting_trigger`. Ještě nic není odesláno, `sale_at` a `deadline_at` jsou prázdné, `porad_cis` (číslo dokladu) a identifikátory EET jsou už pevné.
2. **Spouštěč** je jediná serverová akce `PresentPaymentQrAction`, kterou volají všechny cesty, jimiž se QR dostane k zákazníkovi: zobrazení QR na obrazovce, tisk dokladu s QR, stažení nebo sdílení PDF s QR, odeslání dokladu e-mailem, zobrazení QR zpětně v historii. Žádná cesta se nesmí obejít: klient QR nerenderuje z lokální kopie, `spayd_string` dostane až v odpovědi akce a service worker ho nekešuje.
3. **Atomicita a idempotence:** v jedné transakci `UPDATE eet_submissions SET status = 'pending_retry', sale_at = <čas serveru>, deadline_at = sale_at + 48 h, next_attempt_at = <čas serveru> WHERE id = ? AND status = 'awaiting_trigger'`, zápis auditu a `qr_first_presented_*` na dokladu. Při 1 změněném řádku je tento požadavek první a po commitu zařadí úlohu `eet` (dál platí kap. 5.1). Při 0 řádcích už je spuštěno a akce jen vrátí QR. Dvě zařízení najednou: vyhraje jedno, `sale_at` se nemění.
4. **Čas tržby:** `dat_trzby` = `sale_at` = okamžik **prvního** zobrazení (čas serveru), nikoli `issued_at`. Na dokladu zůstává datum vystavení. `porad_cis` pak nemusí chronologicky odpovídat `dat_trzby`; zda to Finanční správě vadí **[neověřeno]**.
5. **Opakované zobrazení** (historie, znovu tisk, nový e-mail, znovu vyrenderované PDF): EET se neodesílá; zvýší se jen `qr_presented_count` a `qr_last_presented_at` (audit `document.qr_presented_again`, nejvýš jednou denně na uživatele a doklad).
6. **Ochrana před náhodným spuštěním:** v detailu nebo historii dokladu ve stavu `awaiting_trigger` je QR schovaný za tlačítkem „Zobrazit QR zákazníkovi (odešle tržbu do EET)“ s potvrzením. Kontrolní náhled, vlastnický přehled a XML/Money export QR neobsahují a nic nespouštějí. PDF stažené z historie pro takový doklad vznikne bez QR (s textem „platební údaje na vyžádání“), dokud uživatel akci nepotvrdí.
7. **Výchozí postup pokladního:** tlačítko „Vystavit a zobrazit QR“ provede vystavení a prezentaci za sebou, takže `sale_at` je typicky jen sekundy po `issued_at`. Samostatné vystavení bez zobrazení je možné, ale doklad zůstane v `awaiting_trigger`.
8. **Konfigurovatelný spouštěč:** způsob je volba firmy (`eet_qr_trigger`: `qr_presented` = výchozí dle rozhodnutí autora, `payment_confirmed` = odeslání až po potvrzení platby pokladním, `issue` = při vystavení). Mechanismus (stav `awaiting_trigger`, atomický přechod) je stejný, mění se jen událost. Při rozporu s metodikou Finanční správy se tak přepíná konfigurací, ne přepisem aplikace.

**Stavy `eet_submissions`** (doplněno): `awaiting_trigger` (QR dosud nezobrazen), `pending_retry`, `sending`, `sent`, `failed` (beze změny, platí 48 h od `sale_at`), `voided` (doklad zrušen před zobrazením QR, nic se neodesílá), `not_applicable`.

**Vztah ke storno:**

* **Před zobrazením QR** (`awaiting_trigger`): zrušení dokladu vytvoří storno doklad v řadě (souvislost čísel), ale **bez EET**; původní doklad dostane `voided`, storno `not_applicable`. Žádná tržba nevznikla.
* **Po zobrazení, platba nepřišla** (`payment_status = awaiting`): tržba už je v EET, takže storno odešle **zápornou tržbu** (`dat_trzby` = okamžik storna), s `refund_method = 'none'` (nic se nevrací). Jak správně opravit evidovanou tržbu, která se neuskutečnila, **[neověřeno: metodika FS]**.
* **Po zobrazení, zaplaceno:** běžné storno (kap. 4.3), záporná tržba o vrácenou částku.
* **Storno, když je kladná tržba ještě `pending_retry` nebo `sending`:** záporná tržba se odešle až po `sent` kladné (závislost úloh), pořadí se zachová.

**Audit:** `eet.qr_presented` (první zobrazení; uživatel, kanál `screen`/`print`/`email`/`pdf`, zařízení, prodleva), `document.qr_presented_again`, `document.voided_before_presentation`, `eet.trigger_changed` (změna `eet_qr_trigger` firmy; vyžaduje vlastníka a reautentizaci).

**Hraniční situace:**

1. **Doklad vystaven, QR nikdy nezobrazen:** zůstane `awaiting_trigger`, EET se neodesílá a lhůta 48 h neběží. Denní přehled „doklady s kontaktním QR bez zobrazení starší než 24 h“ (alert P3, kap. 11.2) a při uzávěrce dne musí vlastník každý takový doklad buď zobrazit, nebo zrušit. Riziko: zákazník mohl zaplatit jinak (např. IBAN sdělený ústně) a tržba zůstane neevidovaná.
2. **Zobrazení bez připojení:** aplikace je online-first, QR se bez úspěšné odpovědi serveru nezobrazí a z cache se neobnoví. Při nedostupnosti serveru platí záložní postup (kap. 11.6); platba mimo systém se dodatečně zapíše jako `is_late_entry` se skutečným `dat_trzby` do 48 h.
3. **Ztracená odpověď:** server spuštění zapsal, klient odpověď nedostal. Opakování je idempotentní a QR vrátí; `sale_at` zůstává z prvního pokusu, tedy o sekundy dřív, než zákazník QR skutečně viděl.
4. **EET nelze odeslat** (certifikát vypršel, FS nedostupná): spuštění se zapíše, stav je `pending_retry`, platí kap. 5.4 a 5.6.
5. **Změna nastavení firmy** mezi vystavením a zobrazením: použijí se identifikátory EET zapsané při vystavení (kap. 5.1); zda jsou při spuštění ještě platné, kontroluje akce a při neplatnosti QR nezobrazí, dokud vlastník problém neopraví (jinak by vznikla tržba, kterou nelze odeslat).
6. **Souběh dvou zařízení** a **zobrazení po dnech v historii:** viz body 3 a 4 výše; po dnech se `dat_trzby` posune o tytéž dny.

**Rizika vůči zákonu a metodice (označeno jako riziko, ne jako ověřené):**

* **R-QR-1, nepřesný čas tržby:** zákon i popis rozhraní chtějí v `dat_trzby` okamžik **přijetí tržby nebo vydání příkazu k jejímu provedení** (§ 16, popis rozhraní 3.3.3.11). Zobrazení QR není ani jedno z toho. Odeslání je typicky dřívější než skutečná platba (zákazník může zaplatit za minuty, hodiny, nebo vůbec) a při zobrazení po dnech může být naopak pozdější než skutečná platba.
* **R-QR-2, evidence neuskutečněné tržby:** při nezaplacení vzniká záporná tržba pro opravu. Opakované storny z důvodu nezaplacení mohou být pro Finanční správu nestandardním vzorem **[neověřeno]**.
* **R-QR-3, platba bez předchozího zobrazení** (ústní sdělení IBAN, QR z jiného zařízení): tržba vznikne bez spouštěče a může být vykázána pozdě nebo vůbec; pokuty až 500 000 Kč.
* **R-QR-4, pozdní zobrazení:** pokud zákazník zaplatil dříve, než se QR zobrazilo zpětně, lhůta 48 h (§ 20) běžela od skutečné platby a odeslání mohlo přijít pozdě.
* **Doporučení:** před koncem pilotu (leden 2027) ověřit postup u Finanční správy (dotaz přes eet.gov.cz) a u daňového poradce. Pokud postup nevyhoví, přepne se `eet_qr_trigger` na `payment_confirmed` nebo `issue` bez zásahu do datového modelu (bod 8).

### 4.3 Neměnnost dokladů (Immutability), Snapshotting, idempotence a Storno

* **Neměnnost:** Vystavené doklady nelze zpětně upravovat ani mazat (ochrana souvislosti číselných řad a účetní průkaznosti).
* **Snapshotting údajů dodavatele:** V okamžiku vystavení dokladu se do tabulky `documents` uloží JSON snapshot údajů firmy (`supplier_snapshot`: název, IČO, DIČ, adresa, zápis v rejstříku, `is_vat_payer`). Pokud firma v budoucnu změní sídlo nebo se stane plátcem DPH, historické doklady zůstanou nezměněny. IBAN v snapshotu není; na dokladu je v `spayd_string` sestaveném při vystavení.
* **Archivní záznam pro vykreslení [rozhodnutí autora, OQ-15]:** snapshot dodavatele je součástí širšího neměnného záznamu `documents.render_data` (JSON s verzí schématu), který obsahuje vše, z čeho se PDF znovu vykreslí: dodavatele, odběratele (bez e-mailu), položky a rozpis DPH, částky vč. zaokrouhlení, údaje o platbě (číslo účtu a VS jako text, `spayd_string`), šířku tisku, text patičky, odkaz na logo podle hashe a verzi šablony. Po vystavení se nemění a po dobu 10 let je zdrojem pravdy; PDF je jen jeho pohled (kap. 6.3).
* **Idempotence vystavení:** Formulář při otevření vytvoří idempotenční klíč a pošle ho s uložením. Na dvojici `(company_id, idempotency_key)` je unikátní index. Opakovaný požadavek se stejným klíčem (druhé klepnutí po výpadku sítě, druhá karta, druhá pokladna) vrátí původní doklad a znovu neodešle EET. Zámek číselné řady v takovém případě nové číslo nepřidělí.
* **Storno a oprava v EET (výklad):** Storno je **nová záporná tržba** (§ 8 zákona 180/2026 Sb.), ne zrušení původní evidované tržby; v datové zprávě není vazba na původní tržbu, `dat_trzby` je okamžik vrácení peněz (ne datum původní tržby) a `celk_trzba` je záporná částka skutečně vrácená; storno se do EET odesílá jen u vrácení v kontaktní platbě (u vrácení bezhotovostně na účet na dálku se nehlásí; přesný rozsah ověřit) **[ověřeno: eet.gov.cz FAQ; zákon § 8; detail pole `dat_trzby` u storna dle popisu položek datové zprávy]**.
* **Storno (technicky):** Vytvoří nový navázaný doklad se zápornými částkami (`storno_of_document_id`), označí původní doklad jako stornovaný a (pokud původní doklad podléhal EET) odešle zápornou tržbu do EET 2.0 až po commitu. **[rozhodnutí autora, OQ-4]** ve v1 existuje **jen plné storno** celého dokladu, nejvýš jedno na doklad. Částečné vrácení, výměna položky, dobropis a opravný daňový doklad aplikace nenabídne; vrací-li se část peněz u evidované tržby, stornuje se celý doklad a vystaví se nový. Poznámka do budoucna: zavedení částečného storna by změnilo `UNIQUE(storno_of_document_id)` na obyčejný index a vyžadovalo kontrolu, že součet storen nepřekročí původní částku. Způsob vrácení (`refund_method`: hotově/na účet) se eviduje; hotově vrácená částka jde do EET, bezhotovostní vrácení na dálku ne. Transakce storna zamkne původní doklad (`lockForUpdate`). Unikátní index na `storno_of_document_id` pustí ke každému dokladu nejvýš jedno storno. Řádky, které storno nejsou, mají v tomto sloupci `NULL`; MariaDB i SQLite v unikátním indexu více prázdných hodnot dovolí.
* **Seznamy:** Výchozí seznam pokladny je aktuální den a je stránkovaný. Filtr používá index `(company_id, issued_at)`. Položky a stav EET se dotahují jedním dotažením (`eager load`). Select pro Inertia bere jen sloupce stránky a vynechá certifikát i heslo. Archiv 10 let se otevírá filtrem data, ne načtením celé historie do props.

---

## 5. Přímá integrace EET 2.0 (Varianta A)

### 5.1 Princip komunikace a odolnost (Idempotence & Retry)

1. **Protokol:** Komunikace probíhá přes **SOAP webovou službu (XML)** podepsanou pokladním certifikátem (WS-Security / XML Signature dle `EETServiceSOAP.wsdl` a `EETXMLSchema.xsd`). Rozhraní **v1.2 (datová zpráva verze 4, dokument z 25. 8. 2026)** je SOAP 1.1 s podpisem **pouze elementu `Body`** (WS-Security, Exclusive XML Canonicalization, SHA-256, RSA-SHA256, pokladní certifikát jako `BinarySecurityToken` v hlavičce); kódování UTF-8, ale **hodnoty jen v ASCII (kódy 9, 10, 13, 32–126; bez diakritiky)**; zpráva ≤ **12 kB**; TLS ≥ 1.2 s povinnou kontrolou certifikátu serveru (klientský TLS certifikát se nepoužívá) **[ověřeno: EET_popis_rozhrani_v1.2.pdf, kap. 2–3, 5]**. V PHP se použije `robrichards/xmlseclibs` (aktuální 5.0.0, aktivně udržovaná) na podpis a ověření; `ext-soap` stačí na přenos, ale XML pro podpis je výhodnější skládat ručně (`DOMDocument`) a posílat přes HTTP klienta (Guzzle/Symfony HttpClient) s nastaveným `Content-Type: text/xml; charset=utf-8`, protože `SoapClient` podepsaný `Body` může přeserializovat (rozbitá kanonikalizace). Při zpracování odpovědi se zakáže načítání externích entit a DTD (`LIBXML_NONET`, bez `LIBXML_DTDLOAD`) i když je odpověď podepsaná. Ověření TLS serveru Finanční správy je zapnuté. Produkce důvěřuje jen produkční CA (`ca_eet-root_prod.pem`, `ca_eet-sub_prod.pem`). Podpis odpovědi se ověří a kód **POK** se uloží jen z odpovědi, která ověřením prošla.
2. **Oddělení playgroundu a produkce:** Playground (endpointy a testovací certifikáty) je jen ve vývojovém prostředí. Produkční cache konfigurace a produkční obraz obsahují produkční endpoint a produkční CA. Vypnuté ověření TLS se v produkci nepoužívá.
3. **Okamžité odeslání mimo transakci čísla:** Po commitu dokladu (u převodu s kontaktní QR platbou až po spuštění zobrazením QR, kap. 4.2.1) služba `Eet2SubmissionService` odešle datovou zprávu obsahující EIČ (`eic_popl`, tvar `CZ` + 8–10 číslic), evidenční jednotku (`id_jednotky`), označení pokladního zařízení (`id_pokl`, ≤ 20 znaků), unikátní pořadové číslo tržby (`porad_cis`, ≤ 25 znaků = číslo dokladu), datum/čas tržby (`dat_trzby` s offsetem časové zóny) a celkovou částku (`celk_trzba`). Hlavička nese `uuid_zpravy` (**nové UUID v4 pro každý pokus**, ne ID dokladu a ne UUIDv7), `dat_odesl` a `prvni_zaslani` (`true` jen u prvního pokusu, u všech dalších `false`). Timeout síťového pokusu je **3 sekundy**. Podpis i SOAP běží až po uvolnění zámku firmy.
4. **Timeouty a zpracování výpadků (48h lhůta):**
   * Při úspěchu se uloží POK a stav `sent`.
   * Při timeoutu nebo chybě je doklad už uložený (zákazník dostane účtenku z PDF vykresleného z uloženého záznamu) a záznam přejde do `pending_retry` s časem dalšího pokusu. Fronta `eet` opakuje s odstupem 1 min, 5 min, 15 min, 1 hodinu a dál až do 48 hodin.
   * Worker si řádek atomicky převezme (přechod `pending_retry` → `sending` podmíněným zápisem nebo `lockForUpdate`) a teprve pak volá SOAP. Druhý worker stejný doklad v té chvíli neodešle. Po návratu zapíše `sent`, nebo vrátí `pending_retry` s novým `next_attempt_at`.
   * Řádek, který zůstane ve `sending` déle než minutu po timeoutu SOAP, plánovač vrátí do `pending_retry`. Plánovač každou minutu zvedne i řádky `pending_retry`, jejichž `next_attempt_at` už nastal a úloha ve frontě chybí.
   * **Identita tržby:** Finanční správa pozná „tutéž tržbu“ podle šestice `(eic_popl, id_jednotky, id_pokl, porad_cis, dat_trzby, celk_trzba)`; opakované odeslání proto musí mít **identické všechny tyto hodnoty**, a ne nově spočítané `dat_trzby` v okamžiku opakování. Aplikace tedy při vystavení (u QR převodu `sale_at` při spuštění, kap. 4.2.1) uloží neměnné `sale_at`, `amount`, `porad_cis`, `id_jednotky`, `id_pokl` do `eet_submissions` (kap. 7) a při každém pokusu je jen přečte; změna nastavení firmy (jiná jednotka/pokladna) staré tržby neovlivní. Při opakování se mění jen `uuid_zpravy`, `dat_odesl` a `prvni_zaslani=false` **[ověřeno: EET_popis_rozhrani_v1.2.pdf, kap. 4 Jednoznačný kód tržby]**.
   * **Podpisový certifikát se bere aktuální:** zpráva se podepisuje certifikátem platným **v okamžiku odeslání**, ne v okamžiku vystavení dokladu (po obnově certifikátu se zpožděné tržby podepíšou novým; každý pokus a potvrzení si ukládá snapshot použitého certifikátu, kap. 5.7) **[ověřeno: tamtéž, kap. 3.3]**.
   * **Dosud nezaslané tržby při vypršelém certifikátu:** jsou-li zprávy ve stavu `pending_retry` a certifikát vyprší, UI i e-mail vlastníkovi hlásí kritickou chybu; bez platného certifikátu odesílat nelze (kap. 5.6).
   * `last_error` drží krátký kód chyby (nejvýš 500 znaků). Tělo SOAP, certifikát a heslo se do něj nezapisují. Každý pokus se zapíše jako samostatný řádek `eet_attempts` (kap. 7: čas, trvání, HTTP/SOAP výsledek, kód chyby, `uuid_zpravy`) pro audit a reklamace; samotný záznam `attempts` v `eet_submissions` je jen počítadlo.
5. **Úlohy a tajemství:** Úloha ve frontě dostane UUID dokladu. Eloquent model se do Redisu ukládá jako identifikátor a načte se až ve workeru. Heslo, PEM a obsah `.p12` se do konstruktoru úlohy nepředávají. Worker certifikát otevře až při odeslání.
6. **Měření:** Logují se tři časy: uložení dokladu bez EET (varování nad 1 s), SOAP volání (varování nad 2 s, strop 3 s) a čekání úlohy ve frontě `eet` (varování, když čekání přesáhne naplánovaný odstup). K tomu patří výstraha vlastníkovi z bodu 3.2, když do 48 hodin zbývá méně než 12 hodin.

### 5.2 Oficiální dokumentace a odkazy pro integraci EET 2.0

* **Hlavní rozcestník pro vývojáře (ke stažení XSD, WSDL, certifikáty, manuály):**
  * [Dokumenty ke stažení pro vývojáře – eet.gov.cz](https://eet.gov.cz/cs/pro-vyvojare/dokumenty-ke-stazeni)
* **Kompletní metodické, legislativní a technické materiály:**
  * [Dokumenty a návody k EET 2.0 – eet.gov.cz](https://eet.gov.cz/cs/o-eet/dokumenty-k-eet-2-0)
* **Klíčové technické soubory dostupné na výše uvedených portálech:**
  * `EET_popis_rozhrani_v1.2.pdf` – Formát a struktura údajů o evidované tržbě a popis datového rozhraní.
  * `EET_popis_polozek_datove_zpravy.pdf` – Detailní popis položek datové zprávy s příklady vyplnění.
  * `EETServiceSOAP.wsdl` a `EETXMLSchema.xsd` – Definice SOAP webové služby a XML schématu.
  * `EET_pristupove_provozni_informace_playground_1_2.pdf` & `CAEET_Playground_2026_v1.zip` – Endpointy a testovací certifikáty pro vývojové prostředí **Playground**.
  * `EET_pristupove_provozni_informace_produkce_v1_2.pdf`, `ca_eet-root_prod.pem`, `ca_eet-sub_prod.pem` – Produkční endpointy a certifikáty CA EET.
  * `CAEET_postupy_zadost_certifikat_v2.pdf` a `caeetapi_jwt.zip` – Dokumentace a OpenAPI/JWT definice REST API CA EET v 2.0 pro **automatizovanou obnovu pokladního certifikátu**.
* **Správa evidenčních jednotek a certifikátů:** Portál **MOJE daně / DIS+** (`https://mojedane.gov.cz`; adresa `mojedane.cz` z v2 je překlep/neoficiální) **[ověřeno: eet.gov.cz]**. Bezplatná aplikace **MOJE eet** od Finanční správy slouží jako záložní nástroj při výpadku vlastního řešení (kap. 11.6) **[ověřeno: eet.gov.cz, popis aplikace; podrobnosti nutno projít]**.
* **Poznámka k ověření:** názvy souborů `EET_pristupove_provozni_informace_*` a konkrétní adresy playgroundu/produkce **[neověřeno]**, při revizi se je nepodařilo stáhnout; popis rozhraní v1.2, popis položek datové zprávy a postupy CA EET v2 jsou ověřené. Odkaz `caeetapi_jwt.zip` **[neověřeno]**.

### 5.3 Validace vstupů pro datovou zprávu

Aplikace validuje formát **před** vystavením dokladu (jinak vznikne doklad, který nejde odeslat) a zobrazí chybu už ve formuláři firmy nebo dokladu **[ověřeno: EET_popis_rozhrani_v1.2.pdf, kap. 3.3.3]**:

| Položka | Pravidlo (maska) | Důsledek pro aplikaci |
| --- | --- | --- |
| `eic_popl` | `^CZ[0-9]{8,10}$` (stát CZ + 8–10 číslic) | Maska protokolu dovoluje CZ + 8–10 číslic; ve v1 (jen právnické osoby, **[rozhodnutí autora, OQ-16]**) je EIČ firmy `CZ` + IČO. Shodu s EIČ v certifikátu kontrolovat při nahrání certifikátu |
| `id_jednotky` | `^[1-9][0-9]{0,8}$` | Číslo z DIS+, bez nul na začátku |
| `id_pokl` | `^[0-9a-zA-Z\.,:;/#\-_ ]{1,20}$` | Jen ASCII, ≤ 20 znaků; unikátní v rámci jednotky; **každé fyzické/logické pokladní zařízení má vlastní** (`eet_devices`, kap. 3.2) |
| `porad_cis` | `^[0-9a-zA-Z\.,:;/#\-_ ]{1,25}$` | Číslo dokladu max. 25 znaků, jen povolené znaky (diakritika v prefixu řady zakázána) |
| `dat_trzby` | ISO 8601 s offsetem (`+01:00`/`+02:00`) | Server čas, lokální zóna `Europe/Prague`; offset se vyhodnotí v okamžiku tržby (DST) |
| `celk_trzba` | `^((0\|-?[1-9]\d{0,7})\.\d\d\|-0\.(0[1-9]\|[1-9]\d))$` | Dvě desetinná místa, tečka, žádné vedoucí nuly, **v absolutní hodnotě < 100 mil. Kč**; „-0.00“ je zakázáno |
| Všechny hodnoty | ASCII 9, 10, 13, 32–126 | Žádná diakritika v hodnotách poslaných do EET |

Zpráva nesmí přesáhnout 12 kB. Protože do zprávy jdou jen uvedené položky (bez rozpisu položek dokladu), limit nehrozí; hlídá ho test.

### 5.4 Chyby a varování: klasifikace a reakce

Odpověď je buď potvrzení (podepsané; obsahuje POK), nebo chybová zpráva (nepodepsaná), případně HTTP/TLS/timeout selhání **[ověřeno: tamtéž, kap. 3.4, 3.5]**.

| Situace | Příklady | Reakce aplikace |
| --- | --- | --- |
| Úspěch | potvrzení s `pok` | `sent`; uložit POK jen z odpovědi s ověřeným podpisem; zkontrolovat, že `test` není `true` v produkci |
| Dočasná chyba | timeout, TLS/DNS, HTTP 5xx, **kód -1** („Docasna technicka chyba zpracovani“) | `pending_retry` s odstupem; stejná tržba, nový `uuid_zpravy` |
| Trvalá chyba formátu/podpisu | **kód 2** (kódování), **3** (XSD), **4** (neplatný podpis), **6** (EIČ), **7** (příliš velká) | **Neopakovat** stejnou zprávu: chyba je v aplikaci nebo certifikátu; stav `failed` + okamžitá výstraha vlastníkovi i provozu; řešení opravou (např. obnova certifikátu), pak ruční doposlání |
| Nezařazená chyba | **kód 8** (technická chyba nebo chyba dat) | Omezený počet opakování, pak `failed` a výstraha |
| Ověřovací mód | **kód 0** (úspěšné zpracování v ověřovacím módu) | Používat jen pro test připojení, nikdy ne pro ostrou tržbu |
| Varování (propustné chyby) | **1** EIČ neodpovídá certifikátu, **4** čas tržby novější než přijetí zprávy, **5** čas výrazně v minulosti, **6** formát `id_jednotky`, 2, 7 | Uložit a zobrazit vlastníkovi; kód 4 signalizuje rozjeté hodiny (kap. 2.5), kód 1 chybné nastavení EIČ |

Varování se ukládají (`eet_attempts.warnings`), vlastník je vidí u dokladu; opakující se varování 4 nebo 5 spouští provozní alert.

### 5.5 Testování, ověřovací mód a uvedení do provozu

* **Prostředí:** (1) lokální mock EET (vlastní SOAP stub se scénáři úspěch/-1/3/4/timeout/pomalá odpověď), (2) **Playground** Finanční správy s testovacími certifikáty (ve vývoji, kap. 2.5), (3) **produkce v ověřovacím módu** (`overeni=true`) jako test připojení a canary, (4) produkce.
* **Ověřovací mód jako canary:** plánovač jednou za 15 minut (mimo provozní špičku frekvenčně nižší) pošle do ostré produkce zprávu s `overeni=true`; selhání (TLS, certifikát, hodiny, změna rozhraní) se zachytí dřív, než pokladna odmítne doklad. Nezapisuje se do DB tržeb a nepočítá se jako tržba **[ověřeno: popis ověřovacího módu v rozhraní v1.2; konkrétní doporučenou frekvenci doplnit po konzultaci s FS, aby se nepovažovala za zátěž]**. Při více certifikátech běží canary za každý aktivní certifikát zvlášť (u více zařízení s jedním certifikátem stačí jedno volání) a rozkládá se v čase.
* **Kontrakt:** každá odesílaná zpráva se v testech validuje proti `EETXMLSchema.xsd` a podpis se ověří referenčním testovacím certifikátem; golden soubory zpráv jsou ve verzi.
* **Go-live checklist:** produkční certifikát nahrán a ověřen volání v ověřovacím módu; shoda EIČ certifikátu; NTP; výstrahy funkční (testovací alert); runbooky R1–R5 (kap. 11.7) zkoušeny; pilotní firma v lednu 2027 před 1. 2. 2027; denní porovnání počtu doklad × evidovaných tržeb (kap. 11.4).

### 5.6 Hraniční situace a provozní režimy

* **Výpadek Finanční správy / internetu:** doklad se vystaví, EET jde do `pending_retry` a odesílá se bezodkladně po odpadnutí příčiny, nejpozději do **48 hodin od uskutečnění tržby**; průběžná výstraha vlastníkovi při zbývajících < 12 h (zachováno z v2). Zákon § 20 **[ověřeno]**.
* **Výpadek vlastní aplikace (server, Redis, DB):** pokladna nemůže vystavit doklad. Záložní postup (kap. 11.6): ruční doklad z předtištěné řady + dodatečné zadání, případně bezplatná aplikace **MOJE eet**; lhůta 48 hodin se počítá od tržby, ne od obnovy serveru **[OQ-8]**. Dodatečně zadané doklady mají `is_late_entry` a skutečný `dat_trzby`; číselná řada ručních dokladů je oddělená, aby nekolidovala (kap. 11.6).
* **Nedostupný certifikát nebo vypršel:** tržby se řadí do `pending_retry`; obnova certifikátu (REST API CA EET nebo DIS+) má prioritu; zpoždění se zveřejní vlastníkovi; po 48 h od tržby hrozí překročení lhůty (výstraha 12 h předem, kap. 3.2).
* **Kontaktní QR platba:** EET se odesílá při prvním zobrazení QR (kap. 4.2.1). Doklady v `awaiting_trigger` nejsou součástí 48h lhůty, ale denní přehled hlídá ty, které se nezobrazily; zobrazení po dnech posouvá `dat_trzby` (riziko R-QR-1 až R-QR-4).
* **Reklamace / opravný doklad:** viz 4.3 (záporná tržba, `dat_trzby` = okamžik vrácení). Reklamace, která nevrací peníze (výměna), tržbu nemění.
* **Rozjeté hodiny serveru:** monitor odchylky NTP (kap. 11.2) a varování FS kódu 4/5 jsou alarm; `dat_trzby` se nikdy neopravuje zpětně.
* **Duplicitní odeslání / souběh workerů:** řeší atomické převzetí řádku (v2) a idempotence tržby podle šestice položek (výše): i při dvojím odeslání je pro FS jedna tržba.
* **Provozovatel není poplatník EET (výjimka):** `eet_enabled=false` + `eet_exempt_reason` (kap. 3.2); doklady dostanou `eet_submissions.status = 'not_applicable'`.
* **Pověření (`eic_poverujiciho`, `povereni_vice_popl`):** mimo rozsah v1 (jeden poplatník = jedna firma = jeden EIČ).

### 5.7 Certifikát použitý při registraci tržby, výměna a opakované odeslání (upřesnění autora)

Cíl: u každé tržby jde zpětně prokázat, **kterým pokladním certifikátem** byla zaregistrována, a to i po výměně nebo vypršení certifikátu a po vyčištění pokusů.

* **Co se eviduje (neměnně):** při potvrzení tržby (`sent`) se do `eet_submissions` zapíše odkaz na certifikát (`registered_certificate_id`, FK) a jeho **otisk** (`registered_cert_fingerprint_sha256`), **sériové číslo** (`registered_cert_serial`), **platnost v době odeslání** (`registered_cert_valid_from/to`) a okamžik podpisu (`registered_signed_at`); dále odkaz na potvrzený pokus (`registered_attempt_id`). Kopie hodnot je záměrná: i kdyby se řádek certifikátu někdy zneplatnil nebo se z něj odstranil materiál, tržba zůstane popsaná. Zápis je jednorázový (trigger odmítne pozdější změnu).
* **Snapshot u každého pokusu:** `eet_attempts` nese stejné údaje (kap. 7) pro každý podepsaný pokus, včetně neúspěšných a s neznámým výsledkem. Detail tržby tak ukáže celý průběh: například „pokus 1 certifikátem A (timeout), pokus 2 certifikátem B (potvrzeno)“. Potvrzený pokus se uchovává 10 let jako součást tržby (kap. 12.3), ostatní 12 měsíců.
* **Ověření před podpisem:** worker načte řádek certifikátu zařízení, zkontroluje `status = 'active'`, prostředí (`production`) a že **aktuální čas leží v `valid_from`–`expires_at`** (podle uložených metadat i podle parsovaného certifikátu). Při nesouladu (vypršel, `revoked`, jiný EIČ) pokus **neodesílá**, tržba zůstane `pending_retry` a vznikne výstraha P1 (kap. 5.6, R3). Snapshot se zapíše až při skutečném podpisu.
* **Zobrazení:** v detailu dokladu (panel EET) vlastník vidí stav, POK, čas, zařízení, jednotku a **štítek, sériové číslo, krátký otisk a platnost použitého certifikátu** a přehled pokusů; pokladní vidí jen stav a POK (matice práv, kap. 3.1; materiál certifikátu nikdo). Totéž je v auditu: událost `eet.confirmed` nese `certificate_id`, sériové číslo, krátký otisk a `attempt_id`. Na účtence ani v PDF se certifikát neuvádí (není náležitostí dokladu).
* **Export:** do evidenčního exportu Money S3 jde sériové číslo jako `EET/CertEET` (kap. 8). Data se berou ze snapshotu v `eet_submissions`, ne z řádku certifikátu.
* **Výměna (obnova) certifikátu:** nový certifikát se nahraje nebo vznikne obnovou přes REST API CA EET, **ověří se zkušebním voláním** (`overeni=true`) a teprve potom se v transakci přepne `eet_devices.eet_certificate_id` (audit `eet_device.changed`, `certificate.replaced`); starému se nastaví `status = 'replaced'` a `replaced_by_id`. Již potvrzené tržby se nemění (mají vlastní snapshot). Čekající tržby (`pending_retry`) se při dalším pokusu podepíšou **novým** certifikátem zařízení; pokus, který právě běží (`sending`), si ponechá snapshot certifikátu z okamžiku podpisu. Starý certifikát zůstává platný až do vypršení, pokud ho nikdo nezneplatnil v DIS+; nikdy se nepoužije automaticky.
* **Opakované odeslání dřívějším certifikátem (ruční):** vlastník může u tržby ve stavu `pending_retry` nebo `failed` vybrat akci „Odeslat starším certifikátem“, **jen** když: dřívější certifikát je `replaced` (ne `revoked`), jeho `expires_at` je v budoucnosti, patří téže firmě a EIČ, je ze stejného prostředí a nabízí se jen certifikát, který byl dříve přiřazen témuž zařízení. Vyžaduje čerstvé 2FA a povinný důvod (volný text); akce zapíše `eet.resend_with_certificate` (původní a použitý certifikát, důvod, uživatel). Tržba se odešle se **stejnou šesticí identity** (kap. 5.1) a výsledek se zapíše jako běžný pokus; `registered_*` pak ukazuje certifikát potvrzeného pokusu. Zneplatněný (`revoked`) ani vypršený certifikát se nenabídne nikdy (kompromitace: runbook R5).
* **Nejasný výsledek a dva certifikáty:** když pokus certifikátem A skončí timeoutem (nevíme, zda FS zprávu přijala) a opakování proběhne po výměně certifikátem B, je podle identity tržby (šestice bez certifikátu) pro FS jedna tržba **[ověřeno: popis rozhraní, kap. 4]**; zda FS u opakování jiným certifikátem téhož EIČ vrátí bez varování totéž potvrzení, je **[neověřeno: ověřit na Playgroundu]**. `registered_*` proto vždy popisuje pokus, jehož potvrzení máme (podpis odpovědi ověřen), a UI u takové tržby zobrazí poznámku „dřívější pokus jiným certifikátem s neznámým výsledkem“ (z `eet_attempts`).
* **Životní cyklus a retence:** metadata certifikátu (sériové číslo, otisk, platnost) se uchovávají nejméně 10 let jako součást dokladové stopy; šifrovaný materiál a heslo se po `expires_at + 30 dní` (a nejdříve po vyřízení všech čekajících tržeb zařízení) **smažou** (`material_purged_at`, audit `certificate.material_purged`), řádek zůstává. Zálohy materiál drží do rotace záloh (kap. 11.5).
* **Testy:** viz kap. 13.1 (snapshot, neměnnost, výměna za běhu, ruční odeslání starším certifikátem, vypršený a zneplatněný certifikát, export `CertEET`).

---

## 6. Výstupy: PDF, E-mail a Bluetooth tisk na iPhone / iPad

### 6.1 PDF a odeslání e-mailem

* **[rozhodnutí autora, OQ-15]** PDF je **odvozený pohled**, ne archivovaný dokument. Generuje se (znovu) při potřebě, vždy z neměnného záznamu `documents.render_data` a ze šablony ve verzi uložené u dokladu (kap. 6.3). Krátkodobá cache (`documents.pdf_path`, např. 30 dní od posledního použití, nezálohuje se) jen šetří opakované renderování při tisku a e-mailu. Desetiletá archivace se týká datového záznamu, ne souboru PDF.
* Odeslání běží ve frontě `mail` (`SendDocumentEmailJob`). Úloha načte doklad podle UUID a příjemce vezme z `customer_email` uloženého na dokladu. Adresu z požadavku po vystavení už nepřepisuje. PDF se nestahuje anonymním trvalým odkazem; stažení jde stejným autorizovaným kontrolerem jako XML export.
* Zabezpečení doručitelnosti: doména odesílatele má DNS záznamy **SPF, DKIM a DMARC**. SMTP spojení na relay je šifrované a údaje k němu jsou v tajemstvích kontejneru, ne v obrazu.
* Limity odeslání jsou v bodě 3.1.
* **Obsah dokladu:** účtenka/doklad obsahuje u plátce náležitosti zjednodušeného daňového dokladu (identifikace dodavatele a DIČ, evidenční číslo dokladu, rozsah plnění, datum vystavení a DUZP, celková částka, u více sazeb rozpis; sazba nebo výše daně) a u neplátce text „Neplátce DPH“ (v2). Na doklad se **netiskne** POK ani EET kódy (zákon to nevyžaduje, kap. 1), ale `porad_cis` EET = číslo dokladu, takže je zákazník může dohledat. Patička obsahuje stručnou informaci o zpracování osobních údajů a odkaz (kap. 12.4) jen pokud se na dokladu osobní údaje zákazníka vyskytují.
* **E-mail:** odesílá se z domény provozovatele s SPF/DKIM/DMARC (v2); doručení se sleduje (bounce/complaint zpětná vazba od SMTP relay); při opakovaném trvalém bounce se adresa na dokladu neopravuje (doklad je neměnný), ale zobrazí se pokladnímu stav „nedoručeno“ a nabídne se tisk. Odeslání e-mailu zákazníkovi za účelem doručení dokladu nevyžaduje marketingový souhlas; žádný marketing (kap. 12). V1 posílá PDF jako přílohu (v2, žádný trvalý anonymní odkaz); velikost přílohy se drží pod limity SMTP (kap. 2.4).
* **Archivní balíček na vyžádání:** pro kontrolu nebo reklamaci aplikace umí pro doklad vyrobit balíček: `render_data` (JSON), znovu vykreslené PDF, verzi šablony a záznam o ověření (kap. 6.3). PDF/A není vyžadováno; požadavek na formu uchovávaných elektronických dokladů ověřit s účetním **[neověřeno]**.

### 6.2 Bluetooth tisk z iPhone / iPad (58 mm / 80 mm)

Protože Safari na iOS/iPadOS nepodporuje Web Bluetooth API, aplikace kombinuje dvě strategie:

1. **Univerzální cesta (Safari na každém iPhone/iPadu):**
   * Backend vygeneruje (nebo z krátkodobé cache vrátí) úzké tiskové PDF s přesnou šířkou `58mm` (výchozí) nebo `80mm` a dynamickou výškou, optimalizované pro černobílý termotisk, do 400 KB.
   * Frontend využije `Web Share API` (`navigator.share`) pro předání PDF jedním klepnutím do tiskové aplikace výrobce tiskárny nebo přes AirPrint.
   * **Technické podmínky Web Share na iOS/iPadOS:** funguje jen na HTTPS, jen z přímé uživatelské akce (klepnutí) a sdílení souborů vyžaduje předchozí `navigator.canShare({ files })` s `File` typu `application/pdf` **[ověřeno: MDN Navigator.share, caniuse; Web Share je v Safari od iOS 12.2, sdílení souborů pozdější (iOS 15+); přesná minimální verze neověřena, ověřit na zařízeních]**. Safari zruší „transient activation“ po delší asynchronní prodlevě, proto se PDF stáhne do paměti (`Blob`/`File`) **dřív**, než uživatel klepne na „Sdílet“ (tlačítko je neaktivní, dokud není PDF připravené), a `navigator.share` se volá bez předchozího dlouhého `await` **[ověřeno částečně: chování WebKitu; ověřit na reálných zařízeních]**. Aplikace nemůže být cílem sdílení (Web Share Target na iOS neexistuje) **[ověřeno: caniuse, MDN]**; jediná cesta je odeslat PDF dál.
   * **Záložní cesty (fallback):** když `canShare` selže nebo uživatel sdílení zruší, nabídne se (1) otevření PDF v novém okně se systémovým tlačítkem Sdílet/Tisk (AirPrint), (2) stažení souboru, (3) e-mail na vlastní adresu. Chyby sdílení se zobrazí srozumitelně (ne „NotAllowedError“) a neblokují vystavení: doklad už existuje.
   * **Tisková šablona:** šířka papíru 58 mm má tisknutelnou plochu zhruba 48 mm a 80 mm zhruba 72 mm (typicky dle výrobce; **[neověřeno: konkrétní tiskárna]**, rozlišení 203 dpi); PDF má `@page` s přesnou šířkou, žádné okraje navíc, černobílý obsah bez šedých výplní (zrnění), minimální velikost písma 8–9 pt, QR kód nejméně 25 mm, a tisková aplikace nesmí PDF přeškálovat („fit to page“ vypnout). Šablona se testuje na reálné tiskárně každého podporovaného modelu; **výchozí předpoklad k otevřené otázce OQ-10:** jeden model Bluetooth tiskárny 58 mm, který určí autor, tisk přes Web Share/AirPrint a ESC/POS až později. Maximální počet dokladů v jedné frontě tisku není řešen (každý doklad = jedno sdílení).
2. **Přímý ESC/POS tisk (volitelné rozšíření):**
   * Generování surových ESC/POS příkazů (kódování CP852 / Windows-1250 nebo rasterizace) s odesláním přes iOS prohlížeč s podporou Web Bluetooth (**Bluefy**) nebo přes URL schéma konkrétní tiskové aplikace (např. Star PassPRNT, Epson ePOS).
   * Samotná pokladna ve Safari Web Bluetooth nepoužívá. `Permissions-Policy` proto bluetooth v prohlížeči vypíná; volitelná cesta jde přes jinou aplikaci.

### 6.3 Verzované šablony a ověření determinismu (rozhodnutí autora, OQ-15)

* **Zdroj pravdy:** `documents`, `document_items` a `render_data` (JSON se `schema_version`) jsou po vystavení neměnné (kap. 7) a drží se po dobu retence dokladu (10 let, kap. 12.3). `render_data` neobsahuje e-mail odběratele (ten se maže dřív, kap. 12.3).
* **Renderer jako čistá funkce:** `render(render_data, template_version) → PDF`. Nesmí číst aktuální stav firmy (název, adresu, logo, patičku, šířku tisku), nesmí používat aktuální čas ani lokální konfiguraci; vše potřebné je v záznamu. Datum a čas v PDF se berou z `issued_at`, ne z `now()`.
* **Aktiva podle hashe:** logo se ukládá do neměnné tabulky `company_assets` (SHA-256, obsah); doklad odkazuje na hash, takže pozdější změna loga staré doklady nezmění. Aktivum se nemaže, dokud na něj odkazuje doklad v retenční lhůtě. Fonty a CSS jsou součástí repozitáře a verze šablony.
* **Verze šablony:** `resources/pdf/templates/<verze>/` jsou **neměnné adresáře**. Změna vzhledu nebo textu vytvoří novou verzi; stará se po prvním ostrém použití zmrazí a upravuje se jen bezpečnostní oprava bez vlivu na vzhled (s regresním testem). Verze se zapíše do `documents.pdf_template_version` při vystavení a PDF se vždy vykresluje touto verzí. Zdrojové adresáře šablon se uchovávají aspoň 10 let od posledního dokladu, který je používá.
* **Determinismus:** metadata PDF (datum vytvoření, producent, identifikátor) se pevně odvozují z `issued_at` a verze; cílem je shodný výstup bajt po bajtu **[neověřeno: zda DomPDF umožní plně deterministický výstup; ověřit prototypem. Pokud ne, porovnává se hash extrahovaného textu a rastru při pevném DPI]**. Verze DomPDF, PHP a fontů je pevně daná lockfilem a obrazem; změna je „upgrade rendereru“ s povinným regresním testem všech zmrazených verzí.
* **Záznam o ověření (tři vrstvy):**
  1. **CI regrese:** sada referenčních `render_data` (neplátce, plátce s více sazbami, sleva, storno, QR, dlouhé názvy, diakritika, 58 mm a 80 mm) s očekávaným výstupem (hash). Běží při každé změně v `resources/pdf/`, při změně verze DomPDF, fontů, PHP a obrazu. Každý běh zapíše verifikační záznam (JSON: verze šablony, verze rendereru, hash fontů a referenčních vstupů, výsledek, git SHA, čas, odkaz na běh CI) do repozitáře (`docs/pdf-verification/`) a do tabulky `pdf_template_versions` (`verified_at`, `renderer_package`, `fixtures_sha256`, `status`: `active` | `frozen` | `retired`).
  2. **Otisk při vystavení:** při vystavení se PDF vyrenderuje poprvé (pro tisk nebo e-mail) a `documents.pdf_first_hash` uloží jeho normalizovaný otisk (hash PDF, případně hash extrahovaného textu).
  3. **Namátková kontrola reálných dokladů:** čtvrtletně a po každém upgradu rendereru se znovu vykreslí vzorek (např. 50 dokladů z různých období a verzí) a porovná s `pdf_first_hash`; výsledek se zapíše do auditu jako `pdf.verification`. Odchylka je výstraha P2 a doklad se označí `render_mismatch` (příznak v auditu, nikoli změna dokladu).
* **Právní riziko (uzavřeno autorem, riziko zůstává) [neověřeno]:** není ověřeno, že kontrola nebo zákon o DPH přijme znovu vykreslené PDF jako uchovaný doklad (ustanovení o elektronických dokladech požadují věrohodnost původu, neporušenost obsahu a čitelnost po celou dobu archivace). Zákazník má originál z e-mailu, ale u prodejce zůstává jen datový záznam. Zmírnění: neměnná data, otisk prvního vykreslení, deterministická šablona, archivní balíček na vyžádání. Doporučení: potvrdit s účetním nebo daňovým poradcem před ostrým provozem.
* **Pojistka:** volitelný příznak firmy `archive_pdf` (výchozí vypnuto) uloží při vystavení i originální PDF jako archiv na 10 let (při malém PDF 30–60 KB ≈ 22–44 GB za 10 let při 200 dokladech denně). Zapne se bez změny datového modelu, kdyby poradce archiv PDF vyžadoval.

---

## 7. Návrh databázového schématu (všechna ID jako UUID)

Všechny primární klíče (`id`) a cizí klíče (`*_id`) jsou typu **`uuid`** (nativní 16 B na MariaDB ≥ 10.7 s driverem `mariadb`, jinak `char(36)`; generováno jako UUIDv7 v Laravelu 12+, kap. 2.3). Schéma je plně kompatibilní s **MariaDB** i **SQLite**. Šifrované atributy (`encrypted` cast) jsou na modelu skryté (`$hidden`), aby je `toArray` / Inertia neposlaly dešifrované do prohlížeče.

### `users`
* `id` (`uuid`, PK), `name`, `email` (unique), `password` (Argon2id), `two_factor_secret` (encrypted, nullable, hidden), `two_factor_recovery_codes` (encrypted, nullable, hidden), `two_factor_confirmed_at` (nullable), `remember_token` (hidden), `locale` (default `cs`), `disabled_at` (nullable; zrušený účet se deaktivuje, nemaže, kap. 12.3), `password_changed_at` (nullable), `timestamps`

### `companies`
* `id` (`uuid`, PK)
* `name` (obchodní firma právnické osoby), `ico` (`string`, 8, **unique**, kontrolní součet modulo 11), `legal_form_code` (`string`, 3, nullable; jen právnické osoby, kódy 100–108 se odmítají, **[rozhodnutí autora, OQ-16]**), `dic` (nullable), `is_vat_payer` (boolean), `vat_status_valid_from` (date, nullable), `archived_at` (nullable; firma s doklady se neruší, jen archivuje, kap. 12.3)
* `scope_acknowledged_at` (datetime, nullable), `scope_acknowledged_by` (`uuid`, nullable; potvrzení rozsahu v1, kap. 4.1)
* `street`, `city`, `zip`, `registry_note`
* `bank_account`, `iban` (nullable)
* `print_width` (`string`: `'58mm'` | `'80mm'`, default `'58mm'`)
* `money_settings` (`json`, nullable: kód pokladny, řada a členění v Money S3, mapování sazeb DPH, způsob rozpisu `by_rate`/`items`, kap. 8)
* `cash_rounding_enabled` (boolean, default **true**; hotovostní zaokrouhlení na celé koruny, kap. 4.1, **[rozhodnutí autora, OQ-5]**)
* `eet_enabled` (boolean), `eet_exempt_reason` (string, nullable), `eet_eic` (nullable, `CZ` + IČO, hidden pro pokladní), `eet_qr_trigger` (`string`: `'qr_presented'` default | `'payment_confirmed'` | `'issue'`; kap. 4.2.1)
* `ares_source` (`string`: `'ares'` | `'manual'`), `ares_fetched_at` (datetime, nullable), `ares_record_updated_at` (date, nullable; `datumAktualizace` z ARES, kap. 3.3)
* `timestamps`
* Číselné řady, evidenční jednotky, zařízení a certifikáty už nejsou sloupce firmy, ale samostatné tabulky níže **[rozhodnutí autora, OQ-6]**.
* Do Inertia se z firmy skládá jen potřebný objekt (název, režim DPH, příznak EET, příznak že certifikát existuje, datum expirace nejbližšího certifikátu). Select certifikát a heslo nenačítá.

### `eet_units` *(evidenční jednotky)*
* `id` (`uuid`, PK), `company_id` (`uuid`, FK), `id_jednotky` (`string`, maska `^[1-9][0-9]{0,8}$`), `name` (`string`; popis provozovny), `is_active` (boolean), `timestamps`
* *Indexy:* `UNIQUE(company_id, id_jednotky)`. `id_jednotky` se po prvním použití nemění a jednotka se nemaže.

### `eet_certificates` *(pokladní certifikáty)*
* `id` (`uuid`, PK), `company_id` (`uuid`, FK), `label` (`string`)
* `certificate_encrypted` (longText, cast `encrypted`, hidden), `password_encrypted` (text, cast `encrypted`, hidden)
* `serial` (`string`), `fingerprint_sha256` (`string`, 64), `subject_eic` (`string`; musí odpovídat `companies.eet_eic`)
* `valid_from` (datetime UTC; `notBefore`), `expires_at` (datetime UTC; `notAfter`), `environment` (`'production'` | `'playground'`)
* `status` (`string`: `'active'` | `'expired'` | `'revoked'` | `'replaced'`), `replaced_by_id` (`uuid`, nullable), `revoked_at` (datetime, nullable), `material_purged_at` (datetime, nullable; kdy byl smazán šifrovaný materiál a heslo, kap. 5.7), `uploaded_by` (`uuid`), `timestamps`
* **Neměnnost [upřesnění autora]:** `serial`, `fingerprint_sha256`, `subject_eic`, `valid_from`, `expires_at` a `environment` se po nahrání nemění (model i `BEFORE UPDATE` trigger); mění se jen `status`, `replaced_by_id`, `revoked_at` a `material_purged_at`. Řádek certifikátu se **nemaže** (aplikační účet nemá `DELETE`), protože na něj odkazují tržby po dobu 10 let.
* *Indexy:* `UNIQUE(company_id, fingerprint_sha256)`, `UNIQUE(company_id, serial)`, `INDEX(company_id, expires_at)`

### `eet_devices` *(pokladní zařízení)*
* `id` (`uuid`, PK), `company_id` (`uuid`, FK), `eet_unit_id` (`uuid`, FK), `id_pokl` (`string`, maska `^[0-9a-zA-Z\.,:;/#\-_ ]{1,20}$`), `name` (`string`; např. „Pokladna 1 – iPad“)
* `eet_certificate_id` (`uuid`, FK nullable; přiřazený certifikát, jeden certifikát může mít více zařízení), `money_place_code` (`string`, ≤ 10, nullable; zkratka prodejního místa EET v Money S3 pro evidenční export, kap. 8), `is_active` (boolean), `timestamps`
* *Indexy:* `UNIQUE(eet_unit_id, id_pokl)`, `INDEX(company_id, is_active)`. `id_pokl` se po prvním použití nemění a zařízení se nemaže.

### `document_series` *(číselné řady)*
* `id` (`uuid`, PK), `company_id` (`uuid`, FK), `eet_device_id` (`uuid`, FK nullable; řady firmy bez EET nebo záložní řady zařízení nemají)
* `kind` (`string`: `'cash'` | `'transfer'` | `'manual_backup'`), `prefix` (`string`, `A–Z0–9`, obsahuje rok, kap. 3.2), `next_number` (unsignedInteger), `is_active` (boolean), `timestamps`
* *Indexy:* `UNIQUE(company_id, prefix)`, `INDEX(eet_device_id, kind, is_active)`. Zámek při vystavení je na řádku řady (`lockForUpdate`, kap. 2.3).

### `company_user` (pivot)
* `id` (`uuid`, PK), `company_id` (`uuid`, FK), `user_id` (`uuid`, FK), `role` (`string`: `'owner'` | `'cashier'`), `timestamps`
* *Indexy:* `UNIQUE(company_id, user_id)`, `INDEX(user_id)`

### `documents`
* `id` (`uuid`, PK), `company_id` (`uuid`, FK), `user_id` (`uuid`, FK)
* `document_number` (`string`), `series_id` (`uuid`, FK -> `document_series.id`), `eet_device_id` (`uuid`, FK nullable -> `eet_devices.id`; prázdné jen u firmy bez EET)
* `idempotency_key` (`string`)
* `type` (`string`: `'cash_receipt'` | `'invoice_transfer'` | `'storno'`)
* `storno_of_document_id` (`uuid`, FK nullable -> `documents.id`)
* `payment_method` (`string`: `'cash'` | `'bank_transfer'`; karty a smíšené platby ve v1 nejsou, **[rozhodnutí autora, OQ-2]**)
* `is_contact_payment` (boolean)
* `payment_status` (`string`: `'awaiting'` | `'paid'` | `'cancelled'`, u hotovosti `'paid'`), `paid_at` (datetime, nullable)
* `document_kind` (`string`: `'simplified'` | `'standard'` | `'non_vat'`; důsledek limitu 10 000 Kč a režimu DPH)
* `currency` (`string`, default `'CZK'`), `rounding_amount` (`decimal(12,2)`, default 0; hotovostní zaokrouhlení na celé koruny mimo základ a DPH, kap. 4.1; **u `bank_transfer` vždy 0**), `amount_due` (`decimal(12,2)`; částka k úhradě = `total_amount + rounding_amount`, podklad pro `celk_trzba`), `cash_rounding_applied` (boolean; zda se u dokladu zaokrouhlovalo, snapshot nastavení v době vystavení)
* `refund_method` (`string`, nullable; jen u storna: `'cash'` (jen u storna hotovostního dokladu) | `'bank'` | `'none'` pro storno nezaplaceného QR dokladu)
* `qr_first_presented_at` (datetime, nullable), `qr_first_presented_by` (`uuid`, nullable), `qr_first_presented_channel` (`string`, nullable), `qr_presented_count` (unsignedInteger, default 0), `qr_last_presented_at` (datetime, nullable)
* `render_data` (`json`/`longText`; neměnný záznam pro vykreslení PDF, kap. 6.3), `render_data_schema` (unsignedSmallInteger), `render_data_sha256` (`string`, 64)
* `pdf_template_version` (`string`; verze šablony použitá při vystavení a při každém dalším vykreslení)
* `pdf_first_hash` (`string`, nullable; otisk prvního vykreslení pro ověření determinismu, kap. 6.3)
* `is_late_entry` (boolean; doklad zadaný dodatečně po výpadku, kap. 11.6)
* `supplier_snapshot` (`json` – neměnný otisk údajů firmy v době vystavení vč. `is_vat_payer`)
* `issued_at` (datetime), `duzp` (date, nullable)
* `customer_name`, `customer_ico`, `customer_dic`, `customer_address`, `customer_email` (nullable)
* `total_without_vat` (`decimal(12,2)`), `total_vat` (`decimal(12,2)`), `total_amount` (`decimal(12,2)`; vč. DPH před hotovostním zaokrouhlením)
* `variable_symbol` (nullable), `spayd_string` (text, nullable)
* `pdf_path` (`string`, nullable – **jen cache** vykresleného PDF na privátním disku, nezálohuje se, mazání po 30 dnech nepoužití)
* `money_s3_export_id` (`uuid`, FK nullable -> `money_s3_exports.id`), `exported_at` (datetime, nullable)
* `timestamps`
* *Indexy:* `UNIQUE(company_id, document_number)`, `UNIQUE(company_id, idempotency_key)`, `UNIQUE(storno_of_document_id)` (ve v1 jen plné storno, **[rozhodnutí autora, OQ-4]**), `INDEX(company_id, exported_at)`, `INDEX(company_id, issued_at)`, `INDEX(company_id, payment_status)`
* **Kontrolní omezení (`CHECK`, MariaDB 10.2+) k zaokrouhlení [upřesnění autora: jen hotovost]:** `amount_due = total_amount + rounding_amount`; `cash_rounding_applied = 0 OR payment_method = 'cash'`; `cash_rounding_applied = 1 OR rounding_amount = 0`; `cash_rounding_applied = 0 OR amount_due = ROUND(amount_due, 0)`; `ABS(rounding_amount) < 1`. Platba převodem tak nemůže nést zaokrouhlení ani omylem v aplikaci. Pravidlo `refund_method = 'cash'` jen u storna hotovostního dokladu se hlídá v aplikaci (potřebuje původní doklad).
* **Neměnnost na úrovni databáze (obrana v hloubce):** aplikační DB uživatel nemá oprávnění `DELETE` na `documents`, `document_items`, `eet_submissions` a `eet_certificates`; Eloquent modely v události `updating` odmítnou změnu sloupců mimo pevný seznam (stav exportu, cache PDF, stav platby, údaje o prezentaci QR); `render_data` a `pdf_template_version` se po vystavení nemění; případně `BEFORE UPDATE/DELETE` trigger. Oprávnění pro migrace jsou oddělená (kap. 10.4). Retenční mazání (kap. 12.3) běží pod samostatným účtem.

### `document_items`
* `id` (`uuid`, PK), `document_id` (`uuid`, FK -> `documents.id`)
* `position` (unsignedSmallInteger), `name` (`string`), `quantity` (`decimal(10,3)`), `unit` (`string`), `is_discount` (boolean; sleva = záporná položka, kap. 4.1)
* `unit_price` (`decimal(12,2)`), `vat_rate` (`decimal(5,2)`, u neplátce `0.00`)
* `total_without_vat` (`decimal(12,2)`), `total_vat` (`decimal(12,2)`), `total_with_vat` (`decimal(12,2)`)

### `eet_submissions`
* `id` (`uuid`, PK), `company_id` (`uuid`, FK; doplněno oproti v2: izolace firem a indexy bez joinu na `documents`), `document_id` (`uuid`, FK -> `documents.id`, unique)
* **Neměnná data tržby (při vystavení; z nich se skládá každá zpráva):** `eic` (string), `id_jednotky`, `id_pokl`, `porad_cis` (string ≤ 25), `sale_at` (datetime, UTC; `dat_trzby` se z něj složí s offsetem `Europe/Prague`), `amount` (`decimal(12,2)` = `documents.amount_due`, záporná u storna), `environment` (`'production'` | `'playground'`), `deadline_at` (`sale_at` + 48 h). U kontaktní QR platby jsou `sale_at` a `deadline_at` do spuštění prázdné (`NULL`) a vyplní se atomicky při prvním zobrazení QR (kap. 4.2.1)
* `status` (`string`: `'awaiting_trigger'` | `'sent'` | `'pending_retry'` | `'sending'` | `'failed'` | `'voided'` | `'not_applicable'`), `trigger` (`string`: `'issue'` | `'qr_presented'` | `'payment_confirmed'`), `triggered_at` (datetime, nullable), `triggered_by_user_id` (`uuid`, nullable), `trigger_channel` (`string`, nullable: `'screen'` | `'print'` | `'email'` | `'pdf'`)
* `eet_device_id` (`uuid`, FK)
* **Certifikát, kterým byla tržba registrována [upřesnění autora, kap. 5.7]:** `registered_attempt_id` (`uuid`, FK nullable -> `eet_attempts.id`; potvrzený pokus), `registered_certificate_id` (`uuid`, FK nullable, `RESTRICT` -> `eet_certificates.id`), `registered_cert_serial` (`string`), `registered_cert_fingerprint_sha256` (`string`, 64), `registered_cert_valid_from` / `registered_cert_valid_to` (datetime UTC; platnost certifikátu v době odeslání), `registered_signed_at` (datetime UTC; okamžik podpisu a odeslání potvrzeného pokusu). Všech sedm sloupců se zapíše **jednou**, ve stejné transakci jako `status = 'sent'` a `pok_code`, a pak se nemění (model i `BEFORE UPDATE` trigger, `CHECK (status <> 'sent' OR registered_certificate_id IS NOT NULL)`). U `not_applicable` a `voided` zůstávají prázdné.
* `pok_code` (`string`, nullable), `attempts` (unsignedSmallInteger, default 0), `last_error` (string, nullable, nejvýš 500 znaků, jen kód chyby)
* `next_attempt_at` (datetime, nullable), `sent_at` (datetime, nullable), `timestamps`
* *Indexy:* `INDEX(status, next_attempt_at)`, `INDEX(status, deadline_at)` (alerty před koncem lhůty), `INDEX(company_id, status)`, `INDEX(eet_device_id, status)`

### `eet_attempts`
* `id` (`uuid`, PK), `eet_submission_id` (`uuid`, FK), `company_id` (`uuid`, FK), `eet_certificate_id` (`uuid`, FK, `RESTRICT`; certifikát, kterým byl pokus podepsán), `cert_serial` (`string`), `cert_fingerprint_sha256` (`string`, 64), `cert_valid_from` / `cert_valid_to` (datetime UTC), `signed_at` (datetime UTC) (snapshot certifikátu se zapíše při založení pokusu a nemění), `message_uuid` (`uuid`; `uuid_zpravy`, v4), `first_send` (boolean; `prvni_zaslani`), `started_at`, `duration_ms` (unsignedInteger)
* `outcome` (`string`: `'confirmed'` | `'temporary_error'` | `'permanent_error'` | `'timeout'` | `'network'`), `error_code` (`string`, nullable; např. `-1`, `3`), `warnings` (`json`, nullable; kódy varování), `http_status` (nullable)
* Bez těla zprávy, certifikátu a hesla (snapshot nese jen sériové číslo, otisk a platnost, nikoli materiál). Retence viz kap. 12.3: **potvrzený pokus (`eet_submissions.registered_attempt_id`) se uchovává 10 let** spolu s tržbou, ostatní pokusy 12 měsíců. *Index:* `INDEX(eet_submission_id, started_at)`

### `vat_rates`
* `id` (`uuid`, PK), `code` (`string`), `rate` (`decimal(5,2)`), `valid_from` (date), `valid_to` (date, nullable)

### `company_assets`
* `id` (`uuid`, PK), `company_id` (`uuid`, FK), `kind` (`string`: `'logo'`), `sha256` (`string`, 64, unique v rámci firmy), `mime` (`string`), `content` (blob nebo `path` na privátním disku), `created_at`. Neměnné, nemažou se, dokud na ně odkazuje doklad v retenční lhůtě.

### `pdf_template_versions`
* `version` (`string`, PK), `status` (`string`: `'active'` | `'frozen'` | `'retired'`), `introduced_at` (date), `renderer_package` (`string`; např. verze DomPDF, PHP, fontů), `fixtures_sha256` (`string`), `verified_at` (datetime, nullable), `verification_ref` (`string`; odkaz na běh CI/záznam), `notes` (text)

### `money_s3_exports`
* `id` (`uuid`, PK), `company_id` (`uuid`, FK), `user_id` (`uuid`, FK)
* `export_type` (`string`: `'cash'` | `'transfer'` | `'all'`)
* `documents_count` (unsignedInteger), `file_path` (`string` – cesta na privátním disku)
* `file_sha256` (`string`, 64), `file_size` (unsignedInteger), `period_from` / `period_to` (date, nullable), `generator_version` (`string`; verze exportéru a cílového XSD), `last_downloaded_at` (nullable)
* `created_at` (timestamp)

### `audit_logs`
* `id` (`uuid`, PK), `company_id` (`uuid`, FK nullable), `user_id` (`uuid`, FK nullable)
* `event` (`string`)
* `auditable_type` (`string`, nullable), `auditable_id` (`uuid`, nullable)
* `metadata` (`json`, nullable – bez hesel, certifikátů, IBAN a e-mailu odběratele), `ip_address` (`string`, 45), `user_agent` (text, nullable)
* `created_at` (timestamp)
* *Index:* `INDEX(company_id, created_at)`
* Události, které se zapisují: `user.login`, `user.login_failed`, `company.switched`, `company.updated` (včetně IBAN a daňového režimu), `certificate.updated`, `certificate.upload_failed`, `company.ares_lookup`, `company.created`, `eet_unit.changed`, `eet_device.changed`, `document_series.changed`, `user.role_changed`, `document.storno`, `document.emailed`, `export.created`, `export.downloaded`, `export.reset` (vlastník vrátil export do stavu „neexportováno“, kap. 8), `eet.failed`, `eet.manual_resend`, `eet.confirmed` (metadata: `certificate_id`, sériové číslo, krátký otisk, `attempt_id`; bez materiálu), `eet.resend_with_certificate` (kap. 5.7), `certificate.replaced`, `certificate.revoked`, `certificate.material_purged`, `certificate.renewed`, `user.2fa_disabled`, `user.created`, `user.disabled`, `pdf.regenerated`, `gdpr.request` a `retention.purged`.
* Číst je smí vlastník své firmy. Výpis je stránkovaný přes index `(company_id, created_at)`. Záznamy starší 24 měsíců se mažou.

---

## 8. Dávkový XML export pro Money S3

> **[rozhodnutí autora, OQ-8 a OQ-9]** Export není součástí MVP pro 1. 1. 2027; implementuje se hned po něm (kap. 14, fáze 5), nejpozději před prvním podáním přiznání k DPH za období od 1. 1. 2027 **[neověřeno: příslušné lhůty ověřit s účetním]**. Je to **evidenční export**: doklady z aplikace se do Money S3 pouze **registrují** pro účetnictví a daňové přiznání. Money S3 **neodesílá nic do EET** (jediným odesílatelem je tato aplikace; zajišťuje to příznak `EET/EETOdesl = 2` v každém hotovostním dokladu a nastavení Money níže), **nepárují se platby** (stav úhrady se nepřenáší) a z Money se do aplikace nevrací nic.

* **Cílová verze:** **nejnovější Money S3** v době nasazení exportu; verze programu a použité XSD se zapíšou do `money_s3_exports.generator_version`. Při každé aktualizaci Money se zopakuje zkušební import (viz níže).
* **Účetní mapování (zjednodušené, evidenční):**
  * Hotovost (`cash`) → `<SeznamPokDokl>` / `<PokDokl>` (příjmový pokladní doklad, `Vydej = 0`).
  * Převod/QR (`bank_transfer`) → `<SeznamFaktVyd>` / `<FaktVyd>` (vydaná faktura s variabilním symbolem), **bez stavu úhrady a bez párování**; případné spárování s bankou si dělá účetní v Money sám.
  * **Zjednodušení rozpisu:** pro daňové přiznání stačí základ a daň po sazbách, proto je výchozí volba `money_settings.export_detail = 'by_rate'`: doklad se exportuje jako jeden řádek na sazbu DPH (bez názvů, množství a jednotek položek), což odpadá mapování jednotek, slev a názvů a zmenšuje XML. Volba `'items'` exportuje všechny položky a je to volitelné rozšíření, pokud by účetní položky v Money potřeboval.
  * **Hotovostní zaokrouhlení v Money [ověřeno v XSD: pokladní doklad `PokDokl` ani `FaktVyd` nemá samostatný element zaokrouhlení; `Celkem` je u `PokDokl` „IMPORT: NE“, Money ho počítá ze souhrnu DPH]:** základ a DPH po sazbách se exportují beze změny (součet = `total_amount`) a `rounding_amount` se **nepřenáší jako položka** (položka s 0 % sazbou by zkreslila základ v řádku 0 % přiznání). Zaokrouhlení se uvede v textu dokladu (`Popis`: „Zaokrouhlení −0,40 Kč; přijato 123,00 Kč“) a UI exportu ukáže **souhrn zaokrouhlení za období**, aby účetní zaúčtoval rozdíl v pokladně jedním zápisem. Zda má Money nativní hotovostní zaokrouhlení použitelné při importu, je **[neověřeno: ověřit zkušebním importem a u účetního]**. QR převod (`FaktVyd`) zaokrouhlení nemá nikdy (kap. 4.1).
  * Storno se exportuje jako samostatný záporný doklad stejného typu, bez vazby na původní doklad, ve **svém** období; jeho součty tak v přiznání vyruší původní doklad.
  * Odběratel: u dokladu nad 10 000 Kč údaje odběratele z dokladu; u anonymního zákazníka „sběrný“ záznam (např. „Maloobchodní prodej“); jak se import chová k neznámé firmě, ověřit zkouškou.
* **Spuštění:** HTTP požadavek vlastníka jen zařadí úlohu do fronty `exports` a vrátí stav. Sestavení XML neběží v požadavku pokladny. Limit je 10 exportů na firmu za hodinu. Export se zadává **za období** (měsíc nebo čtvrtletí podle zdaňovacího období plátce) a typ dokladu; jedna firma = jedna agenda Money.
* **Ochrana proti duplicitám v exportu:**
  * Writer čte doklady s `exported_at IS NULL` po dávkách a streamuje na soukromý disk do dočasného souboru.
  * Vybrané řádky dokladů se v transakci zamknou (`lockForUpdate`), nebo se označí podmíněným zápisem `exported_at`, aby je druhý běh už nenašel. Zámek řádku řady s čítačem se při exportu nedrží, takže nová účtenka vzniká i během exportu.
  * Záznam v `money_s3_exports` a nastavení `money_s3_export_id` / `exported_at` se zapíšou až ve chvíli, kdy je soubor celý na disku a dočasné jméno se přejmenuje na cestu v `file_path`. Selhání v půlce dávku vrátí: nezůstanou označené doklady bez souboru ani soubor bez označení.
  * Soubory leží v `storage/app/private/exports/...`. Document root kontejneru je jen `public/`. Stažení jde výhradně autorizovaným kontrolerem (Policy vlastníka dané firmy). Stejné pravidlo platí pro PDF a logo.
* **Příznak „tržba již evidována v EET z aplikace“ a ochrana proti dvojímu EET [upřesnění autora; ověřeno v dokumentaci a XSD Money S3]:**
  * **Zdroje [ověřeno]:** XSD Money S3 ke XML přenosům (`schemas.zip`, money.cz/navod/s3xmlde, soubor z 11/2026; `__Comtypes.xsd`, komplexní typ `EETType`; `__UcDokl.xsd`, `pokDoklType`), vzorové XML ze stejné stránky (`vzorove_xml.zip`), příručka „Modul E-shop konektor“ (příznak pro doklady, které eviduje jiný systém) a návod „Nastavení a používání EET 2.0 v Money S3“ (od verze 26.970).
  * **Element:** `EET/EETOdesl` (`xs:byte`). Hodnoty podle XSD: `0` doklad nepodléhá EET, z Money ho lze dodatečně odeslat; `1` podléhá a odesílá Money; **`2` podléhá EET a odeslání probíhá z jiného systému, z Money nelze doklad odeslat ani stornovat e-tržbu**; `3` nepodléhá EET, z Money nelze odeslat (odeslat může jen externí pokladní zařízení); `4` nepodléhá, interní potřeba. U hotovostních dokladů se tedy používá **`EETOdesl = 2`**. Blok `EET` je přímo v `PokDokl` (import ANO jen pro EET 2.0); u faktury je to jen součást hradícího dokladu (`SeznamUhrad/Uhrada/DokladUhr/EET`, `DruhDokladu` `H` nebo `P`).
  * **Pravidla exportu (generátor je vynucuje a test je hlídá):**
    1. Hotovost se stavem `sent` → `EETOdesl = 2` + údaje o potvrzené tržbě (tabulka níže).
    2. Hotovost `not_applicable` (firma vyňatá z EET) nebo `voided` → `EETOdesl = 3`.
    3. **Hotovostní doklad se nikdy neexportuje bez elementu `EETOdesl`** (výchozí chování Money bez něj není ověřeno a hodnota `0` by dovolila dodatečné odeslání).
    4. Doklady `awaiting_trigger`, `pending_retry`, `sending` a `failed` se **do exportu nezařadí** (zůstanou `exported_at IS NULL`); UI exportu ukáže jejich počet a seznam („čeká na EET“). Vlastník je může po potvrzení exportovat (`export.unsent_override` v auditu) s `EETOdesl = 3` a textem „EET z aplikace neodesláno“; tržbu pak musí dořešit aplikace nebo záložní postup, Money ji nikdy nepošle.
    5. **Faktura (QR převod, `FaktVyd`):** sama není EET doklad, tržbu v Money eviduje až hradící doklad. Export proto **neobsahuje** způsob úhrady „EET převodem“ ani „EET platební brána“ (`ZpusobUhr` 5 a 6, elementy neposílat) ani hradící doklad, takže Money nemá z čeho tržbu vytvořit a odeslat. Údaje o tržbě (POK, `PoradCis`, čas, sériové číslo certifikátu) jdou do `Popis`/poznámky faktury. Volitelný režim `money_settings.fv_eet_mode = 'uhrada'` vloží `SeznamUhrad/Uhrada/DokladUhr` (`DruhDokladu = H`) s blokem `EET` (`EETOdesl = 2`); vznikne tím hradící pohledávka (de facto párování úhrady), proto je **výchozí režim vypnutý** a zapíná se jen po zkušebním importu a se souhlasem účetního.
    6. Storno se exportuje jako samostatný záporný doklad s vlastním blokem `EET` (vlastní `PoradCis`, záporné `Celkem`, `EETOdesl = 2`). Element `Storno` je podle XSD „IMPORT: NE“ a neposílá se; Money navíc u `EETOdesl = 2` storno e-tržby nedovolí, takže se nic nestornuje „na pozadí“.
  * **Obsah bloku `EET` v `PokDokl` (názvy podle `EETType`):**

| Element Money | Zdroj v aplikaci | Poznámka |
| --- | --- | --- |
| `EETOdesl` | stav `eet_submissions` | `2` (`sent`), `3` (bez EET), pravidla výše |
| `ProdMisto` (≤ 10 znaků) | `eet_devices.money_place_code` | Zkratka prodejního místa v Money (seznam Prodejní místa EET); chování při neexistující zkratce **[neověřeno]** |
| `Provozovna` (celé číslo) | `id_jednotky` | |
| `PoklZariz` (≤ 20) | `id_pokl` | |
| `PoradCis` (≤ 25) | `porad_cis` | |
| `DatTrzby`, `CasTrzby` | `sale_at` v zóně `Europe/Prague` | |
| `Castky/Celkem` | `eet_submissions.amount` (u storna záporná) | = `amount_due` |
| `DICPopl` (≤ 20) | `eic` | |
| `UUID` | `uuid_zpravy` potvrzeného pokusu | |
| `DatOdesl`, `CasOdesl` | `started_at` potvrzeného pokusu | |
| `PrvniZasl` | `first_send` potvrzeného pokusu | 1 nebo 0 |
| `FIK` | POK | XSD předepisuje pevnou délku 39 znaků (odpovídá FIK z EET 1.0); formát POK z EET 2.0 se do něj nemusí vejít **[neověřeno]**; při nesouladu se POK uvede jen v `Popis` |
| `CertEET` (≤ 64) | `registered_cert_serial` | Sériové číslo certifikátu, který tržbu registroval (kap. 5.7) |
| `Verze` | `2` | Výchozí hodnota |

  * Neexportují se: `PKP`, `BKP`, `CertPKP`, `Zaklad_*`, `DPH_*`, `Rezim` (jen EET 1.0), `Storno` (import NE) a `VysledekOdesl`.
  * **Nastavení na straně Money S3 (checklist účetního, za každou agendu):**
    1. Aktualizace na verzi 26.970 nebo novější a ověření modulu Evidence tržeb (Licenční manažer).
    2. Pokud firma z Money **žádné** tržby do EET neposílá: podporu EET 2.0 v agendě (Možnosti a nastavení → Nastavení agendy → Evidence tržeb) nechat **vypnutou**. Zda se při vypnuté podpoře údaje `EET` v importu zachovají nebo ignorují, je **[neověřeno]**; nejde-li o zachování, příznak je zbytečný, ale také neškodí.
    3. Pokud je podpora zapnutá (jiné doklady z Money podléhají EET): ve **Výběru dokladů** vyloučit číselné řady a typy dokladů importu z aplikace (vlastní řada importu), ověřit u importovaných dokladů, že tlačítko E-tržba není aktivní a stav ukazuje externí odeslání.
    4. Importované doklady v Money neupravovat (částky ani EET údaje); opravy se dělají storno dokladem z aplikace. Money u dokladu odeslaného z Money úpravu částek blokuje a vyžaduje nejprve storno e-tržby **[ověřeno v návodu pro doklady odeslané z Money; pro `EETOdesl = 2` neověřeno]**.
    5. V S3 Automaticu **nesmí běžet úloha hromadného odesílání neodeslaných tržeb** nad importovanými doklady (hromadné odeslání zpracuje neodeslané tržby ze všech podporovaných seznamů; chování vůči `EETOdesl = 2` ověřit); uživateli, který import provádí, nepřidělovat právo zapnout E-tržbu, storno EET ani hromadné odesílání.
    6. U importu faktur v uživatelské konfiguraci **vypnout automatickou tvorbu hradících dokladů** a nepoužívat způsoby úhrady „EET převodem“ a „EET platební brána“ **[neověřeno: přesné umístění volby v dané verzi]**.
    7. Po každé aktualizaci Money zopakovat zkušební import (viz níže); u dokladů za rok 2026 je ve verzi 26.970 tlačítko E-tržba ve výchozím stavu vypnuté, od 1. 1. 2027 se zapíná podle Výběru dokladů.
  * **Co je ověřeno a co ne:** **ověřeno** (vlastní XSD výrobce a dokumentace): existence a význam `EETOdesl` včetně hodnoty `2`, umístění bloku `EET` v `PokDokl`, názvy elementů, `Storno` jen pro export, `Zaklad_*` a `PKP` jen EET 1.0. **Neověřeno:** skutečné chování importu verze 26.970+ (zda s `EETOdesl = 2` nedojde k odeslání při žádném nastavení), vazba `ProdMisto` na seznam v Money, přijetí POK v elementu `FIK`, cesta přes hradící doklad u faktury, chování při vypnuté podpoře EET v agendě a existence nativního hotovostního zaokrouhlení. Vše se potvrdí **zkušebním importem** (níže) a v **testovací agendě připojené jen k Playgroundu**, nikdy s produkčním certifikátem.
  * **Princip bezpečnosti:** příznak je primární ochrana, nastavení Money sekundární; žádná z nich nenahrazuje kontrolu. Výpis „Odeslané e-tržby“ v Money se porovnává s evidencí tržeb z aplikace při měsíční uzávěrce účetním (položka checklistu); doklad odeslaný z Money podruhé by měl s největší pravděpodobností jiné `UUID` i `PoradCis` a FS by ho vedla jako další tržbu **[neověřeno]** (kap. 11.4).
* **Mapování polí (názvy kořenového a seznamových elementů `MoneyData`, `SeznamPokDokl`/`PokDokl`, `SeznamFaktVyd`/`FaktVyd`, `Vydej` (boolean, příjem = `0`) a `EET` jsou **[ověřeno: XSD a vzorová XML výrobce z 11/2026]**; ostatní názvy se potvrdí golden file z agendy dané verze a validací proti `schemas.zip`; v `SouhrnDPH` používá Money pojmenované sloty (`Zaklad0`, `Zaklad5`, `Zaklad22`, `DPH5`, `DPH22`) a konkrétní sazby určují elementy `SSazba` a `ZSazba` dokladu):**

| Pole aplikace | Money S3 (význam) | Poznámka |
| --- | --- | --- |
| `document_number` | Číslo dokladu (klíč záznamu) | Unikátní v rámci agendy a typu dokladu; kolize s existující řadou v Money je nepřípustná (vlastní řada importu) |
| `issued_at`, `duzp` | Datum vystavení, DUZP | Doklad musí spadat do **otevřeného účetního období** Money, jinak jej import odmítne |
| Odběratel (`customer_*`) | Firma / adresa | Bez IČO/DIČ a u anonymního zákazníka „sběrný“ záznam; chování k neznámé firmě ověřit zkouškou |
| Rozpis po sazbách (`by_rate`) nebo položky (`items`) | Řádky dokladu | Cena bez DPH / s DPH shodně s dokladem (shora, kap. 4.1); sazba DPH musí odpovídat kódu sazby v Money |
| `rounding_amount`, `amount_due` | Text dokladu (`Popis`) a souhrn zaokrouhlení v UI exportu | XSD nemá element zaokrouhlení, nepřenáší se jako položka; jen hotovost, QR převod zaokrouhlení nemá (kap. 4.1) |
| Stav EET, `pok_code`, údaje tržby, certifikát | `PokDokl/EET` (`EETOdesl = 2`, `CertEET`, …) | Jen hotovost, kap. 8 výše; u `FaktVyd` jen text (výchozí) |
| Platba hotovost | Pokladní doklad (`PokDokl`), kód pokladny z `money_settings` | Příjmový doklad (v2: `Vydej = 0`); kód pokladny může být na zařízení |
| Platba převodem | Vydaná faktura (`FaktVyd`), bankovní účet, VS | **Bez stavu „uhrazeno“**, bez párování |
| Storno | Záporný doklad stejného typu | Dokumentace XML importu uvádí, že import nepodporuje přímé stornování a vazby mezi doklady **[ověřeno částečně: dokumentace formátu; zkouškou potvrdit]** |
| Měna | CZK | Jiná měna mimo rozsah (OQ-14) |

* **Referenční soubor (golden file):** před implementací se z reálné agendy Money S3 vyexportuje vzorový pokladní doklad a faktura; XML je referenční vzor pro strukturu, kódování a názvy elementů. Export aplikace se validuje proti XSD přiloženému k instalaci Money S3 (adresář `Data/XMLDE/Schemas`; veřejně ke stažení na money.cz/navod/s3xmlde, soubor `schemas.zip` z 11/2026) a vzorová XML výrobce slouží jako výchozí golden files. **K ověření u účetního:** zda mu pro přiznání stačí rozpis po sazbách a zda chce hotovost jako pokladní a převody jako vydané faktury.
* **Kódování a znaky:** zápis přes `XMLWriter`, deklarované kódování `UTF-8` jako ve vzorových XML výrobce **[ověřeno ve vzorcích]**; před zápisem se z textů odstraní znaky nepovolené v XML 1.0 (řídicí znaky, neplatné surrogáty); `XMLWriter` je neodstraní sám.
* **Chyby importu a opakování:** Money vrací protokol importu; aplikace nabídne pro každý export stažení **znovu** (soubor je archivovaný) a vlastník může **export označit jako neimportovaný** (`export.reset` v auditu), čímž se `exported_at` u jeho dokladů vymaže; doklad se tím dostane do dalšího exportu, nikdy se neexportuje tiše dvakrát. Při opětovném importu téhož souboru se řídí duplicita klíčem (Číslo dokladu) a nastavením importu v Money (přidat / aktualizovat / přeskočit existující) **[ověřeno částečně: dokumentace; konkrétní názvy voleb ověřit]**; doporučené nastavení je „přeskočit existující“.
* **Kontrola souhlasu součtů:** součty základů a DPH po sazbách v exportu odpovídají součtům za totéž období v aplikaci (kontrola v testu a v UI před stažením: počet dokladů, základ a DPH po sazbách). Navíc UI ukáže **souhrn hotovostního zaokrouhlení** a **součet `celk_trzba` odeslaných do EET** za období, aby se daly porovnat s pokladní knihou a výpisem EET v Money.
* **Zkušební import (akceptační test):** (1) import vzorku 10 dokladů do čisté agendy; (2) kontrola základů/DPH/celkem proti PDF; (3) import stejného souboru podruhé (chování při duplicitě); (4) doklad v uzavřeném období; (5) storno; (6) **ověření, že Money doklady neodešle do EET**: hotovostní doklad s `EETOdesl = 2` a plným blokem `EET` – zkontrolovat, že tlačítko E-tržba není aktivní, doklad není v rychlém filtru „Neodeslané e-tržby“, hromadné „Odeslat e-tržby“ ho nezpracuje a storno EET z Money není dostupné; totéž při **zapnuté** podpoře EET 2.0 a při výchozím Výběru dokladů zahrnujícím importní řadu; doklad s `EETOdesl = 3`; **negativní kontrola** (doklad bez bloku `EET`, jen v testovací agendě s Playgroundem, zjistit výchozí chování a potvrdit, proč se bez příznaku nikdy neexportuje); (7) faktura (`FaktVyd`) bez hradícího dokladu: nevzniká hradící doklad ani e-tržba; volitelně režim `fv_eet_mode = 'uhrada'`; (8) přijetí `ProdMisto`, `CertEET` a `FIK` s POK (délka) a chování při neexistující zkratce prodejního místa; (9) doklad s hotovostním zaokrouhlením (text v `Popis`, součty, rozdíl v pokladně oproti `amount_due`) a ověření, zda Money nabízí nativní zaokrouhlení; (10) velká dávka (např. 10 000 dokladů) jako výkonový test; (11) opakování zkoušky po aktualizaci Money; (12) validace XML proti `schemas.zip` dané verze.
---

## 9. Bezpečnostní standardy a ochrana dat (OWASP & Best Practices)

### 9.1 Izolace dat mezi firmami (Multi-Tenancy a prevence IDOR)

* **`company_id` z požadavku klienta se nepoužívá jako důkaz.** Každý dotaz na `documents`, `money_s3_exports` či `eet_submissions` filtruje aktivní firma v session, u které middleware při tomto požadavku ověřil vazbu a roli v `company_user`.
* **UUID** ztěžuje hádání adres a **autorizaci nenahrazuje**. Každá akce (náhled, PDF, tisk, storno, stažení XML) projde Laravel Policy (`$this->authorize('view', $document)`). Matice práv je v kapitole 3.1.

### 9.2 Ochrana EET certifikátů a citlivých údajů

* Certifikáty `.p12`/`.pfx`, hesla k nim, `two_factor_secret` a záložní kódy jsou šifrovány pomocí Laravel `encrypted` castu (AES-256 s `APP_KEY`) a na modelu jsou skryté.
* `APP_KEY` je v tajemství kontejneru (Docker secret nebo soubor mimo svazek databáze). V záloze databáze ani soukromých exportů není. Záloha bez odděleného klíče by certifikáty po obnově otevřela.
* Rotace klíče používá `APP_PREVIOUS_KEYS`: nový klíč se nasadí, starý zůstane v `APP_PREVIOUS_KEYS`, šifrované sloupce se přepíšou a starý klíč se drží, dokud nevyprší zálohy pořízené jím. Denní zálohy se drží 30 dní, takže starý klíč přežije alespoň tuto dobu.
* Při nahrání certifikátu jej backend validuje v paměti, ověří platnost a extrahuje datum expirace. Certifikát, heslo, IBAN a e-mail odběratele se nezapisují do aplikačních logů, auditu, `last_error` ani do failed jobů. Tělo požadavku na přihlášení a nahrání certifikátu se neloguje.
* Logy, auditní `metadata` a Horizon drží identifikátor a kód chyby.
* **`APP_KEY` a klíč záloh jsou dva různé klíče** a oba mají zálohu (úschovu) u dvou oprávněných osob mimo hostitele (správce hesel s organizačním sdílením, případně zapečetěná obálka). Ztráta `APP_KEY` = nenávratná ztráta všech šifrovaných certifikátů (nutné znovu vygenerovat v DIS+ a nahrát); ztráta klíče záloh = neobnovitelné zálohy. Postup rotace a ztráty viz runbook R6 (kap. 11.7).
* **Osobní a citlivé údaje v modelu:** **[rozhodnutí autora, OQ-16]** ve v1 se obsluhují jen právnické osoby, takže rodná čísla ani EIČ z nich odvozená aplikace nezpracovává; údaje ARES o fyzických osobách se zahazují hned po rozpoznání (kap. 3.3). IBAN firmy je údaj firmy, ale jeho záměna je podvodný vektor (kap. 3.1 reautentizace).

### 9.3 Aplikační a síťová bezpečnost

TLS končí na **Nginx Proxy Manager** (kapitola 2.5). Aplikace za proxy poslouchá HTTP jen na interní docker síti a důvěřuje jen této proxy.

* **Hlavičky, které posílá Laravel a proxy je předá:**
  * `Content-Security-Policy` s nonce pro skripty Inertia/Vite (`Vite::useCspNonce()`), `frame-ancestors 'none'`, bez `unsafe-eval` a bez `unsafe-inline` u skriptů. Nonce drží CSP přísnou i s Vite, takže se při nasazení nemění na `unsafe-inline`. **Styly:** MUI používá Emotion, který za běhu vkládá `<style>`; bez nonce by `style-src` vyžadoval `'unsafe-inline'`. Emotion cache musí dostat stejný `nonce` (`createCache({ key, nonce })` a `CacheProvider`), jinak se bez `unsafe-inline` nenačtou styly; případný kompromis `style-src 'unsafe-inline'` je přijatelný, pokud `script-src` zůstane přísný, a musí být vědomé rozhodnutí **[ověřeno: MUI dokumentace „Content Security Policy“; konkrétní implementaci s Vite a Inertia SSR ověřit v prototypu]**. Nasazení nejdřív v režimu `Content-Security-Policy-Report-Only` s endpointem pro reporty.
  * `X-Frame-Options: DENY`
  * `X-Content-Type-Options: nosniff`
  * `Referrer-Policy: no-referrer` (e-mail odběratele a IBAN neodejdou v Referer)
  * `Permissions-Policy`, která vypíná kameru, mikrofon, polohu a bluetooth v prohlížeči
* **HSTS** posílá Nginx Proxy Manager na veřejném HTTPS (kapitola 2.5).
* **Session a cookies:** `SESSION_DRIVER=redis`, `SESSION_SECURE_COOKIE=true`, `HttpOnly`, `SameSite=Lax`. Redis session je na interní síti s heslem. `Secure` platí díky důvěryhodné proxy a `APP_URL` na `https`.
* **Rate limiting:** limity z kapitoly 3.1 na přihlášení, 2FA, e-mail a export, klíčem účet i IP.
* **CSRF:** Laravel 13 nahradil `VerifyCsrfToken` middlewarem `PreventRequestForgery`, který kromě tokenu kontroluje i původ požadavku (`Origin`/`Sec-Fetch-Site`); Inertia odesílá token v hlavičce `X-XSRF-TOKEN` automaticky. Žádné `csrf` výjimky pro webhooky (v1 žádné nemá) **[ověřeno: laravel.com/docs/13.x/csrf]**.
* **Odpovědi s citlivým obsahem:** autentizované stránky, PDF a XML mají `Cache-Control: no-store, private`; exporty a PDF `Content-Disposition: attachment` nebo `inline` s pevným `Content-Type` a `X-Content-Type-Options: nosniff`; názvy souborů se skládají na serveru (bez uživatelského vstupu).
* **Mass assignment a vstupy:** modely mají explicitní `$fillable`; validace přes `FormRequest` s omezením délek (včetně limitu masek EET, kap. 5.3); `Rule::enum` pro stavy; nahrávání souborů jen přes allowlist MIME a velikostí (logo, certifikát).
* **XML a SSRF:** zpracování odpovědí EET a případného importu XML bez DTD a bez externích entit (kap. 5.1); DomPDF bez vzdálených zdrojů (v2).
* **Chyby jako kontrolovaný stav (OWASP A10:2025):** globální handler vrací obecné chyby (bez stack trace), selhání EET, e-mailu nebo PDF **nikdy** nesmí zrušit už commitnutý doklad ani vrátit uživateli „doklad nebyl vystaven“, pokud existuje; pokladní vidí stav „vystaveno, EET se odešle později“.
* **Prevence XSS, SQLi, SSRF a XML injection:**
  * React escapuje výstupy.
  * Eloquent ORM a parametrizované dotazy.
  * DomPDF s `isRemoteEnabled => false`.
  * `XMLWriter` pro Money S3 XML.
  * Logo se přeukládá jako nový PNG (kapitola 3.2).

### 9.4 Provoz, zálohování a testování

* **Zálohování (pravidlo 3-2-1):** Každou noc automatická šifrovaná záloha produkční MariaDB nástrojem, který při běhu nevezme exkluzivní zámek nad tabulkami (MariaBackup), a záloha soukromých exportů a assetů (logo). PDF se nezálohují, protože se znovu vykreslují z dat (kap. 6.3). **[rozhodnutí autora, OQ-12]** Primární úložiště i zálohy jsou Docker svazky na jednom hostiteli (zálohy ve svazku `backups` pro rychlou obnovu), pravidlo 3-2-1 ale vyžaduje i **kopii mimo hostitele** (jiný stroj, vlastní NAS nebo cloud); bez ní je ztráta hostitele ztrátou právního archivu a šifrovaných certifikátů. Zálohy se drží 30 dní. `APP_KEY` v této sadě není. Obnova se pravidelně zkouší a zkouška zahrnuje otevření šifrovaného certifikátu klíčem uloženým mimo zálohu a stažení jednoho exportu. Zdroj pravdy pro neodeslanou tržbu po obnově je řádek `eet_submissions`. **Samotná noční záloha nestačí** (RPO až 24 h: po obnově by chyběly doklady, které už zákazník dostal a jejichž tržby už jsou u FS, a číselná řada by se mohla zopakovat); proto se doplňuje o archivaci binárních logů (kap. 11.5, RPO ≤ 15 min), včetně postupu rekoncilace s Finanční správou po obnově.
* **Disk:** Svazek MariaDB a soukromé úložiště leží na šifrovaném disku hostitele. Šifrování sloupců certifikátu tím nepadá; disk kryje XML, cache PDF a logo.
* **Automatizované testy (Pest / PHPUnit):** (rozšířená strategie včetně E2E, výkonových, kontraktních a iOS testů je v kap. 13)
  * Unit testy pro přesné výpočty DPH a zaokrouhlování (`brick/money`).
  * Feature testy multi-tenant izolace: uživatel firmy A nezíská doklad, XML, PDF ani EET záznam firmy B.
  * Feature testy matice práv: pokladní neprovede storno, export, změnu IBAN, stažení certifikátu ani čtení auditu.
  * Feature testy atomického číslování, idempotence vystavení, jednoho storna a exportu, který stejný doklad neoznačí dvakrát. Testy souběhu běží proti MariaDB. SQLite v běžném nastavení pustí jen jednoho zapisujícího, takže `lockForUpdate` na něm souběh neukáže.
  * Feature testy mockované komunikace s EET 2.0: výpadek, retry, atomické převzetí řádku dvěma workery, ověření podpisu odpovědi a to, že vypnuté TLS ověření produkční konfigurace nemá.
  * Test, že Inertia props neobsahují certifikát, heslo ani `two_factor_secret`.
* **Rozsah bezpečnostní zkoušky ve fázi 5** (automatické testy výše a ruční průchod): cizí firma, práva pokladního, únik certifikátu do props, anonymní URL exportu a PDF, session na sdíleném tabletu, ověření podpisu odpovědi EET a TLS, souběžné storno, souběžný export, důvěra jen ve Nginx Proxy Manager.
* **Statická analýza:** PHPStan / Larastan (úroveň 6+), Laravel Pint a `composer audit` / `npm audit` v CI. Pipeline při známé zranitelnosti se závažností high a výš neprojde.

### 9.5 Model hrozeb (threat model) a mapování na OWASP

Metoda: STRIDE nad hlavními toky (přihlášení → vystavení dokladu → EET → PDF/e-mail → export). Aktiva: pokladní certifikát (+heslo), `APP_KEY`, data dokladů a odběratelů, IBAN, session, zálohy. Útočníci: (A) cizí uživatel z internetu, (B) pokladní s ukradenou/ztracenou session na sdíleném iPadu, (C) zlomyslný nebo omylem jednající vlastník/pokladní, (D) útočník přes dodavatelský řetězec (balíček, obraz), (E) útočník s přístupem k hostiteli nebo záloze, (F) uživatel jiné firmy (tenant).

| Hrozba | Vektor | Dopad | Stávající ochrana (v2) | Doplněno v3 |
| --- | --- | --- | --- | --- |
| Přístup k datům jiné firmy (IDOR) | Změna UUID v URL, `company_id` v těle | Únik dokladů | Policies, `company_id` jen ze serverové session | Automatizovaný test všech tras (každá route ↔ policy), pentest |
| Záměna IBAN v QR | Ukradená session pokladního | Peníze zákazníků na cizí účet | Změna IBAN jen vlastník po reautentizaci | Upozornění e-mailem vlastníkovi při změně IBAN, prodleva (např. 24 h) u změny |
| Manipulace s okamžikem tržby | Pokladní zobrazí QR dodatečně, nebo QR nezobrazí vůbec | Nepřesné `dat_trzby`, neevidovaná tržba, pokuta | Audit prezentace, potvrzení v historii | Denní přehled `awaiting_trigger`, uzávěrka dne, konfigurovatelný spouštěč (4.2.1) |
| Krádež EET certifikátu | Kompromitace aplikace/zálohy | Falešné tržby, pokuty, povinnost hlásit FS (§ 14) | Šifrování, hidden, bez logování | Oddělený klíč záloh, runbook R5 (zneplatnění), alert na neobvyklý počet tržeb |
| Útok na přihlášení | Hrubá síla, credential stuffing | Převzetí účtu | Argon2id, 2FA vlastník, limity | Kontrola uniklých hesel, e-mail při přihlášení z nového zařízení |
| XSS / CSP | Neescapovaný vstup do PDF/HTML | Krádež session | React escaping, CSP s nonce | Report-Only fáze, `trusted-types` volitelně |
| XML útoky (XXE/XSD bomba) | Odpověď FS nebo import | Čtení souborů, DoS | Zákaz externích zdrojů v DomPDF | `LIBXML_NONET`, bez DTD u odpovědí EET (kap. 5.1) |
| Zneužití fronty / DoS | Nárůst PDF/exportů | Zpoždění EET | Oddělené fronty, limity | Limity paměti, `pids_limit`, timeout úloh, alert na zpoždění fronty `eet` |
| Race condition | Souběžné storno/export/číslo | Duplicita, díra v řadě | `lockForUpdate`, idempotence | Testy souběhu proti MariaDB (kap. 13) |
| Dodavatelský řetězec | Kompromitovaný balíček | RCE, únik tajemství | `composer audit`, lockfile | Pinování obrazů digestem, SBOM, Renovate, kap. 10.5 |
| Chybná konfigurace hostitele | Otevřený port Redisu/DB, Docker obchází firewall | Únik/RCE | Interní síť | `internal: true`, bez `ports:`, skenování portů, kap. 10.4 |
| Krádež zálohy | Přístup k bucketu | Únik dat | Šifrování záloh | Immutable bucket, klíč mimo hostitele, rotace přístupů |
| Zpětné úpravy dokladů/auditu | Insider s DB účtem | Falšování | Neměnnost v aplikaci | DB účty bez DELETE/UPDATE, odesílání auditu mimo DB (kap. 11.1) |
| Útok na e-mail (phishing/spoof) | Falešný doklad | Podvod | SPF/DKIM/DMARC | DMARC `p=reject`, jednotná doména |
| Phishing vlastníka | Falešná přihlašovací stránka | Převzetí účtu | 2FA TOTP | Passkeys/WebAuthn mimo v1 **[rozhodnutí autora, OQ-13]** |

**Mapování na OWASP Top 10:2025** **[ověřeno: owasp.org/Top10/2025; v2 odkazovala na starší vydání bez čísel]**: A01 Broken Access Control → 9.1, 3.1; A02 Security Misconfiguration → 2.5, 10.4; A03 Software Supply Chain Failures → 10.5; A04 Cryptographic Failures → 9.2; A05 Injection → 9.3; A06 Insecure Design → 9.5 a testy 13; A07 Authentication Failures → 3.1; A08 Software or Data Integrity Failures → podpis obrazů, neměnnost dokladů (4.3); A09 Security Logging and Alerting Failures → 11.1–11.2; A10 Mishandling of Exceptional Conditions → 9.3, 5.4. **Cílová úroveň ověření: OWASP ASVS 5.0.0 L2** pro celou aplikaci a prvky L3 u práce s certifikátem a klíči **[ověřeno: owasp.org/www-project-application-security-verification-standard, verze 5.0.0 z května 2025; konkrétní požadavky se mapují při implementaci]**.

---

## 10. Provozní architektura, CI/CD a správa vydání

> Nová kapitola ve v3. v2 řešila start kontejneru a migrace při startu, ale nikoli prostředí, vydávání, rollback ani hardening. Doporučení vycházejí z obecných zásad (Docker/CIS Benchmark, 12-factor, OWASP Docker Security Cheat Sheet, dokumentace Laravelu); nejde o povinné normy **[best practice, konkrétní verze benchmarků neověřovány]**.

### 10.1 Prostředí

| Prostředí | Účel | EET | Data |
| --- | --- | --- | --- |
| `local` | Vývoj (Docker Compose, SQLite nebo MariaDB) | Mock EET | Syntetická |
| `ci` | Automatické testy (MariaDB v kontejneru, Redis) | Mock EET | Syntetická |
| `staging` | Předprodukční ověření, UAT, zátěž | **Playground** FS s testovacími certifikáty | Syntetická nebo anonymizovaná; **nikdy kopie produkce s osobními údaji** |
| `production` | Ostrý provoz | Produkce FS | Ostrá |

Konfigurace se liší jen proměnnými prostředí (12-factor); stejný obraz běží ve stagingu i produkci. Playground CA a endpointy nejsou v produkčním obraze (v2, zachováno), proto je staging **samostatný obraz/profil** nebo konfigurace přes `EET_ENV`.

### 10.2 CI/CD pipeline

* **Repozitář a větve:** hlavní větev chráněná (povinný PR, schválení, zelené kontroly), tagy verzí `vX.Y.Z`; obraz se značí **SHA commitu** a verzí, nikdy `latest`.
* **Kontroly na každý PR:** Pint (styl), Larastan (úroveň 6+, cíl postupně vyšší), Pest (unit + feature + integrační proti MariaDB v CI), ESLint + `tsc --noEmit` + Vitest, `composer audit`, `npm audit --omit=dev`, skenování tajemství (gitleaks nebo GitHub secret scanning), kontrola migrací (test `migrate:fresh` + test zpětné kompatibility, kap. 10.3), E2E (Playwright) na hlavních tocích (kap. 13).
* **Build:** vícestupňový `Dockerfile` (stage `composer`, stage `node/vite`, runtime), `composer install --no-dev --optimize-autoloader`, produkční Vite build; základní obraz **pinovaný digestem**; výstupem je SBOM (CycloneDX) a skenování obrazu (Trivy/Grype); build selže při zranitelnosti HIGH/CRITICAL s dostupnou opravou (výjimky s datem expirace).
* **Podpis a původ:** obraz se podepisuje (cosign/keyless) a nasazení ověřuje podpis (volitelné rozšíření); registr je soukromý.
* **Nasazení:** automaticky do `staging`, do `production` po ručním schválení (GitHub Environments se samostatnými tajemstvími); nasazení probíhá v **provozní nízké době** (mimo otevírací dobu zákazníků; pokladna pak není ohrožena restartem), s výjimkou hotfixu.
* **Nasazení bez root přístupu:** pipeline se na hostitele připojuje omezeným uživatelem (jen `docker compose` v projektovém adresáři) a klíč je rotovaný; alternativa je pull-based (Watchtower/podobné se nedoporučuje pro produkci bez kontroly; raději řízený `deploy` skript).
* **Evidence změn:** každé nasazení zapíše záznam (verze, SHA, kdo, kdy) do auditního kanálu; verze aplikace je dostupná provoznímu uživateli (ne veřejně) a ve štítku `release` logů a metrik.

### 10.3 Release, rollback a migrace bez výpadku

* **Postup nasazení na jednom hostiteli:** `docker compose pull` → `docker compose up -d --wait` pro `app` (nová verze se migruje, healthcheck), poté `horizon` (po `horizon:terminate` starého a doběhnutí úloh, `stop_grace_period` 60–120 s) a `scheduler`. Krátké přerušení webu (jednotky sekund až desítky sekund) je akceptované; pokladna musí zvládnout krátkou nedostupnost (kap. 2.2: opakování se stejným idempotenčním klíčem). Skutečný blue/green na jednom hostiteli s NPM je možný (dvě služby `app-blue`/`app-green` a přepnutí upstreamu v NPM), ale pro rozsah v1 se **nevyžaduje**.
* **Rollback = nasazení předchozího obrazu.** Migrace `down()` se v produkci nepoužívá. Proto platí pravidlo **expand → migrate → contract**: (1) migrace jen přidávají (nové nullable sloupce/tabulky, nové indexy), (2) nová verze kódu funguje se starým i novým schématem, (3) mazání/přejmenování sloupců až v další verzi po ověření. Každý PR s migrací projde CI testem „nový schéma + předchozí verze kódu“.
* **Dlouhé a rizikové migrace:** nad tabulkami `documents`/`eet_submissions` (statisíce řádků za roky) se používá `ALGORITHM=INPLACE, LOCK=NONE` tam, kde to MariaDB umožňuje, přidávání indexu mimo špičku, data backfill v dávkách (job, ne migrace); migrace nesmí držet zámek tabulky déle než jednotky sekund; **před migrací se pořídí zálohu/snapshot** a čas migrace se měří na kopii produkčních dat (staging bez osobních údajů s realistickým objemem).
* **Feature flagy:** zapínání rizikových funkcí (např. EET produkce pro firmu) přes konfiguraci firmy (`eet_enabled`), ne přes nasazení; pro v1 nepotřebujeme nástroj třetí strany.
* **Údržbový režim:** `php artisan down` jen se `--secret`/bypass pro správce a **nikdy nezastavuje frontu `eet`** (workery pokračují); UI zobrazí stránku údržby a pokladní ví, že doklady dočasně nelze vystavit (záložní postup, kap. 11.6).
* **Verzování:** SemVer pro aplikaci, záznam verze v `GET /up` (jen pro provoz) a ve štítku `release` logů a metrik; changelog.

### 10.4 Hardening Docker a hostitele, tajemství

**Kontejnery:**

* Běh pod **nepřivilegovaným uživatelem** (pevné UID, např. 10001) ve všech službách aplikace; `USER` v Dockerfile; žádný `privileged`, žádné připojení `/var/run/docker.sock`, žádné `network_mode: host`.
* `read_only: true` pro souborový systém kontejneru s `tmpfs` pro `/tmp` a zápisovými svazky jen pro `storage/` (soukromý disk, logy se nezapisují do souboru, viz 11.1) a cache adresáře; `security_opt: [no-new-privileges:true]`; `cap_drop: [ALL]` (a jen nutné `cap_add`, typicky žádné); `pids_limit`, `mem_limit`, `cpus` a `ulimits` pro každou službu (limit paměti `app`, `horizon` a MariaDB je nutný, protože InnoDB buffer pool z 2.3 je podíl z limitu).
* Minimální obraz (debian-slim nebo Alpine; u Alpine pozor na `musl` a rozšíření `intl`/`iconv`), bez nástrojů pro build ve výsledném obrazu, bez `.git`, bez `tests/`, bez `node_modules`; OPcache (v2), `expose_php=Off`, `display_errors=Off`, `disable_functions` pro nepotřebné (`exec`/`system` — pozor, `Symfony Process` je používá, ověřit), `open_basedir` v produkci.
* **Healthcheck** v Compose (`HEALTHCHECK`) na interní `/up` (Laravel 11+ má `health: '/up'` v `bootstrap/app.php`) pro `app`, `mariadb-admin ping`/`healthcheck.sh` pro MariaDB, `redis-cli ping` pro Redis; `depends_on: condition: service_healthy`.
* **Sítě:** `frontend` (NPM ↔ `app`) a `backend` s `internal: true` (`app`, `horizon`, `scheduler`, `mariadb`, `redis-*`); žádné `ports:` u databáze a Redisu; **Docker obchází pravidla `ufw`/`iptables` při publikaci portů**, proto se porty nepublikují a hostitelský firewall povoluje jen 80/443 (NPM), SSH (omezené na správce nebo VPN) a případně měření; pevný subnet sítě `frontend` (kap. 2.5).
* **Logování:** ovladač `json-file` s `max-size`/`max-file` (nebo `local`), aby logy nezaplnily disk; centrální odesílání viz 11.1.
* **Docker svazky [rozhodnutí autora, OQ-12]:** pojmenované svazky s ovladačem `local` na šifrovaném disku; v Compose `external: true` (nebo aspoň jasně pojmenované), aby je nesmazal `docker compose down -v`, který se v runbookech **nepoužívá**; pevné UID/GID vlastníka svazků shodné s uživatelem kontejneru (`chown` v entrypointu jen na `storage/`); svazky `mariadb_data` a `redis_state_data` mají jen příslušné kontejnery; svazek `backups` se mountuje do zálohovací služby pro zápis a do ostatních vůbec; sledování volného místa (`docker system df`, alert 80 %, kap. 11.2); zálohování ne kopií běžícího datadiru, ale MariaBackup/dumpem a `restic`/tar u ostatních svazků (kap. 11.5).
* **MariaDB:** `--skip-name-resolve`, `local_infile=0`, `skip_symbolic_links`, heslo `root` mimo aplikaci, **dva účty**: `app_rw` (SELECT/INSERT/UPDATE na tabulkách aplikace; bez DELETE na dokladech, kap. 7) a `app_migrate` (DDL, jen pro migrace přes druhé připojení `migrate`); tuning z 2.3.
* **Redis:** `requirepass`, `protected-mode yes`, jen interní síť, `appendonly yes` u `redis-state` a `maxmemory-policy noeviction` (kap. 2.1), příkazy `FLUSHALL`, `FLUSHDB`, `CONFIG`, `DEBUG`, `SHUTDOWN` přejmenované nebo zakázané (`rename-command`/ACL).
* **Aktualizace obrazů:** základní obrazy se **přebuildovávají minimálně týdně** (nebo při bezpečnostním CVE) a pipeline nasadí; běžící obrazy se skenují noční úlohou.

**Hostitel:** SSH jen klíči (bez hesel, bez root), `fail2ban`/CrowdSec, automatické bezpečnostní aktualizace (`unattended-upgrades`) s plánovaným restartem, NTP (v2), šifrovaný disk (v2), samostatný účet pro Docker. NPM a administrace jsou za VPN nebo omezeným přístupem (kap. 2.5).

**Správa tajemství:**

* Tajemství (`APP_KEY`, DB/Redis hesla, SMTP, klíč záloh, přístupy do bucketu) **nejsou v obraze ani v repozitáři**. Preferovaná forma jsou **soubory** připojené jako Docker secrets/`secrets:` v Compose; entrypoint je načte do prostředí procesu nebo se čtou v `config/*.php` (`file_get_contents`), protože proměnné prostředí jsou vidět v `docker inspect` a v `/proc/*/environ`. Laravel `*_FILE` konvenci nativně nezná.
* **Šifrování v repozitáři** (SOPS + age) pro konfiguraci vhodnou ke sdílení; produkční hodnoty jen v produkčním úložišti tajemství pipeline (GitHub Environments) a správci hesel.
* **Rotace:** DB a Redis hesla ročně nebo při odchodu osoby s přístupem; `APP_KEY` dle runbooku R6; tokeny pipeline ročně; přístup do záloh jen servisním účtem s minimálními právy.
* Samostatná tajemství pro každé prostředí; staging nemá přístup do produkčního úložiště.

### 10.5 Správa závislostí a dodavatelský řetězec

* **Automatizace:** Renovate nebo Dependabot (týdně; bezpečnostní PR ihned), seskupení podle ekosystému (Composer, npm, GitHub Actions, Docker); lockfile (`composer.lock`, `package-lock.json`) v repozitáři; `composer install --no-dev` a `npm ci` v buildu.
* **Politika verzí:** řízená aktualizace major verzí (Laravel, Inertia, MUI, `brick/money`, DomPDF, `xmlseclibs`) po přečtení upgrade guide a s testy výpočtů; menší verze rutinně. Kritické závislosti: `robrichards/xmlseclibs` (podpis EET; aktuální 5.0.0), `dompdf/dompdf` (historie CVE), `brick/money` (před 1.0).
* **Skenování:** `composer audit`, `npm audit` (jen produkční závislosti), Trivy (obraz, souborový systém), skenování tajemství v CI a **plánovaná noční kontrola** (nový CVE se projeví i bez změny kódu).
* **Zdrojový původ:** balíčky jen z Packagist/npm, bez `composer repositories` na VCS bez kontroly; kontrola nových závislostí (údržba, počet správců, licence). GitHub Actions pinovat SHA commitu.
* **Licence:** MIT/BSD/Apache většinou; kontrola kompatibility licencí (např. při použití chillerlan/php-qrcode (MIT/Apache) a DomPDF (LGPL) není problém při běžném použití; **[neověřeno: právní posouzení licencí]**).

### 10.6 Životní cyklus verzí a plán upgradů

| Komponenta | Verze v návrhu | Konec podpory (ověřeno) | Poznámka |
| --- | --- | --- | --- |
| Laravel | 13 | opravy do Q3 2027, bezpečnost do 17. 3. 2028 | Laravel 14 očekáván Q1 2027 (**[neověřeno]**); upgrade do 6 měsíců po vydání |
| PHP | 8.5 | aktivní podpora do 31. 12. 2027, bezpečnost do 31. 12. 2029 | PHP 8.4: aktivně do 31. 12. 2026, bezpečnost do 31. 12. 2028; PHP 8.3: bezpečnost do 31. 12. 2027 |
| MariaDB | 11.8 LTS (nebo 10.11 LTS) | dle KB mariadb.org (LTS po dobu ~3–5 let) | Upgrade s předstihem; 10.6 je již po konci podpory |
| Node (build) | aktuální LTS | | Jen v build stage |
| Redis | aktuální stabilní řada | | Licence Redis se měnila (verze 7.4+/8): zvážit **Valkey** jako kompatibilní náhradu **[neověřeno: aktuální licenční stav a podpora v Laravelu/Horizonu]** |
| Inertia / React / MUI | 3 / 19+ / 9.x | | Viz 2.2 |

Roční „upgrade okno“ (druhý/třetí kvartál): Laravel, PHP, MariaDB, hlavní frontendové knihovny; výsledky v changelogu. Při změně zákona o EET nebo specifikace rozhraní (verze 1.2 → další) je změna **prioritní vydání** mimo rytmus (sledovat eet.gov.cz, odběr novinek).

---

## 11. Observabilita, dostupnost, zálohy a provozní postupy

> Nová kapitola ve v3. Nahrazuje roztroušené zmínky v 5.1 bod 6 a 9.4 (ponechány a rozšířeny).

### 11.1 Logování

* **Strukturované logy v JSON** (Monolog `JsonFormatter`) na `stderr`/`stdout` kontejneru; Docker je s rotací (kap. 10.4) uchovává lokálně a **self-hosted sběrač** (Promtail nebo Grafana Alloy) je přeposílá do **Loki na druhém stroji**, tedy mimo hostitele, aby je útočník s přístupem k hostiteli nesmazal. Druhý stroj je totéž místo, které drží kopii záloh (kap. 11.5). **[rozhodnutí autora, OQ-11]** Žádné logy nejdou do SaaS služby. Jednodušší varianta pro MVP: lokální rotované logy + denní kopie na druhý stroj, Loki až po MVP (kap. 14).
* Každý záznam nese `request_id` (z NPM nebo vygenerované), `company_id`, `user_id`, `document_id`, `eet_submission_id`, verzi aplikace, úroveň; **nikdy** osobní údaje odběratele, e-mail, IBAN, certifikát, heslo, tělo SOAP (v2 zachováno). IP adresy v aplikačním logu jen v bezpečnostních událostech (autentizace).
* **Kategorie:** `security` (přihlášení, 2FA, změny rolí, certifikát, IBAN), `eet` (pokusy, výsledky, kódy), `business` (vystavení, storno, export), `ops` (nasazení, migrace, fronty, plánovač). Bezpečnostní a auditní události se kromě DB odesílají do **externího úložiště** (kap. 9.5, A09).
* **Retence:** viz 12.3 (aplikační logy 30–90 dní, bezpečnostní 12 měsíců, audit 24 měsíců).
* **Sledovatelnost jedné tržby:** z čísla dokladu se dá najít `request_id` vystavení, všechny pokusy EET (`eet_attempts`), e-mail a export; tím se vyřizují reklamace i incident bez přístupu k databázi.

### 11.2 Metriky, alerty a kanály

* **Metriky [rozhodnutí autora, OQ-11: self-hosted, bez SaaS]:** **Laravel Pulse** a **Horizon** (dashboardy aplikace nad vlastní DB/Redis) pro aplikační metriky; po MVP **Prometheus** s exportéry (`node_exporter`, `cAdvisor`, `mysqld_exporter`, `redis_exporter` a vlastní interní endpoint metrik aplikace) a **Grafana** v samostatném Compose profilu `monitoring`. Hostované nástroje typu Nightwatch se nepoužijí. Sledují se: počet vystavených dokladů/min, latence vystavení a SOAP (p50/p95/p99), úspěšnost EET (podíl `sent`), počet a **stáří nejstaršího** `pending_retry`, zbývající čas do `deadline_at` (nejmenší), velikost front `eet`/`mail`/`exports`, zpoždění workeru, počet failed jobů, využití pamětí a CPU kontejnerů, `innodb` buffer pool hit ratio, volné místo na disku a svazcích, odchylka hodin NTP, dny do vypršení každého certifikátu, stáří poslední úspěšné zálohy, výsledek canary ověřovacího módu (5.5), počet dokladů ve stavu `awaiting_trigger`, výsledky načtení z ARES (úspěch, chyba, rate limit).
* **Alerty a závažnosti:**

| Závažnost | Podmínka | Kanál | Reakce |
| --- | --- | --- | --- |
| P1 (kritická) | EET `pending_retry` s `deadline_at` za < 12 h; certifikát vypršel; `failed` EET; aplikace nedostupná > 5 min; DB/Redis down; záloha starší než 26 h | E-mail na více adres (aspoň jedna mimo infrastrukturu hostitele); volitelně push nebo SMS brána (u cloudové brány je dodavatel podzpracovatel a zprávy nesmějí nést údaje o dokladech) | Okamžitě (runbooky R1–R5) |
| P2 (vysoká) | Canary EET selhává; fronta `eet` s prodlevou > 5 min; varování FS kód 4/5; odchylka hodin > 1 s; disk > 80 %; 5xx > 1 % | E-mail + chat | Do několika hodin |
| P3 (informační) | Doklady s kontaktním QR ve stavu `awaiting_trigger` starší než 24 h; certifikát vyprší za 60/30/7 dní; zastaralá závislost s CVE; CI selhává | E-mail/ticket | V pracovní době |

* **Dead man's switch (self-hosted) [rozhodnutí autora, OQ-11]:** plánovač a záloha každý den volají „heartbeat“ adresu **vlastní instance Healthchecks** (open-source) nebo **Uptime Kuma** na druhém stroji; chybějící signál = P1 e-mailem. Tím se zachytí i **nefunkční alerting** (hostitel padl celý), kterému monitoring na témže hostiteli nepomůže.
* **Externí sledování dostupnosti:** syntetická kontrola HTTPS endpointu `/up` a přihlašovací stránky z **druhého stroje mimo hostitele** (Uptime Kuma nebo prostý skript s `curl` a vlastním SMTP), ne ze SaaS; interní `/up` jen potvrzuje běh procesu, ne připojení k DB/Redis. Samostatný interní endpoint `/ready` (jen z interní sítě, ověřuje DB, Redis, frontu) pro Compose. **Vlastní watchdog** v plánovači (`ops:watchdog`) vyhodnocuje podmínky P1/P2 z databáze a e-mailem upozorní i tehdy, když monitoring stack neběží.
* **Zabezpečení monitoring stacku:** Prometheus, Loki, Alertmanager ani exportéry nemají veřejnou adresu (jen interní síť `monitoring` nebo `127.0.0.1` a SSH tunel); Grafana jen za Nginx Proxy Manager s přihlášením a 2FA nebo za VPN; cAdvisor a exportéry bez připojení Docker socketu s právem zápisu; v logech a metrikách nejsou osobní údaje, certifikáty, hesla, IBAN ani tělo odpovědí ARES.

### 11.3 Sledování chyb a soukromí (self-hosted)

* **[rozhodnutí autora, OQ-11]** Sentry ani jiná hostovaná služba pro chyby se nepoužije. Výjimky se zapisují do strukturovaných logů (kap. 11.1) s `request_id`, třídou výjimky, kódem a zásobníkem **bez** hlaviček `Authorization`/`Cookie`, těl požadavků a hodnot polí (certifikát, heslo, e-mail, IBAN, odběratel). Nezachycené výjimky v úlohách (`failed_jobs`) a rostoucí podíl chyb ve frontě `eet` vyhodnocuje `ops:watchdog` a pravidla Alertmanageru.
* **Volitelně po MVP:** self-hosted **GlitchTip** (open-source, kompatibilní s klienty Sentry) pro seskupování chyb; `send_default_pii=false` a odstranění polí před odesláním platí stejně **[neověřeno: kompatibilita `sentry-laravel` s Laravel 13 a GlitchTip při výběru verze]**.
* Pro nezachycené výjimky v úlohách EET a PDF se nastaví seskupování tak, aby jeden výpadek FS nevytvořil tisíce záznamů (rate limiting a fingerprint).

### 11.4 Nefunkční požadavky (NFR), kapacita a denní kontroly

**Cíle (návrh; **[rozhodnutí autora, OQ-8 a OQ-12]**: vlastní provoz, jeden hostitel, bez formálního SLA; nejde o ověřené hodnoty):**

| Oblast | Cíl |
| --- | --- |
| Dostupnost pokladny | ≥ 99,5 % měsíčně v provozní době (≈ 3,5 h výpadku za měsíc); plánované nasazení v nízké době |
| Latence vystavení dokladu (bez EET) | p95 ≤ 500 ms serverového času; EET SOAP s timeoutem 3 s a p95 ≤ 1,5 s |
| Odezva UI (iPhone SE 2./3. generace jako referenční nejslabší zařízení) | LCP ≤ 2,5 s na 4G; JS bundle obrazovky vystavení ≤ 250 kB gzip; interakce ≤ 100 ms |
| Generování PDF | p95 ≤ 1,5 s; ≤ 2 souběžné procesy (v2) |
| Souběžnost | MVP: několik vlastních firem, ≥ 5 souběžných uživatelů a 10 dokladů/min na firmu. Výhled pro případné SaaS: 20 uživatelů a 50 firem, ověřit výkonovým testem po MVP (kap. 13) |
| Export Money S3 | 10 000 dokladů do 60 s a ≤ 256 MB paměti workeru (streamování, v2) |
| RPO / RTO | Chyba aplikace, migrace nebo dat při žijícím hostiteli: RPO ≤ 15 min, RTO ≤ 2 h. Ztráta hostitele nebo disku: RPO = perioda kopie mimo hostitele (cíl ≤ 1 h, minimum denně), RTO ≤ 8 h (kap. 11.5) |
| Doposlání EET | 100 % tržeb odesláno do 48 h; cíl p99 odeslání do 30 s v běžném provozu |

* **Kapacita [rozhodnutí autora, OQ-15 a OQ-12]:** PDF se neukládá na 10 let, takže úložiště tvoří hlavně databáze. Při 200 dokladech denně na firmu je za 10 let ≈ 730 tisíc dokladů a ≈ 3 miliony položek; `render_data` přidá řádově 2–4 KB na doklad (≈ 1,5–3 GB), indexy a položky dohromady řádově jednotky až nízké desítky GB, což je pro MariaDB bez potíží při správných indexech **[odhad, ověřit měřením]**. Dále: cache PDF (omezená stářím), exporty Money S3 (12 měsíců), svazky záloh (násobek velikosti databáze podle retence) a binlogy. Protože vše leží na jednom disku hostitele, hlídá se volné místo (alert 80 %, kap. 11.2) a velikost svazků `docker system df` jednou za týden.
* **Denní kontroly (automatické):** (1) **rekoncilace** (po pokladních zařízeních i celkem) — počet dokladů podléhajících EET vs. počet `eet_submissions` ve stavu `sent` + `pending_retry` + `sending` + `failed` za den a součet částek (doklady v `awaiting_trigger` a `voided` se mezi povinné nepočítají, ale zobrazí se zvlášť); rozdíl > 0 = P1; (2) porovnání s přehledem evidovaných tržeb ve FS (DIS+/MOJE eet) **[neověřeno: rozsah a forma přehledu u poplatníka]** jako měsíční ruční kontrola; (3) kontrola souvislosti číselných řad (díry se zdokumentují).
* **Plánovaná údržba:** měsíční test obnovy náhodného souboru; čtvrtletní test plné obnovy (11.5); roční revize oprávnění a rotace tajemství.

### 11.5 Zálohy, RPO/RTO a obnova po havárii (DR)

* **Cíle [rozhodnutí autora, OQ-12: úložiště = Docker svazky]:** (A) **chyba aplikace, migrace, smazání nebo poškození dat, hostitel žije:** obnova ze svazků `backups` a `binlogs`, **RPO ≤ 15 min, RTO ≤ 2 h**; (B) **ztráta hostitele nebo disku:** obnova jen z kopie mimo hostitele, **RPO = perioda kopie** (cíl ≤ 1 h pro binlogy, nejméně denní plná záloha), **RTO ≤ 8 h** (nová instalace, Compose, obnova). Hodnoty jsou návrh. **Riziko:** bez kopie mimo hostitele je scénář B neobnovitelná ztráta 10letého archivu dokladů a šifrovaných EET certifikátů. Proto je kopie mimo hostitele podmínkou ostrého provozu, i když primární úložiště zůstává ve svazku.
* **Technika:** týdenní plná záloha MariaBackup + denní inkrementální + **průběžná archivace binárních logů** (`binlog_format=ROW`, `binlog_expire_logs_seconds` nad dobou zálohy, kopírování každých 5–15 minut) pro **point-in-time recovery**. Zálohy šifrované (`age`/GPG nebo `restic`), **klíč záloh mimo hostitele a samostatný od `APP_KEY`** (kap. 9.2), zálohy se zapisují do svazků `backups` a `binlogs` a **dále se kopírují mimo hostitele** (jiný stroj, vlastní NAS nebo cloud, ideálně s append-only nebo immutable přístupem proti ransomware; snapshot disku u téhož poskytovatele je jen doplněk, ne náhrada). Svazky se nezálohují kopií běžícího datadiru MariaDB, ale MariaBackup a binlogy; ostatní svazky (`app_storage`: exporty, assety) přes `restic`/tar v klidovém okamžiku. **Cache PDF se nezálohuje**, PDF se vykreslí znovu z `render_data` (kap. 6.3), ale zálohují se `render_data`, `company_assets` a verze šablon (jsou v databázi a v repozitáři).
* **Obsah:** DB (+ binlog), `storage/app/private`, konfigurace Compose bez tajemství (v repozitáři), seznam tajemství v úschově. **Redis se nezálohuje jako zdroj pravdy** (fronty a session lze znovu odvodit z DB: `eet_submissions`, plánovač, v2); AOF zlepšuje dostupnost, ne trvalost.
* **Monitorování záloh:** každá záloha ohlásí úspěch dead man's switch; alert, když chybí > 26 h (denní) nebo binlog > 30 min; kontrola velikosti a kontrolního součtu.
* **Test obnovy:** čtvrtletně plná obnova do izolovaného prostředí (včetně otevření šifrovaného certifikátu klíčem z úschovy a staženého exportu, v2) s měřením RTO; výsledek v záznamu. Bez zkoušky se záloha nepočítá.
* **Po obnově ke staršímu bodu (PITR):** (1) čítače řad nastavit nad nejvyšší číslo známé z jiných zdrojů (e-mailová odeslání, tisk, přehled evidovaných tržeb ve FS), aby se **číslo dokladu nezopakovalo**; (2) znovu zařadit `pending_retry`; (3) rekoncilovat tržby evidované u FS s obnovenou databází (tržby, které FS má a DB ne, se doplní jako `is_late_entry` doklady s původním `dat_trzby`); (4) informovat vlastníky; zapsat do auditu.
* **DR scénáře:** (a) výpadek jednoho kontejneru → automatický restart (`restart: unless-stopped`); (b) ztráta hostitele nebo svazku → obnova na nový hostitel z Compose a **kopie mimo hostitele** (RTO ≤ 8 h); (c) ztráta datacentra → totéž u jiného poskytovatele; (d) kompromitace → R5, rotace všech tajemství; (e) ztráta `APP_KEY` → nové certifikáty. **Warm standby** (druhá VPS s replikou) se nevyžaduje, vyhodnotit jen při zavedení SaaS a požadavku na RTO < 1 h **[rozhodnutí autora, OQ-12]**.
* **Retence záloh** (30 dní, v2) se překrývá s mazáním osobních údajů: mazání v produkci se do záloh nepromítá okamžitě, osobní údaje po lhůtě zmizí ze záloh nejpozději do 30 dní (zdokumentovat v záznamech o zpracování, kap. 12.2).

### 11.6 Provozní kontinuita při výpadku (záložní postup pokladny)

Systém je *online-first* (kap. 2.2). Pro případ, že aplikace nebo internet v provozovně nejsou dostupné, je před ostrým provozem definovaný a vyzkoušený záložní postup:

1. **Výpadek internetu v provozovně:** mobilní hotspot jako záloha; pokud není, ruční doklad.
2. **Ruční doklad:** předtištěná nebo ručně psaná účtenka z **oddělené číselné řady** (nekoliduje s řadou aplikace), s údaji prodejce a částkou. Tržba musí být odeslána do EET nejpozději do 48 h od uskutečnění (kap. 5.6): buď zadáním do aplikace jako `is_late_entry` se skutečným `dat_trzby`, nebo přes bezplatnou aplikaci **MOJE eet** FS (ověřit funkce a podporu hotovosti po 1. 2. 2027 **[neověřeno]**).
3. **Výpadek serveru aplikace:** runbook R2; pokladní pracuje podle bodu 2; vlastník je informován (P1).
4. **Po obnově:** zadání ručních dokladů, kontrola souvislosti řad a odeslání EET; záznam v auditu.

**[rozhodnutí autora, OQ-8]** Pro vlastní provoz od 1. 1. 2027 se spoléhá na tento postup místo offline režimu aplikace; offline režim není součástí MVP.

### 11.7 Provozní runbooky (osnova)

Každý runbook je krátký dokument (příznaky → diagnostika → akce → eskalace → ověření → záznam) a před ostrým provozem se jednou vyzkouší.

| ID | Situace | Hlavní kroky |
| --- | --- | --- |
| R1 | EET: Finanční správa nedostupná nebo chyby -1 | Ověřit stav FS (eet.gov.cz), canary; tržby jsou ve frontě; sledovat `deadline_at`; po 36 h eskalace; informovat vlastníky; nesnažit se zprávu „opravit“ |
| R2 | Aplikace/DB/Redis nedostupná | `docker compose ps`/logy; restart služby; kontrola disku/paměti; při ztrátě DB obnova (R4); záložní postup pokladny (11.6) |
| R3 | Certifikát: vypršení, nesrovnalost EIČ | Obnova přes REST API CA EET nebo ruční z DIS+; zkušební volání `overeni=true`; doposlání čekajících tržeb |
| R4 | Obnova z backupu / PITR | Postup z 11.5, rekoncilace s FS, čítače řad |
| R5 | Kompromitace účtu nebo certifikátu | Zablokovat uživatele, zneplatnit certifikát v DIS+, **oznámit správci daně bez zbytečného odkladu** (§ 14), vygenerovat nový, rotace tajemství, GDPR incident (12.5) |
| R6 | Rotace `APP_KEY` / ztráta `APP_KEY` | `APP_PREVIOUS_KEYS`, přešifrování, uchování klíče po dobu záloh (v2); při ztrátě nové certifikáty |
| R7 | Nasazení a rollback | Postup 10.3; ověření po nasazení (smoke test: přihlášení, vystavení dokladu na staging firmě, tisk PDF) |
| R8 | Fronta zahlcená / pomalé PDF | Horizon: pozastavit `mail`/`exports`, zvýšit workery `eet`, najít příčinu |
| R9 | Disk plný | Rotace logů, mazání starých exportů dle retence, rozšíření disku |
| R10 | Žádost subjektu údajů, GDPR incident | Kap. 12.4–12.5 |

### 11.8 Provozní model, podpora a SLA

* **MVP [rozhodnutí autora, OQ-1]:** provozuje a používá autor pro vlastní firmy. Žádné formální SLA, ceník ani smlouvy; cíle z 11.4 slouží jako provozní záměr. Doporučení: zdokumentovat, kdo je provozovatel, co dělá při změnách zákona o EET a kdo je záložní kontakt, který zná R1–R5 a má přístup k úschově klíčů (kap. 9.2).
* **Poznámka do budoucna (mimo MVP):** při nabídnutí služby dalším poplatníkům je potřeba smlouva o poskytování služby (SLA, odpovědnost za EET, ukončení a export dat), smlouva o zpracování podle čl. 28 GDPR (kap. 12.1), kalkulace nákladů (hosting, zálohy, monitoring, podpora, právní a daňové posouzení, aktualizace při změnách zákona), fakturace služby a podpora s dobami odezvy podle závažnosti (11.2), případně stavová stránka a warm standby. Ceník není předmětem této analýzy.
* **Podpora:** kanál pro nahlášení incidentu (e-mail/telefon), doba odezvy dle závažnosti z 11.2; stavová stránka pro zákazníky při větším výpadku (volitelné).

---

## 12. Ochrana osobních údajů (GDPR), retence a mazání

> Nová kapitola ve v3. v2 řešila jen archivační lhůtu dokladů a dobu auditních logů. Níže jsou doplněné role, záznamy o zpracování, retenční tabulka a procesy; jde o technický rámec, **ne právní poradenství** (pro finální znění je třeba právník nebo pověřenec) **[ověřeno: Nařízení (EU) 2016/679, čl. 5, 6, 13–22, 28, 30, 32–35; konkrétní české prováděcí předpisy neověřeny]**.

### 12.1 Role, právní tituly a kategorie údajů

* **Role [rozhodnutí autora, OQ-1]:** v MVP provozuje aplikaci autor pro vlastní firmy a každá firma je **správcem** údajů o svých zákaznících. Pokud je provozovatel jiná osoba než firma (např. firmy jsou samostatné právnické osoby), je provozovatel jejím **zpracovatelem** (čl. 28) a vztah je vhodné jednou větou zdokumentovat. **Pro budoucí SaaS** je návrh připravený na role **zákazník = správce, provozovatel = zpracovatel** (izolace firem, export a výmaz po firmě), ale smlouva o zpracování, seznam podzpracovatelů pro zákazníky a další prvky jsou odložené mimo MVP (kap. 1).
* **Kategorie subjektů a údajů:**

| Subjekt | Údaje | Právní titul | Poznámka |
| --- | --- | --- | --- |
| Zákazníci (odběratelé na dokladech) | Jméno/název, adresa, IČO/DIČ, e-mail (volitelný), obsah plnění, částka | Plnění zákonné povinnosti (čl. 6 odst. 1 písm. c: DPH, účetnictví), u e-mailu smlouva/oprávněný zájem | Údaje nad rámec zákonných náležitostí se nesbírají (minimalizace); e-mail pro doručení dokladu |
| Uživatelé aplikace (vlastníci, pokladní) | Jméno, e-mail, heslo (hash), 2FA, IP, user agent v auditu | Smlouva / oprávněný zájem (bezpečnost) | Oprávněný zájem se dokumentuje (test vyváženosti) |
| Poplatník (fyzická osoba) | **Mimo rozsah v1** **[rozhodnutí autora, OQ-16]**: aplikace fyzické osoby neobsluhuje a údaje o nich z ARES nepřijímá (kap. 3.3) | — | Při pozdějším zavedení: rodné číslo jako zvláštní opatrnost, šifrování a minimalizace |

* **Zvláštní kategorie údajů** (zdraví apod.) se nezpracovávají; popis položek na dokladu je volný text — UI na to upozorní vlastníka (zákaz zapisovat citlivé údaje do popisu).

### 12.2 Záznamy o zpracování, podzpracovatelé a smlouvy

* **Záznam o činnostech zpracování** (čl. 30) se vede jako dokument ve správě změn; šablona: účel, kategorie subjektů a údajů, příjemci, lhůty výmazu, bezpečnostní opatření (odkaz na 9.x). Povinnost se u malých organizací vztahuje i na nepravidelné zpracování nebo zpracování rizikové; pravidelné zpracování dokladů ji zakládá prakticky vždy **[neověřeno: nezkoumáno detailně]**.
* **Podzpracovatelé** (seznam a DPA s každým): poskytovatel hostingu/VPS, poskytovatel úložiště nebo druhého stroje pro kopii záloh mimo hostitele (pokud nejde o vlastní zařízení), SMTP relay, případně správce hesel. **[rozhodnutí autora, OQ-11]** Monitoring, logy, metriky a sledování chyb jsou **self-hosted**, takže se nepřidávají žádní další podzpracovatelé (Sentry, hostované logování, externí SaaS pro dostupnost a heartbeat odpadají); pokud by se později použila cloudová SMS/push brána, stane se podzpracovatelem. **ARES a registr plátců DPH (ADIS)** jsou zdroje veřejných údajů orgánů státu, nikoli zpracovatelé: aplikace jim posílá jen IČO nebo DIČ právnické osoby a žádné osobní údaje zákazníků (kap. 3.3). U služeb mimo EU se řeší doložky/Data Privacy Framework; preferovat **EU regiony**.
* **Přenosy mimo EU:** vyhnout se; pokud nutné, posoudit mechanizmus (čl. 44 a násl.).

### 12.3 Retence a mazání (retenční matice)

Retenční doby jsou **návrh** k potvrzení právníkem/účetním; zákonné doby jsou zvýrazněny.

| Data | Doba uchování | Důvod | Mechanismus |
| --- | --- | --- | --- |
| Doklady, položky, snapshot dodavatele, `render_data` a odkazované `company_assets`, `eet_submissions` | **10 let** (zákon o DPH § 35; počátek lhůty a dopad zákona o účetnictví ověřit **[neověřeno]**) | Zákonná povinnost | Roční job `retention:purge` po uplynutí lhůty, nejdřív s dry-runem a schválením vlastníka |
| `customer_email` na dokladu | **90 dní po odeslání** (pak se vynuluje; výjimka z neměnnosti, kap. 4.3/7: bílý seznam sloupců) | Minimalizace: e-mail není náležitost dokladu | Naplánovaný job; audit `retention.purged` |
| PDF dokladů **[rozhodnutí autora, OQ-15]** | Jen cache, nejvýš 30 dní od posledního použití; **neuchovává se 10 let** (výjimka: volitelný příznak `archive_pdf`) | Archivuje se datový záznam, PDF se z něj znovu vykreslí (kap. 6.3) | Job na mazání cache |
| Zdrojové adresáře šablon PDF a verifikační záznamy | Nejméně 10 let od posledního dokladu, který šablonu používá | Reprodukovatelnost vykreslení | Repozitář a `pdf_template_versions` |
| `eet_attempts` (podrobnosti pokusů) | 12 měsíců; **potvrzený pokus (`registered_attempt_id`) 10 let** | Ladění, reklamace; důkaz, kterým certifikátem byla tržba registrována (kap. 5.7); POK a snapshot certifikátu zůstávají v `eet_submissions` | Job (nemaže potvrzené pokusy) |
| `eet_certificates` – metadata (sériové číslo, otisk, platnost, stav) | **10 let** (jako navázané tržby) | Prokazatelnost registrace tržby | Neruší se; mění se jen stav |
| `eet_certificates` – šifrovaný materiál a heslo | Do `expires_at` + 30 dní, pak smazání | Minimalizace; vypršený certifikát nelze použít | Job `certificate.material_purged` |
| `money_s3_exports` (soubory XML) | 12 měsíců | Odvoditelné z DB | Job |
| `audit_logs` | **24 měsíců** (v2) | Bezpečnostní zájem | Job (v2) |
| Aplikační logy | 30–90 dní (bezpečnostní až 12 měsíců) | Provoz, bezpečnost | Rotace v self-hosted Loki a na disku |
| `failed_jobs` | 30 dní | Provoz | `queue:prune-failed` |
| Session v Redis | doba nečinnosti (kap. 3.1) | Provoz | TTL |
| Pozvánky a reset hesla | 48 h / 60 min | Bezpečnost | Expirace tokenu |
| Zálohy | 30 dní (v2) | Obnova | Rotace; po výmazu se osobní údaje v zálohách nepromítají zpětně, ale zmizí rotací do 30 dní |
| Uživatelský účet po odchodu | Okamžitá deaktivace (`disabled_at`); osobní údaje se po 12 měsících pseudonymizují (odkazy `user_id` na dokladech a v auditu zůstanou) | Auditní stopa vs. minimalizace | Job |
| Metriky a chybové záznamy (self-hosted) | ≤ 90 dní | Provoz | Retence v Prometheus/Loki/GlitchTip |

* **Mazání nesmí rozbít daňovou stopu:** firmy a uživatelé s doklady se **neruší (hard delete)**, jen archivují/deaktivují (kap. 7). Nepřípustné je „smazat firmu“ s doklady v rámci retenční lhůty; UI nabízí export dat a archivaci.
* **Retenční job** běží pod samostatným DB účtem s oprávněním DELETE jen na vyjmenované tabulky a vždy zapisuje `retention.purged` (počty, ne obsah).

### 12.4 Práva subjektů údajů a informování

* **Transparentnost (čl. 13):** informace o zpracování pro zákazníky na dokladu/QR odkazem na stránku správce (text připravuje správce); formulace v patičce dokladu (kap. 6.1) je krátká.
* **Žádosti (čl. 15–22):** postup „najdi podle čísla dokladu nebo e-mailu“ (vlastník), export dat subjektu (doklady, e-mail) v čitelném formátu; lhůta 1 měsíc. **Výmaz** (čl. 17) se u dokladů v retenční lhůtě odmítne s odkazem na čl. 17 odst. 3 písm. b (zákonná povinnost); **oprava** se řeší **opravným dokladem**, ne úpravou původního (kap. 4.3); **omezení zpracování** = označení záznamu. Žádost se eviduje (tabulka `data_subject_requests` nebo interní registr: datum, typ, způsob vyřízení, lhůta).
* **Souhlas a cookies:** aplikace používá jen **nezbytné** cookies (session, XSRF); žádné analytické ani marketingové cookies → bez cookie banneru; ověřit po přidání jakéhokoli sledování (záznam relací a analytické skripty vypnout).
* **Marketing:** zákazník dostává e-mail jen s dokladem; žádné marketingové použití bez souhlasu (kap. 6.1).

### 12.5 Incidenty (porušení zabezpečení)

* Detekce a vyhodnocení (R5, R10): podezření → záznam → klasifikace (únik osobních údajů? rizika?); **oznámení dozorovému úřadu (Úřad pro ochranu osobních údajů) do 72 hodin** od zjištění, pokud je pravděpodobné riziko (čl. 33); informování subjektů při vysokém riziku (čl. 34); záznam o každém incidentu, i neoznámeném; kontakty a šablony oznámení připraveny předem.
* **Odlišnost od daňového oznámení:** zneužití EET certifikátu se oznamuje **správci daně** (§ 14, kap. 3.2), nezávisle na GDPR oznámení.

### 12.6 Posouzení vlivu (DPIA) a bezpečnost zpracování

* Podle povahy zpracování (běžné doklady, malý rozsah, bez systematického sledování) se DPIA **pravděpodobně nevyžaduje**; závěr se zdokumentuje jako „předběžné posouzení“ **[neověřeno: nutno potvrdit pověřencem/právníkem]**.
* **Bezpečnost zpracování (čl. 32):** pseudonymizace tam, kde to jde (auditní logy bez obsahu), šifrování (TLS, certifikát v DB, disk, zálohy), důvěrnost (role, 2FA), obnovitelnost (11.5), pravidelné testování (kap. 13).

---

## 13. Testovací strategie a zajištění kvality

> Nová kapitola ve v3; rozšiřuje seznam testů z 9.4 (zachován a platí).

### 13.1 Pyramida testů a pravidla

* **Unit (Pest):** výpočty DPH/zaokrouhlení (zlaté tabulky vstup → výstup, vč. 10 000 Kč, slev, více sazeb, hotovostního vyrovnání, záporných částek storna), generátor SPAYD (limity polí, VS), validátory EET masek (kap. 5.3), mapování Money S3. Cíl pokrytí **≥ 90 %** modulů výpočtů, EET a exportu, ostatní ≥ 70 % (orientační hodnoty); **mutační testy** (Infection) na výpočty jako volitelné doplnění.
* **Feature/integrační (proti MariaDB v CI):** v2 položky (izolace firem, matice práv, číslování, idempotence, storno, export bez duplicit, mockované EET), navíc: souběh (paralelní procesy), migrace (nové schéma + předchozí kód), retenční joby (dry-run a ostré), rekoncilace, fronty (Horizon testovací režim), e-mail (mailer fake + obsah), PDF (zlatý soubor/struktura), **více jednotek, zařízení a certifikátů** (řady a čísla na zařízení bez kolize při souběhu dvou zařízení, výběr zařízení při vystavení, zařízení s vypršelým certifikátem se nenabízí, `id_jednotky`/`id_pokl` v `eet_submissions` neměnné, odeslání aktuálním certifikátem zařízení, výstrahy a canary za každý certifikát) a **hotovostní zaokrouhlení jen u hotovosti** (kap. 4.1; platba QR bez zaokrouhlení, `CHECK` v DB), **certifikát u tržby** (kap. 5.7: snapshot `registered_*` při potvrzení a snapshot u každého pokusu, jednorázový zápis a trigger proti změně, výměna certifikátu za běhu s čekajícími tržbami, nový pokus novým certifikátem, běžící pokus si drží starý, ruční odeslání starším certifikátem povoleno jen pro `replaced` platný certifikát téže firmy a prostředí a odmítnuto pro `revoked`, vypršený a cizí, odmítnutí podpisu vypršeným certifikátem, certifikát se nemaže, smazání materiálu po `expires_at + 30 dní` nezmění snapshot, potvrzený pokus přežije retenční job, zobrazení v detailu jen vlastníkovi, audit `eet.confirmed` a `eet.resend_with_certificate`) a **příznak EET v exportu Money** (kap. 8: `PokDokl` vždy s `EETOdesl`, hodnota 2 u `sent` a 3 u `not_applicable`/`voided`, doklady čekající na EET se nezařadí, `CertEET` ze snapshotu, `FaktVyd` bez `ZpusobUhr` 5/6 a bez hradícího dokladu, validace proti XSD Money).
* **ARES a založení firmy (kap. 3.3):** unit testy kontrolního součtu IČO (platné, neplatné, doplnění nul, 7 číslic, nečíselné vstupy) a mapperu na syntetických odpovědích (právnická osoba s DIČ a bez DIČ, zaniklá, sídlo mimo ČR, PSČ jako číslo, chybějící a nová pole, **fyzická osoba s `dic` ve tvaru rodného čísla, které se nesmí objevit v odpovědi, cache, logu ani auditu**); HTTP fake pro 200, 400, 404, 500, timeout, pomalou odpověď, nadměrnou odpověď, přesměrování (odmítnuto), neplatný JSON a špatný `Content-Type`; cache (TTL, 404, marker FO, zámek proti stampede), rate limiter a jistič; feature testy endpointu (nepřihlášený 401, bez práva `company.create` 403, CSRF, validace vstupu, audit událostí, ruční založení při nedostupném ARES, kontrolní součet IČO i při ručním založení, unikátnost IČO); test CSP `connect-src 'self'`; kontraktní test proti živému ARES jednou denně mimo PR (nezávazný, na IČO státní instituce) pro včasné zachycení změn rozhraní; CI neprovádí reálná volání ARES.
* **Kontraktní testy EET:** vygenerovaná zpráva se validuje proti `EETXMLSchema.xsd`; podpis se ověří referenčním certifikátem; scénáře mock serveru: úspěch, -1, 2, 3, 4, 6, 7, 8, timeout, pomalá odpověď (2,9 s, 3,1 s), neplatný podpis odpovědi, odpověď s `test=true` v produkčním režimu, duplicita; **noční běh proti Playgroundu** FS (nevyhodnocuje se jako blokující pro PR).
* **Spouštěč QR (kap. 4.2.1):** testy idempotence (dvakrát a souběžně z dvou procesů → jedna tržba, jedno `sale_at`), všechny kanály prezentace (obrazovka, tisk, e-mail, PDF, historie), že kontrolní náhled a export nic nespouští, že PDF z historie pro `awaiting_trigger` neobsahuje QR, storno před i po zobrazení, zobrazení při nedostupném serveru a při ztracené odpovědi, denní přehled neprezentovaných dokladů.
* **Determinismus PDF (kap. 6.3):** referenční sada `render_data` × zmrazené verze šablon se vykreslí a porovná s očekávaným otiskem; test běží při změně šablon, DomPDF, fontů, PHP a obrazu; namátková kontrola dokladů proti `pdf_first_hash`.
* **DST a časové zóny:** testy `dat_trzby` kolem přechodu na letní/zimní čas (poslední neděle března/října), půlnoc a přelom roku (roční řada, kap. 3.2), serverový čas UTC vs. `Europe/Prague`.

### 13.2 E2E a zařízení

* **Playwright** s projekty WebKit (emulace iPhone SE/15 a iPad), Chromium; scénáře: přihlášení + 2FA, vystavení hotovostního dokladu (plátce/neplátce), převod s QR, storno, tisk (Web Share mock), e-mail, export, pád sítě a opakování se stejným klíčem, vypršení session, přepnutí firmy. Emulace WebKitu **nenahrazuje** reálné zařízení.
* **Reálná zařízení před každým vydáním (smoke):** nejméně jeden iPhone a jeden iPad na podporovaných iOS/iPadOS (výchozí předpoklad k **[OQ-10]**: dvě poslední hlavní verze iOS/iPadOS, nejméně jeden iPhone a jeden iPad), včetně standalone PWA, klávesnice, safe area, Web Share, tisk na každý podporovaný model tiskárny (kap. 6.2). Registr zařízení a výsledků.
* **Přístupnost:** `axe-core` v E2E (WCAG 2.2 AA), ruční VoiceOver průchod hlavních toků před vydáním; kontrola kontrastu a dynamické velikosti textu.

### 13.3 Výkon a odolnost

* **Výkonové testy (k6):** scénáře: (1) běžný provoz 20 uživatelů/10 dokladů/min na firmu, 50 firem; (2) špička 3× běžné; (3) soak 2–4 h; (4) souběh vystavení v jedné firmě (zámek čítače, `lockForUpdate`) — sledovat čekání na zámek; (5) export 10 000 dokladů; (6) PDF generování při zátěži. Měřit proti NFR z 11.4; mock FS s latencí 0,3–2,9 s.
* **Chaos/odolnost:** zabití workeru uprostřed odeslání (idempotence tržby), restart `app` při migraci, plný disk, nedostupný Redis, nedostupný SMTP, výpadek FS po dobu 48 h (simulace `deadline_at`), rozjeté hodiny (+/− 60 s).

### 13.4 Bezpečnostní testy

* SAST (Larastan, Semgrep s pravidly pro PHP/Laravel), skenování závislostí a obrazů (kap. 10.5), skenování tajemství, **DAST** (OWASP ZAP baseline) proti stagingu, kontrola hlaviček (CSP Report-Only → enforce), test všech tras vs. policy (kap. 9.5), **externí penetrační test**: pro vlastní MVP je volitelný a nahrazuje ho interní průchod kontrolním seznamem z 9.5 a ZAP baseline; **před nabídnutím služby dalším poplatníkům je povinný** (izolace firem, práce s certifikátem, QR/IBAN) **[rozhodnutí autora, OQ-1]**.

### 13.5 Akceptace a definice hotovo

* **UAT:** pokladní a vlastník vybrané firmy projdou skripty (otevření směny, 20 dokladů mix hotovost/QR, storno, tisk, e-mail, export a import do Money S3 (po MVP), nahrání certifikátu, simulovaný výpadek FS).
* **Definice hotovo (DoD) pro funkci:** testy (unit + feature), policy + test izolace, audit událostí, logování bez osobních údajů, dokumentace a runbook (pokud je provozní), migrace v souladu s 10.3, přístupnost, schváleno CI.
* **Quality gate pro vydání:** zelené testy, bez HIGH/CRITICAL zranitelností, výkon v mezích NFR, test obnovy záloh v posledním čtvrtletí, aktuální runbooky.

---

## 14. Navrhovaný postup implementace (Roadmap)

**[rozhodnutí autora, OQ-8]** První verze je určena **pro vlastní použití od 1. 1. 2027**, tedy v pilotním období EET (ostrý provoz od 1. 2. 2027, kap. 1). Fáze 1–5 z v2 zůstávají (stejná čísla a témata), v3 přidává Fázi 0 a Fázi 6 a rozděluje obsah na **MVP** (nutné pro vlastní provoz) a **po MVP**. Prvky potřebné jen pro prodej služby dalším subjektům (SaaS) jsou odložené a nejsou v žádné fázi MVP.

**Kritická cesta:** pořadí není 1 → 2 → 3 → 4 → 5, ale **1 → 2 → 4 → 3 → 5**. Do MVP patří odesílání tržeb do EET (fáze 4) a tisk přes Web Share v nejjednodušší podobě (fáze 3); evidenční export do Money S3 (fáze 5) a ostatní zpřesnění následují po spuštění. Termín 1. 1. 2027 je pevný, rozsah se proto drží minimální. Pokud některý prvek MVP nebude do spuštění hotový, platí záložní postup z 11.6 (MOJE eet FS, ruční doklady). Pilot v lednu 2027 snižuje sankční riziko prvních týdnů, ale informace o jeho režimu je informativní (kap. 1), takže na ní plán nestaví.

### Definice MVP (v1.0, vlastní provoz)

* **Doklady a výpočty:** hotovost a QR převod (bez karet, OQ-2), plátce i neplátce, více položek, limit 10 000 Kč, odběratel nad limit, pravidla výpočtu z 4.1 se zlatými testy včetně **hotovostního zaokrouhlení na celé koruny** (OQ-5), `render_data` při vystavení, jedno **plné** storno (OQ-4), nepodporované situace blokované a potvrzení rozsahu při založení firmy (OQ-7).
* **EET:** odeslání dle kap. 5 (hotovost při vystavení, QR převod při zobrazení QR dle 4.2.1), **více evidenčních jednotek, zařízení a certifikátů** s řadami na zařízení a výběrem zařízení při vystavení (OQ-6) a **neměnným záznamem certifikátu použitého u každé tržby** (kap. 5.7), retry do 48 h, ruční nahrání a obnova certifikátů, onboarding firmy, canary v ověřovacím módu, výstrahy P1, denní rekoncilace po zařízeních, přehled `awaiting_trigger`.
* **Založení firmy:** ruční vyplnění s validací IČO a **předvyplnění z ARES** (kap. 3.3; jen právnické osoby, OQ-16).
* **Tisk a PDF:** PDF vykreslené z `render_data` verzovanou šablonou (verze `v1`), Web Share se záložními cestami, e-mail, test na reálném iPhonu, iPadu a jednom modelu tiskárny (OQ-10, výchozí předpoklad).
* **Bezpečnost a provoz:** Fortify, povinné 2FA vlastníka, role `owner` a `cashier` (OQ-13), Policies, izolace firem a její testy, audit, Docker Compose se základním hardeningem (bez root, interní síť, tajemství v souborech), **zálohy včetně binlogů a kopie mimo hostitele s prokázaným testem obnovy**, JSON logy, Laravel Pulse a vlastní watchdog v plánovači, externí kontrola dostupnosti a heartbeat na druhém stroji, **vše self-hosted bez SaaS** (OQ-11), CI se základními kontrolami, runbooky R1–R5 a záložní postup.
* **Odloženo po MVP (v tomto pořadí důležitosti):** (1) **evidenční export do Money S3** (fáze 5) se zkušebním importem, nejpozději před prvním přiznáním k DPH (OQ-9); (2) **automatická obnova certifikátů** přes REST API CA EET, nejpozději dlouho před koncem platnosti prvního certifikátu (366 dní), do té doby ruční obnova z DIS+; (3) retenční joby (zejména vynulování `customer_email` po 90 dnech) a záznam o zpracování; (4) úplná verifikace determinismu PDF (CI záznamy, čtvrtletní kontrola) a plné E2E, výkonové a chaos testy; (5) rozdělení Redis na dvě instance, Loki, Prometheus, Alertmanager a Grafana (profil `monitoring`), případně GlitchTip; (6) volitelná poznámka o spolehlivosti plátce z registru ADIS a porovnání existující firmy s ARES; (7) **SaaS prvky** (kap. 1) a externí penetrační test; (8) DR cvičení se zkouškou nové instalace a případný warm standby. Mimo plán (rozhodnutí autora): karty a smíšené platby, částečné storno, fyzické osoby, další role, PIN, passkeys, další jazyky a měny.
* **Go / no-go před 1. 1. 2027:** v DIS+ aktivní EET, evidenční jednotka(y) a platné produkční certifikáty; úspěšné volání v ověřovacím módu v produkci za každé zařízení; mock a playground testy zelené; kopie záloh mimo hostitele a vyzkoušená obnova; fungující alert P1 a externí heartbeat; vyzkoušený záložní postup; potvrzení postupu u QR převodu aspoň dotazem na Finanční správu nebo konfigurací `eet_qr_trigger` (kap. 4.2.1); potvrzení u FS nebo poradce k `celk_trzba` při hotovostním zaokrouhlení (kap. 4.1).

0. **Fáze 0 – Rozhodnutí a předpoklady (většinou hotovo rozhodnutími autora):** uzavřeno OQ-1, 2, 3, 4, 5, 6, 7, 8, 9, 11, 12, 13, 14, 15, 16; otevřené zůstává OQ-10 s výchozím předpokladem (kap. 1). Aktivace EET v DIS+ (od 1. 11. 2026), evidenční jednotky, testovací a produkční certifikáty; stažení specifikací (WSDL, XSD, playground); výběr hostingu a druhého stroje pro kopii záloh a monitoring, SMTP; repozitář a kostra CI (10.2); threat model (9.5); dotaz na Finanční správu k QR spouštěči (4.2.1) a k zaokrouhlené `celk_trzba`; potvrzení u účetního, že stačí archivovat datový záznam místo PDF (6.3) a že mu stačí rozpis po sazbách v Money (8); vzorky Money S3 (golden file) se připraví před fází 5, ne před MVP.
1. **Fáze 1 – Základ, bezpečnost a správa firem (MVP):** Laravel 13 + PHP 8.5 + Inertia 3 + React (TypeScript) + MUI, Docker Compose (`app`, `horizon`, `scheduler`, MariaDB, Redis; v MVP může stačit jedna Redis instance s `noeviction`) na Docker svazcích za Nginx Proxy Manager, entrypoint s migracemi (`--isolated`), `DB_CONNECTION=mariadb`, UUIDv7, `STRICT_TRANS_TABLES`, **Fortify**, Argon2id, povinné 2FA vlastníka, session pokladny, TrustProxies/TrustHosts, hlavičky a CSP (`connect-src 'self'`), multi-tenant Policies a scope podle 1 a 3.1, správa firem a uživatelů, **správa evidenčních jednotek, zařízení, certifikátů a řad (3.2)**, **založení firmy s validací IČO a předvyplněním z ARES (3.3): `AresClient` a `AresCompanyMapper` (allowlist polí, odmítnutí fyzických osob), endpoint s policy `company.create`, rate limit, cache, jistič a ruční záložní cesta, audit `company.ares_lookup`, testy z 13.1**, auditní události; CI základ (10.2), základní hardening (10.4), tajemství v souborech, dva DB účty, JSON logy, Laravel Pulse, `ops:watchdog`, health endpointy a externí kontrola dostupnosti s heartbeat na druhém stroji (11.2), **zálohy s binlogem, kopie mimo hostitele a první test obnovy** (11.5), runbooky R2 a R7. *Po MVP:* Loki, Prometheus, Alertmanager, Grafana (profil `monitoring`), dvě Redis instance, volitelná poznámka ADIS (3.3, bod 14).
2. **Fáze 2 – Jádro dokladů a výstupy (MVP):** dynamický formulář, výpočty přes `brick/money` podle 4.1 (zlaté testy) včetně hotovostního zaokrouhlení, `vat_rates`, krátká transakce čísla se zámkem řady zařízení, roční přechod řady, idempotence, snapshot dodavatele a **`render_data`**, SPAYD na serveru s číselným VS, `payment_status`, blokace nepodporovaných situací, jedno plné storno (před i po zobrazení QR, 4.2.1), stránkované denní seznamy, e-maily ve frontě `mail`, neměnnost dokladů i v DB, validace formátů EET (5.3). *Po MVP:* plné E2E sady.
3. **Fáze 3 – Mobilní tisk (iPhone/iPad) a PWA (MVP v nejjednodušší podobě):** PDF vykreslené z `render_data` šablonou `v1` (58 mm / 80 mm, podmnožina fontu, řádky zaokrouhlení), krátkodobá cache, `Web Share API` se záložními cestami a příprava PDF před klepnutím, PWA manifest bez cache autentizovaných stránek, iOS UX základ (safe area, `dvh`, klávesnice, standalone session), test na reálných zařízeních a jednom modelu tiskárny. *Po MVP:* verifikace determinismu (CI záznamy, `pdf_first_hash`, čtvrtletní kontrola, 6.3), ESC/POS, plný audit přístupnosti.
4. **Fáze 4 – Přímá integrace EET 2.0 (MVP):** SOAP/XML klient dle `EETServiceSOAP.wsdl` a `EETXMLSchema.xsd` (rozhraní v1.2, zpráva v4), testy proti mocku a Playgroundu, oddělená produkční konfigurace (TLS, podpis odpovědi, příznak `test`), šifrovaná správa **více certifikátů** (ruční obnova, expirace za každý, výměna s ověřením, ruční odeslání starším certifikátem), neměnná data tržby v `eet_submissions` a `eet_attempts` s `id_jednotky` a `id_pokl` zařízení a **snapshotem certifikátu každé tržby** (kap. 5.7), **spouštěč QR a stavy `awaiting_trigger` a `voided`** (4.2.1), klasifikace chyb (5.4), fronta `eet` s atomickým převzetím, plánovač, canary za certifikát (5.5), výstrahy P1, denní rekoncilace po zařízeních a přehled neprezentovaných dokladů, runbooky R1 až R5, záložní postup (11.6), **spuštění pro vlastní použití 1. 1. 2027**. *Po MVP:* automatická obnova certifikátů přes REST API CA EET.
5. **Fáze 5 – Evidenční export do Money S3 a bezpečnostní zpřesnění (po MVP):** generátor XML přes `XMLWriter` (`PokDokl`, `FaktVyd`), zjednodušené mapování z kapitoly 8 (rozpis po sazbách, bez stavu úhrady a bez párování) s **příznakem `EET/EETOdesl = 2` a údaji o tržbě a certifikátu** v každém hotovostním dokladu, golden file z reálné agendy v nejnovější verzi Money, zkušební import a ověření, že Money importované doklady **neodešle do EET** (příznak, nastavení Money, kontrola po každé aktualizaci), znovustažení a reset exportu, kontrola součtů proti aplikaci; retenční joby a záznam o zpracování (12.3, 12.2); bezpečnostní zkouška podle 9.4 a 13.4 bez povinného externího testu (ten až před SaaS); výkonové testy a DR cvičení (13.3, 11.5).
6. **Fáze 6 – Provozní zralost a hypercare:** týdenní přezkum alertů a rekoncilace v prvních měsících, uzávěrka dne s kontrolou dokladů v `awaiting_trigger`, vyhodnocení pilotu a konec ledna 2027 (go-live ostrého provozu 1. 2. 2027), šablona post-mortem, sledování změn zákona a specifikace EET (eet.gov.cz) i změn rozhraní ARES, roční plán upgradů (10.6), čtvrtletní test obnovy, roční revize bezpečnosti a retenčních dob. **Samostatný výhled (mimo MVP):** příprava SaaS podle kap. 1 (billing, SLA, DPA, nadřazený účet, klíče na zákazníka, externí pentest).
