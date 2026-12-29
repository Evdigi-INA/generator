<?php

namespace Tests;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;

class GeneratorCommandsTest extends TestCase
{
    #[Test]
    public function it_registers_every_generator_command_and_alias(): void
    {
        $commands = Artisan::all();

        foreach ([
            'generator:crud',
            'generator:revert',
            'generator:install',
            'generator:publish-api',
            'generator:publish-image-service-v2',
            'generator:publish-stubs',
            'generator:publish-utils',
            'generator:sidebar',
        ] as $command) {
            $this->assertArrayHasKey($command, $commands, "Command [{$command}] is not registered.");
        }

        $this->assertArrayHasKey('make:crud', $commands);
        $this->assertArrayHasKey('make:crud:revert', $commands);
    }

    #[Test]
    public function it_publishes_utility_files_through_the_publish_utils_command(): void
    {
        $paths = [
            app_path('Generators/Interfaces/ImageServiceInterfaceV2.php'),
            app_path('Generators/Services/ImageServiceV2.php'),
            app_path('Generators/helper.php'),
            app_path('Generators/ImageUploadOption.php'),
        ];

        $this->withFileBackups($paths, function () use ($paths): void {
            $this->artisanCommand('generator:publish-utils')
                ->expectsOutputToContain('Utility classes published successfully!')
                ->assertSuccessful();

            foreach ($paths as $path) {
                $this->assertFileExists($path);
            }
        });
    }

    #[Test]
    public function it_publishes_the_image_service_through_the_publish_image_service_v2_command(): void
    {
        $paths = [
            app_path('Generators/Interfaces/ImageServiceInterfaceV2.php'),
            app_path('Generators/Services/ImageServiceV2.php'),
            app_path('Generators/helper.php'),
            app_path('Generators/ImageUploadOption.php'),
        ];

        $this->withFileBackups($paths, function () use ($paths): void {
            $this->artisanCommand('generator:publish-image-service-v2')
                ->expectsOutputToContain('Image Service v2 published successfully!')
                ->assertSuccessful();

            foreach ($paths as $path) {
                $this->assertFileExists($path);
            }
        });
    }

    #[Test]
    public function it_refuses_to_publish_api_files_when_the_api_is_not_installed(): void
    {
        $this->artisanCommand('generator:publish-api')
            ->expectsOutputToContain('API installation not detected.')
            ->assertExitCode(1);
    }

    #[Test]
    public function it_publishes_api_files_and_appends_the_routes_once(): void
    {
        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $apiRoutePath = base_path('routes/api.php');
        $authControllerPath = app_path('Http/Controllers/Api/AuthController.php');

        $this->withFileBackups(
            [$bootstrapPath, $composerPath, $apiRoutePath, $authControllerPath],
            function () use ($bootstrapPath, $composerPath, $apiRoutePath, $authControllerPath): void {
                $bootstrapBackup = $this->readFile($bootstrapPath);
                $composerBackup = $this->readFile($composerPath);

                file_put_contents($bootstrapPath, $bootstrapBackup."\n// api api.php api:\n");
                file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
                file_put_contents($apiRoutePath, "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n");

                $this->artisanCommand('generator:publish-api')
                    ->expectsConfirmation('Include user and role resources? (requires spatie/laravel-permission)', 'no')
                    ->expectsOutputToContain('API files published successfully!')
                    ->assertSuccessful();

                $first = $this->readFile($apiRoutePath);

                $this->assertStringContainsString('AuthController', $first);
                $this->assertStringContainsString("'/login'", $first);
                $this->assertFileExists($authControllerPath);

                $this->artisanCommand('generator:publish-api')
                    ->expectsConfirmation('Include user and role resources? (requires spatie/laravel-permission)', 'no')
                    ->assertSuccessful();

                $this->assertSame($first, $this->readFile($apiRoutePath));
            }
        );
    }

    #[Test]
    public function it_publishes_user_and_role_api_files_when_confirmed(): void
    {
        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $apiRoutePath = base_path('routes/api.php');
        $publishedPaths = [
            app_path('Http/Controllers/Api/AuthController.php'),
            app_path('Http/Controllers/Api/UserController.php'),
            app_path('Http/Controllers/Api/RoleAndPermissionController.php'),
            app_path('Http/Resources/Users/UserResource.php'),
            app_path('Http/Resources/Users/UserCollection.php'),
            app_path('Http/Resources/Roles/RoleResource.php'),
            app_path('Http/Resources/Roles/RoleCollection.php'),
            app_path('Http/Requests/Users/StoreUserRequest.php'),
            app_path('Http/Requests/Users/UpdateUserRequest.php'),
            app_path('Http/Requests/Roles/StoreRoleRequest.php'),
            app_path('Http/Requests/Roles/UpdateRoleRequest.php'),
        ];

        $this->withFileBackups(
            [$bootstrapPath, $composerPath, $apiRoutePath, ...$publishedPaths],
            function () use ($bootstrapPath, $composerPath, $apiRoutePath, $publishedPaths): void {
                $bootstrapBackup = $this->readFile($bootstrapPath);
                $composerBackup = $this->readFile($composerPath);

                file_put_contents($bootstrapPath, $bootstrapBackup."\n// api api.php api:\n");
                file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
                file_put_contents($apiRoutePath, "<?php\n\nuse Illuminate\\Support\\Facades\\Route;\n");

                $this->artisanCommand('generator:publish-api')
                    ->expectsConfirmation('Include user and role resources? (requires spatie/laravel-permission)', 'yes')
                    ->expectsOutputToContain('[GET]: /api/users')
                    ->expectsOutputToContain('[GET]: /api/roles')
                    ->expectsOutputToContain('API files published successfully!')
                    ->assertSuccessful();

                $routes = $this->readFile($apiRoutePath);

                $this->assertStringContainsString('AuthController', $routes);
                $this->assertStringContainsString('UserController', $routes);
                $this->assertStringContainsString('RoleAndPermissionController', $routes);

                foreach ($publishedPaths as $path) {
                    $this->assertFileExists($path);
                }
            }
        );
    }

    /**
     * Run a callback while restoring the listed files to their original state.
     *
     * @param  array<int, string>  $paths
     */
    private function withFileBackups(array $paths, callable $callback): void
    {
        $backups = [];

        foreach ($paths as $path) {
            $backups[$path] = file_exists($path) ? $this->readFile($path) : null;
        }

        try {
            $callback();
        } finally {
            foreach ($backups as $path => $contents) {
                if ($contents === null) {
                    @unlink($path);

                    continue;
                }

                if (! is_dir(dirname($path))) {
                    mkdir(dirname($path), 0777, true);
                }

                file_put_contents($path, $contents);
            }
        }
    }
}
