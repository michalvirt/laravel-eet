# Pokladna · Czech point of sale

Webová pokladna pro více firem: hotovostní doklady, převody s platebním QR, DPH v Kč, evidence tržeb EET 2.0, PDF a export do Money S3 a Pohody. Rozhraní je česky a přizpůsobené telefonu a tabletu.

A multi-company register for cash receipts and bank transfers, with Czech VAT, EET 2.0 reporting, PDFs and XML exports for Money S3 and Pohoda. The UI is Czech and built for phones and tablets; code identifiers and the English guides use English.

## Rychlý start / Quick start

```sh
composer install && npm ci
cp .env.example .env && php artisan key:generate
php artisan migrate:fresh --seed
npm run build && composer run dev
```

`migrate:fresh --seed` **maže místní databázi** a založí vývojové účty / **wipes the local database** and creates development accounts: [Backend CS](docs/cs/backend.md#vývojové-účty) · [EN](docs/en/backend.md#development-accounts).

## Dokumentace / Documentation

| Téma / Topic | Česky | English |
|---|---|---|
| Architektura, data, role, EET, audit / Architecture, data, roles, EET, audit | [Backend](docs/cs/backend.md) | [Backend](docs/en/backend.md) |
| Nasazení a provoz / Deployment and operation | [Nasazení](docs/cs/deployment.md) | [Deployment](docs/en/deployment.md) |
| Postupy s diagramy / Flows with diagrams | [Pracovní postupy](docs/cs/process-flows.md) | [Process flows](docs/en/process-flows.md) |
| Komponenty a obrazovky / Components and screens | [Frontend](docs/cs/frontend.md) | [Frontend](docs/en/frontend.md) |
| Routy a oprávnění / Routes and permissions | [HTTP rozhraní](docs/cs/http-api.md) | [HTTP interface](docs/en/http-api.md) |
| Řešení incidentů / Incidents | [Runbooky](docs/runbooks/R1-R5.md) | [Runbooks](docs/runbooks/R1-R5.en.md) |
| Kontrola před spuštěním / Go-live checklist | [Go / no-go](docs/go-no-go.md) | [Go / no-go](docs/go-no-go.en.md) |

**Rozsah / Scope:** Zkouška proti playgroundu nedokládá přijetí produkčním serverem a exporty nebyly naimportovány do skutečného Money S3 ani Pohody. A playground run does not establish production acceptance, and the exports have not been imported into a real Money S3 or Pohoda. [Známá omezení](docs/cs/process-flows.md#12-známá-omezení) · [Known limitations](docs/en/process-flows.md#12-known-limitations).

**Historické dokumenty / Historical documents:** `analyza-pokladni-aplikace-v3.md` a `plan-implementace.md` popisují původní návrh, ne současný stav; aktuální plán je `plan-todo.md`. They describe the original design, not the current state.
