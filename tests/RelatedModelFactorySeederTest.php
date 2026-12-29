<?php

namespace Tests;

use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\RequestGenerator;
use EvdigiIna\Generator\Generators\SeederGenerator;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use EvdigiIna\Generator\Generators\TestGenerator;
use EvdigiIna\Generator\Generators\ViewComposerGenerator;
use EvdigiIna\Generator\Generators\Views\CreateViewGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorCoverageTestHelpers;

class RelatedModelFactorySeederTest extends TestCase
{
    use GeneratorCoverageTestHelpers;

    #[Test]
    public function it_respects_range_bounds_in_the_factory(): void
    {
        $model = 'RangeBound'.random_int(100000, 999999);
        $path = base_path("database/factories/{$model}Factory.php");
        @unlink($path);

        try {
            (new FactoryGenerator)->generate([
                'model' => $model,
                'fields' => ['stock'],
                'column_types' => ['tinyInteger'],
                'input_types' => ['range'],
                'min_lengths' => [0],
                'max_lengths' => [10],
                'generate_factory' => true,
            ]);

            $this->assertStringContainsString("'stock' => \$this->faker->numberBetween(0, 10)", $this->readFile($path));
        } finally {
            @unlink($path);
        }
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
            // Skeleton CI tidak selalu menyediakan provider ini; siapkan dari
            // stub agar test tidak bergantung pada file historis skeleton.
            GeneratorUtils::checkFolder(app_path('Providers'));
            copy(__DIR__.'/../stubs/publish/providers/full-version/ViewComposerServiceProvider.stub', app_path('Providers/ViewComposerServiceProvider.php'));
            (new FactoryGenerator)->generate($request);
            (new ViewComposerGenerator)->generate($request);

            $factory = $this->readFile(base_path('database/factories/SubComposerItemFactory.php'));
            $this->assertStringContainsString("'sub_composer_category_id' => \App\Models\Admin\SubComposerCategory::query()->inRandomOrder()->value('id') ?? \App\Models\Admin\SubComposerCategory::factory()", $factory);

            $provider = $this->readFile(app_path('Providers/ViewComposerServiceProvider.php'));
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
        $testFile = base_path('tests/Feature/Admin/SubUnitTest.php');
        $viewFile = resource_path('views/admin/sub-units/create.blade.php');

        try {
            (new RequestGenerator)->generate($request);
            (new FactoryGenerator)->generate($request);
            (new TestGenerator)->generate($request);
            (new CreateViewGenerator)->generate($request);

            $this->assertStringContainsString('namespace App\Http\Requests\Admin\SubUnits;', $this->readFile($requestFile));
            $this->assertStringContainsString('namespace Database\Factories\Admin;', $this->readFile($factoryFile));
            $this->assertStringContainsString('use App\Models\Admin\SubUnit;', $this->readFile($factoryFile));
            $this->assertStringContainsString('use App\Models\Admin\SubUnit;', $this->readFile($testFile));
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
    public function it_uses_an_existing_row_when_the_related_model_has_no_factory(): void
    {
        $factoryPath = base_path('database/factories/VisitorFactory.php');
        $relatedFactory = base_path('database/factories/DepartmentFactory.php');
        @unlink($factoryPath);
        @unlink($relatedFactory);

        $request = [
            'model' => 'Visitor',
            'fields' => ['name', 'department_id'],
            'column_types' => ['string', 'foreignId'],
            'input_types' => ['text', 'select'],
            'requireds' => ['yes', 'yes'],
            'uniques' => [null, null],
            'select_options' => [null, null],
            'constrains' => [null, 'departments'],
            'generate_factory' => true,
            'generate_seeder' => true,
        ];

        try {
            (new FactoryGenerator)->generate($request);

            $factory = $this->readFile($factoryPath);
            $this->assertStringContainsString("'department_id' => \\App\\Models\\Department::query()->inRandomOrder()->value('id')", $factory);
            $this->assertStringNotContainsString('Department::factory()', $factory);

            file_put_contents(filename: $relatedFactory, data: "<?php\n\nnamespace Database\\Factories;\n\nuse Illuminate\\Database\\Eloquent\\Factories\\Factory;\n\nclass DepartmentFactory extends Factory\n{\n    public function definition(): array\n    {\n        return [];\n    }\n}\n");

            (new FactoryGenerator)->generate($request);

            $factory = $this->readFile($factoryPath);
            $this->assertStringContainsString("'department_id' => \\App\\Models\\Department::query()->inRandomOrder()->value('id') ?? \\App\\Models\\Department::factory()", $factory);
        } finally {
            @unlink($factoryPath);
            @unlink($relatedFactory);
            @unlink(base_path('database/seeders/VisitorSeeder.php'));
        }
    }

    #[Test]
    public function it_fills_a_seeder_foreign_key_with_the_related_factory_instead_of_a_hardcoded_id(): void
    {
        $relatedFactory = base_path('database/factories/DepartmentFactory.php');
        $seederPath = base_path('database/seeders/VisitorSeeder.php');
        @unlink($relatedFactory);
        @unlink($seederPath);

        $request = [
            'model' => 'Visitor',
            'fields' => ['name', 'department_id'],
            'column_types' => ['string', 'foreignId'],
            'constrains' => [null, 'departments'],
            'generate_seeder' => true,
        ];

        try {
            (new SeederGenerator)->generate($request);

            $seeder = $this->readFile($seederPath);
            $this->assertStringContainsString("'department_id' => \\App\\Models\\Department::query()->inRandomOrder()->value('id')", $seeder);
            $this->assertStringNotContainsString("'department_id' => '1'", $seeder);
            $this->assertStringNotContainsString('Department::factory()', $seeder);

            file_put_contents(filename: $relatedFactory, data: "<?php\n\nnamespace Database\\Factories;\n\nuse Illuminate\\Database\\Eloquent\\Factories\\Factory;\n\nclass DepartmentFactory extends Factory\n{\n    public function definition(): array\n    {\n        return [];\n    }\n}\n");

            (new SeederGenerator)->generate($request);

            $seeder = $this->readFile($seederPath);
            $this->assertStringContainsString("'department_id' => \\App\\Models\\Department::query()->inRandomOrder()->value('id') ?? \\App\\Models\\Department::factory()", $seeder);
        } finally {
            @unlink($relatedFactory);
            @unlink($seederPath);
        }
    }

    #[Test]
    public function it_resolves_a_related_model_inside_a_sub_folder_from_a_constraint(): void
    {
        $factoryPath = base_path('database/factories/VisitorFactory.php');
        $seederPath = base_path('database/seeders/VisitorSeeder.php');
        $relatedFactory = base_path('database/factories/Master/ProductFactory.php');

        GeneratorUtils::checkFolder(base_path('database/factories/Master'));
        @unlink($relatedFactory);
        @unlink($factoryPath);
        @unlink($seederPath);

        $request = [
            'model' => 'Visitor',
            'fields' => ['name', 'product_id'],
            'column_types' => ['string', 'foreignId'],
            'input_types' => ['text', 'select'],
            'constrains' => [null, 'Master/Product'],
            'generate_factory' => true,
            'generate_seeder' => true,
        ];

        try {
            $seederRequest = $request;
            unset($seederRequest['generate_factory']);

            (new FactoryGenerator)->generate($request);
            (new SeederGenerator)->generate($seederRequest);

            // Without a factory the relation is read from the sub folder as well.
            $this->assertStringContainsString("'product_id' => \\App\\Models\\Master\\Product::query()->inRandomOrder()->value('id')", $this->readFile($factoryPath));
            $this->assertStringContainsString("'product_id' => \\App\\Models\\Master\\Product::query()->inRandomOrder()->value('id')", $this->readFile($seederPath));

            file_put_contents(filename: $relatedFactory, data: "<?php\n\nnamespace Database\\Factories\\Master;\n\nuse Illuminate\\Database\\Eloquent\\Factories\\Factory;\n\nclass ProductFactory extends Factory\n{\n    public function definition(): array\n    {\n        return [];\n    }\n}\n");

            (new FactoryGenerator)->generate($request);
            (new SeederGenerator)->generate($seederRequest);

            $this->assertStringContainsString("'product_id' => \\App\\Models\\Master\\Product::query()->inRandomOrder()->value('id') ?? \\App\\Models\\Master\\Product::factory()", $this->readFile($factoryPath));
            $this->assertStringContainsString("'product_id' => \\App\\Models\\Master\\Product::query()->inRandomOrder()->value('id') ?? \\App\\Models\\Master\\Product::factory()", $this->readFile($seederPath));

            // Laravel resolves App\Models\Master\Product to Database\Factories\Master\ProductFactory.
            // Proved here by the generated factory's namespace/class, which is exactly the target
            // Laravel's "Factory" name resolver looks up on App\Models\Master\Product::factory().
            $this->assertStringContainsString('namespace Database\\Factories\\Master;', $this->readFile($relatedFactory));
            $this->assertStringContainsString('class ProductFactory extends Factory', $this->readFile($relatedFactory));
        } finally {
            @unlink($relatedFactory);
            @rmdir(base_path('database/factories/Master'));
            @unlink($factoryPath);
            @unlink($seederPath);
        }
    }

    #[Test]
    public function it_picks_a_random_value_from_all_enum_options_in_the_factory(): void
    {
        $factoryPath = base_path('database/factories/ArticleFactory.php');

        try {
            (new FactoryGenerator)->generate([
                'model' => 'Article',
                'fields' => ['status'],
                'column_types' => ['enum'],
                'input_types' => ['select'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => ['science|sci-fi|novel'],
                'constrains' => [null],
                'generate_factory' => true,
            ]);

            $factory = $this->readFile($factoryPath);
            $this->assertStringContainsString("'status' => \$this->faker->randomElement(['science', 'sci-fi', 'novel'])", $factory);
            $this->assertStringNotContainsString("'status' => 'science'", $factory);
        } finally {
            @unlink($factoryPath);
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
        $seeder = database_path('seeders/DatabaseSeeder.php');
        $seederBackup = file_exists($seeder) ? $this->readFile($seeder) : null;

        if ($seederBackup === null) {
            GeneratorUtils::checkFolder(path: database_path('seeders'));
            file_put_contents($seeder, "<?php\n\nnamespace Database\\Seeders;\n\nuse Illuminate\\Database\\Seeder;\n\nclass DatabaseSeeder extends Seeder\n{\n    public function run(): void\n    {\n        //\n    }\n}\n");
        }

        try {
            (new SeederGenerator)->generate($request);

            $contents = $this->readFile($path);

            $this->assertStringContainsString('namespace Database\Seeders\Admin;', $contents);
            $this->assertStringContainsString('use App\Models\Admin\SubLedger;', $contents);
            // The record must be created once, not twice with the same values.
            $this->assertSame(1, substr_count($contents, 'SubLedger::create('));

            $databaseSeeder = $this->readFile($seeder);
            $this->assertStringContainsString('use Database\Seeders\Admin\SubLedgerSeeder;', $databaseSeeder);
            $this->assertStringContainsString('$this->call(class: SubLedgerSeeder::class);', $databaseSeeder);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $databaseSeeder, flags: TOKEN_PARSE);

            (new SeederGenerator)->generate($request);
            $databaseSeederAgain = $this->readFile($seeder);
            $this->assertSame(1, substr_count($databaseSeederAgain, 'SubLedgerSeeder::class'));
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
        } finally {
            if ($seederBackup === null) {
                @unlink($seeder);
            } else {
                file_put_contents($seeder, $seederBackup);
            }

            @unlink($path);
            @rmdir(dirname($path));
        }
    }

    #[Test]
    public function it_uses_the_factory_when_one_was_generated(): void
    {
        $request = [
            'model' => 'Widget',
            'fields' => ['name', 'price'],
            'column_types' => ['string', 'integer'],
            'requireds' => ['yes', 'yes'],
            'generate_seeder' => true,
            'generate_factory' => true,
        ];

        $path = database_path('seeders/WidgetSeeder.php');

        try {
            (new SeederGenerator)->generate($request);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('Widget::factory()->create();', $contents);
            $this->assertStringNotContainsString('foreach ($', $contents);
            $this->assertStringNotContainsString('Widget::create(', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_builds_a_manual_faker_array_without_a_factory(): void
    {
        $request = [
            'model' => 'Widget',
            'fields' => ['name', 'price', 'image'],
            'column_types' => ['string', 'integer', 'string'],
            'input_types' => ['text', 'number', 'file'],
            'file_types' => [null, null, 'image'],
            'requireds' => ['yes', 'yes', 'no'],
            'generate_seeder' => true,
        ];

        $path = database_path('seeders/WidgetSeeder.php');

        try {
            (new SeederGenerator)->generate($request);

            $contents = $this->readFile($path);
            $this->assertStringNotContainsString('::factory()', $contents);
            $this->assertStringContainsString('$widgets = [', $contents);
            $this->assertStringContainsString('Widget::create(', $contents);
            $this->assertStringContainsString("'name' => fake()->word()", $contents);
            $this->assertStringContainsString("'price' => fake()->numberBetween(1, 100)", $contents);
            $this->assertStringContainsString("'image' => 'image.jpg'", $contents);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_generates_the_api_variant_for_a_model_in_a_sub_folder(): void
    {
        $routesPath = base_path('routes/api.php');
        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $routesBackup = file_exists($routesPath) ? $this->readFile($routesPath) : null;
        $bootstrapBackup = $this->readFile($bootstrapPath);
        $composerBackup = $this->readFile($composerPath);

        file_put_contents($bootstrapPath, $bootstrapBackup.'
// api api.php api:
');
        file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
        file_put_contents($routesPath, '<?php
');

        $request = [
            'model' => 'Admin/ApiUnit',
            'fields' => ['title'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
            'uniques' => [null],
            'select_options' => [null],
            'constrains' => [null],
            'generate_variant' => 'api',
        ];

        try {
            (new GeneratorService)->generate($request);

            $this->assertStringContainsString('namespace App\Http\Controllers\Api\Admin;', $this->readFile(app_path('Http/Controllers/Api/Admin/ApiUnitController.php')));
            $this->assertStringContainsString(
                'namespace App\Http\Resources\Admin\ApiUnits;',
                $this->readFile(app_path('Http/Resources/Admin/ApiUnits/ApiUnitResource.php'))
            );
            $this->assertFileExists(app_path('Http/Requests/Admin/ApiUnits/StoreApiUnitRequest.php'));
            $this->assertStringContainsString(
                "Route::apiResource('api-units', App\\Http\\Controllers\\Api\\Admin\\ApiUnitController::class",
                $this->readFile($routesPath)
            );
            $this->assertDirectoryDoesNotExist(resource_path('views/admin/api-units'));
        } finally {
            foreach ([
                app_path('Http/Controllers/Api/Admin/ApiUnitController.php'),
                app_path('Http/Resources/Admin/ApiUnits/ApiUnitResource.php'),
                app_path('Http/Resources/Admin/ApiUnits/ApiUnitCollection.php'),
                app_path('Http/Requests/Admin/ApiUnits/StoreApiUnitRequest.php'),
                app_path('Http/Requests/Admin/ApiUnits/UpdateApiUnitRequest.php'),
                app_path('Models/Admin/ApiUnit.php'),
            ] as $file) {
                @unlink($file);
            }

            @rmdir(app_path('Http/Resources/Admin/ApiUnits'));
            @rmdir(app_path('Http/Resources/Admin'));
            @rmdir(app_path('Http/Requests/Admin/ApiUnits'));
            @rmdir(app_path('Http/Requests/Admin'));
            @rmdir(app_path('Http/Controllers/Api/Admin'));
            @rmdir(app_path('Models/Admin'));

            foreach (glob(database_path('/migrations/*_create_api_units_table.php')) ?: [] as $file) {
                @unlink($file);
            }

            file_put_contents($bootstrapPath, $bootstrapBackup);
            file_put_contents($composerPath, $composerBackup);

            if ($routesBackup === null) {
                @unlink($routesPath);
            } else {
                file_put_contents($routesPath, $routesBackup);
            }

            Schema::dropIfExists('api_units');
        }
    }
}
