# ADR-0005: PostgreSQL state with Redis and Horizon

- **Status:** Accepted
- **Date:** 2026-11-07

## Context

Ticket analysis can be slow or fail. HTTP requests must respond quickly, retries must be limited, and results must not be lost.

## Decision

1. Run analysis in a Horizon worker that uses the same Laravel code.
2. Store each analysis and its status in PostgreSQL. Redis only carries the job.
3. Dispatch the job after the database transaction commits.
4. Start an analysis only when an operator requests it.
5. Send only the ticket subject and description to the provider.
6. Validate the result and store it as a suggestion. Never update the ticket.
7. Use an offline fake provider by default and in tests.

## Alternatives

| Alternative | Reason rejected |
| --- | --- |
| Call the provider in the HTTP request | Blocks the response and complicates timeouts |
| Database queue | Simpler, but without Horizon's worker supervision |
| Separate analysis service | Adds deployment and authentication boundaries |
| Update tickets automatically | Removes the operator's decision |

## Consequences

Redis and the worker are extra processes to run. Jobs can be delivered more than once, so state changes must be conditional. Analyses that never finish need a timeout.
