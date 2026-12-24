# ADR-0001: Modular monolith in one repository

- **Status:** Accepted

## Context

The product is small and maintained by a small team. Operations and CI should stay simple.

## Decision

Keep the Laravel backend and React frontend in one repository. Laravel is one application; the queue worker and scheduler reuse its code. PostgreSQL is the source of truth.

## Alternatives

Microservices and separate repositories were rejected. They add network boundaries, deployment steps and coordination without a current benefit.

## Consequences

Debugging and releases are simpler. Parts of the backend cannot be scaled as separate applications. Revisit this if measured bottlenecks or team ownership require it.
