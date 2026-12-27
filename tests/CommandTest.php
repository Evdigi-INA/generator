<?php

namespace Tests;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\ExcelServiceProvider;
use PHPUnit\Framework\Attributes\Test;

class CommandTest extends TestCase
{
    protected function setUp(): void
    {
        // Clean up stale migration files from prior test runs in the same process.
        // Testbench stores migrations under vendor/orchestra/testbench-core/laravel/database/migrations.
        // Without cleanup, old migration files accumulate across tests and cause
        // "table already exists" errors when a new migration for the same table is created.
        $migrationsDir = __DIR__.'/../vendor/orchestra/testbench-core/laravel/database/migrations';
        foreach (glob("$migrationsDir/*.php") ?: [] as $file) {
            unlink($file);
        }

        parent::setUp();
    }

    #[Test]
    public function it_refuses_the_full_install_when_required_packages_are_missing(): void
    {
        $this->artisanCommand('generator:install full')
            ->expectsOutputToContain('Required packages missing:')
            ->assertExitCode(1);
    }

    #[Test]
    public function it_can_run_generator_install_simple_command(): void
    {
        $this->withoutExceptionHandling();

        $this->artisanCommand('generator:install simple')->assertSuccessful()->assertExitCode(0);
    }

    #[Test]
    public function it_can_run_make_crud_command(): void
    {
        $this->withoutExceptionHandling();

        $model = 'CliTest'.(string) random_int(100000, 999999);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        // The generated model uses HasFactory, so the factory must exist too.
        $this->assertFileExists(database_path("factories/{$model}Factory.php"));
    }

    #[Test]
    public function it_keeps_make_crud_as_an_alias(): void
    {
        $this->artisanCommand('make:crud', [
            'model' => 'AliasCheck'.(string) random_int(100000, 999999),
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);
    }

    #[Test]
    public function it_generates_enum_and_foreign_id_fields_from_the_command(): void
    {
        $this->withoutExceptionHandling();

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
        });

        $model = 'FieldDefinitionTest'.(string) random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($model);
        $plural = GeneratorUtils::pluralPascalCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'name:string,status:enum:active|inactive,category_id:foreignId:categories',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        $migration = $this->generatedFile("database/migrations/*_create_{$table}_table.php");

