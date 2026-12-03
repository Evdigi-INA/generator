<?php

namespace EvdigiIna\Generator\Generators\Services;

use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Exceptions\GeneratorRollbackException;
use EvdigiIna\Generator\Generators\ControllerGenerator;
use EvdigiIna\Generator\Generators\ExportExcelGenerator;
use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Interfaces\GeneratorServiceInterface;
use EvdigiIna\Generator\Generators\MenuGenerator;
use EvdigiIna\Generator\Generators\MigrationGenerator;
use EvdigiIna\Generator\Generators\ModelGenerator;
use EvdigiIna\Generator\Generators\PermissionGenerator;
use EvdigiIna\Generator\Generators\RequestGenerator;
use EvdigiIna\Generator\Generators\ResourceApiGenerator;
use EvdigiIna\Generator\Generators\RouteGenerator;
use EvdigiIna\Generator\Generators\SeederGenerator;
use EvdigiIna\Generator\Generators\TestGenerator;
use EvdigiIna\Generator\Generators\ViewComposerGenerator;
use EvdigiIna\Generator\Generators\Views\ActionViewGenerator;
use EvdigiIna\Generator\Generators\Views\CreateViewGenerator;
use EvdigiIna\Generator\Generators\Views\EditViewGenerator;
use EvdigiIna\Generator\Generators\Views\FormViewGenerator;
use EvdigiIna\Generator\Generators\Views\IndexViewGenerator;
use EvdigiIna\Generator\Generators\Views\ShowViewGenerator;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class GeneratorService implements GeneratorServiceInterface
{
    /**
     * Generate all CRUD modules(API/Blade).
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        $request['target'] ??= 'blade';

        // A console command has no request payload, but the helpers below read request(),
        // so the variant chosen on the command line has to be visible there too.
        request()->merge(array_intersect_key($request, array_flip(['generate_variant', 'is_simple_generator', 'target'])));

        if (GeneratorUtils::isGenerateApi() && ! $this->apiRouteAlreadyExists()) {
            abort(code: Response::HTTP_FORBIDDEN, message: 'You have not yet installed the API, to use this feature, you must be running the artisan command: "php artisan install:api".');
        }

        $this->ensureForeignKeysHaveRelatedModels($request);

        $createdFiles = [];
        $migrationPath = null;
        $routeFile = null;
        $routeBackup = null;
        $tableName = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($request['model'], 'default'));
        $tableExistedBefore = Schema::hasTable($tableName);
        $sharedFiles = $this->snapshotSharedFiles();
        $permissionsBefore = $this->snapshotPermissionNames();

        try {
            (new PermissionGenerator)->generate($request);
            (new ModelGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('model', $request));

            $migrationPath = (new MigrationGenerator)->generate($request);
            $createdFiles[] = $migrationPath;

            (new ControllerGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('controller', $request));

            (new RequestGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('request', $request));

            // blade template
            if (($request['generate_variant'] ?? '') !== 'api') {
                // for single form
                (new CreateViewGenerator)->generate($request);
                $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-create', $request));
                (new FormViewGenerator)->generate($request);
                $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-form', $request));

                // for full CRUD
                if ($request['generate_variant'] === GeneratorVariant::DEFAULT->value) {
                    (new IndexViewGenerator)->generate($request);
                    $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-index', $request));
                    (new ShowViewGenerator)->generate($request);
                    $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-show', $request));
                    (new EditViewGenerator)->generate($request);
                    $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-edit', $request));
                    (new ActionViewGenerator)->generate($request);
                    $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-action', $request));
                }

                (new MenuGenerator)->generate($request);
                (new ViewComposerGenerator)->generate($request);
            }

            $routeFile = base_path(GeneratorUtils::isGenerateApi() ? 'routes/api.php' : 'routes/web.php');
            if (file_exists($routeFile)) {
                $routeContents = file_get_contents($routeFile);
                $routeBackup = $routeContents === false ? null : $routeContents;
            }

            (new RouteGenerator)->generate($request);
            (new SeederGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('seeder', $request));
            (new FactoryGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('factory', $request));
            (new ResourceApiGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('resource', $request));

            if ((($request['generate_variant'] ?? '') !== 'api') && empty($request['is_simple_generator'])) {
                $this->checkSidebarType();
            }

            (new ExportExcelGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('export', $request));
            (new TestGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('test', $request));

            $this->runMigration($migrationPath);
        } catch (Throwable $e) {
            if (! $tableExistedBefore) {
                Schema::dropIfExists($tableName);
            }

            $this->forgetMigrationRecord($migrationPath);
            $this->restoreRouteFile($routeFile, $routeBackup);
            $this->restoreSharedFiles($sharedFiles);
            $this->deletePermissionsCreatedSince($permissionsBefore);

            $this->cleanupCreatedFiles($createdFiles);

            throw new GeneratorRollbackException(
                message: 'Generator failed and rolled back: '.$e->getMessage(),
                createdFiles: $createdFiles,
                previous: $e,
            );
        }
    }

    /**
     * Generate only model and migration.
     *
     * @param  array<string, mixed>  $request
     */
    public function onlyGenerateModelAndMigration(array $request): void
    {
        $this->ensureForeignKeysHaveRelatedModels($request);

        $createdFiles = [];

        try {
            (new ModelGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('model', $request));

            $createdFiles[] = (new MigrationGenerator)->generate($request);

            (new SeederGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('seeder', $request));

            (new FactoryGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('factory', $request));
        } catch (Throwable $e) {
            $this->cleanupCreatedFiles($createdFiles);

            throw new GeneratorRollbackException(
                message: 'Generator failed and rolled back: '.$e->getMessage(),
                createdFiles: $createdFiles,
                previous: $e,
            );
        }
    }

    /**
     * Get sidebar menus by index.
     *
     * @return array<int|string, mixed>
     */
    public function getSidebarMenusByIndex(int $index): array
    {
        abort_if(! request()->ajax(), Response::HTTP_FORBIDDEN);

        $sidebars = config('generator.sidebars');

        abort_unless(is_array($sidebars) && array_key_exists($index, $sidebars), Response::HTTP_NOT_FOUND, 'Sidebar menu not found');

        return $sidebars[$index];
    }

    /**
     * Check sidebar view.
     */
    public function checkSidebarType(): void
    {
        $sidebarPath = resource_path('views/layouts/sidebar.blade.php');

        if (! file_exists($sidebarPath)) {
            return;
        }

        $sidebar = (string) file_get_contents($sidebarPath);

        /** if the sidebar is static, then must be regenerated to update new menus */
        if (! str($sidebar)->contains("\$permissions = empty(\$menu['permission'])")) {
            Artisan::call('generator:sidebar dynamic');
        }
    }

    /**
     * Check if API route already exists. (laravel 11)
     */
    public function apiRouteAlreadyExists(): bool
    {
        $bootstrapApp = $this->readFile(base_path('/bootstrap/app.php'));
        $composerJson = $this->readFile(base_path('/composer.json'));

        if ($bootstrapApp === '' || $composerJson === '') {
            return false;
        }

        $checkApiRoute = str_contains($bootstrapApp, 'api') && str_contains($bootstrapApp, 'api.php') && str_contains($bootstrapApp, 'api:');

        $checkLaravelSanctum = str_contains($composerJson, 'sanctum');

        return $checkApiRoute && file_exists(base_path('/routes/api.php')) && $checkLaravelSanctum;
    }

    /**
     * A foreignId without a related model used to crash with a TypeError deep in the model
     * generator, so it is rejected with a message that names the field.
     *
     *
     * @param  array<string, mixed>  $request
     *
     * @throws ValidationException
     */
    private function ensureForeignKeysHaveRelatedModels(array $request): void
    {
        foreach ($request['column_types'] ?? [] as $index => $type) {
            if ($type !== 'foreignId') {
                continue;
            }

            if (trim((string) ($request['constrains'][$index] ?? '')) !== '') {
                continue;
            }

            $field = (string) ($request['fields'][$index] ?? 'unknown');

            throw ValidationException::withMessages([
                'constrains' => "The field \"{$field}\" is a foreignId, so it needs a related model, e.g. {$field}:foreignId:Category.",
            ]);
        }
    }

    /**
     * Check whether the model, migration, or controller of a generation already exists.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, array<string, string>>
     */
    public function checkFilesAreSame(array $request): array
    {
        $sameFile = [];

        $path = GeneratorUtils::getModelLocation($request['model']);
        $model = GeneratorUtils::singularPascalCase(GeneratorUtils::setModelName($request['model']));

        if (
            file_exists(app_path("/Models/$model.php")) ||
            file_exists(app_path("/Models/$path")."/{$model}.php")
        ) {
            $sameFile[] = [
                'model' => "The $model model already exists",
            ];
        }

        $migrationDir = scandir(database_path('/migrations'));
        $checkMigrationFile = array_diff($migrationDir === false ? [] : $migrationDir, ['.', '..']);
        $table = GeneratorUtils::pluralSnakeCase($model);
        $migrationSuffix = '_create_'.$table.'_table';

        foreach ($checkMigrationFile as $file) {
            // Exact table name only: "posts" must not match "create_posts_comments_table".
            if (str_contains($file, $migrationSuffix)) {
                // A different model name can pluralize to the same table (Medium/Media), so name the table.
                $sameFile[] = [
                    'migration' => "The table \"{$table}\" is already used by {$file}. Another model name may pluralize to the same table.",
                ];
            }
        }

        if (
            file_exists(app_path("/Http/Controllers/{$model}Controller.php")) ||
            file_exists(app_path("/Http/Controllers/$path")."/{$model}Controller.php")
        ) {
            $sameFile[] = [
                'controller' => "The {$model}Controller already exists",
            ];
        }

        /**
         * The remaining files are checked through the same path builder that writes them, so
         * adding a generator here is a one line change instead of another copy of the paths.
         */
        $types = ['request', 'resource', 'seeder', 'factory', 'test', 'export'];

        if (($request['generate_variant'] ?? '') !== GeneratorVariant::API->value) {
            $types = array_merge($types, ['view-create', 'view-form']);

            if (($request['generate_variant'] ?? '') === GeneratorVariant::DEFAULT->value) {
                $types = array_merge($types, ['view-index', 'view-show', 'view-edit', 'view-action']);
            }
        }

        foreach ($types as $type) {
            foreach ($this->captureCreatedFiles($type, $request) as $file) {
                if (file_exists($file)) {
                    $sameFile[] = [
                        $type => basename($file).' already exists',
                    ];
                }
            }
        }

        return $sameFile;
    }

    /**
     * Get all column types.
     *
     * @return array<int, string>
     */
    public function columnTypes(): array
    {
        return GeneratorUtils::columnTypes();
    }

    /**
     * Track created files for potential rollback.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, string>
     */
    private function captureCreatedFiles(string $type, array $request): array
    {
        $model = GeneratorUtils::setModelName($request['model'], 'default');
        $path = GeneratorUtils::getModelLocation($request['model']);
        $modelName = GeneratorUtils::singularPascalCase($model);
        $viewDir = $path ? resource_path('/views/'.strtolower($path).'/'.GeneratorUtils::pluralKebabCase($model)) : resource_path('/views/'.GeneratorUtils::pluralKebabCase($model));
        $files = [];

        switch ($type) {
            case 'model':
                if ($path) {
                    $files[] = app_path("/Models/$path/$modelName.php");
                } else {
                    $files[] = app_path("/Models/$modelName.php");
                }
                break;
            case 'controller':
                if ($path) {
                    $dir = GeneratorUtils::isGenerateApi() ? app_path("/Http/Controllers/Api/$path/") : app_path("/Http/Controllers/$path/");
                    $files[] = "$dir{$modelName}Controller.php";
                } else {
                    $dir = GeneratorUtils::isGenerateApi() ? app_path('/Http/Controllers/Api/') : app_path('/Http/Controllers/');
                    $files[] = "{$dir}{$modelName}Controller.php";
                }
                break;
            case 'request':
                $modelPluralPascal = GeneratorUtils::pluralPascalCase($model);
                if ($path) {
                    $dir = app_path("/Http/Requests/$path/$modelPluralPascal");
                    $files[] = "$dir/Store{$modelName}Request.php";
                    $files[] = "$dir/Update{$modelName}Request.php";
                } else {
                    $dir = app_path("/Http/Requests/$modelPluralPascal");
                    $files[] = "$dir/Store{$modelName}Request.php";
                    $files[] = "$dir/Update{$modelName}Request.php";
                }
                break;
            case 'view-create':
                $files[] = "$viewDir/create.blade.php";
                break;
            case 'view-form':
                $files[] = "$viewDir/include/form.blade.php";
                break;
            case 'view-index':
                $files[] = "$viewDir/index.blade.php";
                break;
            case 'view-show':
                $files[] = "$viewDir/show.blade.php";
                break;
            case 'view-edit':
                $files[] = "$viewDir/edit.blade.php";
                break;
            case 'view-action':
                $files[] = "$viewDir/include/action.blade.php";
                break;
            case 'seeder':
                $files[] = database_path("seeders/{$modelName}Seeder.php");
                break;
            case 'factory':
                $files[] = database_path("factories/{$modelName}Factory.php");
                break;
            case 'resource':
                $modelPluralPascal = GeneratorUtils::pluralPascalCase($model);
                if ($path) {
                    $dir = app_path("/Http/Resources/$path/$modelPluralPascal");
                } else {
                    $dir = app_path("/Http/Resources/$modelPluralPascal");
                }
                $files[] = "$dir/{$modelName}Resource.php";
                $files[] = "$dir/{$modelName}Collection.php";
                break;
            case 'export':
                $exportPath = GeneratorUtils::getModelLocation(model: $request['model']);
                $files[] = app_path('Exports/'.($exportPath ? $exportPath.'/' : '').GeneratorUtils::pluralPascalCase($model).'Export.php');
                break;
            case 'test':
                $files[] = base_path('tests/Feature/'.GeneratorUtils::pluralPascalCase($model)."/{$modelName}Test.php");
                break;
        }

        return $files;
    }

    /**
     * Clean up created files during rollback.
     *
     * @param  array<int, string>  $files
     */
    private function cleanupCreatedFiles(array $files): void
    {
        foreach ($files as $file) {
            if ($file && file_exists($file)) {
                // Never let a failed delete mask the original generate error mid-rollback.
                try {
                    unlink($file);
                } catch (Throwable) {
                    report("Generator rollback: could not delete {$file}");
                }
            }
        }
    }

    /**
     * Run only the generated migration, leaving unrelated pending migrations untouched.
     */
    private function runMigration(?string $migrationPath): void
    {
        if (! $migrationPath) {
            return;
        }

        Artisan::call('migrate', [
            '--path' => 'database/migrations/'.basename($migrationPath),
            '--force' => true,
        ]);
    }

    /**
     * Name of the migrations table, which Laravel stores as a string or as an array.
     */
    private function migrationTable(): string
    {
        $config = config('database.migrations');

        return is_array($config) ? ($config['table'] ?? 'migrations') : ($config ?: 'migrations');
    }

    /**
     * Read a file that may not exist, so a missing file is an empty answer instead of a warning.
     */
    private function readFile(string $path): string
    {
        if (! is_file($path)) {
            return '';
        }

        $contents = file_get_contents($path);

        return $contents === false ? '' : $contents;
    }

    /**
     * Permission rows are the one thing `PermissionGenerator` writes outside files.
     * Snapshot the names first so a failed run can drop only what it added.
     *
     * @return array<int, string>|null null when there is no permissions table
     */
    private function snapshotPermissionNames(): ?array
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
    private function deletePermissionsCreatedSince(?array $permissionsBefore): void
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
     * The table spatie/laravel-permission stores permissions in, if it exists.
     */
    private function permissionTable(): ?string
    {
        $table = (string) config('permission.table_names.permissions', 'permissions');

        return Schema::hasTable($table) ? $table : null;
    }

    /**
     * Files the generators rewrite in place instead of creating. A failed run must
     * put them back, otherwise the next boot reads a half written config or seeder.
     *
     * @return array<string, string|null>
     */
    private function snapshotSharedFiles(): array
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
            // Missing or unreadable file stays null: restore skips it instead
            // of truncating the target with an empty string.
            $snapshot[$file] = is_file($file) ? $this->readFile($file) : null;
        }

        return $snapshot;
    }

    /**
     * @param  array<string, string|null>  $snapshot
     */
    private function restoreSharedFiles(array $snapshot): void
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
    private function restoreRouteFile(?string $routeFile, ?string $backup): void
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
     * Drop the migration record of a failed run.
     *
     * `migrate:rollback --path` ignores the path when it decides which batch to undo, so it
     * could roll back migrations that belong to someone else. Forgetting the single record
     * keeps the batch semantics out of a failed generator run.
     */
    private function forgetMigrationRecord(?string $migrationPath): void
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
}
