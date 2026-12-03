<?php

namespace EvdigiIna\Generator\Generators\Services;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\PermissionGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Best-effort undo for a failed generate run: created files, in-place rewrites
 * (shared files, routes), the migration record, and permission rows.
 *
 * A failed undo step is reported, never thrown, so it cannot mask the error
 * that triggered the rollback.
 */
class RollbackManager
{
    /**
     * Delete files this run created. Returns the files it could not delete.
     *
     * @param  array<int, string>  $files
     * @return array<int, string>
     */
    public function cleanupCreatedFiles(array $files): array
    {
        $failed = [];

        foreach ($files as $file) {
            if (! $file || ! file_exists($file)) {
                continue;
            }

            try {
                unlink($file);
            } catch (Throwable) {
                report("Generator rollback: could not delete {$file}");
                $failed[] = $file;
            }
        }

        return $failed;
    }

    /**
     * Read a file that may not exist, so a missing file is an empty answer instead of a warning.
     */
    public function readFile(string $path): string
    {
        if (! is_file($path)) {
            return '';
        }

        $contents = file_get_contents($path);

        return $contents === false ? '' : $contents;
    }

    /**
     * Write a manifest of a successful generate run so make:crud:revert can
     * remove exactly what this run created, on the success path where the
     * failure rollback never fires.
     *
     * @param  array<string, mixed>  $request
     * @param  array<int, string>  $createdFiles
     * @param  array<string, string|null>  $sharedFiles
     * @param  array<int, int>  $permissionsCreatedIds
     * @param  array<int, string>|null  $permissionsBefore
     */
    public function writeGenerateManifest(array $request, array $createdFiles, ?string $migrationPath, ?string $routeFile, ?string $routeBackup, array $sharedFiles, ?array $permissionsBefore, array $permissionsCreatedIds = []): ?string
    {
        $model = (string) ($request['model'] ?? '');

        if ($model === '') {
            return null;
        }

        $permissionsCreated = PermissionGenerator::expectedPermissionNames($request);

        $table = class_exists(GeneratorUtils::class)
            ? GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($model, 'default'))
            : $model;

        $manifest = [
            'model' => $model,
            'table' => $table,
            'generate_variant' => (string) ($request['generate_variant'] ?? ''),
            'migration' => $migrationPath ? basename($migrationPath) : null,
            'route_file' => $routeFile,
            'route_backup' => $routeBackup,
            'files' => [],
            'shared_files' => $sharedFiles,
            'permissions_before' => $permissionsBefore,
            'permissions_created' => $permissionsCreated,
            'permissions_created_ids' => array_values($permissionsCreatedIds),
        ];

        foreach ($createdFiles as $file) {
            if (! $file || ! is_file($file)) {
                continue;
            }

            $hash = hash_file('sha256', $file);

            $manifest['files'][] = [
                'path' => $file,
                'sha256' => $hash === false ? null : $hash,
            ];
        }