        $this->assertStringContainsString("'active', 'inactive'", $migration);
        $this->assertStringContainsString("->constrained('categories')", $migration);
        $this->assertStringContainsString("Rule::exists(table: 'categories', column: 'id')", $this->generatedFile("app/Http/Requests/{$plural}/Store{$model}Request.php"));
    }

    #[Test]
    public function it_generates_a_file_field_and_an_export_action_from_the_command(): void
    {
        $model = 'AttachmentTest'.(string) random_int(100000, 999999);
        $plural = GeneratorUtils::pluralPascalCase($model);
        $kebab = GeneratorUtils::pluralKebabCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'title:string:required,photo:file:image:512',
            '--variant' => 'default',
            '--export' => true,
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        $request = $this->generatedFile("app/Http/Requests/{$plural}/Store{$model}Request.php");
        $controller = $this->generatedFile("app/Http/Controllers/{$model}Controller.php");
        $export = $this->generatedFile("app/Exports/{$plural}Export.php");

        $this->assertStringContainsString('File::image()->max(size: 512)', $request);
        $this->assertStringContainsString("use App\\Exports\\{$plural}Export;", $controller);
        $this->assertStringContainsString("(new {$plural}Export)->download", $controller);
        $this->assertStringContainsString('namespace App\Exports;', $export);
        $this->assertStringContainsString("Route::get('/export/{$kebab}'", $this->readFile(base_path('routes/web.php')));
    }

    #[Test]
    public function it_warns_but_allows_a_table_only_foreign_key_constraint_from_the_command(): void
    {
        Schema::create('orphan_categories', function (Blueprint $table): void {
            $table->id();
        });

        $model = 'CliTableOnly'.(string) random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'name:string,orphan_category_id:foreignId:orphan_categories',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])
            ->expectsOutputToContain('only matched an existing table')
            ->assertSuccessful()
            ->assertExitCode(0);

        $migration = $this->generatedFile("database/migrations/*_create_{$table}_table.php");
        $this->assertStringContainsString("->constrained('orphan_categories')", $migration);
    }

    #[Test]
    public function it_generates_a_mimes_file_field_from_the_command(): void
    {
        $model = 'MimesAttachmentTest'.(string) random_int(100000, 999999);
        $plural = GeneratorUtils::pluralPascalCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'title:string,file:file:mimes:pdf|docx:2048',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        $request = $this->generatedFile("app/Http/Requests/{$plural}/Store{$model}Request.php");

        $this->assertStringContainsString("'file'", $request);
        $this->assertStringContainsString("'mimetypes:application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document'", $request);
        $this->assertStringContainsString("'max:2048'", $request);
        $this->assertStringNotContainsString("'mimes:", $request);
        $this->assertStringNotContainsString("'size:", $request);
    }

    #[Test]
    public function it_refuses_to_overwrite_an_existing_model_from_the_command(): void
    {
        $model = 'DuplicateTest'.(string) random_int(100000, 999999);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->expectsOutputToContain('already exists')->assertExitCode(1);
    }

    #[Test]
    public function it_rejects_a_traversal_model_name_from_the_command(): void
    {
        $this->artisanCommand('generator:crud', [
            'model' => '../Evil',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->expectsOutputToContain('letters, numbers, underscores')->assertExitCode(1);
    }

    #[Test]
    public function it_rejects_invalid_field_definitions_from_the_command(): void
    {
        $this->artisanCommand('generator:crud', [
            'model' => 'FieldGuardTest'.(string) random_int(100000, 999999),
            '--fields' => 'name:string,name:string',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->expectsOutputToContain('Duplicate field name')->assertExitCode(1);
    }

    #[Test]
    public function it_rejects_a_reserved_field_name_from_the_command(): void
    {
        $this->artisanCommand('generator:crud', [
            'model' => 'FieldGuardTest'.(string) random_int(100000, 999999),
            '--fields' => 'id:integer',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->expectsOutputToContain('invalid')->assertExitCode(1);
    }

    #[Test]
    public function it_skips_the_seeder_without_the_flag(): void
    {
        $model = 'NoSeederTest'.(string) random_int(100000, 999999);
        $plural = GeneratorUtils::pluralPascalCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        $this->assertFileDoesNotExist(database_path("seeders/{$model}Seeder.php"));
    }

    #[Test]
    public function it_rejects_an_unknown_variant_from_the_command(): void
    {
        $this->artisanCommand('generator:crud', [
            'model' => 'VariantGuardTest'.(string) random_int(100000, 999999),
            '--variant' => 'livewire',
            '--no-interaction' => true,
        ])->expectsOutputToContain('Unknown variant')->assertExitCode(1);
    }

    #[Test]
    public function it_writes_nullable_only_once_for_a_foreign_key_with_null_on_delete(): void
    {
        $model = 'NullableFkTest'.(string) random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'editor_id:foreignId:users',
            '--variant' => 'default',
            '--no-interaction' => true,
        ]);

        $migration = $this->generatedFile("database/migrations/*_create_{$table}_table.php");

        $this->assertStringContainsString('->nullable()->constrained', $migration);
        $this->assertStringNotContainsString('->nullable()->nullable()', $migration);
    }

    #[Test]
    public function it_rejects_an_unknown_column_type_from_the_command(): void
    {
        $this->artisanCommand('generator:crud', [
            'model' => 'TypeGuardTest'.(string) random_int(100000, 999999),
            '--fields' => 'title:jsonb',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->expectsOutputToContain('Unknown column type')->assertExitCode(1);
    }

    #[Test]
    public function it_generates_the_full_test_matrix_through_the_test_matrix_flag(): void
    {
        $model = 'CliMatrixFlag'.(string) random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($model);
        $plural = GeneratorUtils::pluralPascalCase($model);
        $kebab = GeneratorUtils::pluralKebabCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--test-matrix' => true,
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        $migration = $this->generatedFile("database/migrations/*_create_{$table}_table.php");

        foreach (['name_text', 'photo_image', 'status_radio', 'user_select', 'qty_range', 'born_month', 'event_at', 'week_char'] as $field) {
            $this->assertStringContainsString($field, $migration);
        }

        $this->assertStringContainsString('softDeletes', $migration);
        $this->assertStringContainsString("constrained('users')", $migration);

        // Mirrors the web button: seeder, export, and tests are all switched on.
        $this->assertFileExists(database_path("seeders/{$model}Seeder.php"));
        $this->assertFileExists(app_path("Exports/{$plural}Export.php"));
        $this->assertFileExists(base_path("tests/Feature/{$model}Test.php"));
        $this->assertStringContainsString('qty_range', $this->generatedFile("resources/views/{$kebab}/include/form.blade.php"));
    }

    #[Test]
    public function it_rejects_an_unknown_install_type(): void
    {
        $this->artisanCommand('generator:install enterprise')
            ->expectsOutputToContain('Invalid type')
            ->assertExitCode(1);
    }

    #[Test]
    public function it_starts_from_zero_when_the_run_cache_is_corrupt(): void
    {
        file_put_contents(storage_path('generator.cache'), 'not-json{{{');

        $this->artisanCommand('generator:install simple')->assertSuccessful()->assertExitCode(0);

        $counts = json_decode((string) file_get_contents(storage_path('generator.cache')), true);

        $this->assertSame(1, $counts['simple_version_publish_count']);
    }

    #[Test]
    public function it_skips_simple_install_when_full_is_already_installed(): void
    {
        file_put_contents(storage_path('generator.cache'), json_encode([
            'simple_version_publish_count' => 0,
            'full_version_publish_count' => 1,
        ]));

        $this->artisanCommand('generator:install simple')
            ->expectsOutputToContain('No additional installation needed')
            ->assertSuccessful();
    }

    #[Test]
    public function it_publishes_the_simple_version_config(): void
    {
        $configPath = config_path('generator.php');
        $original = file_exists($configPath) ? $this->readFile($configPath) : null;

        try {
            $this->artisanCommand('vendor:publish', [
                '--tag' => 'generator-simple-config',
                '--force' => true,
            ])->assertSuccessful();

            $this->assertFileExists($configPath);
            $this->assertStringContainsString("'size_max' => 1024", (string) $this->readFile($configPath));
        } finally {
            if ($original === null) {
                unlink($configPath);
            } else {
                file_put_contents($configPath, $original);
            }
        }
    }

    #[Test]
    public function it_generates_api_output_when_the_api_variant_is_passed(): void
    {
        // Regression: the CLI previously diverged when --variant=api was used —
        // generators reading request()->get('generate_variant') saw nothing (so
        // isGenerateApi() returned false) while those reading $request['generate_variant']
        // saw 'api', producing web output instead of an API CRUD.
        $model = 'ApiCli'.(string) random_int(100000, 999999);
        $plural = GeneratorUtils::pluralPascalCase($model);
        $singular = GeneratorUtils::singularPascalCase($model);

        $apiRoute = base_path('routes/api.php');
        $apiExisted = file_exists($apiRoute);
        $apiBackup = $apiExisted ? $this->readFile($apiRoute) : null;

        // The API variant refuses to run until the app looks like it installed the API.
        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $bootstrapBackup = $this->readFile($bootstrapPath);
        $composerBackup = $this->readFile($composerPath);

        file_put_contents($bootstrapPath, $bootstrapBackup."\n// api api.php api:\n");
        file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
        file_put_contents($apiRoute, '<?php'."\n");

        try {
            $this->artisanCommand('generator:crud', [
                'model' => $model,
                '--fields' => 'name:string',
                '--variant' => 'api',
                '--no-interaction' => true,
            ])->assertSuccessful()->assertExitCode(0);

            $this->assertFileExists(app_path("/Http/Controllers/Api/{$singular}Controller.php"));
            $this->assertFileExists(app_path("/Http/Resources/{$plural}/{$singular}Resource.php"));
            $this->assertStringContainsString("Route::apiResource('".GeneratorUtils::pluralKebabCase($model), $this->readFile($apiRoute));
        } finally {
            foreach ([app_path("/Http/Controllers/Api/{$singular}Controller.php"),
                app_path("/Http/Resources/{$plural}/{$singular}Resource.php"),
                app_path("/Http/Resources/{$plural}/{$singular}Collection.php"),
                app_path("/Models/{$singular}.php"),
                database_path("/factories/{$singular}Factory.php"),
            ] as $file) {
                @unlink($file);
            }

            @rmdir(app_path('/Http/Controllers/Api'));
            @rmdir(app_path("/Http/Resources/{$plural}"));

            file_put_contents($bootstrapPath, $bootstrapBackup);
            file_put_contents($composerPath, $composerBackup);

            if ($apiExisted) {
                file_put_contents($apiRoute, $apiBackup);
            } else {
                @unlink($apiRoute);
            }
        }
    }

    #[Test]
    public function it_warns_when_export_is_requested_without_maatwebsite_installed(): void
    {
        if (class_exists(ExcelServiceProvider::class)) {
            $this->markTestSkipped('maatwebsite/excel is installed in this environment.');
        }

        $model = 'WarnExport'.(string) random_int(100000, 999999);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'name:string',
            '--export' => true,
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->expectsOutputToContain('maatwebsite/excel is not installed')
            ->assertSuccessful()
            ->assertExitCode(0);
    }

    protected function generatedFile(string $pattern): string
    {
        $files = glob(base_path($pattern)) ?: [];

        $this->assertNotEmpty($files, "No generated file matches {$pattern}");

        return (string) $this->readFile($files[0]);
    }

    #[Test]
    public function it_reports_files_without_writing_anything_in_dry_run_mode(): void
    {
        $this->withoutExceptionHandling();

        $model = 'DryRunCli'.(string) random_int(100000, 999999);
        $manifest = storage_path('app/generator-manifests/'.$model.'.json');

        if (file_exists($manifest)) {
            unlink($manifest);
        }

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'title:string,ref:uuid,tags:json',
            '--variant' => 'default',
            '--dry-run' => true,
            '--no-interaction' => true,
        ])->expectsOutputToContain('Dry run')
            ->expectsOutputToContain($model)
            ->assertSuccessful()
            ->assertExitCode(0);

        $this->assertFileDoesNotExist(app_path("/Models/{$model}.php"));
        $this->assertFileDoesNotExist($manifest);
    }

    #[Test]
    public function it_saves_and_loads_a_preset_file(): void
    {
        $this->withoutExceptionHandling();

        $model = 'PresetSave'.(string) random_int(100000, 999999);
        $preset = storage_path('app/preset-'.strtolower($model).'.json');

        if (file_exists($preset)) {
            unlink($preset);
        }

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'title:string,status:enum:draft|published',
            '--variant' => 'default',
            '--enum' => true,
            '--save-preset' => $preset,
            '--no-interaction' => true,
        ])->assertSuccessful()
            ->assertExitCode(0);

        $this->assertFileExists($preset);
        $decoded = json_decode((string) file_get_contents($preset), true);
        $this->assertSame($model, $decoded['model']);
        $this->assertSame('on', $decoded['generate_enum']);
        $this->assertCount(count($decoded['fields']), $decoded['indexes'] ?? []);

        unlink($preset);

        $modelTwo = 'PresetLoad'.(string) random_int(100000, 999999);
        $presetTwo = storage_path('app/preset-'.strtolower($modelTwo).'.json');
        file_put_contents($presetTwo, json_encode([
            'model' => $modelTwo,
            'generate_type' => 'all',
            'generate_variant' => 'default',
            'fields' => ['title'],
            'column_types' => ['uuid'],
            'input_types' => ['text'],
            'requireds' => ['no'],
            'select_options' => [null],
            'constrains' => [null],
            'foreign_ids' => [null],
            'on_update_foreign' => [null],
            'on_delete_foreign' => [null],
            'min_lengths' => [null],
            'max_lengths' => [null],
            'mimes' => [null],
            'files_sizes' => [null],
            'file_types' => [null],
            'steps' => [null],
            'default_values' => [null],
        ]));

        $this->artisanCommand('generator:crud', [
            'model' => $modelTwo,
            '--preset' => $presetTwo,
            '--no-interaction' => true,
        ])->assertSuccessful()
            ->assertExitCode(0);

        $this->assertFileExists(app_path("/Models/{$modelTwo}.php"));

        unlink($presetTwo);
    }

    #[Test]
    public function it_refuses_a_preset_with_missing_required_keys(): void
    {
        $preset = storage_path('app/preset-broken.json');
        file_put_contents($preset, json_encode(['model' => 'X']));

        try {
            $this->artisanCommand('generator:crud', [
                'model' => 'PresetBroken'.(string) random_int(100000, 999999),
                '--preset' => $preset,
                '--no-interaction' => true,
            ])->assertExitCode(1);
        } finally {
            unlink($preset);
        }
    }

    #[Test]
    public function it_applies_cli_parity_options_from_the_command(): void
    {
        $this->withoutExceptionHandling();

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
        });

        $model = 'Parity'.(string) random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'title:string:index,category_id:foreignId:Category,ref:uuid:index',
            '--variant' => 'default',
            '--index-type' => 'pagination',
            '--on-delete' => '3',
            '--on-update' => '1',
            '--no-interaction' => true,
        ])->assertSuccessful()
            ->assertExitCode(0);

        $migration = $this->generatedFile('database/migrations/*_create_'.$table.'_table.php');
        $this->assertStringContainsString('$table->uuid(', $migration);
        $this->assertStringContainsString('->index()', $migration);
        $this->assertStringContainsString('cascadeOnUpdate()', $migration);
        $this->assertStringContainsString('nullOnDelete()', $migration);

        $indexView = (string) file_get_contents(resource_path('/views/'.GeneratorUtils::pluralKebabCase($model).'/index.blade.php'));
        $this->assertStringContainsString("->links('pagination::bootstrap-5')", $indexView);
        $this->assertStringContainsString('name="search"', $indexView);

        $controller = (string) file_get_contents(app_path("/Http/Controllers/{$model}Controller.php"));
        $this->assertStringContainsString('paginate(15)', $controller);
    }

    #[Test]
    public function it_generates_import_export_and_enum_via_cli_flags_when_excel_is_installed(): void
    {
        $this->withoutExceptionHandling();

        $model = 'ParityFlags'.(string) random_int(100000, 999999);
        $plural = GeneratorUtils::pluralPascalCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--fields' => 'title:string,status:enum:draft|published',
            '--variant' => 'default',
            '--export' => true,
            '--export-format' => 'csv',
            '--import' => true,
            '--enum' => true,
            '--no-interaction' => true,
        ])->assertSuccessful()
            ->assertExitCode(0);

        $this->assertFileExists(app_path("/Imports/{$plural}Import.php"));
        $this->assertFileExists(app_path("/Enums/{$model}Status.php"));

        $controller = (string) file_get_contents(app_path("/Http/Controllers/{$model}Controller.php"));
        $this->assertStringContainsString('function import(Request $request)', $controller);
        $this->assertStringContainsString('.csv', $controller);
    }
}
