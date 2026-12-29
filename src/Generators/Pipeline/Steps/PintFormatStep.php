<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\Services\PintFormatter;
use Illuminate\Support\Facades\Log;

class PintFormatStep extends CrudStep
{
    public function label(): string
    {
        return 'Formatting generated files';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        $unformatted = (new PintFormatter)->format($context->createdFiles);

        if ($unformatted !== []) {
            Log::warning('Generator pint: could not format '.implode(', ', $unformatted));
        }
    }
}
