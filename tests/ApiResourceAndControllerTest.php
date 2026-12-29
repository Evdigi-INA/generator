<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\ControllerGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\ModelGenerator;
use EvdigiIna\Generator\Generators\ResourceApiGenerator;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorCoverageTestHelpers;

class ApiResourceAndControllerTest extends TestCase
{
    use GeneratorCoverageTestHelpers;

    #[Test]
    public function it_generates_a_parseable_api_index_with_relations_and_search(): void
    {
        // Regression: apiQuery for relations ended in `->` and the API stubs
        // placed `latest()` without `->`, producing `->->when(...)...))latest()`
        // (ParseError) whenever foreign keys + searchable columns were present.
        request()->merge(['generate_variant' => 'api']);

        $path = app_path('Http/Controllers/Api/ApiParseCheckController.php');

        try {
            (new ControllerGenerator)->generate([
                'model' => 'ApiParseCheck',
                'generate_variant' => 'api',
                'fields' => ['title', 'user_id'],
                'column_types' => ['string', 'foreignId'],
                'input_types' => ['text', 'select'],
                'requireds' => ['yes', 'no'],
                'select_options' => [null, null],
                'constrains' => [null, 'User'],
                'foreign_ids' => [null, null],
                'on_update_foreign' => [null, null],
                'on_delete_foreign' => [null, null],
                'indexes' => [null, null],
                'min_lengths' => [null, null],
                'max_lengths' => [null, null],
                'mimes' => [null, null],
                'files_sizes' => [null, null],
                'file_types' => [null, null],
                'steps' => [null, null],
                'default_values' => [null, null],
            ]);

            $controller = $this->readFile($path);

            $this->assertStringContainsString("->when(request('search')", $controller);
            $this->assertStringContainsString('->latest()->paginate', $controller);
            $this->assertStringNotContainsString('->->', $controller);

            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $controller, flags: TOKEN_PARSE);
        } finally {
            @unlink($path);
            request()->merge(['generate_variant' => 'default']);
        }
    }

    #[Test]
    public function it_converts_only_date_month_columns_to_a_full_date_in_the_controller(): void
    {
        $model = 'MonthConvert'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralPascalCase(string: $model);
        $path = app_path("Http/Controllers/{$model}Controller.php");
        @unlink($path);

        try {
            (new ControllerGenerator)->generate([
                'model' => $model,
                'fields' => ['label', 'month_note', 'born'],
                'column_types' => ['char', 'string', 'date'],
                'input_types' => ['month', 'month', 'month'],
                'requireds' => ['no', 'no', 'no'],
                'generate_type' => GeneratorType::ALL->value,
                'generate_variant' => GeneratorVariant::DEFAULT->value,
            ]);

            $controller = $this->readFile($path);

            $this->assertStringNotContainsString("\$validated['label']", $controller);
            $this->assertStringNotContainsString("\$validated['month_note']", $controller);
            $this->assertStringContainsString("\$validated['born']", $controller);
            $this->assertStringContainsString('toDateTimeString', $controller);
        } finally {
            @unlink($path);
            @unlink(app_path("Http/Requests/{$plural}/Store{$model}Request.php"));
            @unlink(app_path("Http/Requests/{$plural}/Update{$model}Request.php"));
            @rmdir(app_path("Http/Requests/{$plural}"));
        }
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
            $this->assertStringContainsString('namespace App\Http\Resources\CoverageApis;', $this->readFile($resourcePath));
            $this->assertStringContainsString("'coverage-apis'", $this->readFile($collectionPath));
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

    #[Test]
    public function it_references_the_model_image_constants_from_the_controller(): void
    {
        $request = [
            'model' => 'Widget',
            'fields' => ['name', 'image'],
            'column_types' => ['string', 'string'],
            'input_types' => ['text', 'file'],
            'requireds' => ['yes', 'yes'],
            'file_types' => [null, 'image'],
            'files_sizes' => [null, '1024'],
            'generate_seeder' => false,
        ];

        $controllerPath = app_path('Http/Controllers/WidgetController.php');
        $modelPath = app_path('Models/Widget.php');

        try {
            (new ControllerGenerator)->generate($request);
            (new ModelGenerator)->generate($request);

            $controller = $this->readFile($controllerPath);
            $model = $this->readFile($modelPath);

            // The controller only knows the service, not the path/disk.
            $this->assertStringContainsString('public function __construct(public ImageServiceV2 $imageService)', $controller);
            $this->assertStringNotContainsString('$this->imagePath', $controller);
            $this->assertStringNotContainsString('$this->disk', $controller);

            // The controller pulls the path and disk from the model constants.
            $this->assertStringContainsString('path: Widget::IMAGE_PATH', $controller);
            $this->assertStringContainsString('disk: Widget::DISK', $controller);

            // The model defines the constants once.
            $this->assertStringContainsString("public const IMAGE_PATH = 'image';", $model);
            $this->assertStringContainsString("public const DISK = '", $model);
            $this->assertStringContainsString('path: self::IMAGE_PATH', $model);
            $this->assertStringContainsString('disk: self::DISK', $model);

            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $controller, flags: TOKEN_PARSE);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $model, flags: TOKEN_PARSE);
        } finally {
            @unlink($controllerPath);
            @unlink($modelPath);
        }
    }

    #[Test]
    public function it_never_singularizes_a_field_name_in_a_controller(): void
    {
        $name = 'FieldKeep'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);

        try {
            (new ControllerGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['tiga_belas', 'kelas'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'image'],
                'files_sizes' => ['1024', '1024'],
                'requireds' => ['yes', 'yes'],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $controller = $this->readFile(app_path("Http/Controllers/{$name}Controller.php"));
            $this->assertStringContainsString('$tigaBelas', $controller);
            $this->assertStringContainsString('$kelas', $controller);
            $this->assertStringNotContainsString('$tigaBela;', $controller);
            $this->assertStringNotContainsString('$tigaBela,', $controller);
            $this->assertStringNotContainsString('$kela;', $controller);
            $this->assertStringNotContainsString('$kela,', $controller);
        } finally {
            @unlink(app_path("Http/Controllers/{$name}Controller.php"));
            @unlink(app_path("Http/Requests/{$plural}/Store{$name}Request.php"));
            @unlink(app_path("Http/Requests/{$plural}/Update{$name}Request.php"));
        }
    }

    #[Test]
    public function it_returns_null_for_an_empty_non_image_file_column_in_the_controller(): void
    {
        $name = 'FileColumn'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);

        try {
            (new ControllerGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image', 'document_file'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'mimes'],
                'files_sizes' => ['1024', '1024'],
                'requireds' => ['yes', 'yes'],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $controller = $this->readFile(app_path("Http/Controllers/{$name}Controller.php"));

            $this->assertStringContainsString("->editColumn(name: 'document_file', content: fn (\$row): ?string => filled(value: \$row->getRawOriginal(key: 'document_file')) ? \$row->document_file : null)", $controller);
            $this->assertStringNotContainsString("->editColumn(name: 'photo_image'", $controller);
        } finally {
            @unlink(app_path("Http/Controllers/{$name}Controller.php"));
            @unlink(app_path("Http/Requests/{$plural}/Store{$name}Request.php"));
            @unlink(app_path("Http/Requests/{$plural}/Update{$name}Request.php"));
        }
    }
}
