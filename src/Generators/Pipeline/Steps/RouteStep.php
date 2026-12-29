<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\RouteGenerator;

class RouteStep extends CrudStep
{
    public function label(): string
    {
        return 'Appending route';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        $context->routeFile = base_path(GeneratorUtils::isGenerateApi() ? 'routes/api.php' : 'routes/web.php');

        if (file_exists($context->routeFile)) {
            $contents = file_get_contents($context->routeFile);
            $context->routeBackup = $contents === false ? null : $contents;
        }

        (new RouteGenerator)->generate($request);
    }
}
