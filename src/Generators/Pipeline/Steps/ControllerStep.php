<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\ControllerGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class ControllerStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating controller';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new ControllerGenerator)->generate($request);
        $this->capture($request, 'controller', $context);
    }
}
