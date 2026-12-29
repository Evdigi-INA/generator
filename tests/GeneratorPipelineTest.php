<?php

namespace Tests;

use EvdigiIna\Generator\Generators\Pipeline\CrudStepRegistry;
use EvdigiIna\Generator\Generators\Pipeline\Steps\MigrationStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\ModelStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\PintFormatStep;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use PHPUnit\Framework\Attributes\Test;

class GeneratorPipelineTest extends TestCase
{
    #[Test]
    public function it_builds_step_labels_in_execution_order_for_the_default_variant(): void
    {
        $labels = (new GeneratorService)->generationStepLabels([
            'model' => 'PipelineThing',
            'generate_variant' => 'default',
        ]);

        $this->assertSame([
            'Generating permissions',
            'Generating model',
            'Generating migration',
            'Generating controller',
            'Generating request',
            'Generating create view',
            'Generating form view',
            'Generating index view',
            'Generating show view',
            'Generating edit view',
            'Generating action view',
            'Updating menu',
            'Updating view composers',
            'Appending route',
            'Generating seeder',
            'Generating factory',
            'Generating API resource',
            'Checking sidebar',
            'Generating export',
            'Generating import',
            'Generating enums',
            'Generating tests',
            'Running migration',
            'Formatting generated files',
            'Writing rollback manifest',
        ], $labels);
    }

    #[Test]
    public function it_skips_views_and_sidebar_for_the_api_variant(): void
    {
        $labels = (new GeneratorService)->generationStepLabels([
            'model' => 'PipelineApiThing',
            'generate_variant' => 'api',
        ]);

        $this->assertNotContains('Generating create view', $labels);
        $this->assertNotContains('Updating menu', $labels);
        $this->assertNotContains('Checking sidebar', $labels);
        $this->assertContains('Generating API resource', $labels);
        $this->assertContains('Writing rollback manifest', $labels);
    }

    #[Test]
    public function it_omits_the_sidebar_step_for_the_simple_generator(): void
    {
        $labels = (new GeneratorService)->generationStepLabels([
            'model' => 'PipelineSimpleThing',
            'generate_variant' => 'default',
            'is_simple_generator' => true,
        ]);

        $this->assertNotContains('Checking sidebar', $labels);
        $this->assertContains('Generating index view', $labels);
    }

    #[Test]
    public function it_runs_only_the_model_pipeline_steps_for_model_only_generation(): void
    {
        $steps = (new CrudStepRegistry)->modelOnlySteps([
            'model' => 'PipelineThing',
            'generate_variant' => 'default',
        ]);

        $this->assertSame(
            [ModelStep::class, MigrationStep::class, PintFormatStep::class],
            [
                $steps[0]::class,
                $steps[1]::class,
                $steps[4]::class,
            ],
        );
        $this->assertCount(5, $steps);
    }

    #[Test]
    public function it_keeps_step_labels_in_sync_with_registered_generate_steps(): void
    {
        $request = [
            'model' => 'PipelineThing',
            'generate_variant' => 'default',
        ];

        $stepLabels = array_map(
            static fn ($step): string => $step->label(),
            (new CrudStepRegistry)->generateSteps($request),
        );

        $this->assertSame($stepLabels, (new GeneratorService)->generationStepLabels($request));
    }
}
