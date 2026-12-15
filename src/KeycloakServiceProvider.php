<?php

namespace Deron\LaravelKeycloak;

use Deron\Keycloak\KeycloakConfig;
use Deron\Keycloak\TokenVerifier;
use Illuminate\Auth\Events\Logout;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\LogoutResponse;
use SocialiteProviders\Keycloak\Provider as KeycloakProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class KeycloakServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/keycloak.php', 'keycloak');

        $this->app->singleton(KeycloakConfig::class, fn () => new KeycloakConfig(
            baseUrl: (string) config('services.keycloak.base_url'),
            realm: (string) config('services.keycloak.realms'),
            clientId: (string) config('services.keycloak.client_id'),
            clientSecret: config('services.keycloak.client_secret'),
            redirectUri: config('services.keycloak.redirect'),
        ));

        // Laravel's HTTP client underneath, so Http::fake() works in the app's tests.
        $this->app->singleton(TokenVerifier::class, fn ($app) => new TokenVerifier(
            $app->make(KeycloakConfig::class),
            Http::buildClient(),
            $app->make('cache')->store(),
        ));
    }

    public function boot(Router $router): void
    {
        Event::listen(function (SocialiteWasCalled $event) {
            $event->extendSocialite('keycloak', KeycloakProvider::class);
        });

        // Fortify invalidates the session right after logging out, so keep the
        // ID token around for the Keycloak logout redirect.
        Event::listen(function (Logout $event) {
            request()->attributes->set('keycloak_id_token', session('keycloak_id_token'));
        });

        // Bound in boot so it wins over Fortify's own binding, whatever the provider order.
        if (interface_exists(LogoutResponse::class)) {
            $this->app->singleton(LogoutResponse::class, KeycloakLogoutResponse::class);
        }

        $router->aliasMiddleware('keycloak.bearer', RequireKeycloakToken::class);

        // Same file name as the migration the demo apps already ran, so it doesn't run twice.
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        if (config('keycloak.routes')) {
            $this->registerRoutes();
        }

        if ($this->app->runningInConsole()) {
            $this->commands([ImportUsersCommand::class]);
            $this->publishes([__DIR__.'/../config/keycloak.php' => config_path('keycloak.php')], 'keycloak-config');
        }
    }

    private function registerRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')->group(function () {
            Route::middleware('guest')->group(function () {
                Route::get('auth/keycloak/redirect', [KeycloakController::class, 'redirect'])->name('keycloak.redirect');
                Route::get('auth/keycloak/callback', [KeycloakController::class, 'callback'])->name('keycloak.callback');
            });

            foreach (array_keys(config('keycloak.actions', [])) as $name) {
                Route::get("auth/keycloak/{$name}", [KeycloakController::class, 'startAction'])
                    ->middleware('auth')->defaults('kcAction', $name)->name("keycloak.{$name}");

                // No auth middleware: inside a frame the session cookie may be missing;
                // the controller breaks out of the frame first, then checks the user.
                Route::get("auth/keycloak/{$name}/callback", [KeycloakController::class, 'finishAction'])
                    ->defaults('kcAction', $name)->name("keycloak.{$name}.callback");
            }
        });
    }
}
