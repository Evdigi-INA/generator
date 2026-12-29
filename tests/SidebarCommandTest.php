<?php

namespace Tests;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use PHPUnit\Framework\Attributes\Test;

class SidebarCommandTest extends TestCase
{
    private string $sidebarPath = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->sidebarPath = resource_path('views/layouts/sidebar.blade.php');
    }

    protected function tearDown(): void
    {
        @unlink($this->sidebarPath);

        parent::tearDown();
    }

    #[Test]
    public function it_does_not_read_env_in_the_published_layouts(): void
    {
        $header = $this->readFile(__DIR__.'/../stubs/publish/views/layouts/header.blade.stub');
        $sidebar = $this->readFile(__DIR__.'/../stubs/publish/views/layouts/sidebar.blade.stub');

        $this->assertStringNotContainsString('env(', $header);
        $this->assertStringContainsString("config(key: 'app.name')", $header);
        $this->assertStringNotContainsString('env(', $sidebar);
        $this->assertStringContainsString("app()->environment('local')", $sidebar);
    }

    #[Test]
    public function it_writes_the_same_dynamic_sidebar_on_every_run(): void
    {
        $this->artisanCommand('generator:sidebar', ['type' => 'dynamic'])->assertSuccessful();
        $first = $this->readFile($this->sidebarPath);

        $this->artisanCommand('generator:sidebar', ['type' => 'dynamic'])->assertSuccessful();
        $second = $this->readFile($this->sidebarPath);

        $this->assertSame($first, $second);
        $this->assertSame(GeneratorUtils::getStub(path: 'sidebar-dynamic'), $second);
    }

    #[Test]
    public function it_writes_the_same_static_sidebar_on_every_run(): void
    {
        $this->artisanCommand('generator:sidebar', ['type' => 'static'])->assertSuccessful();
        $first = $this->readFile($this->sidebarPath);

        $this->artisanCommand('generator:sidebar', ['type' => 'static'])->assertSuccessful();
        $second = $this->readFile($this->sidebarPath);

        $this->assertSame($first, $second);
        $this->assertStringContainsString('@canany', $second);
        $this->assertGreaterThan(0, substr_count($second, 'sidebar-title'));
    }

    #[Test]
    public function it_switches_between_static_and_dynamic(): void
    {
        $this->artisanCommand('generator:sidebar', ['type' => 'static'])->assertSuccessful();
        $this->artisanCommand('generator:sidebar', ['type' => 'dynamic'])->assertSuccessful();

        $this->assertSame(GeneratorUtils::getStub(path: 'sidebar-dynamic'), $this->readFile($this->sidebarPath));
    }

    #[Test]
    public function it_rejects_an_unknown_sidebar_type(): void
    {
        $this->artisanCommand('generator:sidebar', ['type' => 'floating'])
            ->expectsOutputToContain('Invalid type')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($this->sidebarPath);
    }

    #[Test]
    public function it_requires_the_full_version_sidebar_config(): void
    {
        config()->set('generator.sidebars', []);

        $this->artisanCommand('generator:sidebar', ['type' => 'static'])
            ->expectsOutputToContain('requires the full version')
            ->assertSuccessful();

        $this->assertFileDoesNotExist($this->sidebarPath);
    }

    #[Test]
    public function it_escapes_apostrophes_in_static_sidebar_titles(): void
    {
        config()->set('generator.sidebars', [
            [
                'header' => "Operator's Panel",
                'permissions' => ['test view'],
                'menus' => [
                    [
                        'title' => "Operator's Data",
                        'icon' => '<i></i>',
                        'route' => '/tests',
                        'permission' => 'test view',
                        'permissions' => [],
                        'submenus' => [],
                    ],
                ],
            ],
        ]);

        $this->artisanCommand('generator:sidebar', ['type' => 'static'])->assertSuccessful();

        $contents = $this->readFile($this->sidebarPath);

        $this->assertStringContainsString("Operator\\'s Panel", $contents);
        $this->assertStringContainsString("Operator\\'s Data", $contents);
    }

    #[Test]
    public function it_separates_static_sidebar_permissions_with_commas(): void
    {
        config()->set('generator.sidebars', [
            [
                'header' => 'First',
                'permissions' => ['first view'],
                'menus' => [
                    [
                        'title' => 'Alpha',
                        'icon' => '<i></i>',
                        'route' => '/alphas',
                        'permission' => 'alpha view',
                        'permissions' => [],
                        'submenus' => [],
                    ],
                    [
                        'title' => 'Beta',
                        'icon' => '<i></i>',
                        'route' => '/betas',
                        'permission' => 'beta view',
                        'permissions' => [],
                        'submenus' => [],
                    ],
                ],
            ],
            [
                'header' => 'Second',
                'permissions' => ['second view'],
                'menus' => [
                    [
                        'title' => 'Gamma',
                        'icon' => '<i></i>',
                        'route' => '/gammas',
                        'permission' => 'gamma view',
                        'permissions' => [],
                        'submenus' => [],
                    ],
                ],
            ],
        ]);

        $this->artisanCommand('generator:sidebar', ['type' => 'static'])->assertSuccessful();

        $contents = $this->readFile($this->sidebarPath);

        $this->assertStringContainsString("@canany(['first view', 'second view'])", $contents);
        $this->assertStringContainsString("@canany(['alpha view', 'beta view'])", $contents);
        $this->assertStringContainsString("@canany(['gamma view'])", $contents);
    }

    #[Test]
    public function it_renders_submenu_items_in_the_static_sidebar(): void
    {
        $this->artisanCommand('generator:sidebar', ['type' => 'static'])->assertSuccessful();

        $contents = $this->readFile($this->sidebarPath);

        // Default config ships one submenu (Main Data → Tests).
        $this->assertStringContainsString('submenu', $contents);
        $this->assertStringContainsString('has-sub', $contents);
        $this->assertStringContainsString('test view', $contents);
    }
}
