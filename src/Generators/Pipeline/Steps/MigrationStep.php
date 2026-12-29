<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\MigrationGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class MigrationStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating migration';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        $context->migrationPath = (new MigrationGenerator)->generate($request);
        $context->addFiles([$context->migrationPath]);
    }
}
