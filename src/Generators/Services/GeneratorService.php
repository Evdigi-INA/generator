<?php

namespace EvdigiIna\Generator\Generators\Services;

use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Exceptions\GeneratorRollbackException;
use EvdigiIna\Generator\Generators\ControllerGenerator;
use EvdigiIna\Generator\Generators\EnumGenerator;
use EvdigiIna\Generator\Generators\ExportExcelGenerator;
use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\ImportExcelGenerator;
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
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class GeneratorService implements GeneratorServiceInterface
{
    /**
     * Non-fatal notices collected while generating (e.g. a foreign-key constraint
     * that only matched an existing table). Rendered by the CLI, ignored on the web.
     *
     * @var array<int, string>
     */
    public array $warnings = [];

    /**
     * Generate all CRUD modules(API/Blade).
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request, ?callable $onProgress = null): void
    {
        $this->warnings = [];

        $request['target'] ??= 'generate';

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
        $rollback = new RollbackManager;
        $sharedFiles = $rollback->snapshotSharedFiles();
        $permissionsBefore = $rollback->snapshotPermissionNames();

        $progressLabels = $this->generationStepLabels($request);
        $emitProgress = static function () use (&$progressLabels, $onProgress): void {
            $label = array_shift($progressLabels);

            if ($onProgress !== null && $label !== null) {
                $onProgress($label);
            }
        };

        try {
            $emitProgress();
            $permissionIds = (new PermissionGenerator)->generate($request);
            $emitProgress();
            (new ModelGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('model', $request));

            $emitProgress();
            $migrationPath = (new MigrationGenerator)->generate($request);
            $createdFiles[] = $migrationPath;

            $emitProgress();
            (new ControllerGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('controller', $request));

            $emitProgress();
            (new RequestGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('request', $request));

            // blade template
            if (($request['generate_variant'] ?? '') !== 'api') {
                // for single form
                $emitProgress();
                (new CreateViewGenerator)->generate($request);
                $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-create', $request));
                $emitProgress();
                (new FormViewGenerator)->generate($request);
                $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-form', $request));

                // for full CRUD
                if ($request['generate_variant'] === GeneratorVariant::DEFAULT->value) {
                    $emitProgress();
                    (new IndexViewGenerator)->generate($request);
                    $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-index', $request));
                    $emitProgress();
                    (new ShowViewGenerator)->generate($request);
                    $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-show', $request));
                    $emitProgress();
                    (new EditViewGenerator)->generate($request);
                    $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-edit', $request));
                    $emitProgress();
                    (new ActionViewGenerator)->generate($request);
                    $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('view-action', $request));
                }

                $emitProgress();
                (new MenuGenerator)->generate($request);
                $emitProgress();
                (new ViewComposerGenerator)->generate($request);
            }

            $routeFile = base_path(GeneratorUtils::isGenerateApi() ? 'routes/api.php' : 'routes/web.php');
            if (file_exists($routeFile)) {
                $routeContents = file_get_contents($routeFile);
                $routeBackup = $routeContents === false ? null : $routeContents;
            }

            $emitProgress();
            (new RouteGenerator)->generate($request);
            $emitProgress();
            (new SeederGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('seeder', $request));
            $emitProgress();
            (new FactoryGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('factory', $request));
            $emitProgress();
            (new ResourceApiGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('resource', $request));

            if ((($request['generate_variant'] ?? '') !== 'api') && empty($request['is_simple_generator'])) {
                $emitProgress();
                $this->checkSidebarType();
            }

            $emitProgress();
            (new ExportExcelGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('export', $request));
            $emitProgress();
            (new ImportExcelGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('import', $request));
            $emitProgress();
            (new EnumGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('enum', $request));
            $emitProgress();
            (new TestGenerator)->generate($request);
            $createdFiles = array_merge($createdFiles, $this->captureCreatedFiles('test', $request));

            $emitProgress();
            $this->runMigration($migrationPath);

            $emitProgress();
            $unformatted = (new PintFormatter)->format($createdFiles);

            if ($unformatted !== []) {
                Log::warning('Generator pint: could not format '.implode(', ', $unformatted));
            }

            $emitProgress();
            $manifestPath = $rollback->writeGenerateManifest($request, $createdFiles, $migrationPath, $routeFile, $routeBackup, $sharedFiles, $permissionsBefore, $permissionIds);

            if ($manifestPath !== null) {
                Log::info("Generator manifest written: {$manifestPath}");
            }
        } catch (Throwable $e) {
            if (! $tableExistedBefore) {
                Schema::dropIfExists($tableName);
            }

            $rollback->forgetMigrationRecord($migrationPath);
            $rollback->restoreRouteFile($routeFile, $routeBackup);
            $rollback->restoreSharedFiles($sharedFiles);

            // By ID: only rows firstOrCreate freshly inserted belong to this
            // run (see insertRoleAndPermissions); a manual row reusing the
            // same name has a different ID and always survives.
            $rollback->deletePermissionsByIds($permissionIds ?? []);

            $rollback->cleanupCreatedFiles($createdFiles);

            throw new GeneratorRollbackException(
                message: 'Generator failed and rolled back: '.$e->getMessage(),
                createdFiles: $createdFiles,
                reason: $e instanceof GeneratorRollbackException ? $e->reason : null,
                previous: $e,
            );
        }
    }

    /**
     * Labels for each major generation step, in execution order.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, string>
     */
    public function generationStepLabels(array $request): array
    {
        $variant = $request['generate_variant'] ?? 'default';

        $labels = [
            'Generating permissions',
            'Generating model',
            'Generating migration',
            'Generating controller',
            'Generating request',
        ];

        if ($variant !== 'api') {
            $labels[] = 'Generating create view';
            $labels[] = 'Generating form view';

            if ($variant === GeneratorVariant::DEFAULT->value) {
                $labels[] = 'Generating index view';
                $labels[] = 'Generating show view';
                $labels[] = 'Generating edit view';
                $labels[] = 'Generating action view';
            }

            $labels[] = 'Updating menu';
            $labels[] = 'Updating view composers';
        }

        $labels[] = 'Appending route';
        $labels[] = 'Generating seeder';
        $labels[] = 'Generating factory';
        $labels[] = 'Generating API resource';

        if ($variant !== 'api' && empty($request['is_simple_generator'])) {
            $labels[] = 'Checking sidebar';
        }

        $labels[] = 'Generating export';
        $labels[] = 'Generating import';
        $labels[] = 'Generating enums';
        $labels[] = 'Generating tests';
        $labels[] = 'Running migration';
        $labels[] = 'Formatting generated files';
        $labels[] = 'Writing rollback manifest';

        return $labels;
    }

    /**
     * Generate only model and migration.
     *
     * @param  array<string, mixed>  $request
     */
    public function onlyGenerateModelAndMigration(array $request): void
    {
        $this->warnings = [];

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

            $unformatted = (new PintFormatter)->format($createdFiles);

            if ($unformatted !== []) {
                Log::warning('Generator pint: could not format '.implode(', ', $unformatted));
            }
        } catch (Throwable $e) {
            (new RollbackManager)->cleanupCreatedFiles($createdFiles);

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
     * A foreignId needs a related model that really exists, and the model gets written
     * back in its real form ("masterproduct" becomes "MasterProduct"), so every
     * generator downstream reads the same, correct model name.
     *
     * @param  array<string, mixed>  $request
     *
     * @throws ValidationException
     */
    private function ensureForeignKeysHaveRelatedModels(array &$request): void
    {
        foreach ($request['column_types'] ?? [] as $index => $type) {
            if ($type !== 'foreignId') {
                continue;
            }

            $field = (string) ($request['fields'][$index] ?? 'unknown');
            $constrain = trim((string) ($request['constrains'][$index] ?? ''));

            if ($constrain === '') {
                throw ValidationException::withMessages([
                    'constrains.'.$index => "The field \"{$field}\" is a foreignId, so it needs a related model, e.g. {$field}:foreignId:Category.",
                ]);
            }

            /** @var string|null $relatedModel */
            $relatedModel = GeneratorUtils::relatedModelClass(constrain: $constrain);

            if ($relatedModel !== null) {
                $request['constrains'][$index] = str_replace(search: 'App\\Models\\', replace: '', subject: $relatedModel);

                $table = GeneratorUtils::relatedTableName(constrain: $constrain);
                $derivedTable = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($constrain));

                if ($table !== null && $table !== $derivedTable) {
                    $this->warnings[] = "The model {$relatedModel} uses the table \"{$table}\", so the foreign key of field \"{$field}\" constrains that table instead of \"{$derivedTable}\".";
                }

                continue;
            }

            // A constraint may also name a table that already exists, as the command
            // line examples do, so the migration can constrain it right away. That is
            // a CLI convenience only: the web form requires a real model, otherwise a
            // typo could silently generate a relation to a class that does not exist.
            if ($this->relationTableExists($constrain)) {
                if (($request['source'] ?? '') === 'web') {
                    throw ValidationException::withMessages([
                        'constrains.'.$index => "The related model \"{$constrain}\" of field \"{$field}\" does not exist. Expected a model like App\\Models\\"
                            .str_replace(search: '/', replace: '\\', subject: GeneratorUtils::expectedRelatedModelLocation(constrain: $constrain))
                            .'.',
                    ]);
                }

                $this->warnings[] = "The constraint \"{$constrain}\" of field \"{$field}\" only matched an existing table, so the generated relation points to App\\Models\\"
                    .GeneratorUtils::setModelName($constrain)
                    .'::class. Make sure that model exists, or use a real model name.';

                continue;
            }

            throw ValidationException::withMessages([
                'constrains.'.$index => "The related model \"{$constrain}\" of field \"{$field}\" does not exist. Expected a model like App\\Models\\"
                    .str_replace(search: '/', replace: '\\', subject: GeneratorUtils::expectedRelatedModelLocation(constrain: $constrain))
                    .', or an existing table.',
            ]);
        }
    }

    /**
     * Whether the table a foreignId constraint names already exists.
     */
    private function relationTableExists(string $constrain): bool
    {
        $segments = array_values(array_filter(explode(separator: '/', string: GeneratorUtils::toDirectorySeparators(path: trim($constrain)))));
        $last = (string) end($segments);

        foreach (array_unique([$last, GeneratorUtils::pluralSnakeCase(string: $last), GeneratorUtils::toDirectorySeparators(path: $constrain)]) as $table) {
            if ($table !== '' && Schema::hasTable(table: $table)) {
                return true;
            }
        }

        return false;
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
        $types = ['request', 'resource', 'seeder', 'factory', 'test', 'export', 'import', 'enum'];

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
     * @param  array<string, mixed>  $request
     * @return array<int, string>
     */
    public function previewFiles(array $request): array
    {
        request()->merge(array_intersect_key($request, array_flip(['generate_variant', 'is_simple_generator', 'target'])));

        $files = [];

        foreach (['model', 'controller', 'request', 'seeder', 'factory', 'resource', 'export', 'import', 'enum', 'test'] as $type) {
            $files = array_merge($files, $this->captureCreatedFiles($type, $request));
        }

        $table = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($request['model'], 'default'));
        $migrationDir = scandir(database_path('/migrations'));
        $checkMigrationFile = array_diff($migrationDir === false ? [] : $migrationDir, ['.', '..']);
        $migrationExists = false;

        foreach ($checkMigrationFile as $file) {
            if (str_contains($file, '_create_'.$table.'_table')) {
                $migrationExists = true;
            }
        }

        if (! $migrationExists) {
            $files[] = database_path('/migrations/{timestamp}_create_'.$table.'_table.php (generated by the migration)');
        }

        if (($request['generate_variant'] ?? 'default') !== GeneratorVariant::API->value) {
            $files = array_merge($files, $this->captureCreatedFiles('view-create', $request), $this->captureCreatedFiles('view-form', $request));

            if ($request['generate_variant'] === GeneratorVariant::DEFAULT->value) {
                $files = array_merge($files, $this->captureCreatedFiles('view-index', $request), $this->captureCreatedFiles('view-show', $request), $this->captureCreatedFiles('view-edit', $request), $this->captureCreatedFiles('view-action', $request));
            }
        }

        $routeFile = GeneratorUtils::isGenerateApi() ? base_path('routes/api.php') : base_path('routes/web.php');
        $files[] = $routeFile.' (appended route entry)';

        return array_values(array_unique($files));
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
            case 'import':
                $importPath = GeneratorUtils::getModelLocation(model: $request['model']);
                $files[] = app_path('Imports/'.($importPath ? $importPath.'/' : '').GeneratorUtils::pluralPascalCase($model).'Import.php');
                break;
            case 'enum':
                foreach ($this->enumFiles($request) as $files[]) {
                }
                break;
            case 'test':
                $files[] = base_path('tests/Feature/'.($path ? $path.'/' : '')."{$modelName}Test.php");
                break;
        }

        return $files;
    }

    /**
     * Absolute paths of enum files this request would generate.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, string>
     */
    private function enumFiles(array $request): array
    {
        $files = [];
        $model = GeneratorUtils::setModelName($request['model'], 'default');

        foreach (($request['fields'] ?? []) as $i => $field) {
            if (! GeneratorUtils::usesGeneratedEnum($request, $i)) {
                continue;
            }

            $enumName = GeneratorUtils::singularPascalCase($model).GeneratorUtils::singularPascalCase(str($field)->snake());
            $files[] = app_path("Enums/{$enumName}.php");
        }

        return $files;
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
     * Read a file that may not exist, so a missing file is an empty answer instead of a warning.
     */
    private function readFile(string $path): string
    {
        return (new RollbackManager)->readFile($path);
    }
}
