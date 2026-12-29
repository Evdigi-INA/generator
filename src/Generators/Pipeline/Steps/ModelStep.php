<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\ModelGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class ModelStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating model';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new ModelGenerator)->generate($request);
        $this->capture($request, 'model', $context);
    }
}
