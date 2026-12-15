# HTTP rozhraní: webové routy, nikoli veřejné REST API

[English](../en/http-api.md) · [Úvod](../../README.md) · [Obrazovky](frontend.md) · [Fiskální pravidla](process-flows.md)

Soupis vychází z `routes/web.php`, `bootstrap/app.php`, `config/fortify.php`, nainstalovaných `vendor/laravel/fortify/routes/routes.php`, controllerů a jejich odpovědí. Skutečnou instalaci ověřte přes `php artisan route:list -v` **včetně rout balíčků**. Cesty jsou relativní ke kořeni aplikace, `GET` zahrnuje `HEAD`. Aplikace nemá `/api/v1`, bearer tokeny, klientskou hlavičku pro volbu firmy ani webhook.

## Společná pravidla a chyby

- **A** = přihlášená relace, kontrola 2FA vlastníka a limitů relace; nevyžaduje aktivní firmu. **C** = A a členství v aktivní firmě (pokladní či vlastník). **O** = C a oprávnění vlastníka. Operace ze seznamu firem ověřují členství/roli v konkrétní firmě. UUID v cestě není oprávnění. `EnsureCompany` vybere členství před navázáním modelu na firmu: cizí doklad/šablona/řada/export se běžně tváří jako neexistující (404), zakázaná operace vrací 403.
- **Stránka** = při prvním načtení HTML, při navigaci s `X-Inertia` objekt stránky (`component`, `props`, `url` aj.). Sdílený účet, firmu, roli, členství, flash a validační chyby popisuje [frontend](frontend.md). **Zpět** a `→ cesta` jsou přesměrování, ne úspěšný JSON. Inertia je následuje (podle metody i 303 po změně). Není-li uvedeno jinak, nepředává se tělo. Přesměrování není POK, doručenka ani potvrzení bankovní platby.
- Změny ve skupině `web` vyžadují relaci a ochranu CSRF. Formulář/Inertia ji řeší automaticky; stejnopůvodový JSON fetch používá `Accept: application/json`, u těla `Content-Type: application/json` a `X-XSRF-TOKEN` z dekódované cookie `XSRF-TOKEN`. Soubory posílejte jako multipart. Příklady neobsahují skutečné cookies, tokeny, soukromé klíče ani zákazníky.
- Host → přesměrování na login (u chráněného JSON požadavku 401); vypršelá relace aplikace → login. Nepotvrzený vlastník/účet bez členství při povinném 2FA → `/two-factor/setup`; bez členství na C/O → `/companies/create`. Neplatné CSRF obvykle 419, překročení limitu 429. Validační výjimka: prohlížeč zpět s chybami polí, JSON obvykle 422 `{message,errors}`. Některé větve **výslovně** přesměrují zpět s chybami/flash i při požadavku na JSON. Neplatný výpočet DPH/SPAYD při vystavení může skončit nezachycenou doménovou výjimkou; ne každé porušení pravidla nebo DB omezení vrací 422 s názvem pole.

## Navigace a firmy

| Metoda a cesta | Přístup | Vstup → úspěch; výjimky a účinky |
|---|---|---|
| `ANY /` | Veřejný web | Routa pro přesměrování, běžně `GET /` → `/documents` (302). |
| `GET /up` | Veřejné | Kontrola zdraví frameworku, při úspěchu 200; netestuje worker ani fiskální přijetí. |
| `GET /two-factor/setup` | A, povoleno při nastavování | Stránka `Auth/TwoFactorSetup` s `enabled`, `confirmed`. Routa aplikace, ne Fortify. |
| `GET /companies` | A | `Companies/Index`: členství s `id,name,ico,role,archived,document_count,current`. |
| `GET /companies/create` | A + oprávnění založit firmu | `Companies/Create`, `icoCheck`. Při povinném 2FA vyžaduje potvrzené 2FA. |
| `POST /companies/ares-lookup` | A + stejné oprávnění, 10/min na uživatele | `ico` řetězec ≤12 → JSON `{outcome,company,warnings}`. `found` obsahuje název, IČO, DIČ, návrh EIČ, adresu, právní formu, příznaky fyzické osoby a DPH, datum aktualizace zdroje. `invalid`, `not_found`, `incomplete`, `ended`, `unavailable` mohou vrátit 200 s `company:null`, nikoli zdejší 404/502. Audituje výsledek, nezaloží firmu. |
| `POST /companies` | A + oprávnění založit firmu | Údaje níže → členství vlastníka, nastavení aktivní firmy, nové ID relace; → `/documents`. Neplatné IČO/EIČ → zpět s chybami. IČO jedinečné v DB. |
| `POST /companies/{company}/switch` | A + členství v cíli | Nastaví `active_company_id`, zruší výběr zařízení, obnoví ID relace a zapíše audit; → `/documents`. Nečlen 403. |
| `POST /companies/{company}/archive` | A + vlastník cíle | Označí archiv, zachová doklady a členství; zpět. Opakování nic nezmění. Archivace neznamená režim pouze ke čtení. |
| `DELETE /companies/{company}` | A + vlastník cíle | Jen bez dokladů. Odstraní závislé nastavení/členství, odpojí audit a případně vymaže výběr firmy; → `/companies`. Existují doklady → zpět s chybou `company`. |

