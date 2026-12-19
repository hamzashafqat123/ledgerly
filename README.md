# Ledgerly

An invoicing and billing API with exact money maths, PDF invoices, roles and a full audit trail.

[![CI](https://github.com/hamzashafqat123/ledgerly/actions/workflows/ci.yml/badge.svg)](https://github.com/hamzashafqat123/ledgerly/actions/workflows/ci.yml)

![Ledgerly demo page](docs/screenshot.png)
[![License: MIT](https://img.shields.io/badge/License-MIT-0e4f4a.svg)](LICENSE)

## What it does

- Multi-tenant billing: organisations, customers, products, invoices with lines, partial payments and credit notes.
- Runs the invoice lifecycle `draft -> sent -> partially_paid -> paid` (and `draft -> void`) as a state machine. "Overdue" is worked out from the due date.
- Generates branded PDF invoices and serves OpenAPI docs at `/docs/api`.
- Logs every create, update, status change and payment (who, what, before/after, when, IP), and shows each invoice's history.
- Reports: aged receivables (not yet due / 1-30 / 31-60 / 61-90 / 90+ days), cash received by month, and a dashboard summary.

## Why it's interesting

- **No floats anywhere near money.** Amounts are integer minor units (pence/cents) and percentages are basis points (2000 = 20%). Quantities are parsed as integer thousandths. One `Money` value object refuses to mix currencies and refuses integer overflow. Rounding is explicit: half-up by default, banker's (half-even) by config. A single `InvoiceCalculator` does every sum: tax per line, totals = sum of rounded lines, so a PDF always adds up.
- **Gap-free invoice numbers that are safe under concurrency.** `INV-2026-0001` comes from a per-organisation, per-year counter row that is read with `SELECT ... FOR UPDATE` inside the transaction that stores the number. If that transaction rolls back, the number is handed back too. A unique index is the final safety net.
- **Immutability is enforced twice.** The service returns 422 when you try to edit an issued invoice, and the model's `updating` hook throws even if some future code skips the service. The only way to change what an issued invoice asks for is a credit note.
- **Tenancy is a global scope, not a convention.** Every tenant model is filtered to the caller's organisation, and route-model binding goes through that filter. A record from another organisation returns 404, so the API never confirms it exists. Validation `exists` rules are tenant-scoped too. Policies then check the role (owner / accountant / viewer).
- **The audit trail can't drift from the data.** A model observer writes it in the same transaction as the change, and audit rows are append-only. The `invoice.paid` webhook fires only after commit, runs as a queued listener and is signed with HMAC-SHA256 (`Ledgerly-Signature: t=...,v1=...`, Stripe-style, replay-protected).

## Architecture

```mermaid
flowchart LR
    Client[API client / demo page] -->|Bearer token or session| MW[auth:sanctum + throttle]
    MW --> C[Controllers]
    C --> FR[Form Requests<br/>validation + policies]
    C --> S[Services<br/>InvoiceService, SettlementService,<br/>ReportService, InvoicePdfRenderer]
    S --> D[Domain<br/>Money, RoundingMode, InvoiceCalculator,<br/>InvoiceStatus state machine]
    S --> N[DocumentNumberGenerator<br/>row lock per org/year]
    S --> M[Eloquent models<br/>+ OrganisationScope]
    M --> O[AuditObserver] --> DB[(SQLite / PostgreSQL)]
    M --> DB
    S -->|after commit| E[InvoicePaid event] --> Q[Queued listener] -->|signed POST| W[Customer webhook]
    C --> R[API Resources] --> P[JSON / RFC 7807 problem+json]
```

HTTP concerns (validation, authorisation, serialisation) stay in controllers, Form Requests and API Resources. Business rules live in services and the `app/Domain` layer, which has no framework dependencies and is unit-tested on its own. Models enforce the invariants that must never break (tenant scope, immutability, append-only audit), whatever code path reaches them.

## Tech stack

PHP 8.3, Laravel 13, Laravel Sanctum (token auth), barryvdh/laravel-dompdf (PDF), dedoc/scramble (OpenAPI 3.1), PHPUnit 12, Laravel Pint. SQLite locally, PostgreSQL 16 in Docker, database queue (no Redis).

## API overview

All endpoints except `POST /api/auth/token` need `Authorization: Bearer <token>`. Errors are `application/problem+json`. Full interactive docs: **http://localhost:8302/docs/api**.

| Method | Path | Purpose |
|---|---|---|
| POST | `/api/auth/token` | Exchange email + password for a token |
| DELETE | `/api/auth/token` | Revoke the current token |
| GET | `/api/me` | Current user, role and organisation |
| GET/POST | `/api/customers` | List / create customers |
| GET/PATCH/DELETE | `/api/customers/{id}` | Show / update / delete (owner; only without invoices) |
| GET/POST | `/api/products` | List / create products and services |
| GET/PATCH/DELETE | `/api/products/{id}` | Show / update / delete (owner) |
| GET | `/api/invoices?status=overdue` | List, filter by status (incl. derived `overdue`, `open`) or customer |
| POST | `/api/invoices` | Create a draft with lines; totals computed server-side |
| GET | `/api/invoices/{id}` | Invoice with lines, payments, credit notes |
| PATCH | `/api/invoices/{id}` | Edit a draft (422 once issued) |
| DELETE | `/api/invoices/{id}` | Delete a draft (owner) |
| POST | `/api/invoices/{id}/send` | Issue: assign number, dates; locks the invoice |
| POST | `/api/invoices/{id}/void` | Void a draft |
| GET/POST | `/api/invoices/{id}/payments` | List / record a (partial) payment |
| POST | `/api/invoices/{id}/credit-notes` | Issue a credit note (`CN-2026-0001`) |
| GET | `/api/invoices/{id}/pdf` | Download the PDF |
| GET | `/api/invoices/{id}/audit` | Full history of the invoice |
| GET | `/api/reports/summary` | Outstanding / overdue / paid this month |
| GET | `/api/reports/aged-receivables` | Balances by days past due |
| GET | `/api/reports/revenue?year=2026` | Cash received per month |

Roles: **viewer** reads everything; **accountant** can also create and edit customers, products, invoices, payments and credit notes; **owner** can also delete.

Example:

```powershell
$t = (Invoke-RestMethod -Method Post http://localhost:8302/api/auth/token -ContentType 'application/json' `
      -Body '{"email":"accountant@northwind.test","password":"password"}').token
Invoke-RestMethod http://localhost:8302/api/reports/aged-receivables -Headers @{ Authorization = "Bearer $t" }
```

## Run locally

Needs PHP 8.3+ (extensions: pdo_sqlite, mbstring, intl, gd, zip, fileinfo) and Composer. From PowerShell:

```powershell
cd ledgerly
composer install
Copy-Item .env.example .env
php artisan key:generate
if (-not (Test-Path database\database.sqlite)) { New-Item -ItemType File database\database.sqlite | Out-Null }
php artisan migrate --seed
php artisan serve --port=8302
```

- Demo dashboard: http://localhost:8302/ (signs you in as the read-only demo viewer while `LEDGERLY_DEMO=true`)
- API docs: http://localhost:8302/docs/api
- Seeded logins (local demo only, password `password`): `owner@northwind.test`, `accountant@northwind.test`, `viewer@northwind.test`, and `owner@globex.test` in a second organisation to try tenant isolation.
- Webhooks are queued: run `php artisan queue:work` in a second terminal if an organisation has a `webhook_url` set.
- Reset demo data any time with `php artisan migrate:fresh --seed`.

## Run tests

```powershell
php artisan test
vendor\bin\pint --test
```

109 tests (314 assertions) run offline against in-memory SQLite. Outbound HTTP is faked. They cover calculator rounding and tax edge cases, half-up vs half-even, number sequences (per org, per year, rollback, unique index), every state-machine transition, immutability, tenancy isolation (404 across organisations), role permissions, partial payments, overpayment, currency mismatch, credit notes, audit entries, signed webhooks, reports, the PDF endpoint, the demo page and the OpenAPI document.

## Run with Docker

```powershell
$env:APP_KEY = php artisan key:generate --show
docker compose up --build
```

This starts the app (Apache + PHP 8.3) on http://localhost:8302, a queue worker for webhooks, and PostgreSQL 16. Migrations run on start-up, and demo data is seeded into an empty database.

## Project structure

```
app/
  Domain/            Framework-free core: Money, RoundingMode, Quantity, InvoiceCalculator, domain exceptions
  Enums/             InvoiceStatus (state machine), Role
  Services/          InvoiceService, SettlementService, DocumentNumberGenerator, ReportService, InvoicePdfRenderer
  Models/            Eloquent models, OrganisationScope, BelongsToOrganisation, Auditable contract
  Observers/         AuditObserver
  Policies/          Role rules per resource
  Http/              Controllers (Api/), Form Requests, API Resources, Problem (RFC 7807)
  Events/ Listeners/ InvoicePaid -> signed, queued webhook
database/            Migrations, factories, deterministic demo seeder
resources/views/     demo.blade.php (dashboard), pdf/invoice.blade.php
tests/Unit/          Money, rounding, calculator, state machine, webhook signature
tests/Feature/       API behaviour end to end
```

## What I'd add next

- A true parallel-request test for numbering against PostgreSQL in CI (a service container plus several processes). Today the guarantee rests on the row lock plus the unique index, and the tests run sequentially.
- Credit notes with their own lines and tax breakdown (they are currently one tax-inclusive amount), and refunds after an invoice is fully paid.
- Recurring invoices and email delivery of the PDF (mail is set up with the `log` driver).
- Move the report aggregation into SQL once data volumes need it (it runs in PHP now so the same code works on SQLite and PostgreSQL).
- An idempotency key on `POST /payments` so a client can safely retry.

---

Author: Hamza Shafqat · https://hamza-shafqat.pages.dev
