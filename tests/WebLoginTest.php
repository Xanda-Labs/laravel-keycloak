<?php

namespace Deron\LaravelKeycloak\Tests;

use Deron\LaravelKeycloak\KeycloakLogoutResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use SocialiteProviders\Manager\OAuth2\User as KeycloakUser;

class WebLoginTest extends TestCase
{
    public function test_redirect_sends_the_browser_to_keycloak(): void
    {
        $this->get('http://crm.localhost:8001/auth/keycloak/redirect')
            ->assertRedirectContains('http://kc.test/realms/demo/protocol/openid-connect/auth');
    }

    public function test_login_started_on_another_host_restarts_on_app_url(): void
    {
        $this->get('http://127.0.0.1:8001/auth/keycloak/redirect')
            ->assertRedirect('http://crm.localhost:8001/auth/keycloak/redirect');
    }

    public function test_existing_user_is_linked_by_verified_email(): void
    {
        $alice = $this->user();
        Socialite::fake('keycloak', $this->keycloakUser());

        $this->get(route('keycloak.callback'))->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($alice);
        $this->assertSame('kc-alice', $alice->fresh()->keycloak_id);
        $this->assertSame('alice-id-token', session('keycloak_id_token'));
        $this->assertDatabaseCount('users', 1);
    }

    public function test_unknown_user_is_created(): void
    {
        Socialite::fake('keycloak', $this->keycloakUser());

        $this->get(route('keycloak.callback'))->assertRedirect(route('dashboard'));

        $user = User::sole();
        $this->assertAuthenticatedAs($user);
        $this->assertSame(['Alice Admin', 'kc-alice'], [$user->name, $user->keycloak_id]);
        $this->assertNotNull($user->email_verified_at);
    }

    public function test_unverified_keycloak_email_is_rejected(): void
    {
        $this->user();
        Socialite::fake('keycloak', $this->keycloakUser(emailVerified: false));

        $this->get(route('keycloak.callback'))->assertForbidden();

        $this->assertGuest();
    }

    public function test_stale_state_restarts_login(): void
    {
        Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);

        $this->get(route('keycloak.callback', ['code' => 'abc', 'state' => 'old']))->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_callback_inside_an_iframe_breaks_out_to_the_top_window(): void
    {
        $this->withHeader('Sec-Fetch-Dest', 'iframe')
            ->get(route('keycloak.callback', ['code' => 'abc', 'state' => 'xyz']))
            ->assertOk()
            ->assertSee('window.top.location.replace(', false)
            ->assertSee('code=abc', false);

        $this->assertGuest();
    }

    public function test_kc_action_asks_keycloak_for_the_configured_action(): void
    {
        $location = $this->actingAs($this->user())->get(route('keycloak.passkey'))->headers->get('Location');

        $this->assertStringContainsString('kc_action=webauthn-register-passwordless', $location);
        $this->assertStringContainsString('redirect_uri='.urlencode(route('keycloak.passkey.callback')), $location);
    }

    public function test_kc_action_result_is_flashed_on_its_page(): void
    {
        $this->actingAs($this->user(['keycloak_id' => 'kc-alice']))
            ->get(route('keycloak.passkey.callback', ['kc_action_status' => 'cancelled']))
            ->assertRedirect(route('fingerprint.edit'))
            ->assertSessionHas('passkey_status', 'cancelled');
    }

    public function test_kc_action_for_another_keycloak_account_is_refused(): void
    {
        Socialite::fake('keycloak', $this->keycloakUser());

        $this->actingAs($this->user(['keycloak_id' => 'kc-someone-else']))
            ->get(route('keycloak.passkey.callback', ['kc_action_status' => 'success']))
            ->assertForbidden();
    }

    public function test_logout_ends_the_keycloak_session(): void
    {
        $request = Request::create('/logout', 'POST');
        $request->attributes->set('keycloak_id_token', 'alice-id-token');

        $location = (new KeycloakLogoutResponse)->toResponse($request)->headers->get('Location');

        $this->assertStringStartsWith('http://kc.test/realms/demo/protocol/openid-connect/logout', $location);
        $this->assertStringContainsString('id_token_hint=alice-id-token', $location);
        $this->assertStringContainsString('post_logout_redirect_uri='.urlencode('http://crm.localhost:8001'), $location);
    }

    private function keycloakUser(bool $emailVerified = true): KeycloakUser
    {
        return (new KeycloakUser)
            ->setRaw(['sub' => 'kc-alice', 'email' => 'alice@example.com', 'email_verified' => $emailVerified])
            ->map(['id' => 'kc-alice', 'nickname' => 'alice', 'name' => 'Alice Admin', 'email' => 'alice@example.com'])
            ->setAccessTokenResponseBody(['id_token' => 'alice-id-token']);
    }
}
