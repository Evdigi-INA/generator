<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\Views\IndexViewGenerator;

class IndexViewStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating index view';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') === 'default';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new IndexViewGenerator)->generate($request);
        $this->capture($request, 'view-index', $context);
    }
}
