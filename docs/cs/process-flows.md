# Od založení firmy po export pro účetní

[English](../en/process-flows.md) · [Úvod](../../README.md) · [Backend a obnova](backend.md) · [HTTP rozhraní](http-api.md)

## 1. Připravit pokladnu (vlastník)

1. Zaregistrujte se nebo se přihlaste přes Fortify. Pokud je to vyžadováno, potvrďte heslo, naskenujte QR do ověřovací aplikace, bezpečně si uložte záložní kódy a potvrďte TOTP. Samotný účet nedává přístup k firmě; rozhoduje členství.
2. Ve **Firmy → Nová firma** zadejte IČO. ARES údaje jen předvyplňuje: zkontrolujte název, sídlo, plátcovství, DIČ a EIČ nebo je zadejte ručně. `AresClient` normalizuje identifikátor, volá pevnou adresu s timeouty, bez přesměrování a s omezením velikosti odpovědi. Nalezený výsledek ukládá do cache na den, 404 na hodinu; po opakovaných chybách spojení/serveru volání krátce pozastaví. Podnikající fyzickou osobu (forma 100–108) **lze** načíst. Její DIČ/EIČ může identifikovat jednotlivce; nekopírujte ho do požadavků na podporu. Potvrďte rozsah v1; `CompanyController` založí členství vlastníka a vybere novou firmu.
3. Ve **Firma** nastavte plátcovství, EIČ, IBAN, šířku/patičku účtenky a evidenci. Běžné právnické osobě se EIČ navrhne jako `CZ` + IČO; u fyzické osoby může vycházet z odpovídajícího DIČ nebo být výslovně zadáno. Změna IBAN či předaného EIČ vyžaduje současné heslo vlastníka. Bez EET vytvořte aktivní řadu `cash`/`transfer` pro aktuální rok podle Prahy; zařízení ani certifikát nepotřebujete.
4. Pro EET nahrajte v **Certifikáty** odpovídající neexpirovaný PKCS#12 a heslo. Kontrola načte certifikát a soukromý klíč, sériové číslo, platnost, SHA-256 a EIČ subjektu. Obsah i heslo se v modelu šifrují a nevracejí na stránku. Založte jednotku → zařízení s certifikátem → letošní řadu přidělenou zařízení. Při zapnuté EET musí mít firma aktivní zařízení, jednotku a použitelný odpovídající certifikát **i pro nekontaktní převod**. Přechod roku je ruční: připravte nový prefix a vypněte zastaralou řadu.
5. Přepnout lze na firmu s vlastním členstvím; aplikace obnoví ID relace a zruší výběr zařízení. Vlastník může archivovat nebo smazat. Archivace nastaví `archived_at`, nezamkne zápisy. Firmu s doklady nelze smazat; u prázdné firmy se odstraní závislé nastavení a členství, auditní záznamy se od firmy odpojí.

## 2. Vystavit prodej (pokladní nebo vlastník)

Ve **Vystavit** lze načíst firemní šablonu, zvolit hotovost nebo převod/kontakt a vyplnit položky. Náhled volá `VatCalculator` a nerezervuje číslo. Šablona je společná v rámci firmy a jejím uložením nevzniká doklad. Při opakování **téhož** prodeje zachovejte `idempotency_key`. U existujícího klíče se vrátí původní doklad, obsah nového požadavku se s ním neporovnává. Pro nový prodej použijte nový klíč.

`WholeCrownConstraint` vyžaduje celé Kč u **jednotkové ceny i součtu řádku**, ne celé množství: `0,5 × 100` projde, `0,5 × 99` ne. Množství nesmí být nula, absolutní hodnota nejvýše 1 000 000. Záporné řádky jsou slevy; součet za sazbu nesmí být záporný a běžný doklad musí mít alespoň 1 Kč. K úhradě je hrubý součet, bez dalšího hotovostního zaokrouhlení. U plátce se částky s daní seskupí podle sazby 21 %, 12 %, 0 %. Daň se vypočítá z hrubé částky skupiny, zaokrouhlí na haléře způsobem half-up a zbytek se přiřadí poslednímu řádku skupiny. Například 121 Kč při 21 % → základ 100 Kč, DPH 21 Kč. Neplátce → `non_vat`, daň nula. U plátce je 10 000 Kč ještě `simplified`; **nad** 10 000 Kč → `standard`, musí být jméno **i** adresa odběratele.

