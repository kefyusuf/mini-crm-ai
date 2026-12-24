# ADR-0004: Docker for local development

- **Status:** Accepted

## Context

Installing PHP, Composer, PostgreSQL and Nginx on each machine leads to different environments.

## Decision

Run PHP-FPM, Nginx and PostgreSQL with Docker Compose. Mount the source for editing, keep the database in a named volume, and publish HTTP only on `127.0.0.1`. Run Vite on the host.

## Alternatives

Host installations were rejected because they are hard to reproduce. Laravel Sail hides the Nginx and PHP-FPM setup. Kubernetes is unnecessary at this size.

## Consequences

Setup is repeatable but needs Docker and disk space. The development stack is not suitable for production.
