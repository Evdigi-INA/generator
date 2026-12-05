<?php

namespace Tests;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class RevertCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->afterApplicationCreated(function (): void {
            file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":0,"full_version_publish_count":2}');
        });

        $this->beforeApplicationDestroyed(function (): void {
            file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":0,"full_version_publish_count":2}');
        });
    }

    #[Test]
    public function it_reverts_everything_a_generate_run_created(): void
    {
        $model = 'Revertible'.(string) random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($model);
        $plural = GeneratorUtils::pluralPascalCase($model);

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--seeders' => true,
            '--no-interaction' => true,
        ])->assertSuccessful();

        $manifest = storage_path("app/generator-manifests/{$model}.json");

        $this->assertFileExists($manifest);
        $this->assertFileExists(app_path("Models/{$model}.php"));
        $this->assertTrue(Schema::hasTable($table));

        $this->artisanCommand('generator:revert', [
            'model' => $model,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertFileDoesNotExist(app_path("Models/{$model}.php"));
        $this->assertFileDoesNotExist(database_path("factories/{$model}Factory.php"));
        $this->assertFileDoesNotExist(database_path("seeders/{$model}Seeder.php"));
        $this->assertFileDoesNotExist(app_path("Http/Controllers/{$model}Controller.php"));
        $this->assertStringNotContainsString(
            "Route::resource('".GeneratorUtils::pluralKebabCase($model)."'",
            $this->readFile(base_path('routes/web.php'))
        );
        $this->assertFalse(Schema::hasTable($table));
        $this->assertFileDoesNotExist($manifest);
        $this->assertDirectoryDoesNotHaveFile(
            database_path('migrations'),
            fn (string $file): bool => str_contains($file, "_create_{$table}_table.php"),
        );
    }

    #[Test]
    public function it_keeps_a_manually_created_permission_outside_the_generated_names(): void
    {
        $model = 'ManualPerm'.(string) random_int(100000, 999999);
        $singular = GeneratorUtils::cleanSingularLowerCase($model);

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
        });

        try {
            // A permission the user created by hand: not one of the four
            // "<singular> <action>" names, so the revert must keep it.
            \DB::table('permissions')->insert(['name' => "{$singular} publish", 'guard_name' => 'web']);

            $response = $this->postJson('/generators', [
                'model' => $model,
                'generate_type' => 'all',
                'generate_variant' => 'default',
                'header' => 'new',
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
            ]);
            $this->assertSame(201, $response->status(), (string) $response->getContent());

            $manifest = json_decode((string) file_get_contents(
                storage_path("app/generator-manifests/{$model}.json")
            ), true);

            $this->assertIsArray($manifest);
            $this->assertContains("{$singular} delete", $manifest['permissions_created'] ?? []);
            $this->assertNotContains("{$singular} publish", $manifest['permissions_created'] ?? []);

            $this->artisanCommand('generator:revert', [
                'model' => $model,
                '--force' => true,
            ])->assertSuccessful();

            $this->assertDatabaseHas('permissions', ['name' => "{$singular} publish"]);
        } finally {
            Schema::dropIfExists('permissions');
        }
    }

    #[Test]
    public function it_aborts_generation_when_a_permission_name_already_exists(): void
    {
        $model = 'Clash'.(string) random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($model);
        $singular = GeneratorUtils::cleanSingularLowerCase($model);

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
        });

        try {
            // A manual row using a name this run would also create (web path
            // has no is_simple_generator flag): the run must refuse instead
            // of silently reusing and later deleting it.
            \DB::table('permissions')->insert(['name' => "{$singular} view", 'guard_name' => 'web']);

            $response = $this->postJson('/generators', [
                'model' => $model,
                'generate_type' => 'all',
                'generate_variant' => 'default',
                'header' => 'new',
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
            ]);

            $this->assertSame(409, $response->status(), (string) $response->getContent());
            $this->assertStringContainsString('already exist', (string) $response->getContent());
            $this->assertSame('permission_collision', $response->json('error_code'));
            $this->assertDatabaseHas('permissions', ['name' => "{$singular} view"]);
            $this->assertFileDoesNotExist(app_path("Models/{$model}.php"));
            $this->assertFalse(Schema::hasTable($table));
        } finally {
            Schema::dropIfExists('permissions');
        }
    }

    #[Test]
    public function it_cleans_up_permissions_for_a_legacy_manifest_without_created_names(): void
    {
        $model = 'LegacyPerm'.(string) random_int(100000, 999999);
        $singular = GeneratorUtils::cleanSingularLowerCase($model);

        Schema::create('permissions', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('guard_name')->default('web');
        });

        try {
            $this->artisanCommand('generator:crud', [
                'model' => $model,
                '--variant' => 'default',
                '--no-interaction' => true,
            ])->assertSuccessful();

            $path = storage_path("app/generator-manifests/{$model}.json");
            $manifest = json_decode((string) file_get_contents($path), true);
            $this->assertIsArray($manifest);

            // Simulate a manifest written before permissions_created existed:
            // only the before-snapshot survives, no explicit names.
            unset($manifest['permissions_created']);
            file_put_contents($path, json_encode($manifest));

            foreach (['view', 'create', 'edit', 'delete'] as $action) {
                \DB::table('permissions')->insert(['name' => "{$singular} {$action}", 'guard_name' => 'web']);
            }
            \DB::table('permissions')->insert(['name' => "{$singular} publish", 'guard_name' => 'web']);

            $this->artisanCommand('generator:revert', [
                'model' => $model,
                '--force' => true,
            ])->assertSuccessful();

            foreach (['view', 'create', 'edit', 'delete'] as $action) {
                $this->assertDatabaseMissing('permissions', ['name' => "{$singular} {$action}"]);
            }
            $this->assertDatabaseHas('permissions', ['name' => "{$singular} publish"]);
        } finally {
            Schema::dropIfExists('permissions');
        }
    }

    #[Test]
    public function it_refuses_to_revert_without_a_manifest(): void
    {
        $this->artisanCommand('generator:revert', [
            'model' => 'NeverGenerated'.(string) random_int(100000, 999999),
            '--force' => true,
        ])
            ->expectsOutputToContain('No manifest found')
            ->assertExitCode(1);
    }

    #[Test]
    public function it_keeps_modified_files_when_the_user_declines(): void
    {
        $model = 'DeclineRevert'.(string) random_int(100000, 999999);
        $modelPath = app_path("Models/{$model}.php");

        $this->artisanCommand('generator:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful();

        file_put_contents($modelPath, "<?php // user edit\n");

        $this->artisanCommand('generator:revert', [
            'model' => $model,
        ])
            ->expectsConfirmation('Delete the remaining generated files anyway?', 'no')
            ->assertSuccessful();

        $this->assertFileExists($modelPath);

        // Nothing was removed, so clean up explicitly with --force.
        $this->artisanCommand('generator:revert', [
            'model' => $model,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertFileDoesNotExist($modelPath);
    }

    /**
     * The command was renamed so it shows up in `php artisan list`; Symfony hides
     * a command below any command whose name is its prefix, which is why
     * make:crud:revert never appeared there. The old name stays as an alias.
     */
    #[Test]
    public function it_keeps_the_old_command_name_as_an_alias(): void
    {
        $this->artisanCommand('make:crud:revert', [
            'model' => 'NeverGenerated'.(string) random_int(100000, 999999),
            '--force' => true,
        ])
            ->expectsOutputToContain('No manifest found')
            ->assertExitCode(1);
    }

    #[Test]
    public function it_is_listed_under_the_generator_namespace(): void
    {
        $commands = app(Kernel::class)->all();

        $this->assertArrayHasKey('generator:revert', $commands);
        $this->assertContains('make:crud:revert', $commands['generator:revert']->getAliases());
    }

    /**
     * The revert must leave no migration file behind for the dropped table.
     */
    private function assertDirectoryDoesNotHaveFile(string $dir, callable $matches): void
    {
        foreach (glob("{$dir}/*.php") ?: [] as $file) {
            $this->assertFalse($matches(basename((string) $file)), "Unexpected file: {$file}");
        }
    }
}
