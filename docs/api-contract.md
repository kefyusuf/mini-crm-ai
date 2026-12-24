# REST API Contract

## Compatibility

- The API keeps positive decimal PostgreSQL signed-64-bit path identifiers and invalid-path 404 behavior. The current numeric browser client supports only **1 through 9,007,199,254,740,991**. It rejects unsafe path/body IDs before transmission and unsafe returned IDs (including nested customer/analysis/operator IDs) before displaying data. It never silently rounds an identifier into a request. Supporting larger records in the browser requires a future decimal-string API/client migration.
- Customer PATCH remains partial **last-write-wins**, with normalized-email uniqueness. A stale full edit can replace another operator's changes. The edit form warns about this; reload/reopen before editing shared records. Tickets retain required `version` and 409 conflict handling. This is an explicit limitation not a concurrency guarantee for customers.
- `GET /api/ready` performs a database probe and, when Redis is the queue driver, a Redis probe. It returns only `{"status":"ready"}` (200) or `{"status":"unavailable"}` (503), with no connection details. It does not prove worker progress, schema compatibility or external-provider health.
- Analysis POST accepts optional UUID `request_key`. Replay is durable within operator/ticket scope; different intent during active work returns 409. Public analysis resources add `provenance`, which is null until an analysis completes and for failed analyses. See [provider and replay contract](analysis-provider.md) for retention, compatibility, error and cost behavior.

## Authentication

The browser uses same-origin session/cookie auth using Laravel Sanctum SPA mode and CSRF protection. No JWT stored in localStorage.

| Method | Route | Purpose |
| --- | --- | --- |
| GET | `/sanctum/csrf-cookie` | Initialize CSRF cookie |
| POST | `/login` | Sign in: `email`, `password` |
| POST | `/logout` | End session |
| GET | `/api/me` | Current operator |
| PATCH | `/api/me/password` | Authenticated web-session password change: current password, new password + confirmation; 204 or 401/419/422/429 |

No public registration endpoint. Login permits five requests per minute per client IP. It also permits five attempts per minute per normalized account email across client IPs. The account counter uses a keyed digest and clears after a successful login. Both limits return HTTP 429 when exhausted. Invalid credentials for known and unknown accounts return 422 with the same generic `email` validation error. Login response and `/api/me` expose only `id`, `name`, `email`; logout returns HTTP 204. Session-protected `/api/**` endpoints require authenticated user; browser accepts cookies and sends CSRF token on unsafe requests.

Password change and ticket-analysis creation each allow five requests per minute per operator. Exceeding either quota returns HTTP 429 for that action.

A successful password change rotates the calling browser's session and revokes other operator sessions at their next authenticated API request. Older sessions without a password stamp must sign in again. The calling browser uses the refreshed CSRF token for subsequent writes.

Password change and `crm:create-local-operator` use the same password rules. New passwords require at least 12 characters and at most 72 UTF-8 bytes, without null characters. This keeps accepted inputs within bcrypt's byte limit. Existing bcrypt hashes and the sign-in verifier are retained.

## Customer endpoints

| Method | Route | Input / output |
| --- | --- | --- |
| GET | `/api/customers?page=1&per_page=15&search=...` | Authenticated; paginated newest-first by ID; case-insensitive name/email search |
| POST | `/api/customers` | Authenticated; `name` required (1–160); normalized/unique optional email; 201 |
| GET | `/api/customers/{id}` | Authenticated; single item; 404 if absent |
| PATCH | `/api/customers/{id}` | Authenticated; partial validated update, normalized unique email; 200 |

If concurrent customer writes claim the same normalized email address, PostgreSQL accepts one and the other returns HTTP 422 with an `email` validation error.

## Ticket endpoints

| Method | Route | Input / output |
| --- | --- | --- |
| GET | `/api/tickets?page=1&per_page=15&customer_id=...&status=...` | Authenticated; paginated newest-first, bounded per_page 1–100 and optional customer/status filters |
| POST | `/api/tickets` | Authenticated; `customer_id` must exist, `subject` 1–200, `description` 1–5,000 required; optional validated status/priority, defaults open/normal; 201 |
| GET | `/api/tickets/{id}` | Authenticated; ticket with allowlisted `customer.id` and `customer.name`; absent => 404 |
| PATCH | `/api/tickets/{id}` | Authenticated partial update of `status` and `priority`. Supply the `version` from the record being edited. A stale version returns 409. Invalid input or a missing version returns 422. Success returns the updated ticket and incremented version with HTTP 200. |

Supplying `customer_id`, `subject`, or `description` on PATCH returns 422, including for null or empty values. After a 409, read the current ticket before deciding whether to submit a new edit.

Status: `open | in_progress | resolved` (default `open`). Priority: `low | normal | high` (default `normal`). No forced state-transition graph. Foreign key from ticket to customer uses RESTRICT on delete. Ticket DELETE is not exposed. Unauthenticated requests return 401 (JSON); forbidden operations 403; missing records 404; invalid inputs 422; throttled login attempts 429.

## Response conventions

Customer, ticket and analysis path identifiers are positive decimal integers in PostgreSQL's signed 64-bit range. An authenticated request returns 404 for an invalid or missing identifier, including an analysis ID that belongs to a different ticket.

The Nginx reverse proxy sends `Cache-Control: no-store, private` on dynamic PHP responses, including CRM reads, authentication responses and errors. Public static files keep their normal Nginx caching and revalidation behavior.

Item response:

```json
{"data":{"id":1,"name":"Example Company","email":"contact@example.test"}}
```

List response (Laravel-compatible resource pagination):

```json
{"data":[],"links":{},"meta":{"current_page":1,"per_page":15,"total":0}}
```

Validation error:

```json
{"message":"The given data was invalid.","errors":{"name":["The name field is required."]}}
```

The exact localized validation message is not a stable test assertion. Prefer checking status and error field keys.

## Pagination and ordering

Default per_page 15; values must be integers from 1 to 100 (invalid returns 422). `page` must be an integer at least 1. All lists use stable `id desc` ordering. `search` is a case-insensitive substring match on name/email using bound SQL parameters; literal `%` and `_` currently retain SQL LIKE wildcard semantics.

## Ticket analysis API

Authenticated **web-session** operator API (existing Sanctum/CSRF boundary):

| Method | Route | Result |
| --- | --- | --- |
| POST | `/api/tickets/{ticket}/analyses` | 202 with `data.id` and `data.status`; optional UUID request_key; durable replay for keyed intent; 409 for a different active intent; throttled (429) |
| GET | `/api/tickets/{ticket}/analyses/latest` | 200 with the current or latest analysis for the ticket, or `{"data":null}` before the first analysis. No job is created or dispatched. |
| GET | `/api/tickets/{ticket}/analyses/{analysis}` | 200 with allowlisted `id,status,summary,suggested_category,suggested_priority,error_code,created_at,completed_at,provenance`; wrong ticket returns 404 |

The scheduler transitions active analyses that are at least ten minutes old to `failed` with `error_code: analysis_timed_out`. A terminal analysis clears the active slot so an operator can explicitly start a new analysis.

Analysis statuses: `pending | processing | completed | failed`. Category: `general | technical | billing`; priority suggestion: `low | normal | high`. The fake always returns a static string for operator review, category `general`, priority `normal`. The offline default makes no model call; the optional external adapter is opt-in. No provider automatically mutates tickets. Only analysis ID is placed on Redis. PostgreSQL unique nullable `active_ticket_id` protects one active analysis per ticket.
