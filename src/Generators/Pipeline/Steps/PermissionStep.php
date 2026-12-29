<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\PermissionGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class PermissionStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating permissions';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        $context->permissionIds = (new PermissionGenerator)->generate($request);
    }
}
