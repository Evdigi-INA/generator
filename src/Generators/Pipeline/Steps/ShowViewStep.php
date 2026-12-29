<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\Views\ShowViewGenerator;

class ShowViewStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating show view';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') === 'default';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new ShowViewGenerator)->generate($request);
        $this->capture($request, 'view-show', $context);
    }
}
