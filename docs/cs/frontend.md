# Frontend: 17 obrazovek v prohlížeči

[English](../en/frontend.md) · [Úvod](../../README.md) · [HTTP rozhraní](http-api.md) · [Pracovní postupy](process-flows.md)

Komponentu Inertia vybírá Laravel; UI nemá vlastní tabulku rout ani veřejné JSON API. `resources/js/app.tsx` načítá `./Pages/**/*.tsx`, připojuje React 19, téma MUI/CssBaseline a obal `Notices`, předává nonce CSP z HTML. V PHP/TypeScript používejte anglické identifikátory, v UI české popisky, validace a oznámení. Datové hodnoty jako `awaiting_trigger` neměňte kvůli překladu; `features/documents/labels.ts` je překládá až pro zobrazení.

Stránky se načítají podle potřeby. Vite sestaví společný balík pro React a samostatné balíky jednotlivých stránek. Při otevření přihlášení se tak nestahují všechny obrazovky dokladů a nastavení.

`HandleInertiaRequests` dodává `auth.user` (id/jméno/e-mail/potvrzení 2FA nebo null), souhrn firmy/nejbližší expiraci aktivního certifikátu, roli, členství, úspěch/chybu ve flash a validační chyby Inertia. Jednotlivé stránky mají navíc vlastní props. `Layout` poskytuje vstup k výběru firmy, dole **Dnes / Vystavit**, vlastníkovi **Export** a odkazy na nastavení. `Notices` skládá chyby polí do dialogu, ukazuje úspěch přes snackbar a poskytuje asynchronní potvrzovací a chybové dialogy. Oprávnění ověřuje server. V HTTP soupisu jsou i akce bez tlačítka.

## Mapa obrazovek

Ke komponentě v tabulce patří cesta pod `resources/js/Pages` s příponou `.tsx`. „Člen“ zahrnuje obě role v aktivní firmě.

| Komponenta · vstupní URL | Kdo | Úloha a skutečné chování |
|---|---|---|
| `Auth/Login` · `/login` | Host | **Přihlášení**: e-mail/heslo pro Fortify, odkaz na registraci. Pokračuje na původní cíl nebo na ověření 2FA. |
| `Auth/Register` · `/register` | Host | **Nový účet**: jméno, e-mail, heslo dvakrát, zobrazení chyb polí. Vytvoří uživatele, ne firmu. |
| `Auth/ForgotPassword` · `/forgot-password` | Host | **Obnova hesla**: žádost o zaslání odkazu e-mailem. Heslo se tím nezmění. |
| `Auth/ResetPassword` · `/reset-password/{token}` | Host | **Nové heslo**: předá token z cesty a e-mail z props do formuláře; odešle heslo a jeho potvrzení. |
| `Auth/ConfirmPassword` · `/user/confirm-password` | Přihlášený | **Potvrďte heslo**: opětovné ověření před citlivou operací s účtem, ne formulář změny hesla. |
| `Auth/TwoFactorChallenge` · `/two-factor-challenge` | Rozpracované přihlášení | **Ověřovací kód**: odešle kód z ověřovací aplikace. Fortify umí i záložní kód, formulář ale ukazuje jen pole kódu z aplikace. |
| `Auth/TwoFactorSetup` · `/two-factor/setup` | Přihlášený | **Dvoufázové ověření**: používá `enabled,confirmed`; případně zapne 2FA, načte QR/kódy, při 423 si vyžádá heslo a pokračuje; potvrdí kód. Záložní kódy patří pouze do bezpečného úložiště uživatele. |
| `Companies/Index` · `/companies` | Přihlášený | **Firmy**: členství, role, aktivní/archiv, počet dokladů. Přepnutí; vlastník po potvrzení smaže firmu bez dokladů, nebo archivuje firmu s doklady. |
| `Companies/Create` · `/companies/create` | Smí založit firmu | **Nová firma**: volitelně předvyplní z ARES, zobrazí varování, dovolí ruční vstup a vyžádá souhlas s rozsahem. `icoCheck` popisuje kontrolu IČO. Po uložení vznikne aktivní firma. |
| `Documents/Index` · `/documents` | Člen | **Dnešní doklady**: aktuální pražský den, čas/číslo, částka, český popis platby/EET a počet starých nepotvrzených QR. Detail nebo potvrzení jednoho odeslání. Hromadné tlačítko zde není; server vždy kontroluje stav. |
| `Documents/Create` · `/documents/create` | Člen | **Nový doklad**: hotovost/QR/kontakt, zařízení při zapnuté EET, název/množství/cena, přidání řádků, náhled, podle potřeby odběratel a e-mail. Načtení/uložení/smazání šablony je oddělené od vystavení. |
| `Documents/Show` · `/documents/{document}` | Člen | Číslo, částka, řádky, EET/POK; vlastník vidí souhrn použitého certifikátu. Ruční odeslání, QR a potvrzení zaplacení u čekajícího kontaktního převodu, příprava/sdílení PDF, vlastník může stornovat. Není zde tlačítko pro zaslání dokladu e-mailem. |
| `Settings/Company` · `/settings/company` | Vlastník | **Nastavení firmy**: identita/adresa, plátcovství, banka, EET, šířka/patička tisku. IČO jen pro čtení. Změna IBAN/EIČ potřebuje heslo. |
| `Settings/Certificates` · `/settings/certificates` | Vlastník | **Certifikáty**: přehled metadat, nahrání souboru, názvu a hesla jako multipart. Soukromý klíč nelze stáhnout a heslo se nezobrazuje. |
| `Settings/Series` · `/settings/series` | Vlastník | **Číselné řady**: založení/přepnutí řady s rokem v prefixu, dalším číslem, druhem a případným zařízením; založení jednotky/zařízení a výběr certifikátu. |
| `Exports/Index` · `/exports` | Vlastník | **Export do Money S3**: vytvoření XML a seznam posledních počtů/dat. HTTP umí volitelné období a stažení podle ID, formulář ale nemá výběr období ani odkazy ke stažení historie. |
| `Audit/Index` · `/audit` | Vlastník | **Audit**: událost, pražský čas, případný postup/zpráva. Dostává jednu stránku výsledků, nikoli surové požadavky či log napříč firmami. |

