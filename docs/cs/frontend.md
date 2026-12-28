# Frontend: 24 obrazovek v prohlížeči

[English](../en/frontend.md) · [Úvod](../../README.md) · [HTTP rozhraní](http-api.md) · [Pracovní postupy](process-flows.md)

Komponentu Inertia vybírá Laravel; UI nemá vlastní tabulku rout ani veřejné JSON API. `resources/js/app.tsx` načítá `./Pages/**/*.tsx`, připojuje React 19, téma MUI/CssBaseline a obal `Notices`, předává nonce CSP z HTML. V PHP/TypeScript používejte anglické identifikátory, v UI české popisky, validace a oznámení. Datové hodnoty jako `awaiting_trigger` neměňte kvůli překladu; `features/documents/labels.ts` je překládá až pro zobrazení.

Stránky se načítají podle potřeby. Vite sestaví společný balík pro React a samostatné balíky jednotlivých stránek. Při otevření přihlášení se tak nestahují všechny obrazovky dokladů a nastavení.

`HandleInertiaRequests` dodává `auth.user`, aktivní firmu, roli, členství, přepínače funkcí, stav fronty EET, upozornění na certifikát, flash a validační chyby. Jednotlivé stránky mají vlastní props a nesmějí použít název sdíleného propu.

## Struktura

| Složka | Obsah |
|---|---|
| `Pages/` | Jen skládá obrazovku z komponent; žádná navigace ani layout. |
| `layouts/` | `AppLayout` (firma v liště, spodní navigace **Dnes / Vystavit / Menu**) a `AuthLayout` (bez navigace). `app.tsx` je přiřazuje jako trvalé layouty. |
| `features/<oblast>/components` | Tabulky, řádky a formuláře jedné oblasti (`documents`, `companies`, `eet`, `users`, `series`, `certificates`, `exports`, `audit`, `auth`, `two-factor`). |
| `components/ui` | Mikrokomponenty: `DataTable` a `DataTableRow` (na telefonu karty, od 768 px tabulka), `StatusChip`, `Money`, `ConfirmButton`, `FormField`, `CheckboxField`, `Page`, `PageHeader`, `EmptyState`, `Pagination`, `LinkButton`. |

Pravidla pro nové obrazovky: v aplikaci odkazujte přes Inertia `Link`/`LinkButton`, ne `<a href>` (soubory ke stažení jsou výjimka). Částky ze serveru zobrazujte přes `Money`; v Reactu je nepočítejte. Potvrzované akce přes `ConfirmButton`. V buňce tabulky nastavte `long` jen u volného textu. Rozepsaný formulář hlaste přes `useUnsavedDraft`, aby se přepnutí firmy nejdřív zeptalo.

## Mapa obrazovek

Ke komponentě v tabulce patří cesta pod `resources/js/Pages` s příponou `.tsx`. „Člen“ zahrnuje obě role v aktivní firmě.

