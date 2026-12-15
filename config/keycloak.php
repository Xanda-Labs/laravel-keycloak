<?php

// Connection settings (base_url, realms, client_id, client_secret, redirect, admin login)
// live in config/services.php under 'keycloak', where the Socialite driver reads them.
// This file only shapes what the package adds to the app.

return [

    // Register the package routes (auth/keycloak/...). Turn off to define your own.
    'routes' => true,

    // Route name to land on after login, unless the user was on their way somewhere else.
    'home' => 'dashboard',

    /*
     * Keycloak application-initiated actions the signed-in user can start from the app.
     * Each entry adds GET auth/keycloak/{name} (route keycloak.{name}) and its callback
     * (keycloak.{name}.callback). After Keycloak, the user returns to the 'return_to'
     * route with the result ('success', 'cancelled' or 'error') flashed under 'flash'.
     */
    'actions' => [
        // 'passkey' => ['kc_action' => 'webauthn-register-passwordless', 'return_to' => 'fingerprint.edit', 'flash' => 'passkey_status'],
        // 'password' => ['kc_action' => 'UPDATE_PASSWORD', 'return_to' => 'password.edit', 'flash' => 'password_status'],
    ],

    // The keycloak.bearer middleware accepts access tokens meant for this audience
    // (the mobile-app client adds it with an audience mapper).
    'api_audience' => env('KEYCLOAK_API_AUDIENCE', 'deron-api'),

];
