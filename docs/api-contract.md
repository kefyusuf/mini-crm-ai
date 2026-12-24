# API contract

All endpoints exchange JSON and use same-origin session cookies. See [authentication](authentication.md) for sign-in, CSRF and account endpoints.

## Customers

| Method | Route | Result |
| --- | --- | --- |
| GET | `/api/customers` | Paginated list. Optional `search` matches name or email |
| POST | `/api/customers` | 201 with the new customer |
| GET | `/api/customers/{id}` | One customer |
| PATCH | `/api/customers/{id}` | 200 with the updated customer |

`name` is required (1 to 160 characters). `email` is optional, stored in lowercase and unique; a duplicate returns 422. The last update wins when two operators edit the same customer.

## Tickets

| Method | Route | Result |
| --- | --- | --- |
| GET | `/api/tickets` | Paginated list. Optional filters: `customer_id`, `status` |
| POST | `/api/tickets` | 201 with the new ticket |
| GET | `/api/tickets/{id}` | One ticket with its customer's `id` and `name` |
| PATCH | `/api/tickets/{id}` | 200 with the updated ticket |

- **Create:** `customer_id`, `subject` (1 to 200 characters) and `description` (1 to 5,000 characters) are required.
- **Update:** send the current `version` with `status`, `priority` or both. An outdated version returns 409. Other ticket fields cannot be changed and return 422.
- **Status:** `open` (default), `in_progress` or `resolved`.
- **Priority:** `low`, `normal` (default) or `high`.

## Ticket analyses

| Method | Route | Result |
| --- | --- | --- |
| POST | `/api/tickets/{ticket}/analyses` | 202 with the analysis `id` and `status` |
| GET | `/api/tickets/{ticket}/analyses/latest` | Latest analysis, or `{"data":null}` |
| GET | `/api/tickets/{ticket}/analyses/{analysis}` | One analysis of that ticket |

An analysis has these fields: `id`, `status`, `summary`, `suggested_category`, `suggested_priority`, `error_code`, `provenance`, `created_at` and `completed_at`.

- **Status:** `pending`, `processing`, `completed` or `failed`.
- **Suggested category:** `general`, `technical` or `billing`.
- **Provenance:** the provider that produced a completed result; otherwise `null`.

A ticket can have one active analysis. Clients can send a UUID `request_key` to make a request safe to repeat:

| Request | Result |
| --- | --- |
| Same operator, ticket and key | The original analysis, even after it finishes |
| Different key while an analysis is active | 409 |
| No key while an analysis is active | The active analysis |

An analysis that is still active after ten minutes becomes `failed` with the error code `analysis_timed_out`.

## Readiness

`GET /api/ready` checks the database, and Redis when it is the queue driver. It returns 200 with `{"status":"ready"}` or 503 with `{"status":"unavailable"}`.

## Conventions

Lists are ordered by newest first. `per_page` accepts 1 to 100 and defaults to 15.

```json
{"data": [], "links": {}, "meta": {"current_page": 1, "per_page": 15, "total": 0}}
```

Validation errors use this format:

```json
{"message": "The given data was invalid.", "errors": {"name": ["The name field is required."]}}
```

| Status | Meaning |
| --- | --- |
| 401 | Not signed in |
| 404 | Unknown or invalid ID |
| 409 | Conflict with newer or active data |
| 419 | Missing or invalid CSRF token |
| 422 | Invalid input |
| 429 | Too many requests |

Password changes and analysis requests are each limited to five per minute for each operator.

IDs are 64-bit integers. The web application supports IDs up to 9,007,199,254,740,991 and rejects larger ones instead of rounding them.
