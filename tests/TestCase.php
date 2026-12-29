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
     * Generated Blade dirs present before the test, so tearDown() removes
     * only the dirs this test's generate runs created.
     *
     * @var array<int, string>
     */
    private array $viewDirsBeforeTest = [];

    /**
     * Manifests present before the test, so tearDown() honors only the
     * manifests this test's generate runs left behind.
     *
     * @var array<int, string>
     */
    private array $manifestsBeforeTest = [];

    /**
     * Contents of owned shared files before the test (null = did not
     * exist). Restored in tearDown() because generators rewrite them in
     * place and the file-diff cannot see in-place edits.
     *
     * @var array<string, string|null>
     */
    private array $sharedFilesBeforeTest = [];

    /**
     * Whether the lazy suite snapshot was taken. The snapshot itself is
     * tiny (manifest list + owned shared-file contents); historical
     * leftovers are handled by purgeStampedFiles(), which does not depend
     * on a before/after diff.
     */
    private static bool $suiteSnapshotTaken = false;

    /**
     * Contents of every owned shared file before the whole suite ran
     * (null = did not exist). tearDownAfterClass restores them, so a run
     * that is interrupted (Ctrl+C, fatal, OOM, CI timeout) still leaves the
     * skeleton's shared files exactly as they were.
     *
     * @var array<string, string|null>|null
     */
    private static ?array $sharedFilesBeforeSuite = null;

    /**
     * Manifests (*.json) present before the suite ran. tearDownAfterClass
     * honors every new manifest, so create/delete is driven by each
     * generate run's own file list even when the per-test diff baseline
     * was lost to an interruption.
     *
     * @var array<int, string>
     */
    private static array $manifestsBeforeSuite = [];

    const SIDEBAR_BACKUP_KEY = 'generator-test-sidebar-backup';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
    }

    public static function tearDownAfterClass(): void
    {
        // Runs once per test CLASS (PHPUnit semantics): each class purges
        // what its own tests left behind, plus any historical stamped
        // files from runs that predated cleanup. Manifests are honored
        // with a sha256 guard, so developer-edited files are never touched.
        try {
            self::deleteOwnManifests(self::$manifestsBeforeSuite);
        } catch (\Throwable) {
            // Best effort: cleanup must never fail the suite.
        }
        self::$manifestsBeforeSuite = [];

        try {
            self::purgeStampedFiles();
        } catch (\Throwable) {
            // Best effort: cleanup must never fail the suite.
        }

        if (self::$suiteSnapshotTaken) {
            self::$suiteSnapshotTaken = false;

            // Shared files are rewritten in place (not created), so the
            // file-diff above cannot see them; put back the pre-suite copy.
            if (self::$sharedFilesBeforeSuite !== null) {
                try {
                    self::restoreOwnedSharedFiles(self::$sharedFilesBeforeSuite);
                } catch (\Throwable) {
                    // Best effort: cleanup must never fail the suite.
                }
                self::$sharedFilesBeforeSuite = null;
            }

            try {
                self::pruneGeneratedEmptyDirs();
            } catch (\Throwable) {
                // Best effort: cleanup must never fail the suite.
            }
        }

        // Per-class sidebar backup must not leak into the next class.
        unset($GLOBALS[self::SIDEBAR_BACKUP_KEY]);

        parent::tearDownAfterClass();
    }

    /**
     * Snapshot the skeleton once for the whole suite (lazy, because
     * base_path() is not available in setUpBeforeClass). Only the tiny
     * manifest dir is snapshotted: it records which manifests predated the
     * suite so teardown honors exactly the new ones. Full-tree scans are
     * deliberately avoided here; historical leftovers are handled by
     * purgeStampedFiles(), which keys off the generator stamp instead of
     * a before/after diff.
     */
    protected function ensureSuiteSnapshot(): void
    {
        if (! self::$suiteSnapshotTaken) {
            self::$manifestsBeforeSuite = self::snapshotManifests();
            self::$sharedFilesBeforeSuite = self::snapshotOwnedSharedFiles();
            self::$suiteSnapshotTaken = true;
        }
    }

    /**
     * Directories (relative to the app skeleton) that the generator writes
     * into. purgeStampedFiles() and pruneGeneratedEmptyDirs() walk these
     * once per class in tearDownAfterClass; the per-test path never walks
     * them (manifest-only snapshots + shallow model/view globs instead).
     *
     * `storage/app/generator-manifests` is the source of truth for what a
     * run created (absolute paths + sha256), so TestCase deletes exactly
     * those files on teardown; the stamp purge below is the safety net
     * for anything that slipped past the manifest (interrupted runs,
     * generators that do not report their files).
     *
     * @return array<int, string>
     */
    private static function generatedFileRoots(): array
    {
        return [
            'app/Models',
            'app/Http/Controllers',
            'app/Http/Requests',
            'app/Http/Resources',
            'app/Exports',
            'app/Imports',
            'app/Enums',
            'app/Providers',
            'database/migrations',
            'database/seeders',
            'database/factories',
            'resources/views',
            'tests/Feature',
            'storage/app/generator-manifests',
            'storage/app',
        ];
    }

    /**
     * Manifests (*.json) currently in the skeleton's manifest dir.
     *
     * @return array<int, string>
     */
    private static function snapshotManifests(): array
    {
        $dir = function_exists('base_path')
            ? base_path('storage/app/generator-manifests')
            : null;

        if ($dir === null || ! is_dir($dir)) {
            return [];
        }

        $files = glob($dir.'/*.json') ?: [];
        sort($files);

        return $files;
    }

    /**
     * Delete every file the generator stamped, in every generated-file
     * root, regardless of snapshots. The stamp (`Generated by
     * evdigi/generator`) is written by GeneratorUtils::replaceStub() for
     * all PHP files the generator creates, so this also catches historical
     * leftovers from runs that predated cleanup. Files a developer edited
     * after generation lose the exact stamp line intent only if they kept
     * it; edited-and-kept-stamp files are still generator output, so they
     * go too. Non-PHP outputs without a stamp (Blade views, presets) are
     * covered by the manifest + snapshot-diff paths instead.
     */
    private static function purgeStampedFiles(): void
    {
        if (! function_exists('base_path')) {
            return;
        }

        foreach (self::generatedFileRoots() as $root) {
            $base = base_path($root);
            if (! is_dir($base)) {
                continue;
            }

            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS)
            );

            foreach ($iterator as $file) {
                if (! $file instanceof \SplFileInfo || ! $file->isFile()) {
                    continue;
                }

                if ($file->getExtension() !== 'php') {
                    continue;
                }

                $handle = @fopen($file->getPathname(), 'r');
                if ($handle === false) {
                    continue;
                }
                $head = (string) fread($handle, 8192);
                fclose($handle);

                if (str_contains($head, 'Generated by evdigi/generator')) {
                    @unlink($file->getPathname());
                }
            }

            self::pruneEmptyDirs($base);
        }
    }

    /**
     * Prune empty directories under every generated-file root (models
     * subfolders, view dirs, Api dirs, ...). Runs after file deletion so
     * the next test starts from a clean tree.
     */
    private static function pruneGeneratedEmptyDirs(): void
    {
        foreach (self::generatedFileRoots() as $root) {
            if (! function_exists('base_path')) {
                return;
            }
            self::pruneEmptyDirs(base_path($root));
        }
    }

    private static function pruneEmptyDirs(string $base): void
    {
        if (! is_dir($base)) {
            return;
        }

        foreach (glob($base.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            self::pruneEmptyDirs($dir);
            if ((glob($dir.'/*') ?: []) === []) {
                @rmdir($dir);
            }
        }
    }

    /**
     * Paths TestCase owns and must put back exactly the way they were:
     * files the generators rewrite in place instead of creating.
     * A test that edits one of these directly (permission matrix,
     * view-composer, bootstrap/api-route fixtures) already restores it
     * in its own finally block; this map is the safety net for runs that
     * crashed or forgot.
     *
     * @return array<int, string>
     */
    private static function ownedSharedFiles(): array
    {
        return [
            'config/generator.php',
            'config/permission.php',
            'routes/web.php',
            'routes/api.php',
            'database/seeders/DatabaseSeeder.php',
            'app/Providers/ViewComposerServiceProvider.php',
            'bootstrap/app.php',
            'composer.json',
        ];
    }

    /**
     * Remember the before-state of every owned shared file once per test
     * (null = did not exist, so teardown must delete instead of rewrite).
     *
     * @return array<string, string|null>
     */
    private static function snapshotOwnedSharedFiles(): array
    {
        $snapshot = [];

        foreach (self::ownedSharedFiles() as $relative) {
            $absolute = function_exists('base_path')
                ? base_path($relative)
                : null;
            $contents = $absolute !== null && is_file($absolute)
                ? file_get_contents($absolute)
                : false;
            $snapshot[$relative] = $contents === false ? null : $contents;
        }

        return $snapshot;
    }

    /**
     * @param  array<string, string|null>  $snapshot
     */
    private static function restoreOwnedSharedFiles(array $snapshot): void
    {
        if (! function_exists('base_path')) {
            return;
        }

        foreach ($snapshot as $relative => $contents) {
            $absolute = base_path($relative);

            if ($contents === null) {
                @unlink($absolute);

                continue;
            }

            file_put_contents($absolute, $contents);
        }
    }

    /**
     * Delete exactly what one generate run created, using its own manifest:
     * absolute paths + sha256 snapshots, so only unmodified generated
     * files go. Modified files (the developer typed into them) are kept,
     * and empty parent dirs are pruned.
     */
    private static function deleteManifestFiles(string $manifestPath): void
    {
        $decoded = json_decode((string) file_get_contents($manifestPath), true);

        if (! is_array($decoded)) {
            return;
        }

        $entries = $decoded['files'] ?? [];

        if (! is_array($entries)) {
            return;
        }

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $path = (string) ($entry['path'] ?? '');

            if ($path === '' || ! is_file($path)) {
                continue;
            }

            $current = hash_file('sha256', $path);

            if ($current !== ($entry['sha256'] ?? null)) {
                continue;
            }

            @unlink($path);
            self::pruneEmptyDirs(dirname($path));
        }

        @unlink($manifestPath);
    }

    /**
     * Remove every generator manifest this test left behind, deleting only
     * the unmodified files each manifest lists. Runs after the diff-based
     * cleanup, so manifests from an interrupted run (no diff baseline) are
     * still honored.
     *
     * @param  array<int, string>  $before
     */
    private static function deleteOwnManifests(array $before): void
    {
        if (! function_exists('base_path')) {
            return;
        }

        $dir = base_path('storage/app/generator-manifests');

        if (! is_dir($dir)) {
            return;
        }

        foreach (glob($dir.'/*.json') ?: [] as $manifestPath) {
            if (in_array($manifestPath, $before, true)) {
                continue;
            }

            self::deleteManifestFiles($manifestPath);
        }
    }

    private function backupSidebarAndRoutes(): void
    {
        $sidebarPath = resource_path('views/layouts/sidebar.blade.php');
        if (file_exists($sidebarPath)) {
            $GLOBALS[self::SIDEBAR_BACKUP_KEY] = [
                'sidebar' => (string) file_get_contents($sidebarPath),
            ];
        } else {
            $GLOBALS[self::SIDEBAR_BACKUP_KEY] = ['sidebar' => null];
        }
    }

    private function restoreSidebarAndRoutes(): void
    {
        $backup = $GLOBALS[self::SIDEBAR_BACKUP_KEY] ?? null;
        if ($backup === null) {
            return;
        }

        $sidebarPath = resource_path('views/layouts/sidebar.blade.php');
        if ($backup['sidebar'] === null) {
            @unlink($sidebarPath);
        } else {
            file_put_contents($sidebarPath, $backup['sidebar']);
        }

        unset($GLOBALS[self::SIDEBAR_BACKUP_KEY]);
    }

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
        $this->viewDirsBeforeTest = $this->generatedViewDirs();
        $this->manifestsBeforeTest = self::snapshotManifests();
        $this->sharedFilesBeforeTest = self::snapshotOwnedSharedFiles();
        $this->ensureSuiteSnapshot();
        $this->backupSidebarAndRoutes();
    }

    /**
     * Remove everything the test generated: own manifests first (exact file
     * lists with sha256 guard, skipped when the developer edited them),
     * then the shallow model/view globs, then shared-file restore. Order
     * matters: new tests asserting on generated files run before teardown.
     *
     * Per-test work stays cheap on purpose: only the tiny manifest dir is
     * snapshotted per test (glob of ~3k small JSON files, ~0.1s), plus two
     * shallow globs (app/Models/*.php, resources/views/*). The full-tree
     * scan lives in tearDownAfterClass (once per class) and
     * purgeStampedFiles only reads the first 8KB of PHP files.
     */
    protected function tearDown(): void
    {
        $this->restoreSidebarAndRoutes();
        self::restoreOwnedSharedFiles($this->sharedFilesBeforeTest);
        $this->sharedFilesBeforeTest = [];
        self::deleteOwnManifests($this->manifestsBeforeTest);
        $this->manifestsBeforeTest = [];

        // Pruning walks only the Models tree per test (small). The full
        // prune over every generated root happens once per class in
        // tearDownAfterClass, where a full-tree scan is affordable.
        foreach (array_diff($this->generatedModelFiles(), $this->modelFilesBeforeTest) as $file) {
            @unlink($file);
        }

        foreach (glob(app_path('Models/*'), GLOB_ONLYDIR) ?: [] as $directory) {
            if ((glob($directory.'/*.php') ?: []) === []) {
                @rmdir($directory);
            }
        }

        // Generated Blade dirs (<kebab-plural>/) live directly under
        // resources/views; remove only what this test created. The
        // skeleton's own views (layouts/, components/, welcome.blade.php)
        // are never matched by generatedViewDirs().
        foreach (array_diff($this->generatedViewDirs(), $this->viewDirsBeforeTest) as $dir) {
            self::deleteDirectory($dir);
        }

        $this->modelFilesBeforeTest = [];
        $this->viewDirsBeforeTest = [];

        parent::tearDown();
    }

    /**
     * Every PHP file directly inside app/Models. The generator writes
     * models flat into this dir (GeneratorUtils::getModelLocation() only
     * prefixes a sub-namespace for nested paths, which tests rarely use),
     * so a shallow glob keeps per-test teardown O(files-this-run) instead
     * of walking the whole skeleton.
     *
     * @return array<int, string>
     */
    private function generatedModelFiles(): array
    {
        $root = app_path('Models');

        if (! is_dir($root)) {
            return [];
        }

        $files = array_values(array_filter(
            glob($root.'/*.php') ?: [],
            'is_file'
        ));
        sort($files);

        return $files;
    }

    /**
     * Generated Blade dirs: kebab-case dirs directly under
     * resources/views, excluding the skeleton's own entries (layouts/,
     * components/, *.blade.php files). The generator writes one dir per
     * module (resource_path('views/<kebab-plural>')), so a shallow glob
     * keeps per-test teardown cheap. Nested paths (Admin/...) appear as
     * lowercased first segments and are matched the same way.
     *
     * @return array<int, string>
     */
    private function generatedViewDirs(): array
    {
        $root = resource_path('views');

        if (! is_dir($root)) {
            return [];
        }

        $keep = ['layouts', 'components'];
        $dirs = [];

        foreach (glob($root.'/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (in_array(basename($dir), $keep, true)) {
                continue;
            }
            $dirs[] = $dir;
        }
        sort($dirs);

        return $dirs;
    }

    /**
     * Recursively delete a directory created by a generate run.
     */
    private static function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isDir()) {
                @rmdir($file->getPathname());
            } else {
                @unlink($file->getPathname());
            }
        }

        @rmdir($dir);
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

        // Keep the skeleton's compiled-view and cache dirs out of the way:
        // compiled Blade + framework cache otherwise accumulate per run.
        $app['config']->set('view.compiled', sys_get_temp_dir().'/generator-test-views-'.getmypid());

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
        $this->assertTrue(class_exists(GeneratorPageAndValidationTest::class));
    }

    #[Test]
    public function it_has_generator_helper_test_class(): void
    {
        $this->assertTrue(class_exists(HelperTest::class));
    }
}
