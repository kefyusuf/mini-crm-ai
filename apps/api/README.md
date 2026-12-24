# API

Laravel 13 backend for Mini CRM AI Ops. It serves JSON endpoints for the React application and runs the queue worker and scheduler. It has no server-rendered pages.

- [Local development](../../docs/local-development.md)
- [API contract](../../docs/api-contract.md)
- [Authentication](../../docs/authentication.md)
- [Data model](../../docs/data-model.md)

## Commands

```sh
php artisan test                        # run the test suite
vendor/bin/pint --test                  # check code style
php artisan crm:create-local-operator   # create a local account interactively
php artisan crm:analysis-expire         # fail analyses older than ten minutes
```

Tests use an in-memory SQLite database and refuse to run against any other database.

The application skeleton comes from Laravel; see [upstream attribution](UPSTREAM.md).
