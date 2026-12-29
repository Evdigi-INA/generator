<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\Views\CreateViewGenerator;

class CreateViewStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating create view';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') !== 'api';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new CreateViewGenerator)->generate($request);
        $this->capture($request, 'view-create', $context);
    }
}
