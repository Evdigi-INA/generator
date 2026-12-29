<?php

namespace EvdigiIna\Generator\Generators\Pipeline;

use EvdigiIna\Generator\Generators\Pipeline\Steps\ActionViewStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\ControllerStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\CreateViewStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\EditViewStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\EnumStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\ExportExcelStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\FactoryStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\FormViewStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\ImportExcelStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\IndexViewStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\MenuStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\MigrationStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\ModelStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\PermissionStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\PintFormatStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\RequestStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\ResourceApiStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\RouteStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\RunMigrationStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\SeederStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\ShowViewStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\SidebarStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\TestStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\ViewComposerStep;
use EvdigiIna\Generator\Generators\Pipeline\Steps\WriteManifestStep;

class CrudStepRegistry
{
    /**
     * Steps for a full generation run, filtered by request.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, CrudStep>
     */
    public function generateSteps(array $request): array
    {
        return $this->filter([
            new PermissionStep,
            new ModelStep,
            new MigrationStep,
            new ControllerStep,
            new RequestStep,
            new CreateViewStep,
            new FormViewStep,
            new IndexViewStep,
            new ShowViewStep,
            new EditViewStep,
            new ActionViewStep,
            new MenuStep,
            new ViewComposerStep,
            new RouteStep,
            new SeederStep,
            new FactoryStep,
            new ResourceApiStep,
            new SidebarStep,
            new ExportExcelStep,
            new ImportExcelStep,
            new EnumStep,
            new TestStep,
            new RunMigrationStep,
            new PintFormatStep,
            new WriteManifestStep,
        ], $request);
    }

    /**
     * Steps for model + migration generation only.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, CrudStep>
     */
    public function modelOnlySteps(array $request): array
    {
        return $this->filter([
            new ModelStep,
            new MigrationStep,
            new SeederStep,
            new FactoryStep,
            new PintFormatStep,
        ], $request);
    }

    /**
     * @param  array<int, CrudStep>  $steps
     * @param  array<string, mixed>  $request
     * @return array<int, CrudStep>
     */
    private function filter(array $steps, array $request): array
    {
        return array_values(array_filter(
            $steps,
            static fn (CrudStep $step): bool => $step->shouldRun($request),
        ));
    }
}
