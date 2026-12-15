<?php

namespace Deron\LaravelKeycloak\Tests;

use Firebase\JWT\JWT;
use Illuminate\Support\Facades\Http;

class BearerTokenTest extends TestCase
{
    private static ?\OpenSSLAsymmetricKey $key = null;

    protected function setUp(): void
    {
        parent::setUp();

        self::$key ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $rsa = openssl_pkey_get_details(self::$key)['rsa'];
        $b64 = fn (string $v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');

        Http::fake(['http://kc.test/realms/demo/protocol/openid-connect/certs' => Http::response(['keys' => [
            ['kid' => 'k1', 'kty' => 'RSA', 'alg' => 'RS256', 'use' => 'sig', 'n' => $b64($rsa['n']), 'e' => $b64($rsa['e'])],
        ]])]);
    }

    private function token(array $claims = []): string
    {
        return JWT::encode($claims + [
            'iss' => 'http://kc.test/realms/demo',
            'aud' => ['deron-api', 'account'],
            'azp' => 'mobile-app',
            'sub' => 'kc-alice',
            'email' => 'alice@example.com',
            'email_verified' => true,
            'name' => 'Alice Admin',
            'exp' => time() + 300,
        ], self::$key, 'RS256', 'k1');
    }

    public function test_a_mobile_token_signs_in_the_linked_app_user(): void
    {
        $alice = $this->user();

        $this->withToken($this->token())->getJson('api/me')
            ->assertOk()
            ->assertJson(['id' => $alice->id, 'email' => 'alice@example.com', 'keycloak_id' => 'kc-alice']);
    }

    public function test_no_token_is_401(): void
    {
        $this->getJson('api/me')->assertUnauthorized()->assertHeader('WWW-Authenticate', 'Bearer realm="keycloak"');
    }

    public function test_a_token_for_another_audience_is_401(): void
    {
        $this->withToken($this->token(['aud' => 'account']))->getJson('api/me')->assertUnauthorized();
    }

    public function test_an_unverified_email_is_403(): void
    {
        $this->user();

        $this->withToken($this->token(['email_verified' => false]))->getJson('api/me')->assertForbidden();
        $this->assertNull(User::sole()->keycloak_id);
    }

    public function test_the_realm_keys_are_cached(): void
    {
        $this->user();
        $this->withToken($this->token())->getJson('api/me')->assertOk();
        $this->app->forgetInstance(\Deron\Keycloak\TokenVerifier::class);
        $this->withToken($this->token())->getJson('api/me')->assertOk();

        Http::assertSentCount(1);
    }
}
