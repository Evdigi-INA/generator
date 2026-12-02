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
