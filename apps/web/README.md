# Web application

React 19, TypeScript and Vite frontend for Mini CRM AI Ops. The interface is in Turkish.

## Development

Start the backend first; see [local development](../../docs/local-development.md). Then, with Node 24.22+:

```sh
npm ci --ignore-scripts
npm run dev
```

Open [127.0.0.1:5173](http://127.0.0.1:5173). Vite forwards `/api`, `/sanctum`, `/login` and `/logout` to the backend at `http://127.0.0.1:8080`. Set `VITE_API_PROXY_TARGET` to use another address.

## Commands

| Command | Purpose |
| --- | --- |
| `npm run dev` | Development server |
| `npm run lint` | Oxlint checks |
| `npm run typecheck` | TypeScript checks |
| `npm test` | Vitest suite |
| `npm run build` | Type check and production build |

## Authentication

The browser uses the Laravel session cookie and sends the CSRF token on write requests. Tokens are never stored in `localStorage`. See [authentication](../../docs/authentication.md).
