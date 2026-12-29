<?php

namespace EvdigiIna\Generator\Generators\Pipeline\Steps;

use EvdigiIna\Generator\Generators\Pipeline\CrudStep;
use EvdigiIna\Generator\Generators\Pipeline\GeneratorRunContext;
use EvdigiIna\Generator\Generators\Services\RollbackManager;
use Illuminate\Support\Facades\Log;

class WriteManifestStep extends CrudStep
{
    public function label(): string
    {
        return 'Writing rollback manifest';
    }

    public function run(array $request, GeneratorRunContext $context): void
    {
        $context->manifestPath = (new RollbackManager)->writeGenerateManifest(
            $request,
            $context->createdFiles,
            $context->migrationPath,
            $context->routeFile,
            $context->routeBackup,
            $context->sharedFiles,
            $context->permissionsBefore,
            $context->permissionIds,
        );

        if ($context->manifestPath !== null) {
            Log::info("Generator manifest written: {$context->manifestPath}");
        }
    }
}