`CreateDocumentAction` v transakci zamkne aktivní řadu, spojí prefix s pořadím doplněným nejméně na čtyři číslice, posune čítač, uloží položky, snímek dodavatele/odběratele a tisku s hashem a vytvoří záznam EET. Čas `issued_at` je UTC, DUZP a denní přehled odpovídají Praze. Převod vyžaduje platný IBAN: `SpaydBuilder` vytvoří SPAYD v Kč s částkou, variabilním symbolem z čísla dokladu (nejvýše deset číslic) a očištěnou zprávou. Platbu v bance nevykoná.

| Prodej | Po uložení | Co následuje |
|---|---|---|
| Hotovost, EET zapnutá | `paid`, `sale_at` při vystavení, `pending_retry`, lhůta 48 h | **První pokus přímo** po transakci. Timeout neruší vystavený doklad; opakování ve vhodný čas zajistí plánovač a worker. |
| Kontaktní převod, EET zapnutá | `awaiting`, `awaiting_trigger`; bez času tržby a lhůty | Obsluha nezávisle ověří přijetí peněz a stiskne **Platba přijata**. Podmíněný zápis pod zámkem uloží `paid`, serverový `sale_at`, lhůtu +48 h, `pending_retry`, identitu obsluhy; po commitu zařadí `eet`. Další potvrzení novou úlohu nepřidá. |
| Vzdálený/nekontaktní převod nebo vypnutá EET | `not_applicable`; hotovost zaplacena, převod čeká | Nic se fiskálně neodesílá. Akce potvrzení mění jen `awaiting_trigger`, neslouží k obecnému označení převodu za zaplacený. Není integrace s bankovním výpisem/webhookem ani platba kartou. |

## 3. Ukázat QR, tisknout nebo poslat poštou (pokladní nebo vlastník)

- Zobrazení platebního QR zaznamená první/poslední čas, první obsluhu a kanál (`screen`, `pdf`, `email`) i počet zobrazení; odpověď pro obrazovku obsahuje SPAYD a SVG. **Zobrazení nepotvrzuje platbu** a nespouští lhůtu EET. Opakované otevření prezentačního PDF může počet zvýšit.
- `DocumentPdfRenderer` používá snímek dokladu a místní šablonu Blade/DomPDF v1, 58/80 mm, bez vzdálených zdrojů. Běžné PDF platební údaje neukáže; `?present=1` pro převod zaznamená prezentaci. **Prezentační PDF v1 tiskne popisek QR platby a variabilní symbol, nikoli skenovatelný obrázek QR**; ten je na obrazovce. Hash prvního PDF zůstává, další vykreslení ale přepíše stejnou cestu. `ARCHIVE_PDF=false` → privátní `cache/pdf`; `true` → `archive/{company_id}`. Doby uchování v konfiguraci samy neprovádějí mazání ani nezaručují zákonnou archivaci.
- `POST …/email` zařadí `SendDocumentEmailJob` do `mail`, nepotvrzuje doručení. Zadanou adresu uloží jen tehdy, nebyla-li již u dokladu; úloha použije uloženou adresu, přiloží PDF a u převodu se SPAYD zaznamená prezentaci. Hláška o zařazení nedokládá doručení SMTP, přijetí peněz ani odeslání do EET.

## 4. Odeslat, zkontrolovat a opakovat (aplikace, worker, plánovač, obsluha)

`Eet2SubmissionService` zamkne záznam připravený k pokusu, změní stav na `sending`, poté sestaví XML `Trzba` schématu v4 (místní XSD, kontrola polí a velikosti). Každý pokus má nové UUID v4, `prvni_zaslani` závisí na počtu dosavadních pokusů. `EetSigner` podepíše tělo SOAP pomocí RSA-SHA256/WS-Security. `HttpEetTransport` odešle na `EET_ENDPOINT` přes TLS. Přečte `pok`, `kod`, `test` a text chyby. Potvrzený výsledek + POK + příznak platného podpisu → `sent` s odkazem na pokus a certifikát. Testovací potvrzení je přípustné v playgroundu, ne v produkci.

