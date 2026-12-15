<?php

namespace Deron\LaravelKeycloak\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/** The import rule itself is tested in deron/keycloak-php; this checks the Laravel wiring. */
class ImportUsersCommandTest extends TestCase
{
    public function test_copies_app_users_with_their_hash_through_laravels_http_client(): void
    {
        $user = $this->user(['name' => 'Dave Doe', 'email' => 'dave@example.com']);
        Http::fake([
            'http://kc.test/realms/master/protocol/openid-connect/token' => Http::response(['access_token' => 'admin-token']),
            'http://kc.test/admin/realms/demo/users?*' => Http::response([]),
            'http://kc.test/admin/realms/demo/users' => Http::response(null, 201),
        ]);

        $this->artisan('keycloak:import-users')
            ->expectsTable(['User', 'Result'], [['dave@example.com', 'created in Keycloak with this password']])
            ->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && $request->url() === 'http://kc.test/admin/realms/demo/users'
            && $request->hasHeader('Authorization', 'Bearer admin-token')
            && json_decode($request['credentials'][0]['secretData'], true)['value'] === $user->password);
    }

    public function test_service_account_login_is_used_when_configured(): void
    {
        $this->user();
        config(['services.keycloak.admin_client_id' => 'migrator', 'services.keycloak.admin_client_secret' => 's3']);
        Http::fake([
            'http://kc.test/realms/demo/protocol/openid-connect/token' => Http::response(['access_token' => 'sa-token']),
            '*' => Http::response([]),
        ]);

        $this->artisan('keycloak:import-users', ['--dry-run' => true])->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->url() === 'http://kc.test/realms/demo/protocol/openid-connect/token'
            && $request['grant_type'] === 'client_credentials' && $request['client_id'] === 'migrator');
    }
}
