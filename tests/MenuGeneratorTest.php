<?php

namespace Tests;

use EvdigiIna\Generator\Generators\MenuGenerator;
use PHPUnit\Framework\Attributes\Test;

class MenuGeneratorTest extends TestCase
{
    #[Test]
    public function it_rejects_a_menu_payload_that_is_not_json(): void
    {
        $this->expectException(\RuntimeException::class);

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

        $this->expectException(\RuntimeException::class);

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
