<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\ExportExcelGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class ExportExcelStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating export';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new ExportExcelGenerator)->generate($request);
        $this->capture($request, 'export', $context);
    }
}
