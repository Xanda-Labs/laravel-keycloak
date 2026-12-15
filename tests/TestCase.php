<?php

namespace Deron\LaravelKeycloak\Tests;

use Deron\LaravelKeycloak\KeycloakServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\SocialiteServiceProvider;
use Orchestra\Testbench\Attributes\WithMigration;
use Orchestra\Testbench\TestCase as Orchestra;
use SocialiteProviders\Manager\ServiceProvider as SocialiteProvidersServiceProvider;

#[WithMigration]
abstract class TestCase extends Orchestra
{
    use RefreshDatabase;

    protected function getPackageProviders($app): array
    {
        return [SocialiteServiceProvider::class, SocialiteProvidersServiceProvider::class, KeycloakServiceProvider::class];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.url', 'http://crm.localhost:8001');
        $app['config']->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $app['config']->set('database.default', 'testing');
        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('services.keycloak', [
            'base_url' => 'http://kc.test',
            'realms' => 'demo',
            'client_id' => 'crm-app',
            'client_secret' => 'crm-app-dev-secret',
            'redirect' => 'http://crm.localhost:8001/auth/keycloak/callback',
            'admin_username' => 'admin',
            'admin_password' => 'admin',
        ]);
        $app['config']->set('keycloak.actions', [
            'passkey' => ['kc_action' => 'webauthn-register-passwordless', 'return_to' => 'fingerprint.edit', 'flash' => 'passkey_status'],
        ]);
    }

    protected function defineRoutes($router): void
    {
        Route::middleware('web')->group(function () {
            Route::get('login', fn () => 'login page')->name('login');
            Route::get('dashboard', fn () => 'dashboard')->middleware('auth')->name('dashboard');
            Route::get('settings/fingerprint', fn () => 'fingerprint')->middleware('auth')->name('fingerprint.edit');
        });
        Route::middleware('keycloak.bearer')->get('api/me', fn () => auth()->user());
    }

    protected function user(array $attributes = []): User
    {
        return tap((new User)->forceFill($attributes + [
            'name' => 'Alice Admin',
            'email' => 'alice@example.com',
            'password' => 'password',
        ]))->save();
    }
}
