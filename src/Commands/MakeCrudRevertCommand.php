<?php

declare(strict_types=1);

namespace EvdigiIna\Generator\Commands;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\PermissionGenerator;
use EvdigiIna\Generator\Generators\Services\RollbackManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;

class MakeCrudRevertCommand extends Command
{
    protected $signature = 'generator:revert
        {model : The model name that was generated (e.g. Product)}
        {--force : Skip the confirmation prompt and delete unmodified files}
    ';

    /**
     * The old name, kept so existing scripts and docs keep working. Symfony
     * hides a command below any command whose name is its prefix, so
     * `make:crud:revert` would never show up in `php artisan list`.
     *
     * @var array<int, string>
     */
    protected $aliases = ['make:crud:revert'];

    protected $description = 'Remove the files, routes, table, and permissions created by a generator:crud run';

    public function handle(RollbackManager $rollback): int
    {
        $model = (string) $this->argument('model');
        $manifest = $rollback->readGenerateManifest($model);

        if ($manifest === null) {
            $this->error("No manifest found for '{$model}'. Generate it first with generator:crud, then revert the same model name.");

            return Command::FAILURE;
        }

        $files = is_array($manifest['files'] ?? null) ? $manifest['files'] : [];
        $changed = [];

        foreach ($files as $entry) {
            $path = (string) ($entry['path'] ?? '');

            if ($path === '' || ! is_file($path)) {
                continue;
            }

            $current = hash_file('sha256', $path);

            if ($current !== ($entry['sha256'] ?? null)) {
                $changed[] = $path;
            }
        }

        if ($changed !== [] && ! $this->option('force')) {
            $this->warn('These files changed since generation and will be kept:');

            foreach ($changed as $path) {
                $this->line("  {$path}");
            }

            if (! $this->confirm('Delete the remaining generated files anyway?', true)) {
                $this->info('Aborted, nothing was removed.');

                return Command::SUCCESS;
            }
        }

        $deletable = [];

        foreach ($files as $entry) {
            $path = (string) ($entry['path'] ?? '');

            if ($path === '' || ! is_file($path)) {
                continue;
            }

            if (in_array($path, $changed, true) && ! $this->option('force')) {
                continue;
            }

            $deletable[] = $path;
        }

        $bar = $this->output->createProgressBar(max: count($deletable) + 5);
        $bar->setFormat(format: ' %current%/%max% [%bar%] %percent:3s%% %message%');
        $bar->setMessage(message: 'Removing generated files...');
        $bar->start();

        $failedDeletes = [];

        foreach ($deletable as $path) {
            $bar->setMessage(message: 'Deleting '.basename($path));

            try {
                unlink($path);
            } catch (\Throwable) {
                $failedDeletes[] = $path;
            }

            $bar->advance();
        }

        $bar->setMessage(message: 'Rolling back migration...');
        $this->revertMigration($manifest);
        $bar->advance();

        $bar->setMessage(message: 'Restoring route file...');
        $this->restoreRouteFile($manifest, $rollback);
        $bar->advance();

        $bar->setMessage(message: 'Restoring shared files...');
        $this->restoreSharedFiles($manifest, $rollback);
        $bar->advance();

        $bar->setMessage(message: 'Removing generated permissions...');
        $this->deleteCreatedPermissions($manifest, $rollback);
        $bar->advance();

        $bar->setMessage(message: 'Removing rollback manifest...');
        $rollback->forgetGenerateManifest($model);
        $bar->advance();

        $bar->setMessage(message: 'Complete!');
        $bar->finish();
        $this->newLine();

        foreach ($failedDeletes as $path) {
            $this->warn("Could not delete {$path}");
        }

        $this->info("Reverted '{$model}'. Manifest removed.");

        return Command::SUCCESS;
    }

