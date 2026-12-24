# Contributing

## Workflow

1. Create a branch from `main`, for example `feat/ticket-filters`.
2. Add or update tests with any behavior change.
3. Update the documentation when an API, the data model or a setup step changes.
4. Open a pull request that describes the change and the checks you ran.

Use [Conventional Commits](https://www.conventionalcommits.org/): `feat:`, `fix:`, `docs:`, `test:`, `refactor:`, `chore:` or `ci:`.

## Checks

| Area | Commands |
| --- | --- |
| Backend, in `apps/api` | `php artisan test`, `vendor/bin/pint --test` |
| Frontend, in `apps/web` | `npm run lint`, `npm test`, `npm run build` |
| Full application | `python tests/demo/verify_demo.py` |

Pull requests to `main` run the checks that match the changed files. See [local development](docs/local-development.md) for setup.

## Test data

Use synthetic data only. Never commit secrets, database dumps or real customer details. See the [security policy](SECURITY.md).