Založení: povinné `name,ico,street,city,zip,scope_acknowledged` (souhlas s rozsahem, pět číslic PSČ, název/ulice/město ≤255). Volitelně `legal_form_code` ≤3, `dic` ≤20, `is_vat_payer` boolean, `iban` ≤34, `ares_source=ares|manual`, `eet_eic` ≤12 (`CZ` + 8–10 číslic). `ICO_CHECK=true` normalizuje na osm číslic a ověřuje kontrolní součet; uvolnění pro vývoj není další produkční tvar identifikátoru.

## Doklady a šablony

Všechny řádky vyžadují **C**, není-li uvedeno O. Přechody stavů viz [pracovní postupy](process-flows.md).

| Metoda a cesta | Vstup → úspěch; výjimky a účinky |
|---|---|
| `GET /documents` | Volitelně `page`. `Documents/Index`: dnešní doklady podle Prahy od nejnovějšího, 30/strana; číslo, čas, částka, stav platby/EET, POK; `unconfirmed` >1 den, `eet.endpoint,pending`. |
| `GET /documents/create` | `Documents/Create`: příznaky DPH/EET firmy, aktivní zařízení, sazby a firemní šablony. Nepřidělí číslo. |
| `POST /documents/preview` | `lines` viz níže. Přeskočí neúplné/nečíselné řádky; bez použitelných řádků JSON nulových částek, druh null, odběratel nepovinný. Jinak JSON částek, druhu a povinnosti odběratele. Neplatné fiskální pravidlo → 422 `{message}`. Bez zápisu. |
| `POST /documents` | `idempotency_key` UUID, `payment_method` (`cash` nebo `bank_transfer`), `lines`; volitelné údaje o kontaktu, zařízení, odběrateli níže. → `/documents/{document}`, včetně opakování s klíčem stejné firmy. Chybějící řada/zařízení/IBAN/povinný odběratel → chyba. Hotovost může zkusit EET ještě před odpovědí. |
| `GET /documents/{document}` | `Documents/Show`: číslo, částka, způsob/stav platby, kontakt, jméno odběratele, řádky; `eet.status,pok_code,sale_at`; jen vlastník má souhrn certifikátu a může mít `can_storno`. |
| `POST /documents/{document}/present-qr` | Jen převod se SPAYD. Zaznamená prezentaci na obrazovce → JSON `{spayd,image,presented_count}` (`image` je SVG). Jinak validační chyba `qr`. Neodesílá EET. |
| `POST /documents/{document}/confirm-payment` | Jen kontaktní převod, jinak chyba `payment`. Jednou změní `awaiting_trigger`, uloží čas úhrady/tržby/lhůtu, zařadí `eet`; zpět. U kontaktního převodu v jiném stavu beze změny. |
| `POST /documents/{document}/send` | Vynucený synchronní pokus, zpět s výsledkem. Již odesláno → bez změny; chybí evidence, čekání na úhradu, mimo evidenci, zneplatněno, čerstvé `sending` nebo neúspěšný pokus → zpět s chybou `eet`. Lhůta stále platí. |
| `POST /documents/send-pending` | Synchronní pokus až u 10 nejstarších čekajících/selhaných/uvízlých `sending` (>1 min) dané firmy; zpět s počty/výsledkem ve flash, audit. Nespustí čekání na potvrzení platby. |
| `POST /documents/{document}/storno` | **O**. `refund_method` (`cash`, `bank`, `none`) → nový záporný doklad a přesměrování na něj. Odmítne opakování, storno storna a hotovostní vratku u bezhotovostního originálu. Originál se nemaže. |
| `GET /documents/{document}/pdf` | Volitelné boolean `present`. Binární `application/pdf` inline, private/no-store. I obyčejný GET vykreslí/uloží PDF; `?present=1` u převodu zaznamená prezentaci QR (vyžaduje SPAYD), ne úhradu. |
| `POST /documents/{document}/email` | `customer_email` platný, ≤255. Zpět po zařazení PDF do `mail`. Existující příjemce se nepřepíše. Limit: 5/h na doklad **a** 30/h na firmu. |
| `POST /document-templates` | `name` jedinečné ve firmě ≤80, `payment_method`, `lines`; volitelně `is_contact_payment,eet_device_id,customer_name,customer_address,customer_email`. UUID zařízení musí ve firmě existovat. Uloží výchozí hodnoty, audit, zpět; žádné vystavení ani klíč opakování. |
| `DELETE /document-templates/{template}` | Libovolný člen stejné firmy, nejen vlastník. Smaže, zapíše audit, zpět; cizí UUID nenalezeno. |

