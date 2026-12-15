<?php

namespace Deron\LaravelKeycloak;

use Inertia\Inertia;
use Laravel\Fortify\Contracts\LogoutResponse;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\Response;

/**
 * After Fortify logs the user out of the app, end the Keycloak session too
 * (RP-initiated logout with id_token_hint), then return to the app's home page.
 */
class KeycloakLogoutResponse implements LogoutResponse
{
    /**
     * @param  \Illuminate\Http\Request  $request
     */
    public function toResponse($request): Response
    {
        $url = Socialite::driver('keycloak')->getLogoutUrl(
            config('app.url'), // must match the post-logout redirect URIs allowed in Keycloak
            config('services.keycloak.client_id'),
            $request->attributes->get('keycloak_id_token'),
        );

        // Inertia requests are XHRs and can't follow a cross-origin redirect:
        // Inertia::location makes the browser do a full page visit instead.
        return class_exists(Inertia::class) ? Inertia::location($url) : redirect()->away($url);
    }
}