| Komponenta · vstupní URL | Kdo | Úloha a skutečné chování |
|---|---|---|
| `Auth/Login` · `/login` | Host | **Přihlášení**: e-mail a heslo, **Zapomenuté heslo**, **Založit účet** jen při zapnuté registraci. Pokračuje na původní cíl, ověření 2FA nebo změnu dočasného hesla. |
| `Auth/Register` · `/register` | Host | **Nový účet**: jméno, e-mail, heslo dvakrát, zobrazení chyb polí. Vytvoří uživatele, ne firmu. |
| `Auth/ForgotPassword` · `/forgot-password` | Host | **Obnova hesla**: žádost o zaslání odkazu e-mailem. Heslo se tím nezmění. |
| `Auth/ResetPassword` · `/reset-password/{token}` | Host | **Nové heslo**: předá token z cesty a e-mail z props do formuláře; odešle heslo a jeho potvrzení. |
| `Auth/ChangePassword` · `/password/change` | Dočasné heslo | **Zvolte si vlastní heslo**: povinné po pozvánce. |
| `Auth/ConfirmPassword` · `/user/confirm-password` | Přihlášený | **Potvrďte heslo**: opětovné ověření před citlivou operací s účtem, ne formulář změny hesla. |
| `Auth/TwoFactorChallenge` · `/two-factor-challenge` | Rozpracované přihlášení | **Ověřovací kód**: kód z ověřovací aplikace, nebo po přepnutí záložní kód. Jen při zapnutém 2FA. |
| `Auth/TwoFactorSetup` · `/two-factor/setup` | Přihlášený | **Dvoufázové ověření**: používá `enabled,confirmed`; případně zapne 2FA, načte QR/kódy, při 423 si vyžádá heslo a pokračuje; potvrdí kód. Záložní kódy patří pouze do bezpečného úložiště uživatele. |
| `Companies/Select` · `/companies/select` | Přihlášený | **Výběr firmy**: první obrazovka po přihlášení, volba výchozí firmy. |
| `Companies/Index` · `/companies` | Přihlášený | **Firmy**: tabulka (na telefonu karty) s rolí, stavem a počtem dokladů; přepnutí, smazání prázdné nebo archivace firmy s doklady. |
| `Companies/Create` · `/companies/create` | Smí založit firmu | **Nová firma**: volitelně předvyplní z ARES, zobrazí varování, dovolí ruční vstup a vyžádá souhlas s rozsahem. `icoCheck` popisuje kontrolu IČO. Po uložení vznikne aktivní firma. |
| `Companies/NoAccess` · `/no-access` | Bez firmy | Informace, že účet nemá přístup k žádné firmě. |
| `Documents/Index` · `/documents` | Člen | **Dnešní doklady**: číslo (odkaz), čas, částka, platba, stav EET; administrátor může jeden doklad odeslat. **Hledat starší doklady** podle data, čísla nebo nepotvrzených QR. |
| `Documents/Create` · `/documents/create` | Člen | **Nový doklad**: hotovost/QR/kontakt, zařízení při zapnuté EET, název/množství/cena, přidání řádků, náhled, podle potřeby odběratel a e-mail; administrátor může zapsat prodej dodatečně. Načtení/uložení/smazání šablony je oddělené od vystavení. |
| `Documents/Show` · `/documents/{document}` | Člen | Částka, stav EET a POK, položky; QR a potvrzení u kontaktního převodu, PDF pro tisk a sdílení, **Poslat e-mailem**; administrátor ruční odeslání a storno. |
| `Eet/Queue` · `/eet/queue` | Administrátor | **Fronta EET**: vypínač odesílání, neodeslané tržby, odeslání jedné nebo všech. |
| `Eet/Transactions/Index` · `/eet/transactions` | Administrátor | **Audit EET**: komunikace s EET s filtry. |
| `Eet/Transactions/Show` · `/eet/transactions/{transaction}` | Administrátor | Jedna zpráva se všemi údaji a oběma XML. |
| `Exports/Index` · `/exports` | Administrátor | **Export pro účetní**: program (Money S3, Pohoda), období podle data plnění, náhled počtu, vytvoření a historie se stažením. |
| `Settings/Users` · `/settings/users` | Administrátor | **Uživatelé**: pozvání, role, opětovná pozvánka a odebrání. |
| `Settings/Company` · `/settings/company` | Administrátor | **Nastavení firmy**: identita/adresa, plátcovství, banka, EET, šířka/patička tisku. IČO jen pro čtení. Změna IBAN/EIČ potřebuje heslo. |
| `Settings/Series` · `/settings/series` | Administrátor | **Číselné řady**: založení/přepnutí řady s rokem v prefixu, dalším číslem, druhem a případným zařízením; založení jednotky/zařízení a výběr certifikátu. |
| `Settings/Certificates` · `/settings/certificates` | Administrátor | **Certifikáty**: metadata a stav (aktivní, prošlý, zneplatněný), nahrání, zneplatnění a smazání nepoužitého. Soukromý klíč nelze stáhnout a heslo se nezobrazuje. |
| `Audit/Index` · `/audit` | Administrátor | **Audit**: událost, pražský čas, případný postup/zpráva. Dostává jednu stránku výsledků, nikoli surové požadavky či log napříč firmami. |

