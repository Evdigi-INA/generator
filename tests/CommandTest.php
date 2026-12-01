<?php

namespace Tests;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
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
        foreach (glob("$migrationsDir/*.php") as $file) {
            unlink($file);
        }

        parent::setUp();
    }

    #[Test]
    public function it_can_run_generator_install_full_command()
    {
        $this->withoutExceptionHandling();

        $this->artisan('generator:install full')->assertSuccessful()->assertExitCode(0);
    }

    #[Test]
    public function it_can_run_generator_install_simple_command()
    {
        $this->withoutExceptionHandling();

        $this->artisan('generator:install simple')->assertSuccessful()->assertExitCode(0);
    }

    #[Test]
    public function it_can_run_make_crud_command(): void
    {
        $this->withoutExceptionHandling();

        $this->artisan('make:crud', [
            'model' => 'CliTest',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        // The generated model uses HasFactory, so the factory must exist too.
        $this->assertFileExists(database_path('factories/CliTestFactory.php'));
    }

    #[Test]
    public function it_generates_enum_and_foreign_id_fields_from_the_command(): void
    {
        $this->withoutExceptionHandling();

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
        });

        $this->artisan('make:crud', [
            'model' => 'FieldDefinitionTest',
            '--fields' => 'name:string,status:enum:active|inactive,category_id:foreignId:categories',
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        $migration = $this->generatedFile('database/migrations/*_create_field_definition_tests_table.php');

        $this->assertStringContainsString("'active', 'inactive'", $migration);
        $this->assertStringContainsString("->constrained('categories')", $migration);
        $this->assertStringContainsString("Rule::exists(table: 'categories', column: 'id')", $this->generatedFile('app/Http/Requests/FieldDefinitionTests/StoreFieldDefinitionTestRequest.php'));
    }

    #[Test]
    public function it_generates_a_file_field_and_an_export_action_from_the_command(): void
    {
        $this->artisan('make:crud', [
            'model' => 'AttachmentTest',
            '--fields' => 'title:string:required,photo:file:image:512',
            '--variant' => 'default',
            '--export' => true,
            '--no-interaction' => true,
        ])->assertSuccessful()->assertExitCode(0);

        $request = $this->generatedFile('app/Http/Requests/AttachmentTests/StoreAttachmentTestRequest.php');
        $controller = $this->generatedFile('app/Http/Controllers/AttachmentTestController.php');
        $export = $this->generatedFile('app/Exports/AttachmentTestsExport.php');

        $this->assertStringContainsString('File::image()->max(size: 512)', $request);
        $this->assertStringContainsString('use App\Exports\AttachmentTestsExport;', $controller);
        $this->assertStringContainsString('(new AttachmentTestsExport)->download', $controller);
        $this->assertStringContainsString('namespace App\Exports;', $export);
        $this->assertStringContainsString("Route::get('/export/attachment-tests'", file_get_contents(base_path('routes/web.php')));
    }

    #[Test]
    public function it_publishes_the_simple_version_config(): void
    {
        $configPath = config_path('generator.php');
        $original = file_exists($configPath) ? file_get_contents($configPath) : null;

        try {
            $this->artisan('vendor:publish', [
                '--tag' => 'generator-simple-config',
                '--force' => true,
            ])->assertSuccessful();

            $this->assertFileExists($configPath);
            $this->assertStringContainsString("'size_max' => 1024", (string) file_get_contents($configPath));
        } finally {
            if ($original === null) {
                unlink($configPath);
            } else {
                file_put_contents($configPath, $original);
            }
        }
    }

    protected function generatedFile(string $pattern): string
    {
        $files = glob(base_path($pattern));

        $this->assertNotEmpty($files, "No generated file matches {$pattern}");

        return (string) file_get_contents($files[0]);
    }
}