        try {
            $dir = storage_path('app/generator-manifests');

            if (! is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            // Slashes in nested model names (Admin/Product) become dots so the
            // manifest is one file per model in a flat directory.
            $name = str_replace(['/', '\\'], '.', $model);
            $path = $dir.DIRECTORY_SEPARATOR.$name.'.json';

            if (file_put_contents($path, json_encode($manifest, JSON_PRETTY_PRINT)) === false) {
                report("Generator manifest: could not write {$path}");

                return null;
            }

            return $path;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Read a manifest written by writeGenerateManifest.
     *
     * @return array<string, mixed>|null
     */
    public function readGenerateManifest(string $model): ?array
    {
        $name = str_replace(['/', '\\'], '.', $model);
        $path = storage_path('app/generator-manifests'.DIRECTORY_SEPARATOR.$name.'.json');

        if (! is_file($path)) {
            return null;
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Delete the manifest file after a successful revert.
     */
    public function forgetGenerateManifest(string $model): void
    {
        $name = str_replace(['/', '\\'], '.', $model);
        $path = storage_path('app/generator-manifests'.DIRECTORY_SEPARATOR.$name.'.json');

        if (is_file($path)) {
            try {
                unlink($path);
            } catch (Throwable) {
                report("Generator revert: could not delete {$path}");
            }
        }
    }

    /**
     * Files the generators rewrite in place instead of creating. A failed run must
     * put them back, otherwise the next boot reads a half written config or seeder.
     *
     * @return array<string, string|null> null for missing or unreadable files: restore skips them
     *                                    instead of truncating the target with an empty string.
     */
    public function snapshotSharedFiles(): array
    {
        $files = [
            config_path('generator.php'),
            config_path('permission.php'),
            database_path('seeders/DatabaseSeeder.php'),
            app_path('Providers/ViewComposerServiceProvider.php'),
            resource_path('views/layouts/sidebar.blade.php'),
        ];

        $snapshot = [];

        foreach ($files as $file) {
            $snapshot[$file] = is_file($file) ? $this->readFile($file) : null;
        }

        return $snapshot;
    }

    /**
     * @param  array<string, string|null>  $snapshot
     */
    public function restoreSharedFiles(array $snapshot): void
    {
        foreach ($snapshot as $file => $content) {
            if ($content === null) {
                continue;
            }

            if (file_put_contents($file, $content) === false) {
                report("Generator rollback: could not restore {$file}");
            }
        }
    }

    /**
     * Put the route file back the way it was before this generate ran.
     */
    public function restoreRouteFile(?string $routeFile, ?string $backup): void
    {
        if ($routeFile === null) {
            return;
        }

        if ($backup === null) {
            if (file_exists($routeFile)) {
                try {
                    unlink($routeFile);
                } catch (Throwable) {
                    report("Generator rollback: could not delete {$routeFile}");
                }
            }

            return;
        }

        if (file_put_contents($routeFile, $backup) === false) {
            report("Generator rollback: could not restore {$routeFile}");
        }
    }

    /**
     * Permission rows are the one thing `PermissionGenerator` writes outside files.
     * Snapshot the names first so a failed run can drop only what it added.
     *
     * @return array<int, string>|null null when there is no permissions table
     */
    public function snapshotPermissionNames(): ?array
    {
        $table = $this->permissionTable();

        if ($table === null) {
            return null;
        }

        try {
            return array_values(DB::table($table)->pluck('name')->all());
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<int, string>  $permissionsBefore
     */
    public function deletePermissionsCreatedSince(?array $permissionsBefore): void
    {
        $table = $this->permissionTable();

        if ($permissionsBefore === null || $table === null) {
            return;
        }

        try {
            $created = DB::table($table)->whereNotIn('name', $permissionsBefore)->pluck('id');

            if ($created->isEmpty()) {
                return;
            }

            $pivots = [
                (string) config('permission.table_names.role_has_permissions', 'role_has_permissions'),
                (string) config('permission.table_names.model_has_permissions', 'model_has_permissions'),
            ];

            foreach ($pivots as $pivot) {
                if (Schema::hasTable($pivot)) {
                    DB::table($pivot)->whereIn('permission_id', $created->all())->delete();
                }
            }

            DB::table($table)->whereIn('id', $created->all())->delete();

            $registrar = 'Spatie\Permission\PermissionRegistrar';

            if (class_exists($registrar) && app()->bound($registrar)) {
                app($registrar)->forgetCachedPermissions();
            }
        } catch (Throwable) {
            // best effort: files are already restored by restoreSharedFiles()
        }
    }

    /**
     * Delete exactly the named permissions (plus their pivot rows), never a
     * snapshot diff, so permissions created manually after the run survive.
     * Prefer deletePermissionsByIds: by name is only a fallback for legacy
     * manifests whose IDs were never recorded.
     *
     * @param  array<int, string>  $names
     */
    public function deletePermissionsByNames(array $names): void
    {
        $table = $this->permissionTable();

        if ($names === [] || $table === null) {
            return;
        }

        try {
            $created = DB::table($table)->whereIn('name', $names)->pluck('id');

            $this->deletePermissionsByIdList($created->all());
        } catch (Throwable) {
            // best effort: files are already restored by restoreSharedFiles()
        }
    }

    /**
     * Delete exactly these permission IDs plus their pivot rows. Only IDs
     * recorded in the manifest are touched, so a manual row with the same
     * name (different ID) always survives.
     *
     * @param  array<int, int|string>  $ids
     */
    public function deletePermissionsByIds(array $ids): void
    {
        $table = $this->permissionTable();

        if ($table === null) {
            return;
        }

        try {
            $this->deletePermissionsByIdList($ids);
        } catch (Throwable) {
            // best effort: files are already restored by restoreSharedFiles()
        }
    }

    /**
     * Shared guts: strip pivot rows first, then the permission rows.
     *
     * @param  array<int, int|string>  $ids
     */
    private function deletePermissionsByIdList(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $table = $this->permissionTable();

        if ($table === null) {
            return;
        }

        $pivots = [
            (string) config('permission.table_names.role_has_permissions', 'role_has_permissions'),
            (string) config('permission.table_names.model_has_permissions', 'model_has_permissions'),
        ];

        foreach ($pivots as $pivot) {
            if (Schema::hasTable($pivot)) {
                DB::table($pivot)->whereIn('permission_id', $ids)->delete();
            }
        }

        DB::table($table)->whereIn('id', $ids)->delete();

        $registrar = 'Spatie\Permission\PermissionRegistrar';

        if (class_exists($registrar) && app()->bound($registrar)) {
            app($registrar)->forgetCachedPermissions();
        }
    }

    /**
     * The table spatie/laravel-permission stores permissions in, if it exists.
     */
    public function permissionTable(): ?string
    {
        $table = (string) config('permission.table_names.permissions', 'permissions');

        return Schema::hasTable($table) ? $table : null;
    }

    /**
     * Drop the migration record of a failed run.
     *
     * `migrate:rollback --path` ignores the path when it decides which batch to undo, so it
     * could roll back migrations that belong to someone else. Forgetting the single record
     * keeps the batch semantics out of a failed generator run.
     */
    public function forgetMigrationRecord(?string $migrationPath): void
    {
        if (! $migrationPath) {
            return;
        }

        if (! Schema::hasTable($this->migrationTable())) {
            return;
        }

        try {
            DB::table($this->migrationTable())
                ->where('migration', pathinfo($migrationPath, PATHINFO_FILENAME))
                ->delete();
        } catch (Throwable) {
            // best effort: the migration file is still removed by cleanupCreatedFiles()
        }
    }

    /**
     * Name of the migrations table, which Laravel stores as a string or as an array.
     */
    public function migrationTable(): string
    {
        $config = config('database.migrations');

        return is_array($config) ? ($config['table'] ?? 'migrations') : ($config ?: 'migrations');
    }
}
