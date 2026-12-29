<?php

namespace EvdigiIna\Generator\Generators\Pipeline;

class GeneratorRunContext
{
    /**
     * @var array<int, string>
     */
    public array $createdFiles = [];

    /**
     * @var array<int, int|string>
     */
    public array $permissionIds = [];

    public ?string $migrationPath = null;

    public ?string $routeFile = null;

    public ?string $routeBackup = null;

    /**
     * @var array<string, string|null>
     */
    public array $sharedFiles = [];

    /**
     * @var array<int, string>|null
     */
    public ?array $permissionsBefore = null;

    public ?string $manifestPath = null;

    /**
     * @param  array<int, string>  $files
     */
    public function addFiles(array $files): void
    {
        foreach ($files as $file) {
            if ($file !== null && $file !== '') {
                $this->createdFiles[] = $file;
            }
        }
    }
}
