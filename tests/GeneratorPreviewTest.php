<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorTestHelpers;

class GeneratorPreviewTest extends TestCase
{
    use GeneratorTestHelpers;

    #[Test]
    public function it_previews_files_for_the_dry_run_option(): void
    {
        $modelName = 'DryRun'.$this->generateRandomString();
        $payload = $this->generatorPayload($modelName);
        $payload['generate_variant'] = GeneratorVariant::DEFAULT->value;

        $files = (new GeneratorService)->previewFiles($payload);

        $this->assertNotEmpty($files);
        $this->assertStringContainsString($modelName, implode("\n", $files));
    }
}
