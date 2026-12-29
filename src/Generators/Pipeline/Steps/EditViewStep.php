<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\Views\EditViewGenerator;

class EditViewStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating edit view';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') === 'default';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new EditViewGenerator)->generate($request);
        $this->capture($request, 'view-edit', $context);
    }
}
