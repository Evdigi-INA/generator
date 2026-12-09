<?php

namespace Tests;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;

class PublishStubsCommandTest extends TestCase
{
    protected function tearDown(): void
    {
        File::deleteDirectory(resource_path('stubs/generator'));

        parent::tearDown();
    }

    #[Test]
    public function it_publishes_the_packaged_stubs_to_the_host_folder(): void
    {
        $this->withoutExceptionHandling();

        $this->artisanCommand('generator:publish-stubs')->assertSuccessful();

        $this->assertDirectoryExists(resource_path('stubs/generator/generate'));
        $this->assertDirectoryExists(resource_path('stubs/generator/shared'));
        $this->assertFileExists(resource_path('stubs/generator/shared/model.stub'));
    }

    #[Test]
    public function it_skips_existing_stubs_unless_force_is_passed(): void
    {
        $this->withoutExceptionHandling();

        $custom = resource_path('stubs/generator/shared/model.stub');
        File::ensureDirectoryExists(dirname($custom));
        file_put_contents($custom, 'CUSTOM');

        $this->artisanCommand('generator:publish-stubs')->assertSuccessful();
        $this->assertSame('CUSTOM', (string) file_get_contents($custom));

        $this->artisanCommand('generator:publish-stubs', ['--force' => true])->assertSuccessful();
        $this->assertStringContainsString('class {{modelName}} extends Model', (string) file_get_contents($custom));
    }
}