**Podstatné omezení:** živý parser nastaví `signatureValid: true`; kryptograficky nepotvrzuje podpis odpovědi. Podpis odchozí zprávy, úspěšný test podpisu, HTTP 200 ani nulový návratový kód canary nejsou důkazem pravosti odpovědi správce daně. Před fiskálním použitím ověřte konkrétní adresu, řetězec důvěry a integraci nezávisle.

| Situace | Stav a postup |
|---|---|
| Dočasná chyba, síť, timeout | `pending_retry`; další pokusy za 1, 5, 15, pak 60 minut. Chybějící materiál/čas nebo čekání na originál → další pokus za 5 minut. Plánovač do fronty vkládá splatná ID. |
| Trvalé kódy `2,3,4,6,7`, testovací odpověď v produkci nebo kód `8` při ≥3 pokusech | `failed`; před ručním odesláním zkontrolujte chybu, certifikát, adresu a audit. Po uplynutí 48 hodin → `failed` bez odeslání, i při vynuceném pokusu. |
| Přerušení workeru ve `sending` | Requeue vrátí stav starší minuty. Ruční odeslání jednotlivě/hromadně probíhá synchronně; hromadně nejvýše deset nejstarších čekajících/selhaných/uvízlých. Nikdy nespustí nepotvrzené QR. Nový pokus není nový prodej. |
| `sent`, `not_applicable`, `voided`, `awaiting_trigger` | Automatické opakování nic neodešle. U `awaiting_trigger` ověřte přijetí peněz, ne pouhé zobrazení QR. Watchdog počítá čekání přes den. Vlastník má audit, který u pokusů zaznamenává postup a výsledek. |

## 5. Stornovat doklad (pouze vlastník)

`StornoDocumentAction` vystaví **nový propojený záporný doklad**, původní se nepřepisuje ani nemaže. Jeden originál lze stornovat nejvýše jednou, storno nelze stornovat. `refund_method=cash|bank|none` zaznamenává způsob vrácení; `cash` jen pro původní hotovost. Peníze se tím nepřevádějí. Číslo dodá původní řada. V `awaiting_trigger` přejde originál do `voided`, storno do `not_applicable` (i když už bylo QR ukázáno). U dokladu mimo evidenci se záporná tržba neodesílá. Jinak má storno zápornou evidenci a s odesláním čeká na příslušný konečný stav originálu; první pokus u hotovosti přímo, u převodu ve frontě. Zkontrolujte oba doklady i jejich pokusy.

## 6. Exportovat a odsouhlasit (vlastník, účetní)

`CreateMoneyS3ExportAction` běží **synchronně**. Zamkne neexportované doklady firmy ve volitelném období podle vystavení, vybere jen `sent`, `not_applicable`, `voided`; prázdný výběr odmítne. `MoneyS3XmlExporter` tvoří `MoneyData`: hotovost do `SeznamPokDokl` s DPH a `EET/EETOdesl` `2` (odesláno) či `3` (mimo evidenci/zneplatněno), převody do `SeznamFaktVyd` s VS, DPH a případným POK v popisu. Soubor se uloží privátně s hashem, doklady se označí jako exportované. Pro opakované stažení použijte **stejný export**; nový výběr je přeskočí. Účetní má ve zkušebním importu Money S3 odsouhlasit počty, DPH i storna. Jedná se o evidenční export, nikoli záruku předkontací, právní shody či kompatibility s každým nastavením Money S3.

**Pozor na DPH u storna:** storno obrátí znaménka celkových částek a položek, ale při průchodu přes `render_data.breakdown` mění výsledek výrazu s náhradní hodnotou místo uloženého pole. PDF či XML storna proto může mít při záporném celku kladný rozpis DPH za sazbu. Před zaúčtováním porovnejte znaménka skupin s originálem; stávající test záporné položky nekontroluje rozpis za sazbu.
