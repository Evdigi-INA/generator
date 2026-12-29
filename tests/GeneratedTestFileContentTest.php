<?php

namespace Tests;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\RouteGenerator;
use EvdigiIna\Generator\Generators\TestGenerator;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorTestHelpers;

class GeneratedTestFileContentTest extends TestCase
{
    use GeneratorTestHelpers;

    #[Test]
    public function it_writes_extra_tests_for_ajax_export_import_password_and_hidden_fields(): void
    {
        $name = 'ExtraTests'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');
        $kebab = GeneratorUtils::pluralKebabCase(str($name)->snake()->toString());
        $pestMarker = base_path('tests/Pest.php');
        $hadPest = file_exists($pestMarker);
        $pestContents = $hadPest ? $this->readFile($pestMarker) : null;

        try {
            if ($hadPest) {
                @unlink($pestMarker);
            }

            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'generate_export' => 'on',
                'generate_import' => 'on',
                'export_extension' => 'csv',
                'fields' => ['title', 'secret', 'token_hidden'],
                'column_types' => ['string', 'string', 'string'],
                'input_types' => ['text', 'password', 'hidden'],
                'requireds' => ['yes', 'yes', 'yes'],
                'uniques' => [null, null, null],
                'select_options' => [null, null, null],
                'constrains' => [null, null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString('test_it_returns_datatables_json', $contents);
            $this->assertStringContainsString("'X-Requested-With' => 'XMLHttpRequest'", $contents);
            $this->assertStringContainsString('test_it_downloads_export', $contents);
            $this->assertStringContainsString("assertDownload('{$kebab}.csv')", $contents);
            $this->assertStringContainsString('test_it_imports_from_csv', $contents);
            $this->assertStringContainsString('use Illuminate\\Http\\UploadedFile;', $contents);
            $this->assertStringContainsString('use Illuminate\\Support\\Facades\\Hash;', $contents);
            $this->assertStringContainsString('test_it_hashes_and_hides_password', $contents);
            $this->assertStringContainsString("Hash::check('password123'", $contents);
            $this->assertStringContainsString('test_it_persists_and_renders_hidden_fields', $contents);
        } finally {
            @unlink($path);

            if ($hadPest) {
                file_put_contents($pestMarker, $pestContents);
            }
        }
    }

    #[Test]
    public function it_does_not_generate_ajax_or_import_tests_for_the_single_form_variant(): void
    {
        $name = 'SingleExtra'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');
        $pestMarker = base_path('tests/Pest.php');
        $hadPest = file_exists($pestMarker);
        $pestContents = $hadPest ? $this->readFile($pestMarker) : null;
        $routeFile = base_path('routes/web.php');
        $routes = $this->readFile($routeFile);
        request()->merge(['generate_variant' => 'single-form']);

        try {
            if ($hadPest) {
                @unlink($pestMarker);
            }

            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'generate_export' => 'on',
                'generate_import' => 'on',
                'fields' => ['title'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => [null],
                'constrains' => [null],
            ]);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('test_it_downloads_export', $contents);
            $this->assertStringNotContainsString('test_it_returns_datatables_json', $contents);
            $this->assertStringNotContainsString('test_it_imports_from_csv', $contents);

            (new RouteGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_import' => 'on',
                'is_simple_generator' => 1,
            ]);

            $this->assertStringNotContainsString('.import', $this->readFile($routeFile));
        } finally {
            @unlink($path);
            file_put_contents($routeFile, $routes);
            request()->merge(['generate_variant' => 'default']);

            if ($hadPest) {
                file_put_contents($pestMarker, $pestContents);
            }
        }
    }

    #[Test]
    public function it_writes_a_test_that_matches_the_generated_validation(): void
    {
        $name = 'Generated'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'soft_delete' => 'on',
                'fields' => ['title', 'price'],
                'column_types' => ['string', 'decimal'],
                'requireds' => ['yes', 'no'],
                'uniques' => [null, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString("->make()->only(['title'])", $contents);
            $this->assertStringNotContainsString("'price'", $contents);
            $this->assertStringContainsString('test_it_validates_required_fields', $contents);
            $this->assertStringContainsString("assertSessionHasErrors(['title'])", $contents);
            $this->assertStringContainsString('assertSoftDeleted', $contents);
            $this->assertStringNotContainsString('assertModelMissing', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_writes_an_api_test_that_hits_the_api_prefix_with_json_assertions(): void
    {
        $name = 'GeneratedApi'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');
        request()->merge(['generate_variant' => 'api']);

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'fields' => ['title', 'price'],
                'column_types' => ['string', 'decimal'],
                'requireds' => ['yes', 'no'],
                'uniques' => [null, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString("get('/api/", $contents);
            $this->assertStringContainsString("post('/api/", $contents);
            $this->assertStringContainsString("put('/api/", $contents);
            $this->assertStringContainsString("delete('/api/", $contents);
            $this->assertStringContainsString('$response->assertCreated();', $contents);
            $this->assertStringContainsString('$response->assertOk();', $contents);
            $this->assertStringNotContainsString('assertRedirect', $contents);
            $this->assertStringContainsString("postJson('/api/", $contents);
            $this->assertStringContainsString("assertJsonValidationErrors(['title'])", $contents);
            $this->assertStringNotContainsString('assertSessionHasErrors', $contents);

            if (file_exists(base_path('tests/Pest.php'))) {
                $this->assertStringContainsString('use function Pest\\Laravel\\postJson;', $contents);
            }
        } finally {
            @unlink($path);
            request()->merge(['generate_variant' => 'default']);
        }
    }

    #[Test]
    public function it_uses_an_uploaded_file_for_a_required_image_field(): void
    {
        $name = 'ImageField'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'fields' => ['title', 'photo'],
                'column_types' => ['string', 'string'],
                'input_types' => ['text', 'file'],
                'file_types' => [null, 'image'],
                'files_sizes' => [null, '1024'],
                'requireds' => ['yes', 'yes'],
                'uniques' => [null, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString('use Illuminate\Http\UploadedFile;', $contents);
            $this->assertStringContainsString("->only(['title'])", $contents);
            $this->assertStringContainsString("\$payload['photo'] = UploadedFile::fake()->image('photo.jpg');", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_assigns_enum_fields_as_raw_values_in_the_generated_test_payload(): void
    {
        $name = 'EnumField'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'fields' => ['title', 'status'],
                'column_types' => ['string', 'enum'],
                'input_types' => ['text', 'select'],
                'requireds' => ['yes', 'yes'],
                'uniques' => [null, null],
                'select_options' => [null, 'draft|published'],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString("->only(['title'])", $contents);
            $this->assertStringContainsString("\$payload['status'] = fake()->randomElement(['draft', 'published']);", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_uses_an_array_literal_when_no_factory_is_generated(): void
    {
        $name = 'NoFactory'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'fields' => ['title'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => [null],
                'constrains' => [null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringNotContainsString($name.'::factory()', $contents);
            $this->assertStringContainsString($name.'::create([', $contents);
            $this->assertStringContainsString("'title' => fake()->word()", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_builds_an_array_literal_payload_for_a_required_image_field_without_a_factory(): void
    {
        $name = 'NoFactoryImage'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'fields' => ['title', 'photo'],
                'column_types' => ['string', 'string'],
                'input_types' => ['text', 'file'],
                'file_types' => [null, 'image'],
                'files_sizes' => [null, '1024'],
                'requireds' => ['yes', 'yes'],
                'uniques' => [null, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringNotContainsString($name.'::factory()', $contents);
            $this->assertStringContainsString('use Illuminate\Http\UploadedFile;', $contents);
            $this->assertStringContainsString("UploadedFile::fake()->image('photo.jpg')", $contents);
            $this->assertStringContainsString('$payload = [', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_writes_a_pest_test_only_when_the_project_uses_pest(): void
    {
        $name = 'PestChoice'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');
        $pestMarker = base_path('tests/Pest.php');

        $request = [
            'model' => str($name)->snake()->toString(),
            'generate_tests' => true,
            'generate_factory' => 'on',
            'fields' => ['title'],
            'column_types' => ['string'],
            'requireds' => ['yes'],
            'uniques' => [null],
            'select_options' => [null],
            'constrains' => [null],
        ];

        GeneratorUtils::checkFolder(base_path('tests'));

        try {
            file_put_contents($pestMarker, "<?php

uses(Tests\TestCase::class)->in('Feature');
");
            (new TestGenerator)->generate($request);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('uses(RefreshDatabase::class);', $contents);
            $this->assertStringContainsString("it('can create a", $contents);
            $this->assertStringContainsString('use function Pest\Laravel\actingAs;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\assertDatabaseCount;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\assertDatabaseHas;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\assertModelMissing;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\delete;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\get;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\post;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\put;', $contents);
            $this->assertStringContainsString('actingAs(User::factory()->create());', $contents);
            $this->assertStringContainsString("get('/", $contents);
            $this->assertStringContainsString("post('/", $contents);
            $this->assertStringNotContainsString('$this->actingAs(', $contents);
            $this->assertStringNotContainsString('$this->get(', $contents);
            $this->assertStringNotContainsString('$this->post(', $contents);

            @unlink($pestMarker);
            (new TestGenerator)->generate($request);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('extends TestCase', $contents);
            $this->assertStringContainsString('public function test_it_can_create_a_', $contents);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
        } finally {
            @unlink($path);
            @unlink($pestMarker);
        }
    }

    #[Test]
    public function it_writes_a_syntactically_valid_test_for_every_generator_variant(): void
    {
        $pestMarker = base_path('tests/Pest.php');
        GeneratorUtils::checkFolder(base_path('tests'));

        $name = 'VariantSyntax'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        $request = [
            'model' => str($name)->snake()->toString(),
            'generate_tests' => true,
            'generate_factory' => 'on',
            'fields' => ['title', 'photo', 'document', 'secret', 'born', 'quantity'],
            'column_types' => ['string', 'string', 'string', 'string', 'string', 'integer'],
            'input_types' => ['text', 'file', 'file', 'password', 'month', 'range'],
            'file_types' => [null, 'image', 'mimes', null, null, null],
            'mimes' => [null, null, 'pdf', null, null, null],
            'min_lengths' => [null, null, null, null, null, '0'],
            'max_lengths' => [null, null, null, null, null, '10'],
            'requireds' => ['yes', 'yes', 'yes', 'yes', 'yes', 'yes'],
            'uniques' => [null, null, null, null, null, null],
            'select_options' => [null, null, null, null, null, null],
            'constrains' => [null, null, null, null, null, null],
        ];

        try {
            file_put_contents($pestMarker, "<?php\n\nuses(Tests\\TestCase::class)->in('Feature');\n");

            foreach (['default', 'api', 'single-form'] as $variant) {
                foreach ([true, false] as $pest) {
                    if ($pest === false) {
                        @unlink($pestMarker);
                    } else {
                        file_put_contents($pestMarker, "<?php\n\nuses(Tests\\TestCase::class)->in('Feature');\n");
                    }

                    request()->merge(['generate_variant' => $variant]);
                    (new TestGenerator)->generate($request);

                    $contents = $this->readFile($path);
                    $label = $variant.' + '.($pest ? 'pest' : 'phpunit');

                    try {
                        /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
                        token_get_all(code: $contents, flags: TOKEN_PARSE);
                    } catch (\ParseError $exception) {
                        $this->fail("The {$label} test stub is not valid PHP: {$exception->getMessage()}");
                    }

                    $this->assertStringContainsString("UploadedFile::fake()->image('photo.jpg')", $contents, $label);
                    $this->assertStringContainsString("UploadedFile::fake()->create('document.pdf', 100, 'application/pdf')", $contents, $label);
                    $this->assertStringContainsString('fake()->numberBetween(0, 10)', $contents, $label);

                    if ($pest) {
                        $this->assertStringContainsString('uses(RefreshDatabase::class);', $contents, $label);
                        $this->assertStringContainsString("it('can create a", $contents, $label);
                        $this->assertStringNotContainsString('extends TestCase', $contents, $label);
                        $this->assertStringContainsString('use function Pest\\Laravel\\actingAs;', $contents, $label);
                    } else {
                        $this->assertStringContainsString('extends TestCase', $contents, $label);
                        $this->assertStringContainsString('public function test_it_can_create_a_', $contents, $label);
                        $this->assertStringContainsString('$this->actingAs(', $contents, $label);
                        $this->assertStringNotContainsString('use function Pest', $contents, $label);
                    }

                    if ($variant === 'api') {
                        $this->assertStringContainsString("'/api/", $contents, $label);
                        $this->assertStringContainsString('assertCreated()', $contents, $label);
                        $this->assertStringContainsString('postJson', $contents, $label);
                        $this->assertStringNotContainsString('assertRedirect', $contents, $label);
                        $this->assertStringNotContainsString('assertSessionHasErrors', $contents, $label);
                    } else {
                        $this->assertStringNotContainsString("'/api/", $contents, $label);
                        $this->assertStringContainsString('assertRedirect(route(', $contents, $label);
                        $this->assertStringContainsString('assertSessionHasErrors', $contents, $label);
                    }

                    if ($variant === 'single-form') {
                        $this->assertStringContainsString(
                            $pest ? "it('can list" : 'test_it_can_list_',
                            $contents,
                            $label
                        );
                        $this->assertStringNotContainsString('can update a', $contents, $label);
                        $this->assertStringNotContainsString('delete(', $contents, $label);
                    }
                }
            }
        } finally {
            @unlink($pestMarker);
            @unlink($path);
            request()->merge(['generate_variant' => 'default']);
        }
    }
}
