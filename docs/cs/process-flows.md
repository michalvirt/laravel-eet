# Pracovní postupy

[English](../en/process-flows.md) · [Úvod](../../README.md) · [Backend](backend.md) · [Nasazení](deployment.md) · [HTTP rozhraní](http-api.md)

1. [Přihlášení](#1-přihlášení)
2. [Pozvánka](#2-pozvánka)
3. [Výběr a přepínání firmy](#3-výběr-a-přepínání-firmy)
4. [Příprava pokladny](#4-příprava-pokladny)
5. [Hotovostní prodej](#5-hotovostní-prodej)
6. [QR platba](#6-qr-platba)
7. [Tisk, sdílení a e-mail](#7-tisk-sdílení-a-e-mail)
8. [Odeslání do EET a opakování](#8-odeslání-do-eet-a-opakování)
9. [Vypnuté odesílání](#9-vypnuté-odesílání)
10. [Storno](#10-storno)
11. [Export pro účetní](#11-export-pro-účetní)
12. [Známá omezení](#12-známá-omezení)

## 1. Přihlášení

```mermaid
flowchart TD
  console["app:create-admin nebo pozvánka"] --> signin["Přihlášení e-mailem a heslem"]
  signin --> ok{"Heslo platí?"}
  ok -- ne --> signin
  ok -- ano --> twofa{"Zapnuté 2FA u účtu?"}
  twofa -- ano --> code["Kód z aplikace nebo záložní kód"]
  twofa -- ne --> temp{"Dočasné heslo?"}
  code --> temp
  temp -- ano --> change["Povinná změna hesla"]
  temp -- ne --> member{"Má firmu?"}
  change --> member
  member -- ano --> select["Výběr firmy"]
  member -- ne --> founder{"Smí zakládat firmy?"}
  founder -- ano --> create["Nová firma"]
  founder -- ne --> noaccess["Nemáte přístup k žádné firmě"]
```

- Po 5 neúspěšných pokusech na účet (30 na IP) za 15 minut se přihlášení dočasně zablokuje.
- Registrace z přihlašovací stránky a 2FA existují jen se zapnutými přepínači (`REGISTRATION_ENABLED`, `TWO_FACTOR_ENABLED`); oba jsou ve výchozím stavu vypnuté.
- Obnova hesla přes **Zapomenuté heslo** zruší i dočasné heslo.
- Nečinnost odhlásí uživatele po 15 minutách (nejpozději po 12 hodinách), administrátora po 60 minutách.

## 2. Pozvánka

```mermaid
sequenceDiagram
  actor A as Administrátor
  participant P as Aplikace
  participant W as Worker
  actor U as Pozvaný
  A->>P: jméno, e-mail, role
  alt nový účet nebo vypršelé dočasné heslo
    P->>W: šifrovaný e-mail s dočasným heslem
    W->>U: pozvánka, heslo platí 48 h
    U->>P: přihlášení dočasným heslem
    P->>U: povinná změna hesla
  else existující účet
    P->>W: oznámení o novém přístupu
    W->>U: přihlaste se svým heslem
  end
```

Heslo se nezapisuje do auditu ani do stránky. Administrátor může pozvánku poslat znovu (vznikne nové heslo), dokud se pozvaný nepřihlásil. Změnou hesla skončí ostatní relace účtu. Roli lze změnit a přístup odebrat; firma musí mít vždy alespoň jednoho administrátora. S `MAIL_MAILER=log` produkce pozvánku odmítne.

## 3. Výběr a přepínání firmy

```mermaid
flowchart TD
  signin["Přihlášení"] --> select["Výběr firmy, výchozí nahoře"]
  select --> work["Doklady vybrané firmy"]
  work --> switch["Přepínač v horní liště"]
  switch --> draft{"Rozepsaný doklad?"}
  draft -- ano --> confirm["Potvrdit zahození"]
  draft -- ne --> work
  confirm --> work
```

- Po **každém** přihlášení je první obrazovka `/companies/select`; do té doby na ni firemní stránky přesměrují.
- Výchozí firmu si uživatel nastaví nebo zruší na téže obrazovce. Archivací, smazáním nebo odebráním z firmy se zruší.
- Přepínač nabízí nearchivované firmy. Ze stránky **Vystavit** na ní zůstane s prázdným formulářem.
- Ochrana proti záměně: doklad posílá `company_id` formuláře a ostatní změny hlavičku `X-Company-Id`. Server je jen porovná s aktivní firmou a při neshodě nic neprovede, typicky po přepnutí v druhé záložce.

## 4. Příprava pokladny

1. První administrátor vznikne příkazem `app:create-admin` (nebo registrací, je-li zapnutá).
2. **Nová firma:** zadejte IČO. ARES údaje jen předvyplňuje: zkontrolujte název, sídlo, plátcovství, DIČ a EIČ. `AresClient` volá pevnou adresu s timeouty, bez přesměrování a s omezením velikosti; nález ukládá do cache na den, „nenalezeno“ na hodinu a po opakovaných chybách volání krátce pozastaví. DIČ a EIČ fyzické osoby může identifikovat jednotlivce; nekopírujte je do žádostí o podporu.
3. **Nastavení firmy:** plátcovství, EIČ, IBAN, šířka a patička účtenky, evidence tržeb. Změna IBAN nebo EIČ vyžaduje současné heslo.
4. **Certifikáty:** nahrajte platný PKCS#12 s heslem; EIČ v certifikátu musí odpovídat firmě. Obsah i heslo se ukládají šifrovaně.
5. **Nastavení účetních řad:** evidenční jednotka → pokladní zařízení s certifikátem → řady pro aktuální rok (`cash`, `transfer`). Bez evidence tržeb stačí řady. Přechod roku je ruční.
6. **Uživatelé:** pozvěte obsluhu.

Archivovat lze firmu s doklady, jen když nemá neodeslanou ani nepotvrzenou tržbu. Na archivovanou firmu se nelze přepnout ani v ní nic měnit. Smazat lze jen firmu bez dokladů.

## 5. Hotovostní prodej

```mermaid
flowchart TD
  form["Vystavit: šablona, položky, náhled"] --> send["Odeslání s klíčem opakování"]
  send --> dup{"Klíč už existuje?"}
  dup -- ano --> show["Zobrazit původní doklad"]
  dup -- ne --> tx["Transakce: číslo z řady, doklad, položky, záznam EET"]
  tx --> need{"Evidence zapnutá?"}
  need -- ne --> na["not_applicable"]
  need -- ano --> first["První pokus hned"]
  first --> result["sent, pending_retry nebo failed"]
  na --> show
  result --> show
```

- Náhled (`VatCalculator`) číslo nerezervuje. Při opakování **téhož** prodeje zůstává `idempotency_key` a vrátí se původní doklad; obsah se neporovnává.
- Jednotková cena i součet řádku musí být v celých korunách (`0,5 × 100` projde, `0,5 × 99` ne). Záporné řádky jsou slevy; součet za sazbu nesmí být záporný a doklad musí mít alespoň 1 Kč.
- U plátce se částky s DPH seskupí podle sazby 21, 12 a 0 %; daň se počítá ze skupiny (half-up) a zbytek dostane poslední řádek. Nad 10 000 Kč je povinné jméno a adresa odběratele.
- Vypršení času při prvním pokusu vystavený doklad neruší.

### Dodatečný zápis prodeje

```mermaid
flowchart TD
  outage["Prodej během výpadku"] --> admin["Administrátor: Vystavit, Dodatečný zápis"]
  admin --> time["Skutečný čas prodeje a potvrzení"]
  time --> valid{"Čas platný?"}
  valid -- ne --> error["Chyba u pole, nic se nevystaví"]
  valid -- ano --> doc["Doklad s datem plnění podle prodeje"]
  doc --> send["Hned odeslat do EET s původním časem"]
```

- Jen administrátor, jen hotovost nebo kontaktní platba (ta se rovnou bere jako zaplacená).
- Čas nesmí být v budoucnosti ani před 1. 1. 2027 (playground 1. 7. 2026).
- Číslo dostane z řady pro rok prodeje; datum plnění a lhůta 48 h se počítají od prodeje, datum vystavení je dnešní. Doklad i PDF uvádějí „zapsáno dodatečně“.
- **Nepoužívejte pro prodej, který jste do EET už odeslali jinak** (např. aplikací MOJE eet), evidoval by se dvakrát.

## 6. QR platba

```mermaid
sequenceDiagram
  actor O as Obsluha
  participant P as Aplikace
  actor Z as Zákazník
  participant W as Worker
  O->>P: vystavit převod, kontaktní platba
  Note over P: awaiting_trigger, bez času tržby
  O->>P: Zobrazit QR zákazníkovi
  P->>Z: QR kód (SPAYD)
  Z-->>O: platbu odeslal
  O->>P: Zákazník platbu odeslal
  Note over P: sale_at, lhůta 48 h, pending_retry
  P->>W: fronta eet
  W->>P: výsledek odeslání
```

- **Zobrazení QR nic nepotvrzuje** a nespouští lhůtu.
- Rozhodný je okamžik, kdy zákazník platbu odešle. Obsluha nečeká na připsání peněz; když nedorazí, doklad se stornuje.
- Převod bez volby **Kontaktní platba na místě** je platba na dálku: `not_applicable`, do EET nejde.
- Aplikace nemá napojení na banku ani platby kartou. **Kontaktní platba kartou evidenci podléhá**, musí se evidovat jinde.

## 7. Tisk, sdílení a e-mail

Přehled **Dnes** ukazuje dnešek. **Hledat starší doklady** hledá podle data vystavení, čísla (i jeho začátku) nebo jen nepotvrzené QR platby; nalezený doklad jde otevřít, poslat e-mailem, vytisknout a administrátorem stornovat.

- **Připravit PDF pro tisk** a **Sdílet / tisk** používají uložený snímek dokladu (šíře 58 nebo 80 mm). Prezentační PDF převodu (`?present=1`) obsahuje variabilní symbol a skenovatelný QR; běžné PDF platební údaje neukáže.
- **Poslat e-mailem** zařadí úlohu do fronty `mail`. Doklad si ponechá první zadanou adresu. Limit je 5 za hodinu na doklad a 30 na firmu. Hláška o zařazení nedokládá doručení.
- `ARCHIVE_PDF=false` ukládá PDF do `cache/pdf`, `true` do `archive/{firma}`. Doby uchování v konfiguraci samy nic nemažou.

## 8. Odeslání do EET a opakování

```mermaid
stateDiagram-v2
  [*] --> awaiting_trigger: kontaktní převod
  [*] --> pending_retry: hotovost
  [*] --> not_applicable: mimo evidenci
  awaiting_trigger --> pending_retry: potvrzení platby
  awaiting_trigger --> voided: storno
  pending_retry --> sending: pokus
  sending --> sent: ověřené potvrzení
  sending --> pending_retry: dočasná chyba
  sending --> failed: trvalá chyba
  failed --> sending: ruční odeslání
  sent --> [*]
```

```mermaid
sequenceDiagram
  participant S as Eet2SubmissionService
  participant D as Databáze
  participant E as Server EET
  S->>D: zámek záznamu, stav sending
  S->>S: XML podle XSD 4.1 a podpis
  S->>D: nový řádek eet_transactions
  S->>E: SOAP
  E-->>S: potvrzení nebo chyba
  S->>S: ověření podpisu potvrzení
  S->>D: doplnění transakce a nový stav
```

| Situace | Stav a postup |
|---|---|
| Ověřené potvrzení | `sent`, POK, certifikát. V produkci se odpověď z testovacího režimu odmítne (`failed`). |
| Neověřitelný podpis, neplatná odpověď, síť, timeout, kód `-1` | `pending_retry`; další pokusy za 1, 5, 15 a pak každých 60 minut. |
| Kódy `2, 3, 4, 6, 7`; kód `8` od třetího pokusu | `failed`, automaticky se neopakuje. |
| Po 48 hodinách od tržby | Odesílání **pokračuje**, doklad je „po lhůtě“. Povinnost odeslat nezaniká. |
| Certifikát pokladny vypršel nebo je zneplatněný | Podepíše se jiným platným certifikátem téže firmy a EIČ. |
| Žádný platný certifikát | Doklad s evidencí nevznikne; všem se ukáže upozornění. Administrátor je upozorněn už 60 dní předem. |
| Proces spadl během `sending` | `eet:requeue` po minutě vrátí záznam do fronty. |
| Nesoulad prostředí a adresy, produkce bez ověření TLS | Nic se neodešle, chyba je u záznamu. |

- Zpráva má nejvýše 12 kB včetně SOAP obálky; každý pokus má nové UUID a `prvni_zaslani` je `true` jen u prvního.
- **Potvrzení platí jen s ověřeným podpisem:** podpis pokrývá čtené tělo, certifikát nese očekávaný subjekt správce daně a řetězí se k autoritě v `resources/eet/response-ca.pem` (nebo `EET_RESPONSE_CA_BUNDLE`). CRL se nekontroluje. Chybové odpovědi podepsané nejsou.
- Ověřeno proti playgroundu 27. 12. 2026; produkční odpověď zatím ne.
- Každou zprávu ukazuje **Audit EET**.

## 9. Vypnuté odesílání

```mermaid
flowchart TD
  off["Administrátor vypne odesílání a potvrdí varování"] --> issue["Doklady se vystavují dál"]
  issue --> queue["Tržby čekají ve frontě, všem se zobrazí varování"]
  queue --> manual["Fronta EET: Odeslat nebo Odeslat vše"]
  queue --> on["Administrátor odesílání zapne"]
  manual --> many{"Více než 10 tržeb?"}
  many -- ano --> worker["Na pozadí přes worker"]
  many -- ne --> now["Hned v požadavku"]
  on --> auto["Plánovač splatné tržby do minuty zařadí"]
```

> **Vypnutí v produkci bez technické překážky porušuje zákon o evidenci tržeb.** Tržba se má odeslat nejpozději při uskutečnění; 48 hodin platí pro technické potíže.

Vypínač je pro každou firmu zvlášť a zastaví první pokus, worker, plánovač i ověřovací volání. Ruční odeslání funguje i při vypnutém odesílání. Nepotvrzené QR se neodešle nikdy.

## 10. Storno

```mermaid
flowchart TD
  start["Administrátor: Storno"] --> once{"Už stornován nebo je to storno?"}
  once -- ano --> refuse["Odmítnuto"]
  once -- ne --> doc["Nový záporný doklad ze stejné řady"]
  doc --> state{"Stav původní tržby"}
  state -- "awaiting_trigger" --> void["Původní voided, storno se neodesílá"]
  state -- "mimo evidenci" --> none["Storno se neodesílá"]
  state -- "ostatní" --> neg["Záporná tržba do EET"]
  neg --> how{"Hotovost?"}
  how -- ano --> inline["První pokus hned"]
  how -- ne --> q["Fronta eet"]
```

Původní doklad se nepřepisuje ani nemaže; lze ho stornovat jednou a jen celý. `refund_method` (`cash`, `bank`, `none`) zaznamenává způsob vrácení, peníze nepřevádí; `cash` jen u hotovostního originálu. Záporná tržba má vlastní pořadové číslo, čas storna a **odesílá se nezávisle na původní**.

## 11. Export pro účetní

```mermaid
flowchart TD
  choose["Program a období"] --> preview["Náhled: k exportu a čekající na EET"]
  preview --> build["Sestavit XML"]
  build --> check{"Projde schématem výrobce?"}
  check -- ne --> refuse["Chyba, nic se neoznačí"]
  check -- ano --> store["Uložit soubor a označit doklady pro daný program"]
  store --> download["Stáhnout z historie"]
```

Vybírají se doklady ještě neexportované do zvoleného programu, podle data plnění a jen se stavem `sent`, `not_applicable` nebo `voided`. Každý doklad jde jednou do Money S3 a jednou do Pohody.

| | Money S3 (`MoneyData`, UTF-8) | Pohoda (`dataPack` 2.0, Windows-1250) |
|---|---|---|
| Hotovost | `PokDokl`, `Vydej=0` | `voucher`, `receipt` |
| Převod | `FaktVyd` | `invoice`, `issuedInvoice`; storno `issuedCreditNotice` |
| Sazby | 0 % `Zaklad0`, 12 % `Zaklad5`/`DPH5`, 21 % `Zaklad22`/`DPH22` | `priceNone`, `priceLow*`, `priceHigh*` |
| Odesláno do EET | `EETOdesl=2` a údaje o tržbě (jen pokladní doklad; u faktury POK v poznámce) | `stateEET=externally`, POK v poznámce |
| Mimo EET | `EETOdesl=3` | `stateEET=notEnter` |

Obě hodnoty u odeslaných tržeb znamenají, že je účetní program do EET znovu neodešle. Předkontace, členění DPH ani položky se neexportují.

**Neověřeno:** skutečný import do Money S3 a Pohody. Před ostrým použitím udělejte s účetní zkušební import. Číslo dokladu delší než 10 znaků Money neuloží jako číslo dokladu (zůstane v `EvCisDokl`).

## 12. Známá omezení

| Omezení | Důsledek |
|---|---|
| Částečné storno | Lze stornovat jen celý doklad; částečnou vratku vyřešte stornem a novým dokladem. |
| Platby kartou a napojení na banku | Nejsou; kontaktní platbu kartou evidujte jinde. |
| Čerpání a zúčtování záloh, pověření k evidenci | Nejsou. |
| Automatická obnova certifikátu | Není; nový `.p12` se stahuje z DIS+ a nahrává ručně. |
| Upozornění e-mailem | Aplikace žádné neposílá; výstrahy jsou v rozhraní a v logu. |
