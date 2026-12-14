<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\MenuGenerator;
use EvdigiIna\Generator\Http\Requests\StoreGeneratorRequest;
use Illuminate\Foundation\Application;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

class MenuGeneratorTest extends TestCase
{
    /**
     * Run the store request rules against a single-column payload so the menu
     * rule can be checked without hitting the generator routes.
     *
     * @param  array<string, mixed>  $menu
     * @return array<string, array<int, string>>
     */
    private function validateMenu(array $menu): array
    {
        $request = StoreGeneratorRequest::create('/generators', 'POST', [
            'model' => 'MenuRule',
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'header' => '0',
            'new_menu' => 'Menus',
            'new_icon' => '<i class="bi bi-people"></i>',
            'new_submenu' => '',
            'fields' => ['title'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
            'uniques' => ['0'],
            'select_options' => [''],
            'constrains' => [''],
            'foreign_ids' => [''],
            'on_update_foreign' => [''],
            'on_delete_foreign' => [''],
            'indexes' => [''],
            'min_lengths' => [''],
            'max_lengths' => [''],
            'steps' => [''],
            'default_values' => [''],
            'mimes' => [''],
            'files_sizes' => [''],
            'file_types' => [''],
            ...$menu,
        ]);

        $app = $this->app;

        if (! $app instanceof Application) {
            throw new RuntimeException('The application container is not available.');
        }

        $request->setContainer($app);
        $request->setRedirector($app['redirect']);

        try {
            $request->validateResolved();
        } catch (ValidationException $exception) {
            return $exception->errors();
        }

        return [];
    }

    #[Test]
    public function it_accepts_the_new_menu_flag_inside_an_existing_header(): void
    {
        $errors = $this->validateMenu(['menu' => 'new']);

        $this->assertArrayNotHasKey('menu', $errors);
    }

    #[Test]
    public function it_rejects_a_menu_payload_that_is_not_json_and_not_the_new_flag(): void
    {
        $errors = $this->validateMenu(['menu' => '{broken']);

        $this->assertSame(
            ['The menu field must be a valid JSON string.'],
            $errors['menu'] ?? []
        );
    }

    #[Test]
    public function it_rejects_a_menu_payload_that_is_not_json(): void
    {
        $this->expectException(RuntimeException::class);

        (new MenuGenerator)->generate([
            'model' => 'BrokenMenu',
            'header' => 0,
            'menu' => '{broken',
            'generate_variant' => 'default',
        ]);
    }

    #[Test]
    public function it_rejects_a_menu_index_that_is_not_numeric(): void
    {
        $reflection = new \ReflectionMethod(MenuGenerator::class, 'generateNewSubMenu');
        $reflection->setAccessible(true);

        $this->expectException(RuntimeException::class);

        $reflection->invoke(
            new MenuGenerator,
            ['sidebar' => 'first', 'menus' => 0],
            'RejectedMenu',
            []
        );
    }

    #[Test]
    public function it_does_not_duplicate_a_new_header_when_generated_twice(): void
    {
        $request = [
            'model' => 'DuplicateMenu',
            'header' => 'new',
            'generate_variant' => 'default',
        ];

        (new MenuGenerator)->generate($request);
        (new MenuGenerator)->generate($request);

        $config = include config_path('generator.php');
        $contents = $this->readFile(config_path('generator.php'));

        $this->assertSame(1, substr_count($contents, "'/duplicate-menus'"));
        $this->assertIsArray($config['sidebars']);
    }

    #[Test]
    public function it_does_not_duplicate_a_new_menu_when_generated_twice(): void
    {
        $request = [
            'model' => 'HeaderMenu',
            'header' => 0,
            'menu' => 'new',
            'generate_variant' => 'default',
        ];

        (new MenuGenerator)->generate($request);
        (new MenuGenerator)->generate($request);

        $contents = $this->readFile(config_path('generator.php'));

        $this->assertSame(1, substr_count($contents, "'/header-menus'"));
    }

    #[Test]
    public function it_does_not_duplicate_a_submenu_when_generated_twice(): void
    {
        $request = [
            'model' => 'NestedMenu',
            'header' => 0,
            'menu' => json_encode(['sidebar' => 0, 'menus' => 0]),
            'generate_variant' => 'default',
        ];

        (new MenuGenerator)->generate($request);
        (new MenuGenerator)->generate($request);

        $contents = $this->readFile(config_path('generator.php'));

        $this->assertSame(1, substr_count($contents, "'/nested-menus'"));
    }

    #[Test]
    public function it_reads_the_config_file_instead_of_the_boot_time_cache(): void
    {
        (new MenuGenerator)->generate([
            'model' => 'FreshRead',
            'header' => 'new',
            'generate_variant' => 'default',
        ]);

        $this->assertNull(config('generator.sidebars.999'));
        $this->assertStringContainsString("'/fresh-reads'", $this->readFile(config_path('generator.php')));
    }

    #[Test]
    public function it_rejects_an_unknown_sidebar_header(): void
    {
        $this->expectExceptionMessage('The selected sidebar header could not be found in config/generator.php.');

        (new MenuGenerator)->generate([
            'model' => 'MissingHeader',
            'header' => 99,
            'menu' => 'new',
            'generate_variant' => 'default',
        ]);
    }

    #[Test]
    public function it_keeps_the_line_endings_of_the_config_file(): void
    {
        $path = config_path('generator.php');
        $contents = $this->readFile($path);
        $crlf = str_replace("\r\n", "\n", $contents);
        $crlf = str_replace("\n", "\r\n", $crlf);
        file_put_contents($path, $crlf);

        (new MenuGenerator)->generate([
            'model' => 'CrlfMenu',
            'header' => 'new',
            'generate_variant' => 'default',
        ]);

        $written = $this->readFile($path);

        $this->assertStringContainsString("'/crlf-menus'", $written);
        $this->assertDoesNotMatchRegularExpression('/(?<!\r)\n/', $written);
        $this->assertIsArray((include $path)['sidebars']);
    }
}
