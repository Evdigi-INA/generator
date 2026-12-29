<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\SeederGenerator;

class SeederStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating seeder';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new SeederGenerator)->generate($request);
        $this->capture($request, 'seeder', $context);
    }
}
