<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\ResourceApiGenerator;

class ResourceApiStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating API resource';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new ResourceApiGenerator)->generate($request);
        $this->capture($request, 'resource', $context);
    }
}
