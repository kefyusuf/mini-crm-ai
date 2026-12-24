# Architecture

```mermaid
flowchart LR
    UI[React app] --> N[Nginx]
    N --> API[Laravel API]
    API --> PG[(PostgreSQL)]
    API --> R[(Redis queue)]
    R --> H[Horizon worker]
    H --> P[Analysis provider]
    H --> PG
    S[Scheduler] --> PG
```

## Components

- **React application:** the operator interface. It calls same-origin JSON endpoints and never contacts an analysis provider.
- **Nginx:** serves the built frontend and forwards API and session requests to PHP-FPM, so the browser sees one origin.
- **Laravel API:** owns authentication, validation and business rules.
- **Horizon worker and scheduler:** separate processes that run the same Laravel code.
- **PostgreSQL:** stores all business data and analysis results.
- **Redis:** carries queued jobs. It is not a system of record.

## Ticket analysis

1. The operator requests an analysis.
2. The API stores a `pending` record and dispatches a job after the transaction commits. It responds with HTTP 202.
3. The worker claims the record, sends the ticket subject and description to the provider, and validates the result.
4. The worker stores the result. The frontend polls until the analysis is `completed` or `failed`.

These rules keep the flow consistent:

- A unique database key allows one active analysis per ticket.
- A request that repeats a `request_key` returns the original analysis.
- Only a `pending` record can be claimed, so a job that is delivered twice does not overwrite a result.
- The scheduler fails an analysis that is still active after ten minutes, which lets the operator start a new one.
- An analysis never changes the ticket.

## Concurrent edits

Each ticket has a `version`. An update must send the version it was based on, and an outdated version returns HTTP 409. Customer updates have no version check; the last save wins.

## Security boundaries

Secrets stay on the server. Only Nginx is published, on the loopback interface. In the demo stack, application and web containers run with a read-only file system and no Linux capabilities.

## Decision records

- [ADR-0001: Modular monolith in one repository](adr/0001-modular-monolith.md)
- [ADR-0002: Selective CI and manual releases](adr/0002-ci-release-cost.md)
- [ADR-0003: Separate React application](adr/0003-api-first-react-vite.md)
- [ADR-0004: Docker for local development](adr/0004-docker-first-development.md)
- [ADR-0005: PostgreSQL state with Redis and Horizon](adr/0005-redis-horizon-ai-analysis.md)
