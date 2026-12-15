<?php

namespace Deron\LaravelKeycloak;

use Deron\Keycloak\KeycloakException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class KeycloakController extends Controller
{
    /**
     * Send the user to the Keycloak login page.
     */
    public function redirect(Request $request): SymfonyRedirectResponse
    {
        // Keycloak returns to APP_URL, and the OAuth state lives in that host's session
        // cookie, so a login started on another host (e.g. 127.0.0.1) restarts there.
        $appUrl = rtrim(config('app.url'), '/');

        if ($request->getSchemeAndHttpHost() !== $appUrl) {
            return redirect()->away($appUrl.'/auth/keycloak/redirect');
        }

        return Socialite::driver('keycloak')->redirect();
    }

    /**
     * Log in the local user that belongs to the Keycloak account.
     */
    public function callback(Request $request, EloquentUserLinker $linker): SymfonyResponse
    {
        if ($breakOut = $this->breakOutOfFrame($request)) {
            return $breakOut;
        }

        try {
            $keycloakUser = Socialite::driver('keycloak')->user();
        } catch (InvalidStateException) {
            // e.g. an email link opened in another browser: start over, Keycloak's session signs the user straight in.
            return redirect()->route(Route::has('login') ? 'login' : 'keycloak.redirect');
        }

        try {
            $user = $linker->link([
                'sub' => $keycloakUser->getId(),
                'email' => $keycloakUser->getEmail(),
                'name' => $keycloakUser->getName() ?: $keycloakUser->getNickname(),
            ] + $keycloakUser->getRaw());
        } catch (KeycloakException $e) {
            abort(403, $e->getMessage());
        }

        Auth::login($user);

        $request->session()->put('keycloak_id_token', $keycloakUser->accessTokenResponseBody['id_token'] ?? null);

        return redirect()->intended(route(config('keycloak.home')));
    }

    /**
     * Start a Keycloak application-initiated action (kc_action) for the signed-in user,
     * e.g. register a passkey or change the password. See config/keycloak.php 'actions'.
     */
    public function startAction(Request $request): SymfonyRedirectResponse
    {
        $name = $request->route('kcAction');

        return Socialite::driver('keycloak')
            ->redirectUrl(route("keycloak.{$name}.callback"))
            ->with(['kc_action' => config("keycloak.actions.{$name}.kc_action")])
            ->redirect();
    }

    /**
     * Finish a kc_action and show its result on the page it belongs to.
     */
    public function finishAction(Request $request): SymfonyResponse
    {
        if ($breakOut = $this->breakOutOfFrame($request)) {
            return $breakOut;
        }

        // This route skips the auth middleware so a framed request can break out first.
        if (! $request->user()) {
            return redirect()->route(Route::has('login') ? 'login' : 'keycloak.redirect');
        }

        $name = $request->route('kcAction');
        $action = config("keycloak.actions.{$name}");
        $status = $request->query('kc_action_status', 'error');

        if ($status === 'success') {
            // Completes the OAuth exchange, which also checks the state.
            $keycloakUser = Socialite::driver('keycloak')->redirectUrl(route("keycloak.{$name}.callback"))->user();

            abort_unless($keycloakUser->getId() === $request->user()->keycloak_id, 403);

            $request->session()->put('keycloak_id_token', $keycloakUser->accessTokenResponseBody['id_token'] ?? null);
        }

        return redirect()->route($action['return_to'])->with($action['flash'], $status);
    }

    /**
     * Inside an iframe the browser may withhold the session cookie (the redirect came through
     * Keycloak's site), so the state check would fail. Reload the same URL in the top window.
     */
    private function breakOutOfFrame(Request $request): ?SymfonyResponse
    {
        if ($request->header('Sec-Fetch-Dest') !== 'iframe') {
            return null;
        }

        return response('<script>window.top.location.replace('.json_encode($request->fullUrl()).')</script>');
    }
}
