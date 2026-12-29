<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\EnumGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class EnumStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating enums';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new EnumGenerator)->generate($request);
        $this->capture($request, 'enum', $context);
    }
}