## Kudy prochází akce v kódu

- **Vystavení:** `Documents/Create` vlastní rozepsaný formulář a jeden `crypto.randomUUID()` po dobu jeho připojení. Komponenty ve `features/documents` řeší platbu, řádky, odběratele a šablony. Výběr šablony změní vstupy, ale zachová klíč vystavení. Nový řádek má množství `1`, jednotku `ks` a DPH `21`; editor ukazuje název, množství a jednotkovou cenu, ne libovolná fiskální pole. `useDocumentPreview` počká 200 ms na ustálení platného vstupu, ruší zastaralé požadavky a ukáže chyby výpočtu. Fiskální částku nepočítejte na klientovi; náhled není doklad.
- **Prezentace vs. potvrzení:** `PaymentQr` odděluje zobrazení SVG od potvrzovacího dialogu. **Zrušit** musí ponechat čekající tržbu beze změny. `ReceiptActions` řeší výzvy pro odeslání a storno; povolení posoudí server. `PdfActions` před zpřístupněním **Sdílet / tisk** ověří MIME a začátek souboru `%PDF-`. Je-li dostupné sdílení souborů, předá PDF systému; jinak otevře prezentační PDF. Není to ovladač tiskárny.
- **Nastavení 2FA:** `features/two-factor` odděluje stav nastavení, potvrzení hesla a načtení kódu. Pokud se po zapnutí zablokuje čtení QR, po potvrzení hesla na ně navazuje místo opětovného generování klíče. Rozlišujte chybu HTTP/validace a chybějící seznam záložních kódů.
- **Volání:** pro stránky a akce s přesměrováním formuláře/router Inertia, pro JSON stejného původu a CSRF `lib/http.ts`, pro PDF binární fetch, pro certifikáty multipart. `components/CompanyAddressFields.tsx` sdílejí založení a úprava firmy. Neukládejte hesla, záložní kódy ani platební QR/PDF mezi testovací artefakty.

## Ověření

Použijte lockfily a verzovaný `.npmrc` (vypnuté instalační skripty). CI cílí na Node 24 a PHP 8.5. V kořeni projektu:

```sh
composer install
npm ci
npm run format:check
npm run lint
npm run typecheck
npm run test:unit
npm run build
npx --no-install playwright install chromium webkit
npm run test:e2e
```

V linuxovém CI nainstalujte prohlížeče **včetně systémových závislostí** přes `npx --no-install playwright install --with-deps chromium webkit`. Před E2E musí Vite vytvořit `public/build/manifest.json`. Vývojářský `.env`, běžící aplikace, externí databáze ani živé přihlašovací údaje nejsou potřeba.

Prettier kontroluje formát, ESLint považuje varování za chyby, TypeScript kontroluje typy bez generování výstupu. Vitest/Testing Library v jsdom prověřuje zastaralý/chybný náhled, klíč vystavení a šablony, potvrzení QR, připravenost PDF/náhradní otevření a pokračování po heslu pomocí simulovaných požadavků. Playwright v `tests/browser/fixtures.ts` pro každý test spustí místní PHP server s jednorázovou SQLite a novým klíčem. Používá skutečné přihlášení, CSRF, routy a vykreslené stránky, **simulovanou EET**, relace/cache v DB, poštu v poli a synchronní fronty. Chromium pokrývá vystavení ze šablony, oddělení firem, QR a potvrzení pokladním, kontroly rolí/CSRF i PDF a navigaci. Mobilní WebKit kontroluje navigaci a předání PDF ke sdílení; systémové sdílení je nahrazené, nejde o fyzickou tiskárnu ani banku. Doplněk [testů PHP](backend.md#ověření), nikoli test přijetí produkční EET či pošty.
