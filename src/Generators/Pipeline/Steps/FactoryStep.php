<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class FactoryStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating factory';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new FactoryGenerator)->generate($request);
        $this->capture($request, 'factory', $context);
    }
}
