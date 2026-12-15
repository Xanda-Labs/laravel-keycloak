<?php

namespace Deron\LaravelKeycloak;

use Deron\Keycloak\KeycloakConfig;
use Deron\Keycloak\UserImporter;
use Deron\Keycloak\UserTable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Copy this app's users into Keycloak, with their existing password hashes, so people
 * keep their passwords after the move. The rule (create / replace if the app's copy is
 * newer / keep / skip linked users) is in deron/keycloak-php's UserImporter.
 *
 * Admin login: KEYCLOAK_ADMIN_CLIENT_ID + KEYCLOAK_ADMIN_CLIENT_SECRET (a service-account
 * client with manage-users, for production), else KEYCLOAK_ADMIN_USERNAME + _PASSWORD.
 */
class ImportUsersCommand extends Command
{
    protected $signature = 'keycloak:import-users {--dry-run : Show what would change without changing Keycloak}';

    protected $description = 'Copy local users and their password hashes into Keycloak';

    public function handle(KeycloakConfig $config): int
    {
        $model = config('auth.providers.users.model');
        $clientId = config('services.keycloak.admin_client_id');

        $importer = new UserImporter(
            db: DB::connection((new $model)->getConnectionName())->getPdo(),
            config: $config,
            adminClientId: $clientId,
            adminSecret: $clientId ? config('services.keycloak.admin_client_secret') : config('services.keycloak.admin_password'),
            adminUsername: $clientId ? null : config('services.keycloak.admin_username'),
            users: new UserTable(table: (new $model)->getTable()),
            http: Http::buildClient(),
        );

        $this->table(['User', 'Result'], $importer->run((bool) $this->option('dry-run')));

        return self::SUCCESS;
    }
}