## Kudy prochází akce v kódu

`lib/companyHeader.ts` posílá se změnami `X-Company-Id` zobrazené firmy.

- **Vystavení:** `Documents/Create` vlastní rozepsaný formulář a jeden `crypto.randomUUID()` po dobu jeho připojení. Komponenty ve `features/documents` řeší platbu, řádky, odběratele a šablony. Výběr šablony změní vstupy, ale zachová klíč vystavení. Nový řádek má množství `1`, jednotku `ks` a DPH `21`; editor ukazuje název, množství a jednotkovou cenu, ne libovolná fiskální pole. `useDocumentPreview` počká 200 ms na ustálení platného vstupu, ruší zastaralé požadavky a ukáže chyby výpočtu. Fiskální částku nepočítejte na klientovi; náhled není doklad.
- **Prezentace vs. potvrzení:** `PaymentQr` odděluje zobrazení SVG od potvrzovacího dialogu. **Zrušit** musí ponechat čekající tržbu beze změny. `ReceiptActions` řeší výzvy pro odeslání a storno; povolení posoudí server. `PdfActions` před zpřístupněním **Sdílet / tisk** ověří MIME a začátek souboru `%PDF-`. Je-li dostupné sdílení souborů, předá PDF systému; jinak otevře prezentační PDF. Není to ovladač tiskárny.
- **Nastavení 2FA:** `features/two-factor` odděluje stav nastavení, potvrzení hesla a načtení kódu. Pokud se po zapnutí zablokuje čtení QR, po potvrzení hesla na ně navazuje místo opětovného generování klíče. Rozlišujte chybu HTTP/validace a chybějící seznam záložních kódů.
- **Volání:** pro stránky a akce s přesměrováním formuláře/router Inertia, pro JSON stejného původu a CSRF `lib/http.ts`, pro PDF binární fetch, pro certifikáty multipart. `features/companies/components/CompanyAddressFields.tsx` sdílejí založení a úprava firmy. Neukládejte hesla, záložní kódy ani platební QR/PDF mezi testovací artefakty.

## Ověření

Použijte lockfily a verzovaný `.npmrc` (vypnuté instalační skripty). CI cílí na Node 24 a PHP 8.6. V kořeni projektu:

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

Prettier kontroluje formát, ESLint považuje varování za chyby, TypeScript kontroluje typy bez výstupu. Vitest a Testing Library v jsdom ověřují náhled, klíč vystavení a šablony, QR a potvrzení, PDF, navigaci podle role, přepínač firem, frontu EET a export.

Playwright (`tests/browser/fixtures.ts`) spustí pro každý test místní PHP server s jednorázovou SQLite, **náhradní EET** a synchronní frontou; přihlášení, CSRF, routy i stránky jsou skutečné.

| Profil | Soubory | Co ověřuje |
|---|---|---|
| `chromium` | `receipts.spec.ts`, `mobile.spec.ts` | Vystavení, QR, EET fronta a audit, pozvánky, výběr a přepínání firmy, export se stažením. |
| `phone`, `tablet` (Chromium) | `responsive.spec.ts` | Každá obrazovka se vejde v šířkách 375/390 a 768/1024 px bez vodorovného posouvání. |
| `mobile-webkit` | `mobile.spec.ts` | Navigace a předání PDF ke sdílení; systémové sdílení je nahrazené. |

Jde o doplněk [testů PHP](backend.md#ověření), ne o zkoušku na skutečném zařízení, tiskárně, poště nebo v EET.
