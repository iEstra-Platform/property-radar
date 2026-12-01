<?php

namespace App\Modules\Demo\Application;

use App\Modules\Identity\Application\OwnerProtection;
use App\Modules\Identity\Domain\SecurityAudit;
use App\Modules\Identity\Infrastructure\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class DemoPurge
{
    public function __construct(private DemoGuard $guard, private SecurityAudit $audit) {}

    /** @return array{batch:string,eligible:int,blocked:int,dry_run:bool} */
    public function run(bool $dryRun): array
    {
        $this->guard->assertSafe();

        $result = DB::transaction(function () use ($dryRun) {
            if (! DB::selectOne('SELECT pg_try_advisory_xact_lock(73120) AS locked')->locked) {
                throw new RuntimeException('Another demo operation is running.');
            }
            app(OwnerProtection::class)->lock();
            $batch = DB::table('demo_seed_batches')->whereIn('status', ['completed', 'partial'])->orderByDesc('started_at')->lockForUpdate()->first();
            if (! $batch) {
                throw new RuntimeException('No active demo batch exists.');
            }
            $unsupported = DB::table('demo_seed_records')->where('batch_id', $batch->id)->whereNull('removed_at')->whereNotIn('resource', ['users', 'geography_regions', 'geography_provinces', 'geography_cities'])->count();
            // Unsupported catalog/financial records remain intact. Individual
            // users are still eligible only after checking every foreign key.
            $records = DB::table('demo_seed_records')->where('batch_id', $batch->id)->whereNull('removed_at')->whereIn('resource', ['users', 'geography_regions', 'geography_provinces', 'geography_cities'])->limit(151)->get();
            if ($records->count() > 150 || $records->contains(fn ($row) => ! in_array($row->resource, ['users', 'geography_regions', 'geography_provinces', 'geography_cities'], true) || ($row->resource === 'users' && ! $row->created_by_batch))) {
                throw new RuntimeException('This batch contains unsupported records and requires manual review.');
            }
            // Geography is shared reference data and is deliberately retained.
            $records = $records->where('resource', 'users');
            $users = DB::table('users')->whereIn('public_id', $records->pluck('record_id'))->lockForUpdate()->get(['id', 'public_id', 'email']);
            if ($users->count() !== $records->count()) {
                throw new RuntimeException('A registered record is missing; review the batch before cleanup.');
            }
            $ids = $users->pluck('id')->all();
            $blocked = [];
            if (DB::selectOne("SELECT EXISTS(SELECT 1 FROM pg_constraint WHERE contype='f' AND confrelid='public.users'::regclass AND array_length(conkey,1) <> 1) AS present")->present) {
                throw new RuntimeException('Composite user foreign keys require cleanup review.');
            }
            // Inspect every single-column foreign key to users. Any related data outside
            // the role pivot is preserved, even if it might itself be a demo record.
            $foreignKeys = DB::select("SELECT n.nspname AS schema_name, c.relname AS table_name, a.attname AS column_name, target.attname AS target_column FROM pg_constraint f JOIN pg_class c ON c.oid=f.conrelid JOIN pg_namespace n ON n.oid=c.relnamespace JOIN pg_attribute a ON a.attrelid=c.oid AND a.attnum=f.conkey[1] JOIN pg_attribute target ON target.attrelid=f.confrelid AND target.attnum=f.confkey[1] WHERE f.contype='f' AND f.confrelid='public.users'::regclass AND array_length(f.conkey,1)=1");
            foreach ($foreignKeys as $foreignKey) {
                if ($foreignKey->target_column !== 'id') {
                    throw new RuntimeException('Unexpected user foreign key; cleanup refused.');
                }
                if ($foreignKey->schema_name === 'public' && $foreignKey->table_name === 'user_roles' && $foreignKey->column_name === 'user_id') {
                    continue;
                }
                if (! preg_match('/^[a-z_][a-z0-9_]*$/', $foreignKey->schema_name) || ! preg_match('/^[a-z_][a-z0-9_]*$/', $foreignKey->table_name) || ! preg_match('/^[a-z_][a-z0-9_]*$/', $foreignKey->column_name)) {
                    throw new RuntimeException('Unexpected foreign-key identifier; cleanup refused.');
                }
                foreach (DB::table($foreignKey->schema_name.'.'.$foreignKey->table_name)->whereIn($foreignKey->column_name, $ids)->distinct()->pluck($foreignKey->column_name) as $id) {
                    $blocked[(int) $id] = true;
                }
            }
            foreach (DB::table('personal_access_tokens')->where('tokenable_type', User::class)->whereIn('tokenable_id', $ids)->pluck('tokenable_id') as $id) {
                $blocked[(int) $id] = true;
            }
            $resetEmails = DB::table('password_reset_tokens')->whereIn('email', $users->pluck('email'))->pluck('email')->all();
            foreach ($users as $user) {
                if (in_array($user->email, $resetEmails, true)) {
                    $blocked[(int) $user->id] = true;
                }
            }
            $owners = DB::table('user_roles')->join('roles', 'roles.id', '=', 'user_roles.role_id')->where('roles.is_owner', true)->pluck('user_roles.user_id')->map(fn ($id) => (int) $id)->all();
            if (count(array_diff($owners, $ids)) === 0) {
                foreach ($owners as $owner) {
                    $blocked[$owner] = true;
                }
            }
            $eligible = $users->reject(fn ($user) => isset($blocked[(int) $user->id]));
            if (! $dryRun && $eligible->isNotEmpty()) {
                $eligibleIds = $eligible->pluck('id')->all();
                DB::table('user_roles')->whereIn('user_id', $eligibleIds)->delete();
                DB::table('users')->whereIn('id', $eligibleIds)->delete();
                DB::table('demo_seed_records')->where('batch_id', $batch->id)->whereIn('record_id', $eligible->pluck('public_id'))->update(['removed_at' => now()]);
                $this->audit->record(null, 'demo.identity_purged', 'demo_batch', $batch->id, [], [], 'Explicit selective local demo cleanup');
            }
            $blockedCount = $users->count() - $eligible->count() + $unsupported;
            if (! $dryRun) {
                DB::table('demo_seed_batches')->where('id', $batch->id)->update(['status' => $blockedCount ? 'partial' : 'purged']);
            }

            return ['batch' => $batch->id, 'eligible' => $eligible->count(), 'blocked' => $blockedCount, 'dry_run' => $dryRun];
        });
        if (! $dryRun && $result['blocked'] === 0) {
            $path = storage_path('app/private/iestra-demo-'.$result['batch'].'.json');
            if (is_file($path) && ! unlink($path)) {
                throw new RuntimeException('Records were removed, but the private credentials file could not be removed.');
            }
        }

        return $result;
    }
}
