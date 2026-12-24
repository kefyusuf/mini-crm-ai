# Data model

## Entities

### users

Laravel authentication table: `id`, `name`, `email` (unique), `password` hash, `remember_token`, timestamps. One operator role.

### customers

| Column | Contract |
| --- | --- |
| id | generated primary key |
| name | required string, 1–160 characters |
| email | nullable; normalized lowercase; unique when present |
| phone | optional string, max 40; not sent to AI |
| notes | optional text; never included in AI payload by default |
| created_at/updated_at | timestamps |

### tickets

| Column | Contract |
| --- | --- |
| id | generated primary key |
| customer_id | required FK to customers; `restrictOnDelete()` prevents removing a referenced customer |
| subject | required, 1–200 |
| description | required, max 5,000 |
| status | `open`, `in_progress`, `resolved`; DB default `open`; application validates allowed values |
| priority | `low`, `normal`, `high`; DB default `normal`; manually controlled |
| version | positive integer; starts at 1 for new and existing tickets and increments on each accepted operator edit |
| created_at/updated_at | timestamps |

Ticket deletion is out of scope (no DELETE route); the customer foreign key uses RESTRICT so a linked customer cannot be hard-deleted. Status transitions are flexible within the three allowed states; there is no workflow state machine yet.

### ai_analyses

| Column | Contract |
| --- | --- |
| id, ticket_id | primary key and required ticket FK |
| status | pending, processing, completed, failed |
| summary | nullable, limited text |
| suggested_category | nullable, bounded enumerated set |
| suggested_priority | nullable; low, normal, high |
| error_code | nullable non-sensitive diagnostic code |
| requested_by | FK to users |
| active_ticket_id | nullable unique key; one active analysis per ticket; cleared on terminal state |
| request_key | nullable UUID; unique with requested_by + ticket_id; retained with the record for logical request replay |
| provenance | nullable JSON; provider, synthetic/model kind, model/prompt revision and reported token counts; null on a completed row means synthetic; null in other states means no result |
| completed_at | nullable terminal timestamp |
| created_at/updated_at | timestamps |

Jobs conditionally claim pending rows and can only finish a processing row. The ticket-row lock and unique active key serialize analysis creation on PostgreSQL. Nullable legacy request keys keep active-only deduplication; keyed replay also survives terminal completion. See [provider/replay semantics](analysis-provider.md).

## Relationship sketch

```text
users (1) ---- (N) ai_analyses [requested_by]
customers (1) ---- (N) tickets
tickets (1) ---- (N) ai_analyses
```

## Constraints and fixtures

Foreign key constraints with `restrictOnDelete`; compound ticket indexes (`customer_id`, `id`) and (`status`, `id`) for common filtered/newest-first queries; normalized nullable unique customer email. HTTP pagination uses `id desc`. Fake names and email domains only; seeds must never contain genuine customer records.

## Out of scope

Tenant IDs, assignment queues, attachments, ticket messages, audit trail and PII-heavy fields are not required. If introduced later, add an ADR and tests.
