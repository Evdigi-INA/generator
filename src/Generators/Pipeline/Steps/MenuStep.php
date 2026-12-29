<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\MenuGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class MenuStep extends CrudStep
{
    public function label(): string
    {
        return 'Updating menu';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') !== 'api';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new MenuGenerator)->generate($request);
    }
}
