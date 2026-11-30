# Changelog

All notable changes to `prometiam/risk-api` (PHP) are documented here.

## [0.1.0] - 2026-11-30

- First version: client with the surface of the TypeScript SDK (companies, including `check` and `group`; people, events, sanctions, procurement, insolvency, records, directors, LEI, monitoring, VAT, e-invoicing check, coverage, account), batch calls with idempotency keys, cursor pagination, typed exceptions, retries on 429 and 5xx honouring `Retry-After`, credit headers through `lastResponse()`, an optional PSR-18 transport, and the Laravel rule `CompanyIdRule`.
