<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\Views\ActionViewGenerator;

class ActionViewStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating action view';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') === 'default';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new ActionViewGenerator)->generate($request);
        $this->capture($request, 'view-action', $context);
    }
}
