<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\Views\FormViewGenerator;

class FormViewStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating form view';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') !== 'api';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new FormViewGenerator)->generate($request);
        $this->capture($request, 'view-form', $context);
    }
}
