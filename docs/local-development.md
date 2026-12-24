# Local development

Requires Git, Docker with Compose V2, and Node 24.22+ for the frontend. PHP and Composer run inside Docker.

| Service | Technology | Host address |
| --- | --- | --- |
| `app` | PHP 8.4-FPM and Composer | none |
| `nginx` | Nginx | `127.0.0.1:8080` |
| `db` | PostgreSQL 17 | none |
| `redis`, `horizon`, `analysis-scheduler` | Queue services, `queue` profile only | none |

On Windows, keep the checkout in the WSL2 file system. PHP is much slower when Docker mounts the source from a Windows drive.

## First run

```sh
cp .env.example .env
cp apps/api/.env.example apps/api/.env
```

Set a local `POSTGRES_PASSWORD` in the root `.env`, then:

```sh
docker compose build app
docker compose run --rm --no-deps app composer install
docker compose run --rm --no-deps app php artisan key:generate
docker compose up -d --wait
docker compose exec app php artisan migrate
docker compose exec app php artisan crm:create-local-operator
```

Start the frontend:

```sh
cd apps/web
npm ci --ignore-scripts
npm run dev
```

Open [127.0.0.1:5173](http://127.0.0.1:5173) and sign in with the account you created.

## Queue services

Ticket analysis needs Redis, Horizon and the scheduler. They are in the `queue` profile:

```sh
docker compose --profile queue up -d --wait
```

When signed in locally, the Horizon dashboard is available at [127.0.0.1:8080/horizon](http://127.0.0.1:8080/horizon).

## Everyday commands

```sh
docker compose exec app php artisan test
docker compose exec app vendor/bin/pint --test
docker compose logs --tail=100 app nginx db
docker compose --profile queue down
```

`docker compose down --volumes` also deletes the local database.

Backend tests use an in-memory SQLite database. The test base class stops before running migrations if any other database is configured.

The Python scripts in `tests/integration` test PostgreSQL, Redis and Nginx behavior in temporary Docker projects. Run one with, for example, `python tests/integration/test_ticket_patch.py`.

## Troubleshooting

| Problem | What to check |
| --- | --- |
| `POSTGRES_PASSWORD` error | Set a value in the root `.env` |
| Nginx returns 502 | `docker compose logs app nginx` |
| `vendor/autoload.php` is missing | Run the Composer install command above |
| Host `db` cannot be resolved | Start the whole stack with `docker compose up -d --wait` |
| A new database password has no effect | An existing volume keeps the original password |