`lines` pro vystavení/šablonu: neprázdné pole `{name,quantity,unit_price,vat_rate,unit?}`. Název ≤255, množství/cena/sazba číselné, jednotka ≤16 (výchozí `ks`). Náhled přijímá i rozpracované řádky, uložení šablony kontroluje tvar vstupu, ne všechna pravidla vystavení. Při vystavení jsou volitelné `is_contact_payment` boolean, UUID `eet_device_id`, `customer_name,customer_address,customer_email` ≤255 (e-mail se kontroluje), `customer_dic` ≤20, `customer_ico` ≤8; jméno/adresa jsou povinné, vyžaduje-li je vypočtený druh. Pro desetinná čísla lze použít **řetězce** s tečkou; částky v JSON odpovědi jsou řetězce.

Implementace: náhled, vystavení i uložení šablony sdílejí `App\Http\Requests\DocumentLineRules::RULES`. Řetězcový enum `App\Domain\Payments\PaymentMethod` určuje přijímané způsoby platby pro vystavení a uložení šablony. Hodnoty posílané přes HTTP ani přechody stavů EET se tím nemění.

## Nastavení vlastníka, účetnictví a audit

Všechny řádky vyžadují **O**. U formulářového PUT posílejte i nepovinné prázdné hodnoty, jako to dělá UI.

| Metoda a cesta | Vstup → úspěch; výjimky a účinky |
|---|---|
| `GET /settings/company` | `Settings/Company`: editovatelné údaje, neměnné IČO, příznak fyzické osoby, DPH, banka, tisk a EET. |
| `PUT /settings/company` | Povinné `name,street,city,zip,print_width` (šířka `58mm` nebo `80mm`); `legal_form_code,dic,is_vat_payer,iban,receipt_footer,eet_enabled,eet_eic,eet_exempt_reason,password`. Limity identity/adresy jako při založení, patička/důvod ≤255. Při změně porovnávaného IBAN/EIČ nutné správné současné heslo; zpět s chybami nebo úspěchem a auditem. IČO nelze upravit. |
| `GET /settings/certificates` | `Settings/Certificates`: `id,label,serial,expires_at,status,fingerprint` (prvních 12 znaků), bez klíče/hesla. |
| `POST /settings/certificates` | Multipart `label` ≤80, `password` ≤200, soubor `certificate` ≤256 KiB. Čitelný PKCS#12, správné EIČ subjektu a neprošlá platnost; chyba → zpět s `certificate`. Úspěch uloží šifrovaný materiál, metadata, audit, zpět. |
| `GET /settings/series` | `Settings/Series`: řady, jednotky, zařízení, ID/popisky aktivních certifikátů, dvouciferný rok `year` podle Prahy. |
| `POST /settings/series` | `kind` (`cash`, `transfer`, `manual_backup`), `prefix` 2–12 velkých písmen/číslic s aktuálním dvouciferným rokem, `next_number` celé 1–999999, volitelně firemní `eet_device_id`. Založí aktivní řadu, zpět; chybný prefix/zařízení → chyba. |
| `POST /settings/series/{series}/active` | Přepíná, nenastavuje pevnou hodnotu: dvě volání obnoví původní stav. Zpět s novým stavem. |
| `POST /settings/units` | `id_jednotky` řetězec 1–9 číslic, první 1–9; `name` ≤255. Vytvoří aktivní jednotku, zpět. |
| `POST /settings/devices` | `eet_unit_id`, `name` ≤255, `id_pokl` 1–20 povolených ASCII znaků označení, `eet_certificate_id` UUID nebo null. Ověří vazby na stejnou firmu, založí aktivní zařízení, zpět. |
| `GET /exports` | `Exports/Index`: posledních 20 exportů (`id,documents_count,created_at,file_sha256`). |
| `POST /exports` | Volitelná data `period_from,period_to`; 10/h na firmu. Vytvoří XML synchronně, označí vybrané doklady, → `/exports/{export}`. Nic k exportu → chyba `export`. |
| `GET /exports/{export}` | Soukromá XML příloha firmy `money-s3-{id}.xml`, private/no-store, nastaví `last_downloaded_at`. Nejde o nový export. |
| `GET /audit` | Volitelně `page`. `Audit/Index`: od nejnovějšího, 40/strana; jen `id,event,created_at,process,message`, čas v Praze. |

