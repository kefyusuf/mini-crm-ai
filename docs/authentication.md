# Authentication

The React application and the API share one origin and use Laravel Sanctum session cookies. No token is stored in the browser.

## Request sequence

1. `GET /sanctum/csrf-cookie` sets the CSRF cookie.
2. `POST /login` sends the email, password and `X-XSRF-TOKEN` header. Laravel creates a new session ID.
3. `GET /api/me` returns the operator's `id`, `name` and `email`.
4. `POST /logout` ends the session.

## Endpoints

| Route | Access | Success | Failure |
| --- | --- | --- | --- |
| `GET /sanctum/csrf-cookie` | Public | 204 | |
| `POST /login` | Guest | 200 | 419 CSRF, 422 invalid credentials or input, 429 throttled |
| `GET /api/me` | Signed in | 200 | 401 |
| `POST /logout` | Signed in | 204 | 401, 419 |
| `PATCH /api/me/password` | Signed in | 204 | 401, 419, 422, 429 |

There is no public registration or password reset.

## Rules

- Sign-in allows five attempts per minute for each IP address and for each account.
- Unknown accounts and wrong passwords return the same error.
- Passwords need at least 12 characters and at most 72 UTF-8 bytes, without null characters.
- Changing a password keeps the current session and signs out the operator's other sessions at their next request.

## Local accounts

`php artisan crm:create-local-operator` creates an account interactively. It works only in the local environment.

## Testing

Feature tests are in `apps/api/tests/Feature/Auth`. Laravel's test runner skips CSRF checks, so `tests/demo/verify_demo.py` verifies them over real HTTP.
