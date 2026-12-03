<?php

namespace Tests;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class RevertCommandTest extends TestCase
{
    #[Test]
    public function it_reverts_everything_a_generate_run_created(): void
    {
        $model = 'Revertible'.(string) random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($model);
        $plural = GeneratorUtils::pluralPascalCase($model);

        $this->artisanCommand('make:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--seeders' => true,
            '--no-interaction' => true,
        ])->assertSuccessful();

        $manifest = storage_path("app/generator-manifests/{$model}.json");

        $this->assertFileExists($manifest);
        $this->assertFileExists(app_path("Models/{$model}.php"));
        $this->assertTrue(Schema::hasTable($table));

        $this->artisanCommand('make:crud:revert', [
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
    public function it_refuses_to_revert_without_a_manifest(): void
    {
        $this->artisanCommand('make:crud:revert', [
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

        $this->artisanCommand('make:crud', [
            'model' => $model,
            '--variant' => 'default',
            '--no-interaction' => true,
        ])->assertSuccessful();

        file_put_contents($modelPath, "<?php // user edit\n");

        $this->artisanCommand('make:crud:revert', [
            'model' => $model,
        ])
            ->expectsConfirmation('Delete the remaining generated files anyway?', 'no')
            ->assertSuccessful();

        $this->assertFileExists($modelPath);

        // Nothing was removed, so clean up explicitly with --force.
        $this->artisanCommand('make:crud:revert', [
            'model' => $model,
            '--force' => true,
        ])->assertSuccessful();

        $this->assertFileDoesNotExist($modelPath);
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
