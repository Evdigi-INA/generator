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
}
