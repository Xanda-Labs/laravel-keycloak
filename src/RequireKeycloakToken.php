<?php

namespace Deron\LaravelKeycloak;

use Closure;
use Deron\Keycloak\KeycloakException;
use Deron\Keycloak\TokenVerifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware `keycloak.bearer`: for API routes that mobile apps call with a Keycloak
 * access token. Verifies the token, links it to the app's user (same rule as the web
 * login) and makes that user the authenticated user for the request.
 *
 *     Route::middleware('keycloak.bearer')->get('/api/me', fn (Request $r) => $r->user());
 */
class RequireKeycloakToken
{
    public function __construct(
        private readonly TokenVerifier $verifier,
        private readonly EloquentUserLinker $linker,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if ($token === null) {
            return $this->unauthorized('A Keycloak access token is required.');
        }

        try {
            $claims = $this->verifier->verify($token, config('keycloak.api_audience'));
            $user = $this->linker->link($claims);
        } catch (KeycloakException $e) {
            if ($e->getCode() === KeycloakException::UNVERIFIED_EMAIL) {
                return response()->json(['message' => $e->getMessage()], 403);
            }

            return $this->unauthorized($e->getMessage());
        }

        Auth::setUser($user);
        $request->attributes->set('keycloak_claims', $claims);

        return $next($request);
    }

    private function unauthorized(string $message): Response
    {
        return response()->json(['message' => $message], 401, ['WWW-Authenticate' => 'Bearer realm="keycloak"']);
    }
}