    /**
     * Roll back only the migration file this run created, never the whole batch.
     *
     * @param  array<string, mixed>  $manifest
     */
    private function revertMigration(array $manifest): void
    {
        $migration = (string) ($manifest['migration'] ?? '');

        if ($migration === '') {
            return;
        }

        $migrationPath = database_path('migrations'.DIRECTORY_SEPARATOR.$migration);

        if (is_file($migrationPath)) {
            Artisan::call('migrate:rollback', [
                '--path' => 'database/migrations/'.$migration,
                '--force' => true,
            ]);
            $this->line("Rolled back {$migration}");
        }

        $table = (string) ($manifest['table'] ?? '');

        if ($table !== '' && Schema::hasTable($table)) {
            Schema::dropIfExists($table);
            $this->line("Dropped table {$table}");
        }

        (new RollbackManager)->forgetMigrationRecord($migrationPath);
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function restoreRouteFile(array $manifest, RollbackManager $rollback): void
    {
        $routeFile = $manifest['route_file'] ?? null;
        $routeBackup = $manifest['route_backup'] ?? null;

        if (! is_string($routeFile) || $routeFile === '') {
            return;
        }

        $before = $rollback->readFile($routeFile);

        // Restore the full backup only when nothing else touched the file since.
        // Otherwise strip just the lines this run appended.
        $currentLines = explode("\n", $before);
        $backupLines = is_string($routeBackup) ? explode("\n", $routeBackup) : [];
        $addedLines = array_values(array_diff($currentLines, $backupLines));

        if ($addedLines === [] || $currentLines === $backupLines) {
            $rollback->restoreRouteFile($routeFile, is_string($routeBackup) ? $routeBackup : null);
            $this->line('Restored '.basename($routeFile));

            return;
        }

        $kept = array_values(array_diff($currentLines, $addedLines));

        if (file_put_contents($routeFile, implode("\n", $kept)) === false) {
            $this->warn('Could not update '.basename($routeFile));
        } else {
            $this->line('Removed generated routes from '.basename($routeFile));
        }
    }

    /**
     * Restore a shared file only when the only change since generation came
     * from this run; otherwise keep the user's newer edits and warn.
     *
     * @param  array<string, mixed>  $manifest
     */
    private function restoreSharedFiles(array $manifest, RollbackManager $rollback): void
    {
        $shared = $manifest['shared_files'] ?? null;

        if (! is_array($shared)) {
            return;
        }

        $restored = 0;

        foreach ($shared as $file => $content) {
            if (! is_string($file) || ! is_string($content)) {
                continue;
            }

            $current = $rollback->readFile($file);

            if ($current === $content) {
                continue;
            }

            // The generator only appends to shared files, so a diff that is a
            // pure superset of the snapshot belongs to this run and is safe
            // to restore. Anything else means someone edited it since.
            $currentLines = explode("\n", $current);
            $snapshotLines = explode("\n", $content);

            if (array_diff($snapshotLines, $currentLines) !== []) {
                $this->warn("Shared file changed since generation, kept as-is: {$file}");

                continue;
            }

            if (file_put_contents($file, $content) === false) {
                $this->warn("Could not restore {$file}");
            } else {
                $restored++;
            }
        }

        $this->line("Restored {$restored} shared file(s) to their pre-generate state.");
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function deleteCreatedPermissions(array $manifest, RollbackManager $rollback): void
    {
        if (GeneratorUtils::isGenerateApi()) {
            return;
        }

        // Prefer IDs: only rows this run freshly inserted are deleted, so a
        // manual row reusing the same name (different ID) always survives.
        $ids = $manifest['permissions_created_ids'] ?? [];

        if (is_array($ids) && $ids !== []) {
            $rollback->deletePermissionsByIds($ids);
            $this->line('Removed generated permissions recorded in the manifest.');

            return;
        }

        // Legacy fallback (manifests before IDs existed): exact names guarded
        // by permissions_before, so at worst a name collision deletes the
        // row — IDs above are the real fix going forward.
        $names = $manifest['permissions_created'] ?? [];

        if (! is_array($names) || $names === []) {
            // Old manifests predate permissions_created and carry no flags,
            // so rebuild honoring the stored variant; the permissions_before
            // guard below still filters out any name that pre-existed.
            $names = PermissionGenerator::expectedPermissionNames([
                'model' => (string) ($manifest['model'] ?? ''),
                'generate_variant' => (string) ($manifest['generate_variant'] ?? ''),
            ]);
        }

        // Guard: never delete a name that already existed before generation
        // (old manifests without permissions_created take this path).
        $before = $manifest['permissions_before'] ?? null;
        $names = is_array($before) ? array_values(array_diff($names, $before)) : array_values($names);

        if ($names === []) {
            $this->line('All recorded permission names pre-existed generation; nothing to delete.');

            return;
        }

        $rollback->deletePermissionsByNames($names);
        $this->line('Removed generated permissions recorded in the manifest.');
    }
}
