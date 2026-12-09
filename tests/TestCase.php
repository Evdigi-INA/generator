<?php

namespace Tests;

use EvdigiIna\Generator\Providers\GeneratorServiceProvider;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\Concerns\InteractsWithViews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\ServiceProvider;
use Illuminate\Testing\PendingCommand;
use Orchestra\Testbench\Attributes\WithMigration;
use Orchestra\Testbench\Concerns\WithWorkbench;
use PHPUnit\Framework\Attributes\Test;
use Yajra\DataTables\DataTablesServiceProvider;

#[WithMigration]
class TestCase extends \Orchestra\Testbench\TestCase
{
    use InteractsWithViews, RefreshDatabase, WithWorkbench;

    /**
     * Generated model files that already existed before the test, so tearDown() can
     * remove only the ones the test itself produced. Without this the testbench
     * skeleton accumulates thousands of stale models, and a foreignId constraint
     * could resolve against one of them.
     *
     * @var array<int, string>
     */
    private array $modelFilesBeforeTest = [];

    /**
     * Read a file, failing the test when it cannot be read.
     */
    protected function readFile(string $path): string
    {
        $contents = file_get_contents($path);
        $this->assertIsString($contents);

        return $contents;
    }

    /**
     * Run an artisan command and return its pending command.
     *
     * @param  array<string, mixed>  $parameters
     */
    protected function artisanCommand(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    /**
     * Setup the test environment.
     */
    protected function setUp(): void
    {

        $this->beforeApplicationDestroyed(function () {
            // Artisan::call('view:clear');
        });

        parent::setUp();

        // The app runs as "local" here (see defineEnvironment), so the CSRF bypass
        // that Laravel enables for the "testing" environment does not apply.
        // Laravel 13 renamed the web-group CSRF middleware to PreventRequestForgery;
        // excluding both keeps the suite green on Laravel 12 and 13.
        // class_exists guard: PHPStan analyses one framework version at a time,
        // and PreventRequestForgery only exists on Laravel 13+.
        $excluded = [ValidateCsrfToken::class];

        if (class_exists(PreventRequestForgery::class)) {
            $excluded[] = PreventRequestForgery::class;
        }

        $this->withoutMiddleware($excluded);

        // Generating a module rewrites this file, so start every test from the published stub.
        $this->afterApplicationCreated(function () {
            copy(__DIR__.'/../stubs/publish/config/full-version/generator.stub', config_path('generator.php'));

            // Route generation appends to this file, so every test starts from an empty one.
            file_put_contents(base_path('routes/web.php'), "<?php

use Illuminate\Support\Facades\Route;
");
        });

        $this->modelFilesBeforeTest = $this->generatedModelFiles();
    }

    /**
     * Remove the model files the test generated.
     */
    protected function tearDown(): void
    {
        foreach (array_diff($this->generatedModelFiles(), $this->modelFilesBeforeTest) as $file) {
            @unlink($file);
        }

        foreach (glob(app_path('Models/*'), GLOB_ONLYDIR) ?: [] as $directory) {
            if ((glob($directory.'/*') ?: []) === []) {
                @rmdir($directory);
            }
        }

        $this->modelFilesBeforeTest = [];

        parent::tearDown();
    }

    /**
     * Every PHP file inside app/Models, including the ones in sub folders.
     *
     * @return array<int, string>
     */
    private function generatedModelFiles(): array
    {
        $root = app_path('Models');

        if (! is_dir($root)) {
            return [];
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->isFile() && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }

        return $files;
    }

    /**
     * Get package providers.
     *
     * @param  Application  $app
     * @return array<int, class-string<ServiceProvider>>
     */
    protected function getPackageProviders($app)
    {
        return [
            GeneratorServiceProvider::class,
            DataTablesServiceProvider::class,
        ];
    }

    /**
     * Define environment setup.
     *
     * @param  Application  $app
     * @return void
     */
    protected function defineEnvironment($app)
    {
        // The generator routes are guarded by the local environment middleware.
        $app['env'] = 'local';

        $app['config']->set('app.env', 'local');
        $app['config']->set('view.paths', [
            __DIR__.'/views',
            resource_path('views'),
        ]);

        $app['config']->set('app.key', 'base64:Hupx3yAySikrM2/edkZQNQHslgDWYfiBfCuSThJ5SK8=');

        $app['config']->set('database.default', 'testbench');
        $app['config']->set('database.connections.testbench', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('filesystems.disks.unit-downloads', [
            'driver' => 'local',
            'root' => __DIR__.'/fixtures',
        ]);
    }

    #[Test]
    public function it_has_generator_utils_test_class(): void
    {
        $this->assertTrue(class_exists(GeneratorUtilsTest::class));
    }

    #[Test]
    public function it_has_generator_command_test_class(): void
    {
        $this->assertTrue(class_exists(CommandTest::class));
    }

    #[Test]
    public function it_has_generator_test_class(): void
    {
        $this->assertTrue(class_exists(GeneratorTest::class));
    }

    #[Test]
    public function it_has_generator_helper_test_class(): void
    {
        $this->assertTrue(class_exists(HelperTest::class));
    }
}
