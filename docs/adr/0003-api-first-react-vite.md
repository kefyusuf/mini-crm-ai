# ADR-0003: Separate React application

- **Status:** Accepted
- **Date:** 2026-11-05

## Context

The Laravel React starter kit uses Inertia to combine both sides in one application. This project needs a REST API with a clear boundary between frontend and backend.

## Decision

Build the API in `apps/api` and a React, TypeScript and Vite application in `apps/web`. Use JSON endpoints and same-origin session cookies with Laravel Sanctum.

## Alternatives

- **Inertia starter kit:** quicker to start, but it hides the API boundary.
- **Separate repositories:** adds coordination for changes that affect both sides.

## Consequences

Authentication and API handling need explicit code and tests, and the frontend has its own build. A same-origin proxy avoids CORS configuration.
