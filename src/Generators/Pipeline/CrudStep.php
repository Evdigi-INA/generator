<?php

namespace EvdigiIna\Generator\Generators\Pipeline;

use EvdigiIna\Generator\Generators\Services\GeneratedFileLocator;

abstract class CrudStep
{
    abstract public function label(): string;

    /**
     * @param  array<string, mixed>  $request
     */
    public function shouldRun(array $request): bool
    {
        return true;
    }

    /**
     * @param  array<string, mixed>  $request
     */
    abstract public function run(array $request, GeneratorRunContext $context): void;

    /**
     * @param  array<string, mixed>  $request
     */
    protected function capture(array $request, string $type, GeneratorRunContext $context): void
    {
        $context->addFiles((new GeneratedFileLocator)->filesFor($type, $request));
    }
}
