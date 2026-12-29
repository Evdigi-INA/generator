<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\TestGenerator;

class TestStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating tests';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new TestGenerator)->generate($request);
        $this->capture($request, 'test', $context);
    }
}
