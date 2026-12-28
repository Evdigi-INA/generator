<?php

namespace EvdigiIna\Generator\Generators\Interfaces;

interface GeneratorServiceInterface
{
    /**
     * Generate all CRUD modules.
     *
     * @param  array<string, mixed>  $request
     * @param  (callable(string): void)|null  $onProgress
     */
    public function generate(array $request, ?callable $onProgress = null): void;

    /**
     * Generate only model and migration.
     *
     * @param  array<string, mixed>  $request
     */
    public function onlyGenerateModelAndMigration(array $request): void;

    /**
     * Get sidebar menus by index.
     *
     * @return array<int|string, mixed>
     */
    public function getSidebarMenusByIndex(int $index): array;

    /**
     * Check sidebar view.
     */
    public function checkSidebarType(): void;

    /**
     * Check whether the model, migration, or controller of a generation already exists.
     * */
    /**
     * @param  array<string, mixed>  $request
     * @return array<int, array<string, string>>
     */
    public function checkFilesAreSame(array $request): array;
}
