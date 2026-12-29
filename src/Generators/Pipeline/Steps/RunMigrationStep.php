<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use Illuminate\Support\Facades\Artisan;

class RunMigrationStep extends CrudStep
{
    public function label(): string
    {
        return 'Running migration';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        if (! $context->migrationPath) {
            return;
        }

        Artisan::call('migrate', [
            '--path' => 'database/migrations/'.basename($context->migrationPath),
            '--force' => true,
        ]);
    }
}
