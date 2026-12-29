<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\ImportExcelGenerator;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;

class ImportExcelStep extends CrudStep
{
    public function label(): string
    {
        return 'Generating import';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        (new ImportExcelGenerator)->generate($request);
        $this->capture($request, 'import', $context);
    }
}
