# Pokladna · Czech point of sale

Webová pokladna pro více firem: hotovostní doklady, převody s platebním QR, DPH v Kč, podání EET, PDF a evidenční export do Money S3. Rozhraní je česky. Pro první doklad založte firmu a číselnou řadu pro aktuální rok; pro převod potřebujete IBAN, pro zapnutou EET také jednotku, certifikát a pokladní zařízení.

A multi-company register for cash receipts and bank transfers, with Czech VAT, EET submissions, PDFs and Money S3 XML. The UI is Czech; code identifiers and the English guides use English. To issue a first document, create a company and a current-year numbering series. Transfers require an IBAN; enabling EET also requires a unit, certificate and device.

| Téma / Topic | Česky | English |
|---|---|---|
| Instalace, data, provoz a testy / Setup, data, operations and checks | [Backend](docs/cs/backend.md) | [Backend](docs/en/backend.md) |
| Obrazovky, formuláře a nástroje / Screens, forms and tooling | [Frontend](docs/cs/frontend.md) | [Frontend](docs/en/frontend.md) |
| Od prodeje po export / Sale through export | [Pracovní postupy](docs/cs/process-flows.md) | [Process flows](docs/en/process-flows.md) |
| Metody, oprávnění a příklady / Methods, permissions and examples | [HTTP rozhraní](docs/cs/http-api.md) | [HTTP interface](docs/en/http-api.md) |

**Nasazení:** MariaDB ukládá relace, cache, zámky, úlohy i selhané úlohy. PDF a exporty zůstávají v privátním souborovém úložišti. Provoz vyžaduje databázový worker a plánovač; Redis/Horizon jsou historické řešení. Při přechodu existující instalace postupujte podle [českého průvodce](docs/cs/backend.md).

**Deployment:** MariaDB stores sessions, cache, locks, jobs and failed jobs; PDFs and exports remain in private file storage. Run a database worker and scheduler. Redis/Horizon are historical. See the [staged cutover](docs/en/backend.md) before switching an existing installation.

**Rozsah / Scope:** Testovací odpověď nedokládá přijetí produkčním serverem, pravost odpovědi EET ani úspěšný import do konkrétního Money S3. A passing test does not establish production acceptance, response authenticity or compatibility with a specific Money S3 installation.
