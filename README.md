# Mini CRM AI Ops

A support CRM for managing customers and tickets, with ticket analysis that runs in a background queue. An analysis suggests a summary, category and priority; it never changes the ticket itself.

The application interface is in Turkish.

## Tech stack

- **Backend:** Laravel 13, PHP 8.4, Sanctum
- **Data and queues:** PostgreSQL 17, Redis, Horizon
- **Frontend:** React 19, TypeScript, Vite
- **Infrastructure:** Docker Compose, Nginx, GitHub Actions

## Features

- Create, edit, search and paginate customers
- Create and filter tickets, and update their status and priority
- Conflict detection when two operators edit the same ticket
- Asynchronous ticket analysis with status tracking and saved results
- Cookie-based sign-in with CSRF protection, login throttling and password change

## Quick start

Requires Git and Docker with Compose V2.

1. Copy `infra/demo/.env.example` to `infra/demo/.env`.
2. Fill in the values:

   | Setting | Value |
   | --- | --- |
   | `DEMO_APP_KEY` | Output of the command below |
   | `DEMO_DB_PASSWORD` | Any random value |
   | `DEMO_PASSWORD` | Your sign-in password, at least 12 characters and at most 72 bytes |

   ```sh
   docker run --rm php:8.4-cli php -r "echo 'base64:'.base64_encode(random_bytes(32)),PHP_EOL;"
   ```

3. From the repository root, build and start the application:

   ```sh
   docker compose --env-file infra/demo/.env -f compose.demo.yaml build
   docker compose --env-file infra/demo/.env -f compose.demo.yaml up -d --wait db redis app
   docker compose --env-file infra/demo/.env -f compose.demo.yaml exec app php artisan migrate --force
   docker compose --env-file infra/demo/.env -f compose.demo.yaml exec app php artisan crm:seed-demo
   docker compose --env-file infra/demo/.env -f compose.demo.yaml up -d --wait web worker scheduler
   ```

4. Open [localhost:8091](http://localhost:8091) and sign in as `operator@example.test` with your `DEMO_PASSWORD`.

To stop the application and delete its data:

```sh
docker compose --env-file infra/demo/.env -f compose.demo.yaml down --volumes --remove-orphans
```

To work on the code, see [local development](docs/local-development.md).

## Project structure

| Path | Contents |
| --- | --- |
| [`apps/api`](apps/api) | Laravel API, queue jobs and backend tests |
| [`apps/web`](apps/web) | React application and frontend tests |
| [`infra`](infra) | Dockerfiles and Nginx configuration |
| [`tests`](tests) | Docker-based integration tests |
| [`docs`](docs) | Technical documentation |

## Tests

```sh
# Backend, from apps/api (PHP 8.4 and Composer)
composer install
cp .env.example .env
php artisan key:generate
php artisan test

# Frontend, from apps/web (Node 24.22+)
npm ci --ignore-scripts
npm run lint
npm test
npm run build

# Full application in Docker, from the repository root (Python 3.11+)
python tests/demo/verify_demo.py
```

## Configuration

Analysis uses an offline fake provider by default, so no API key is needed and results are clearly labelled as synthetic. An optional OpenAI provider is described in [analysis provider](docs/analysis-provider.md).

## Limitations

- There is one operator role and no multi-tenancy.
- Customer edits have no conflict detection; the last save wins.
- The OpenAI provider is tested with fake HTTP responses, not against the live service.
- Production deployment is not included.

## Documentation

- [Architecture](docs/architecture.md) and [decision records](docs/adr)
- [API contract](docs/api-contract.md)
- [Data model](docs/data-model.md)
- [Authentication](docs/authentication.md)
- [Local development](docs/local-development.md)
- [Contributing](CONTRIBUTING.md) and [security policy](SECURITY.md)

## License

[MIT](LICENSE). Third-party components keep their own licenses; see [third-party notices](THIRD_PARTY_NOTICES.md).