## Skutečně registrované routy Fortify

Jde o routy účtu s `web`, **nikoli firmy**; nemají kontrolu 2FA vlastníka z aplikace. **G** = nepřihlášený; **U** = přihlášený účet `web`; **P** = U + nedávné potvrzení hesla (`AUTH_PASSWORD_TIMEOUT`, výchozí 10 800 s). Chybějící P → stránka potvrzení hesla / JSON 423. Nové heslo při založení, změně a obnově musí mít nejméně 12 znaků, odpovídat potvrzení a mimo testy se kontroluje proti kompromitovaným heslům. Ověření e-mailu a passkeys **nejsou zapnuté**. Routy profilu/hesla a další routy 2FA existují i bez položky menu.

| Metoda a cesta | Přístup | Vstup → prohlížeč / úspěch při `Accept: application/json` |
|---|---|---|
| `GET /login` | G | Stránka `Auth/Login`. |
| `POST /login` | G | `email,password,remember?` → původní cíl (výchozí `/documents`) nebo `/two-factor-challenge`; JSON 200 `{"two_factor":false}` nebo `true` (ověření **není dokončeno**). Neplatné přihlášení → chyba e-mailu; za 15 min 5 na účet podle e-mailu malými písmeny a 30 na IP. |
| `POST /logout` | U | Ukončí relaci → `/`; JSON 204. |
| `GET /register` | G | `Auth/Register`. |
| `POST /register` | G | `name,email,password,password_confirmation`; jméno/e-mail ≤255, platný jedinečný e-mail. Založí účet a přihlásí → původní/výchozí cíl; JSON 201. Nevytvoří firmu. |
| `GET /forgot-password` | G | `Auth/ForgotPassword`. |
| `POST /forgot-password` | G | `email` → při úspěchu služba obnovy pošle odkaz, zpět se stavem / JSON 200 `{message}`. Selhání služby → chyba e-mailu; omezení opakování 60 s. |
| `GET /reset-password/{token}` | G | `?email=…` → `Auth/ResetPassword` s tokenem a e-mailem. Zobrazení formuláře heslo nezmění. |
| `POST /reset-password` | G | `email,token,password,password_confirmation` → login se stavem / JSON 200 `{message}`; chybný/vypršelý token či heslo → validační chyba. Platnost tokenu 60 min. |
| `GET /two-factor-challenge` | G | `Auth/TwoFactorChallenge` během rozpracovaného přihlášení, jinak login. |
| `POST /two-factor-challenge` | G + rozpracované přihlášení | TOTP `code` **nebo** `recovery_code` (použitý se nahradí); přihlásí, obnoví ID relace → původní/výchozí cíl / JSON 204. Neplatný kód → chyba. 5 pokusů za 15 min na rozpracované přihlášení. |
| `GET /user/confirm-password` | U | `Auth/ConfirmPassword`. |
| `POST /user/confirm-password` | U | `password` → označí relaci za nedávno ověřenou, původní/výchozí cíl / JSON 201; chybné heslo → chyba pole, limit 6/min. |
| `GET /user/confirmed-password-status` | U | Volitelný dotaz `seconds` pro zjištění stavu → JSON `{"confirmed":true}` či false. Samotné volání potvrzení neudělí. |
| `PUT /user/profile-information` | U | `name,email` platný, jedinečný kromě sebe, ≤255 → zpět se stavem / JSON 200. Validační skupina `updateProfileInformation`. |
| `PUT /user/password` | U | `current_password,password,password_confirmation` → zpět se stavem / JSON 200. Nesprávné současné heslo/chyby ve skupině `updatePassword`. |
| `POST /user/two-factor-authentication` | P | Bez vstupu (volitelné boolean `force` vygeneruje nové údaje). Vytvoří tajný klíč/záložní kódy; první aktivace **ještě není potvrzena**. Zpět se stavem / JSON 200. |
| `GET /user/two-factor-qr-code` | P | JSON `{svg,url}` pro nastavení, nebo `[]` bez tajného klíče. Přihlašovací QR není platební QR. |
| `GET /user/two-factor-secret-key` | P | JSON `{secretKey}`; není-li zapnuto, 404. Nelogujte tělo. |
| `GET /user/two-factor-recovery-codes` | P | JSON pole řetězců se záložními kódy, nebo `[]`, pokud nejsou nastaveny. Zacházejte s nimi jako s hesly. |
| `POST /user/two-factor-recovery-codes` | P | Nahradí kódy → zpět se stavem / JSON 200; nové kódy vrací GET, ne tento POST. |
| `POST /user/confirmed-two-factor-authentication` | P | Platný `code` pro nastavený klíč → potvrzení 2FA, zpět se stavem / JSON 200; jinak chyba `code`. |
| `DELETE /user/two-factor-authentication` | P | Vypne 2FA → zpět se stavem / JSON 200; při dalším vstupu do aplikace opět platí požadavek vlastníka na 2FA. |

