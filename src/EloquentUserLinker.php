<?php

namespace Deron\LaravelKeycloak;

use Deron\Keycloak\KeycloakException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * The linking rule from deron/keycloak-php's UserLinker, on the app's Eloquent User model
 * so its casts and events apply: by keycloak_id, else by verified email, else a new user.
 */
class EloquentUserLinker
{
    /**
     * @param  array<string, mixed>  $claims  sub, email, email_verified, name / preferred_username
     *
     * @throws KeycloakException UNVERIFIED_EMAIL
     */
    public function link(array $claims): Model
    {
        // The email is only trusted for linking accounts once Keycloak has verified it.
        if (empty($claims['sub']) || empty($claims['email']) || ! ($claims['email_verified'] ?? false)) {
            throw new KeycloakException('Your Keycloak email address is not verified.', KeycloakException::UNVERIFIED_EMAIL);
        }

        /** @var class-string<Model> $model */
        $model = config('auth.providers.users.model');

        $user = $model::where('keycloak_id', $claims['sub'])->first()
            ?? $model::where('email', $claims['email'])->first()
            ?? (new $model)->forceFill(['password' => Str::random(40)]);

        $user->forceFill([
            'keycloak_id' => $claims['sub'],
            'name' => ($claims['name'] ?? null) ?: ($claims['preferred_username'] ?? $claims['email']),
            'email' => $claims['email'],
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        return $user;
    }
}
