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

    #[Test]
    public function it_adds_a_show_hide_toggle_to_every_published_password_input(): void
    {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__).'/stubs/publish/views'));

        foreach ($files as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $contents = (string) file_get_contents($file->getPathname());
            $passwordInputs = substr_count($contents, 'type="password"');

            if ($passwordInputs === 0) {
                continue;
            }

            $this->assertSame(
                $passwordInputs,
                substr_count($contents, 'aria-label="Show password"'),
                $file->getFilename().' has a password input without a show/hide toggle.'
            );
        }
    }
}
