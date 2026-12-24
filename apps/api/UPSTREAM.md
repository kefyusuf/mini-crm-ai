# Upstream scaffold attribution

The Laravel application scaffold in this directory was adapted from the official [laravel/laravel](https://github.com/laravel/laravel) `13.x` branch (retrieved 2026-11-05).

Changes for this repository:

- Composer package name and scripts reflect a backend-only app.
- `bootstrap/app.php` registers `routes/api.php`.
- Root `/` responds with minimal machine-readable JSON; `/up` is the framework health route.
- Default seeder does not create hard-coded credentials.
- Added isolated bootstrap smoke tests and local setup documentation.
- Frontend assets and Inertia are intentionally not bundled inside this application.

The upstream Laravel skeleton declares the MIT license in `composer.json`. Its framework dependencies retain their own upstream licenses.

