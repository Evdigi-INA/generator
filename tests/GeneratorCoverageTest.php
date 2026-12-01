<?php

namespace Tests;

use EvdigiIna\Generator\Generators\ExportExcelGenerator;
use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\PermissionGenerator;
use EvdigiIna\Generator\Generators\RequestGenerator;
use EvdigiIna\Generator\Generators\ResourceApiGenerator;
use EvdigiIna\Generator\Generators\SeederGenerator;
use EvdigiIna\Generator\Generators\TestGenerator;
use EvdigiIna\Generator\Generators\ViewComposerGenerator;
use EvdigiIna\Generator\Generators\Views\CreateViewGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

class GeneratorCoverageTest extends TestCase
{
    private string $permissionPath = '';

    private string $composerPath = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->permissionPath = config_path('permission.php');
        $this->composerPath = app_path('Providers/ViewComposerServiceProvider.php');
    }

    #[Test]
    public function it_appends_a_permission_group_to_the_config_file_once(): void
    {
        $original = $this->readOrNull($this->permissionPath);
        file_put_contents($this->permissionPath, "<?php\n\nreturn [\n    'permissions' => [\n        ['group' => 'existing', 'access' => []]\n    ],\n];\n");

        try {
            $generator = new PermissionGenerator;
            $generator->generate(['model' => 'permission-item', 'column_types' => []]);
            $generator->generate(['model' => 'permission-item', 'column_types' => []]);

            $contents = file_get_contents($this->permissionPath);
            $config = include $this->permissionPath;
            $plural = GeneratorUtils::pluralSnakeCase(string: 'permission-item');
            $singular = GeneratorUtils::singularSnakeCase(string: 'permission-items');

            $this->assertSame(1, substr_count($contents, "'group' => '".$plural."'"));
            $this->assertCount(2, $config['permissions']);
            $this->assertSame('existing', $config['permissions'][0]['group']);
            $this->assertSame($plural, $config['permissions'][1]['group']);
            $this->assertSame(
                [$singular.' view', $singular.' create', $singular.' edit', $singular.' delete'],
                $config['permissions'][1]['access']
            );
        } finally {
            $this->restoreFile($this->permissionPath, $original);
        }
    }

    #[Test]
    public function it_appends_a_permission_group_to_a_trailing_comma_crlf_config(): void
    {
        $original = $this->readOrNull($this->permissionPath);
        $eol = "\r\n";
        $config = '<?php'.$eol.$eol.'return ['.$eol
            ."    'permissions' => [".$eol
            .'        ['.$eol
            ."            'group' => 'existing',".$eol
            ."            'access' => [".$eol
            ."                'existing view',".$eol
            .'            ],'.$eol
            .'        ],'.$eol
            .'    ],'.$eol
            .'];'.$eol;

        file_put_contents($this->permissionPath, $config);

        try {
            (new PermissionGenerator)->generate(['model' => 'crlf-item', 'column_types' => []]);

            $contents = file_get_contents($this->permissionPath);
            $parsed = include $this->permissionPath;

            $this->assertStringContainsString("'group' => 'crlf-items'", $contents);
            $this->assertCount(2, $parsed['permissions']);
            $this->assertSame('crlf-items', $parsed['permissions'][1]['group']);
            $this->assertStringNotContainsString(",\r\n\r\n", $contents);
        } finally {
            $this->restoreFile($this->permissionPath, $original);
        }
    }

    #[Test]
    public function it_does_nothing_when_the_permission_config_is_missing(): void
    {
        $original = $this->readOrNull($this->permissionPath);
        @unlink($this->permissionPath);

        try {
            (new PermissionGenerator)->generate(['model' => 'missing-permission', 'column_types' => []]);

            $this->assertFileDoesNotExist($this->permissionPath);
        } finally {
            $this->restoreFile($this->permissionPath, $original);
        }
    }

    #[Test]
    public function it_composes_a_relation_once(): void
    {
        Schema::create('composer_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        GeneratorUtils::checkFolder(app_path('Providers'));
        $original = $this->readOrNull($this->composerPath);
        file_put_contents($this->composerPath, "<?php\n\nnamespace App\Providers;\n\nclass ViewComposerServiceProvider\n{\n\tpublic function boot(): void\n\t{\n\t}\n}\n");

        $request = [
            'model' => 'composer-item',
            'column_types' => ['string', 'foreignId'],
            'constrains' => [null, 'composer_category'],
            'fields' => ['name', 'composer_category_id'],
        ];

        try {
            (new ViewComposerGenerator)->generate($request);
            (new ViewComposerGenerator)->generate($request);

            $contents = file_get_contents($this->composerPath);

            $this->assertSame(1, substr_count($contents, "'composer-items.create'"));

            // The composer must land inside boot(), otherwise the provider does not parse.
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
            $this->assertStringContainsString("'composerCategories'", $contents);
            $this->assertStringContainsString('->get()', $contents);
        } finally {
            $this->restoreFile($this->composerPath, $original);
            Schema::dropIfExists('composer_categories');
        }
    }

    #[Test]
    public function it_skips_the_view_composer_when_the_provider_is_missing(): void
    {
        $original = $this->readOrNull($this->composerPath);
        @unlink($this->composerPath);

        try {
            (new ViewComposerGenerator)->generate([
                'model' => 'no-provider',
                'column_types' => ['foreignId'],
                'constrains' => ['user'],
                'fields' => ['user_id'],
            ]);

            $this->assertFileDoesNotExist($this->composerPath);
        } finally {
            $this->restoreFile($this->composerPath, $original);
        }
    }

    #[Test]
    public function it_generates_an_export_class(): void
    {
        $path = app_path('Exports/CoverageItemsExport.php');
        @unlink($path);

        try {
            (new ExportExcelGenerator)->generate([
                'model' => 'coverage-item',
                'fields' => ['name', 'created_at'],
                'column_types' => ['string', 'dateTime'],
                'input_types' => ['text', 'datetime'],
                'constrains' => [null, null],
                'generate_export' => 'on',
            ]);

            $contents = file_get_contents($path);

            $this->assertStringContainsString('class CoverageItemsExport', $contents);
            $this->assertStringContainsString("'Name'", $contents);
            $this->assertStringContainsString("format('Y-m-d H:i:s')", $contents);
            $this->assertStringContainsString('App\Models\CoverageItem', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_does_not_generate_an_export_without_the_flag(): void
    {
        $path = app_path('Exports/SkippedExport.php');
        @unlink($path);

        (new ExportExcelGenerator)->generate([
            'model' => 'skipped',
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'constrains' => [null],
        ]);

        $this->assertFileDoesNotExist($path);
    }

    #[Test]
    public function it_generates_api_resources(): void
    {
        request()->merge(['generate_variant' => 'api']);

        $resourcePath = app_path('Http/Resources/CoverageApis/CoverageApiResource.php');
        $collectionPath = app_path('Http/Resources/CoverageApis/CoverageApiCollection.php');

        try {
            (new ResourceApiGenerator)->generate(['model' => 'coverage-api', 'column_types' => []]);

            $this->assertFileExists($resourcePath);
            $this->assertFileExists($collectionPath);
            $this->assertStringContainsString('namespace App\Http\Resources\CoverageApis;', file_get_contents($resourcePath));
            $this->assertStringContainsString("'coverage-apis'", file_get_contents($collectionPath));
        } finally {
            @unlink($resourcePath);
            @unlink($collectionPath);
            @rmdir(app_path('Http/Resources/CoverageApis'));
            request()->merge(['generate_variant' => 'default']);
        }
    }

    #[Test]
    public function it_skips_api_resources_for_the_blade_variant(): void
    {
        request()->merge(['generate_variant' => 'default']);

        (new ResourceApiGenerator)->generate(['model' => 'skipped-ap', 'column_types' => []]);

        $this->assertDirectoryDoesNotExist(app_path('Http/Resources/SkippedAps'));
    }

    private function readOrNull(string $path): ?string
    {
        return file_exists($path) ? file_get_contents($path) : null;
    }

    private function restoreFile(string $path, ?string $original): void
    {
        if ($original === null) {
            @unlink($path);

            return;
        }

        file_put_contents($path, $original);
    }

    #[Test]
    public function it_resolves_a_related_model_inside_a_sub_folder(): void
    {
        Schema::create('sub_composer_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        GeneratorUtils::checkFolder(base_path('database/factories/Admin'));
        GeneratorUtils::checkFolder(app_path('Models/Admin'));
        $factoryPath = base_path('database/factories/Admin/SubComposerCategoryFactory.php');
        $modelPath = base_path('app/Models/Admin/SubComposerCategory.php');
        file_put_contents($factoryPath, "<?php

namespace Database\Factories\Admin;

use App\Models\Admin\SubComposerCategory;

class SubComposerCategoryFactory extends \Illuminate\Database\Eloquent\Factories\Factory
{
    public function definition(): array
    {
        return ['name' => 'x'];
    }
}
");
        file_put_contents($modelPath, "<?php

namespace App\Models\Admin;

class SubComposerCategory extends \Illuminate\Database\Eloquent\Model
{
    protected \$table = 'sub_composer_categories';
}
");

        $request = [
            'model' => 'SubComposerItem',
            'column_types' => ['string', 'foreignId'],
            'fields' => ['title', 'sub_composer_category_id'],
            'constrains' => [null, 'Admin/SubComposerCategory'],
            'input_types' => ['text', 'select'],
            'requireds' => ['yes', 'yes'],
            'uniques' => [null, null],
            'select_options' => [null, null],
            'generate_factory' => true,
        ];

        try {
            (new FactoryGenerator)->generate($request);
            (new ViewComposerGenerator)->generate($request);

            $factory = file_get_contents(base_path('database/factories/SubComposerItemFactory.php'));
            $this->assertStringContainsString("'sub_composer_category_id' => \App\Models\Admin\SubComposerCategory::factory()", $factory);

            $provider = file_get_contents(app_path('Providers/ViewComposerServiceProvider.php'));
            $this->assertStringContainsString('\App\Models\Admin\SubComposerCategory::select', $provider);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $provider, flags: TOKEN_PARSE);
        } finally {
            @unlink($factoryPath);
            @unlink($modelPath);
            @unlink(base_path('database/factories/SubComposerItemFactory.php'));
            @rmdir(base_path('database/factories/Admin'));
            copy(__DIR__.'/../stubs/publish/providers/full-version/ViewComposerServiceProvider.stub', app_path('Providers/ViewComposerServiceProvider.php'));
            Schema::dropIfExists('sub_composer_categories');
        }
    }

    #[Test]
    public function it_keeps_a_model_in_a_sub_folder_in_the_same_place(): void
    {
        $request = [
            'model' => 'Admin/SubUnit',
            'fields' => ['title'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
            'uniques' => [null],
            'select_options' => [null],
            'constrains' => [null],
            'min_lengths' => [null],
            'max_lengths' => [null],
            'generate_factory' => true,
            'generate_tests' => true,
            'generate_variant' => 'default',
        ];

        $requestFile = app_path('Http/Requests/Admin/SubUnits/StoreSubUnitRequest.php');
        $factoryFile = database_path('factories/Admin/SubUnitFactory.php');
        $testFile = base_path('tests/Feature/SubUnits/SubUnitTest.php');
        $viewFile = resource_path('views/admin/sub-units/create.blade.php');

        try {
            (new RequestGenerator)->generate($request);
            (new FactoryGenerator)->generate($request);
            (new TestGenerator)->generate($request);
            (new CreateViewGenerator)->generate($request);

            $this->assertStringContainsString('namespace App\Http\Requests\Admin\SubUnits;', file_get_contents($requestFile));
            $this->assertStringContainsString('namespace Database\Factories\Admin;', file_get_contents($factoryFile));
            $this->assertStringContainsString('use App\Models\Admin\SubUnit;', file_get_contents($factoryFile));
            $this->assertStringContainsString('use App\Models\Admin\SubUnit;', file_get_contents($testFile));
            $this->assertFileExists($viewFile);
        } finally {
            @unlink($requestFile);
            @rmdir(dirname($requestFile));
            @unlink($factoryFile);
            @rmdir(dirname($factoryFile));
            @unlink($testFile);
            @rmdir(dirname($testFile));
            @unlink($viewFile);
            @unlink(resource_path('views/admin/sub-units/include/form.blade.php'));
            @rmdir(resource_path('views/admin/sub-units/include'));
            @rmdir(dirname($viewFile));
        }
    }

    #[Test]
    public function it_places_the_seeder_next_to_the_model_folder(): void
    {
        $request = [
            'model' => 'Admin/SubLedger',
            'fields' => ['title'],
            'column_types' => ['string'],
            'requireds' => ['yes'],
            'generate_seeder' => true,
        ];

        $path = database_path('seeders/Admin/SubLedgerSeeder.php');

        try {
            (new SeederGenerator)->generate($request);

            $contents = file_get_contents($path);

            $this->assertStringContainsString('namespace Database\Seeders\Admin;', $contents);
            $this->assertStringContainsString('use App\Models\Admin\SubLedger;', $contents);
            // The record must be created once, not twice with the same values.
            $this->assertSame(1, substr_count($contents, 'SubLedger::create('));
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
        } finally {
            @unlink($path);
            @rmdir(dirname($path));
        }
    }
}
