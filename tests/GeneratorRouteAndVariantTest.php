<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\RouteGenerator;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorTestHelpers;

class GeneratorRouteAndVariantTest extends TestCase
{
    use GeneratorTestHelpers;

    #[Test]
    public function it_generates_the_api_variant(): void
    {
        $modelName = 'ApiVariant'.$this->generateRandomString();
        $singular = GeneratorUtils::singularPascalCase($modelName);
        $plural = GeneratorUtils::pluralPascalCase($modelName);
        $routesPath = base_path('routes/api.php');
        $routesExisted = file_exists($routesPath);
        $routesBackup = $routesExisted ? $this->readFile($routesPath) : null;

        // The API variant refuses to run until the application looks like it installed the API.
        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $bootstrapBackup = $this->readFile($bootstrapPath);
        $composerBackup = $this->readFile($composerPath);

        file_put_contents($bootstrapPath, $bootstrapBackup.'
// api api.php api:
');
        file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
        file_put_contents($routesPath, '<?php
');

        $payload = $this->generatorPayload($modelName);
        $payload['generate_variant'] = GeneratorVariant::API->value;

        try {
            $this->postJson('/api-generators', $payload)->assertCreated();

            $this->assertFileExists(app_path("/Http/Resources/$plural/{$singular}Resource.php"));
            $this->assertFileExists(app_path("/Http/Resources/$plural/{$singular}Collection.php"));
            $this->assertFileExists(app_path("/Http/Controllers/Api/{$singular}Controller.php"));
            $this->assertStringContainsString('Route::apiResource(', $this->readFile($routesPath));
            $this->assertDirectoryDoesNotExist(resource_path('views/'.GeneratorUtils::pluralKebabCase($modelName)));
        } finally {
            foreach ([
                app_path("/Http/Resources/$plural/{$singular}Resource.php"),
                app_path("/Http/Resources/$plural/{$singular}Collection.php"),
                app_path("/Http/Controllers/Api/{$singular}Controller.php"),
                app_path("/Models/{$singular}.php"),
                database_path("/factories/{$singular}Factory.php"),
                database_path("/seeders/{$singular}Seeder.php"),
                base_path('tests/Feature/'.$singular.'Test.php'),
                app_path('Exports/'.$plural.'Export.php'),
            ] as $file) {
                @unlink($file);
            }

            @rmdir(app_path("/Http/Resources/$plural"));
            @rmdir(app_path('/Http/Controllers/Api'));

            foreach (glob(database_path('/migrations/*_create_'.GeneratorUtils::pluralSnakeCase($modelName).'_table.php')) ?: [] as $file) {
                @unlink($file);
            }

            file_put_contents($bootstrapPath, $bootstrapBackup);
            file_put_contents($composerPath, $composerBackup);

            if ($routesExisted) {
                file_put_contents($routesPath, $routesBackup);
            } else {
                @unlink($routesPath);
            }

            Schema::dropIfExists(GeneratorUtils::pluralSnakeCase($modelName));
        }
    }

    #[Test]
    public function it_honors_the_api_variant_from_the_simple_generator_form(): void
    {
        // Regression: SimpleGeneratorController used to force generate_variant to
        // DEFAULT while generators read the variant from request(), so choosing the
        // API variant on the simple form produced a mix of default + API output.
        $modelName = 'SimpleApi'.(string) random_int(100000, 999999);
        $singular = GeneratorUtils::singularPascalCase($modelName);
        $plural = GeneratorUtils::pluralPascalCase($modelName);
        $routesPath = base_path('routes/api.php');
        $routesExisted = file_exists($routesPath);
        $routesBackup = $routesExisted ? $this->readFile($routesPath) : null;

        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $bootstrapBackup = $this->readFile($bootstrapPath);
        $composerBackup = $this->readFile($composerPath);

        file_put_contents($bootstrapPath, $bootstrapBackup."\n// api api.php api:\n");
        file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
        file_put_contents($routesPath, '<?php'."\n");

        $payload = $this->generatorPayload($modelName);
        $payload['generate_variant'] = GeneratorVariant::API->value;

        try {
            $this->postJson('/simple-generators', $payload)->assertCreated();

            $this->assertFileExists(app_path("/Http/Controllers/Api/{$singular}Controller.php"));
            $this->assertFileExists(app_path("/Http/Resources/$plural/{$singular}Resource.php"));
            $this->assertStringContainsString("Route::apiResource('".GeneratorUtils::pluralKebabCase($modelName), $this->readFile($routesPath));
        } finally {
            foreach ([app_path("/Http/Resources/$plural/{$singular}Resource.php"),
                app_path("/Http/Resources/$plural/{$singular}Collection.php"),
                app_path("/Http/Controllers/Api/{$singular}Controller.php"),
                app_path("/Models/{$singular}.php"),
                database_path("/factories/{$singular}Factory.php"),
                database_path("/seeders/{$singular}Seeder.php"),
            ] as $file) {
                @unlink($file);
            }

            @rmdir(app_path("/Http/Resources/$plural"));
            @rmdir(app_path('/Http/Controllers/Api'));

            file_put_contents($bootstrapPath, $bootstrapBackup);
            file_put_contents($composerPath, $composerBackup);

            if ($routesExisted) {
                file_put_contents($routesPath, $routesBackup);
            } else {
                @unlink($routesPath);
            }

            Schema::dropIfExists(GeneratorUtils::pluralSnakeCase($modelName));
        }
    }

    #[Test]
    public function it_does_not_add_the_same_route_twice(): void
    {
        $modelName = 'RouteDup'.$this->generateRandomString();
        $routeFile = base_path('routes/web.php');
        $existed = file_exists($routeFile);
        $backup = $existed ? $this->readFile($routeFile) : null;

        $request = $this->generatorPayload($modelName);
        $route = '/routes/'.GeneratorUtils::pluralKebabCase($modelName);

        try {
            (new RouteGenerator)->generate($request);
            (new RouteGenerator)->generate($request);

            $contents = $this->readFile($routeFile);

            $this->assertSame(1, substr_count($contents, "Route::resource('".GeneratorUtils::pluralKebabCase($modelName)."'"));
            $this->assertSame(1, substr_count($contents, GeneratorUtils::pluralKebabCase($modelName)));
        } finally {
            if ($existed) {
                file_put_contents($routeFile, $backup);
            } else {
                @unlink($routeFile);
            }
        }

        $this->assertNotSame('', $route);
    }

    #[Test]
    public function it_imports_the_image_service_only_when_a_model_has_a_file_field(): void
    {
        $withoutFile = 'NoImageImport'.$this->generateRandomString();
        $this->postJson('/simple-generators', $this->generatorPayload($withoutFile))->assertCreated();

        $this->assertStringNotContainsString(
            'use App\Generators\Services\ImageServiceV2;',
            (string) $this->readFile(app_path("Models/$withoutFile.php"))
        );

        $withFile = 'ImageImport'.$this->generateRandomString();
        $payload = $this->generatorPayload($withFile);
        $payload['fields'] = ['photo'];
        $payload['input_types'] = ['file'];
        $payload['file_types'] = ['image'];
        $payload['files_sizes'] = ['1024'];

        $this->postJson('/simple-generators', $payload)->assertCreated();

        $model = (string) $this->readFile(app_path("Models/$withFile.php"));
        $this->assertStringContainsString('use App\Generators\Services\ImageServiceV2;', $model);
        $this->assertStringContainsString('public const PHOTO_PATH', $model);
        $this->assertStringContainsString('public const DISK', $model);
        $this->assertStringContainsString('self::PHOTO_PATH', $model);
        $this->assertStringContainsString('self::DISK', $model);
    }

    #[Test]
    public function it_falls_back_to_the_public_disk_when_the_config_is_missing(): void
    {
        $app = $this->app;
        $this->assertInstanceOf(Application::class, $app);
        $config = $app['config'];
        $disk = $config->get('generator.image.disk');
        $modelName = 'DefaultDisk'.$this->generateRandomString();

        unset($config['generator.image.disk']);

        try {
            $payload = $this->generatorPayload($modelName);
            $payload['fields'] = ['photo'];
            $payload['input_types'] = ['file'];
            $payload['file_types'] = ['image'];
            $payload['files_sizes'] = ['1024'];

            $this->postJson('/simple-generators', $payload)->assertCreated();

            $model = (string) $this->readFile(app_path("Models/$modelName.php"));
            $this->assertStringContainsString("public const DISK = 'storage.public';", $model);
            $this->assertStringNotContainsString("public const DISK = 'storage.local';", $model);
        } finally {
            $config->set('generator.image.disk', $disk);
        }
    }

    #[Test]
    public function it_does_not_confuse_a_similar_migration_with_the_generated_one(): void
    {
        GeneratorUtils::checkFolder(database_path('migrations'));
        $migrationPath = database_path('migrations/2099_01_01_000000_create_posts_comments_table.php');
        file_put_contents($migrationPath, '<?php

// an existing migration for another table that starts with the same words
');

        try {
            $existing = (new GeneratorService)->checkFilesAreSame(['model' => 'post', 'column_types' => []]);

            $this->assertArrayNotHasKey('migration', $existing);
        } finally {
            @unlink($migrationPath);
        }
    }

    #[Test]
    public function it_protects_the_export_route_only_in_the_full_version(): void
    {
        $routeFile = base_path('routes/web.php');
        $original = $this->readFile($routeFile);

        try {
            (new RouteGenerator)->generate(['model' => 'export-guard', 'generate_export' => 'on']);

            $this->assertStringContainsString("->name('export-guards.export')->middleware('auth');", $this->readFile($routeFile));
        } finally {
            file_put_contents($routeFile, $original);
        }

        try {
            (new RouteGenerator)->generate(['model' => 'export-simple', 'generate_export' => 'on', 'is_simple_generator' => 1]);

            $this->assertStringContainsString("->name('export-simples.export');", $this->readFile($routeFile));
            $this->assertStringNotContainsString("export-simples.export')->middleware", $this->readFile($routeFile));
        } finally {
            file_put_contents($routeFile, $original);
        }
    }

    #[Test]
    public function it_adds_auth_middleware_only_to_default_variant_web_routes(): void
    {
        $routeFile = base_path('routes/web.php');
        $original = $this->readFile($routeFile);

        try {
            request()->merge(['generate_variant' => GeneratorVariant::DEFAULT->value]);
            (new RouteGenerator)->generate(['model' => 'auth-default']);

            $this->assertStringContainsString("Route::resource('auth-defaults', App\Http\Controllers\AuthDefaultController::class)->middleware('auth');", $this->readFile($routeFile));
        } finally {
            file_put_contents($routeFile, $original);
        }

        try {
            request()->merge(['generate_variant' => GeneratorVariant::DEFAULT->value]);
            (new RouteGenerator)->generate(['model' => 'auth-simple', 'is_simple_generator' => 1]);

            $contents = $this->readFile($routeFile);
            $this->assertStringContainsString("Route::resource('auth-simples',", $contents);
            $this->assertStringNotContainsString("AuthSimpleController::class)->middleware('auth')", $contents);
        } finally {
            file_put_contents($routeFile, $original);
        }

        try {
            request()->merge(['generate_variant' => GeneratorVariant::SINGLE_FORM->value]);
            (new RouteGenerator)->generate(['model' => 'auth-single']);

            $contents = $this->readFile($routeFile);
            $this->assertStringContainsString("Route::resource('auth-singles',", $contents);
            $this->assertStringNotContainsString("AuthSingleController::class)->middleware('auth')", $contents);
        } finally {
            file_put_contents($routeFile, $original);
            request()->merge(['generate_variant' => GeneratorVariant::DEFAULT->value]);
        }
    }

    #[Test]
    public function it_leaves_the_api_export_route_unprotected(): void
    {
        $routeFile = base_path('routes/api.php');
        $original = file_exists($routeFile) ? $this->readFile($routeFile) : null;
        GeneratorUtils::checkFolder(base_path('routes'));
        file_put_contents($routeFile, "<?php

use Illuminate\Support\Facades\Route;
");
        request()->merge(['generate_variant' => 'api']);

        try {
            (new RouteGenerator)->generate(['model' => 'api-export', 'generate_export' => 'on']);

            $contents = $this->readFile($routeFile);

            $this->assertStringContainsString("->name('api-exports.export');", $contents);
            $this->assertStringNotContainsString("middleware('auth')", $contents);
        } finally {
            if ($original === null) {
                @unlink($routeFile);
            } else {
                file_put_contents($routeFile, $original);
            }

            request()->merge(['generate_variant' => 'default']);
        }
    }
}
