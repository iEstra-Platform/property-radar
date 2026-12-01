<?php

namespace App\Modules\Demo\Application;

use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DemoTargetGuard implements DemoGuard
{
    public function assertSafe(): void
    {
        $connection = config('database.connections.pgsql');
        if (! app()->environment('local') || config('demo.enabled') !== true || config('database.default') !== 'pgsql'
            || ! is_array($connection) || ($connection['url'] ?? null) || ($connection['host'] ?? null) !== 'postgres'
            || ($connection['database'] ?? null) !== 'propertyradar' || ($connection['username'] ?? null) !== 'propertyradar') {
            throw new RuntimeException('Demo operations require explicit enablement and the configured local Compose database.');
        }

        $actual = DB::selectOne('SELECT current_database() AS database, current_user AS username, host(inet_server_addr()) AS address');
        $addresses = gethostbynamel('postgres') ?: [];
        if (! $actual || $actual->database !== 'propertyradar' || $actual->username !== 'propertyradar'
            || ! in_array($actual->address, $addresses, true)) {
            throw new RuntimeException('The connected database does not match the authorized local target.');
        }
    }
}