Souborová služba frameworku (ne API dokladů): `GET /storage/{path}` vrací soukromý místní soubor s platně podepsanou relativní čtecí URL; `PUT /storage/{path}` přijme binární tělo s platně podepsanou nahrávací URL (`upload=true`) → 204. Neplatný podpis → mimo produkci 403 / v produkci 404; nenalezený soubor při čtení → 404. Pro běžný přístup slouží přihlášené routy dokladů a exportů. V databázovém nasazení nejsou routy Horizon.

## Umělé příklady

Ukázky odpovídají tvaru zpráv, nejde o živá volání. Předpokládejte přihlášeného člena, hlavičku CSRF a připravenou testovací firmu/řadu. Nevkládejte skutečná data.

**Náhled → vystavení:** plátce zobrazí propočet bez rezervace čísla:

```http
POST /documents/preview
Accept: application/json
Content-Type: application/json

{"lines":[{"name":"Ukázková služba","quantity":"1","unit":"ks","unit_price":"121","vat_rate":"21"}]}
```

```json
{"total_amount":"121.00","total_vat":"21.00","total_without_vat":"100.00","document_kind":"simplified","customer_required":false}
```

Pro `POST /documents` pošlete stejné `lines` a navíc `"idempotency_key":"00000000-0000-4000-8000-000000000101"` a `"payment_method":"cash"`. Úspěch je přesměrování s `Location: /documents/{uuid-nového-dokladu}`, **nikoli** JSON s fiskálním kódem. Změna jednotkové ceny v náhledu na `"121.50"` vrátí 422 `{"message":"Jednotková cena musí být v celých korunách."}`.

**Další druhy odpovědí:** `POST /companies/ares-lookup` s `{"ico":"bad"}` → 200 `{"outcome":"invalid","company":null,"warnings":[]}` (bez volání externí služby). `POST /documents/{document}/email` s `{"customer_email":"receipt@example.test"}` → zpět po zařazení. `POST /exports` s `{"period_from":"2026-03-01","period_to":"2026-03-31"}` → přesměrování na stažení XML, jsou-li způsobilé doklady. `GET /documents/{document}/pdf` vrací binární PDF, nikoli JSON/base64. `POST /user/two-factor-authentication` bez nedávného potvrzení hesla (přihlášený JSON klient) → 423; potvrďte heslo přes `POST /user/confirm-password` a nastavení zopakujte. Výslednou QR adresu, klíč ani záložní kódy nekopírujte do logů.
