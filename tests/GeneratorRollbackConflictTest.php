<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Exceptions\GeneratorRollbackException;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorTestHelpers;

class GeneratorRollbackConflictTest extends TestCase
{
    use GeneratorTestHelpers;

    #[Test]
    public function it_detects_file_conflict_on_duplicate_generation(): void
    {
        $modelName = 'ConflictTest'.$this->generateRandomString();

        $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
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
        ])->assertCreated();

        $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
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
        ])->assertStatus(403);
    }

    #[Test]
    public function it_refuses_to_overwrite_an_existing_model(): void
    {
        $modelName = 'OverwriteTest'.$this->generateRandomString();
        $modelPath = app_path('Models/'.GeneratorUtils::singularPascalCase($modelName).'.php');

        file_put_contents($modelPath, '<?php');

        try {
            $response = $this->postJson('/generators', $this->generatorPayload($modelName));

            $response->assertForbidden();
            $this->assertStringContainsString(
                GeneratorUtils::singularPascalCase($modelName).' model already exists',
                (string) $response->getContent()
            );
        } finally {
            @unlink($modelPath);
        }
    }

    #[Test]
    public function it_reports_the_rolled_back_files_when_generation_fails(): void
    {
        $this->mock(GeneratorService::class, function ($mock): void {
            $mock->shouldReceive('checkFilesAreSame')->andReturn([]);
            $mock->shouldReceive('generate')->andThrow(new GeneratorRollbackException(
                'Generator failed and rolled back: boom',
                ['/project/app/Models/RollbackX.php', '/project/app/Http/Controllers/RollbackXController.php'],
            ));
        });

        $this->postJson('/generators', $this->generatorPayload('RollbackX'))
            ->assertStatus(500)
            ->assertJson([
                'message' => 'Generator failed and rolled back: boom',
                'rolled_back_files' => ['RollbackX.php', 'RollbackXController.php'],
            ]);
    }

    #[Test]
    public function it_rejects_model_names_that_could_escape_the_models_directory(): void
    {
        foreach (['../Evil', 'Admin/../../Evil', '..\\Evil', 'Evil\0Name'] as $modelName) {
            $this->postJson('/simple-generators', [
                'model' => $modelName,
                'generate_type' => GeneratorType::ALL->value,
                'generate_variant' => GeneratorVariant::DEFAULT->value,
                'fields' => ['name'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['yes'],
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
            ])->assertStatus(422);
        }

        $this->assertFileDoesNotExist(base_path('app/Evil.php'));
        $this->assertFileDoesNotExist(base_path('Evil.php'));
    }

    #[Test]
    public function it_rejects_duplicate_and_reserved_field_names(): void
    {
        $payload = [
            'model' => 'Duplicate'.'Field'.$this->generateRandomString(),
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'column_types' => ['string', 'string'],
            'input_types' => ['text', 'text'],
            'requireds' => ['yes', 'yes'],
            'select_options' => [null, null],
            'constrains' => [null, null],
            'foreign_ids' => [null, null],
            'on_update_foreign' => [null, null],
            'on_delete_foreign' => [null, null],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'mimes' => [null, null],
            'files_sizes' => [null, null],
            'file_types' => [null, null],
            'steps' => [null, null],
            'default_values' => [null, null],
        ];

        $this->postJson('/simple-generators', [...$payload, 'fields' => ['name', 'name']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields.0');

        $this->postJson('/simple-generators', [...$payload, 'fields' => ['id', 'name']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields.0');
    }

    #[Test]
    public function it_runs_only_the_generated_migration(): void
    {
        $unrelated = database_path('migrations/2026_01_01_000000_create_should_not_run_table.php');

        file_put_contents($unrelated, <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('should_not_run', function (Blueprint $table) {
            $table->id();
        });
    }
};
PHP);

        try {
            $this->postJson('/generators', $this->generatorPayload('PendingTest'.$this->generateRandomString()))
                ->assertCreated();

            $this->assertFalse(Schema::hasTable('should_not_run'));
        } finally {
            @unlink($unrelated);
        }
    }

    #[Test]
    public function it_keeps_an_existing_table_when_the_generated_migration_fails(): void
    {
        $modelName = 'ExistingTable'.$this->generateRandomString();
        $table = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($modelName, 'default'));

        Schema::create($table, function ($table): void {
            $table->id();
            $table->string('kept');
        });

        try {
            $this->postJson('/generators', $this->generatorPayload($modelName))->assertStatus(500);

            $this->assertTrue(Schema::hasTable($table));
            $migrations = config('database.migrations');
            $migrations = is_array($migrations) ? ($migrations['table'] ?? 'migrations') : ($migrations ?: 'migrations');

            $this->assertSame(0, DB::table($migrations)
                ->where('migration', 'like', '%_create_'.$table.'_table')
                ->count());
        } finally {
            Schema::dropIfExists($table);
        }
    }

    #[Test]
    public function it_refuses_to_overwrite_an_existing_view(): void
    {
        $modelName = 'ViewOverwrite'.$this->generateRandomString();
        $viewPath = base_path('resources/views/'.GeneratorUtils::pluralKebabCase($modelName).'/create.blade.php');

        GeneratorUtils::checkFolder(dirname($viewPath));
        file_put_contents($viewPath, 'existing view');

        try {
            $response = $this->postJson('/generators', $this->generatorPayload($modelName));

            $response->assertForbidden();
            $this->assertStringContainsString('create.blade.php already exists', (string) $response->getContent());
        } finally {
            @unlink($viewPath);
            @rmdir(dirname($viewPath));
        }
    }

    #[Test]
    public function it_restores_the_route_file_when_the_migration_fails(): void
    {
        $modelName = 'RouteRollback'.$this->generateRandomString();
        $routeFile = base_path('routes/web.php');
        $backup = file_exists($routeFile) ? $this->readFile($routeFile) : null;

        $request = $this->generatorPayload($modelName);
        // Two columns with the same name reach the database, so the migration step fails.
        $request['fields'] = ['name', 'name'];
        $request['column_types'] = ['string', 'string'];
        $request['validation_rules'] = ['required', 'required'];
        $request['input_types'] = ['text', 'text'];

        try {
            (new GeneratorService)->generate($request);

            $this->fail('The generator should have thrown.');
        } catch (GeneratorRollbackException) {
            $current = file_exists($routeFile) ? $this->readFile($routeFile) : null;

            $this->assertSame($backup, $current);
            $this->assertStringNotContainsString(GeneratorUtils::pluralKebabCase($modelName), (string) $current);
        } finally {
            if ($backup !== null) {
                file_put_contents($routeFile, $backup);
            }
        }
    }

    #[Test]
    public function it_restores_the_files_that_were_rewritten_when_the_migration_fails(): void
    {
        $modelName = 'SharedRollback'.$this->generateRandomString();
        $configFile = config_path('generator.php');
        $sidebarFile = resource_path('views/layouts/sidebar.blade.php');
        $configBackup = (string) $this->readFile($configFile);
        $sidebarBackup = file_exists($sidebarFile) ? (string) $this->readFile($sidebarFile) : null;

        $request = $this->generatorPayload($modelName);
        $request['fields'] = ['name', 'name'];
        $request['column_types'] = ['string', 'string'];
        $request['input_types'] = ['text', 'text'];
        $request['requireds'] = ['yes', 'yes'];

        try {
            (new GeneratorService)->generate($request);

            $this->fail('The generator should have thrown.');
        } catch (GeneratorRollbackException) {
            $this->assertSame($configBackup, (string) $this->readFile($configFile));

            if ($sidebarBackup !== null) {
                $this->assertSame($sidebarBackup, (string) $this->readFile($sidebarFile));
            }
        } finally {
            file_put_contents($configFile, $configBackup);

            if ($sidebarBackup !== null) {
                file_put_contents($sidebarFile, $sidebarBackup);
            }
        }
    }
}
