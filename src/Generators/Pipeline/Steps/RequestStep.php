<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\RequestGenerator;

class RequestStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating request';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new RequestGenerator)->generate($request);
        $this->capture($request, 'request', $context);
    }
}
