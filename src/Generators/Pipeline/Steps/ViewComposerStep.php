<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\ViewComposerGenerator;

class ViewComposerStep extends CrudStep
{
    public function label(): string
    {
        return 'Updating view composers';
    }

    public function shouldRun(array $request): bool
    {
        return ($request['generate_variant'] ?? '') !== 'api';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new ViewComposerGenerator)->generate($request);
    }
}
