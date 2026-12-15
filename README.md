# deron/laravel-keycloak

This package moves a Laravel 11+ app's logins to Keycloak single sign-on. It implements the [shared migration contract](../README.md#what-every-package-does) on top of Socialite's Keycloak driver. The CRM and Helpdesk in this repo use it (`baselines/*-after-keycloak`).

## Install

```sh
composer config repositories.keycloak-php path ../packages/keycloak-php
composer config repositories.laravel-keycloak path ../packages/laravel-keycloak
composer require deron/laravel-keycloak
php artisan vendor:publish --tag=keycloak-config   # only if you need actions or another home route
php artisan migrate                                 # adds users.keycloak_id
```

Add the connection settings to `config/services.php`. The Socialite driver reads them from there:

```php
'keycloak' => [
    'base_url' => env('KEYCLOAK_BASE_URL', 'http://localhost:8080'),
    'realms' => env('KEYCLOAK_REALM', 'demo'),
    'client_id' => env('KEYCLOAK_CLIENT_ID'),
    'client_secret' => env('KEYCLOAK_CLIENT_SECRET'),
    'redirect' => env('KEYCLOAK_REDIRECT_URI'),            // ${APP_URL}/auth/keycloak/callback
    'admin_client_id' => env('KEYCLOAK_ADMIN_CLIENT_ID'),   // import: service account (recommended)
    'admin_client_secret' => env('KEYCLOAK_ADMIN_CLIENT_SECRET'),
    'admin_username' => env('KEYCLOAK_ADMIN_USERNAME', 'admin'), // or a master admin
    'admin_password' => env('KEYCLOAK_ADMIN_PASSWORD'),
],
```

## What you get

| Piece | Detail |
|---|---|
| Routes | `keycloak.redirect` (`GET auth/keycloak/redirect`) and `keycloak.callback`, both guest-only. For every entry under `actions` in `config/keycloak.php`, also `keycloak.{name}` and `keycloak.{name}.callback`, a Keycloak `kc_action` such as `UPDATE_PASSWORD` or `webauthn-register-passwordless`. |
| Logout | With Laravel Fortify, logout continues to Keycloak's end-session endpoint. Inertia requests get `Inertia::location` automatically. |
| `keycloak.bearer` | Middleware for API routes that mobile apps call with an access token: `Route::middleware('keycloak.bearer')->get('/api/me', fn (Request $r) => $r->user())` |
| `php artisan keycloak:import-users [--dry-run]` | Copies the users and their password hashes into Keycloak |
| Migration | Adds `users.keycloak_id`. The file name matches the one the demo apps ran before the package existed, so it doesn't run twice. |

What stays in your app: the login page (redirect to `keycloak.redirect`, or embed it as the CRM does), Fortify's `authenticateUsing(fn () => null)` so local passwords can't be used, and removing the screens that asked for a local password. See [migration.md, step 3](../../migration.md#step-3-change-each-app).

## Rollback

Run `composer remove deron/laravel-keycloak` and `php artisan migrate:rollback`, then restore your login views. Local password hashes are never deleted.
