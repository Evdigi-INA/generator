<?php

namespace EvdigiIna\Generator\Generators\Services;

use EvdigiIna\Generator\Generators\GeneratorUtils;

class GeneratedFileLocator
{
    /**
     * Paths of files a generator type would create for this request.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, string>
     */
    public function filesFor(string $type, array $request): array
    {
        $model = GeneratorUtils::setModelName($request['model'], 'default');
        $path = GeneratorUtils::getModelLocation($request['model']);
        $modelName = GeneratorUtils::singularPascalCase($model);
        $viewDir = $path ? resource_path('/views/'.strtolower($path).'/'.GeneratorUtils::pluralKebabCase($model)) : resource_path('/views/'.GeneratorUtils::pluralKebabCase($model));
        $files = [];

        switch ($type) {
            case 'model':
                $files[] = $path ? app_path("/Models/$path/$modelName.php") : app_path("/Models/$modelName.php");
                break;
            case 'controller':
                if ($path) {
                    $dir = GeneratorUtils::isGenerateApi() ? app_path("/Http/Controllers/Api/$path/") : app_path("/Http/Controllers/$path/");
                    $files[] = "{$dir}{$modelName}Controller.php";
                } else {
                    $dir = GeneratorUtils::isGenerateApi() ? app_path('/Http/Controllers/Api/') : app_path('/Http/Controllers/');
                    $files[] = "{$dir}{$modelName}Controller.php";
                }
                break;
            case 'request':
                $modelPluralPascal = GeneratorUtils::pluralPascalCase($model);
                $dir = $path ? app_path("/Http/Requests/$path/$modelPluralPascal") : app_path("/Http/Requests/$modelPluralPascal");
                $files[] = "$dir/Store{$modelName}Request.php";
                $files[] = "$dir/Update{$modelName}Request.php";
                break;
            case 'view-create':
                $files[] = "$viewDir/create.blade.php";
                break;
            case 'view-form':
                $files[] = "$viewDir/include/form.blade.php";
                break;
            case 'view-index':
                $files[] = "$viewDir/index.blade.php";
                break;
            case 'view-show':
                $files[] = "$viewDir/show.blade.php";
                break;
            case 'view-edit':
                $files[] = "$viewDir/edit.blade.php";
                break;
            case 'view-action':
                $files[] = "$viewDir/include/action.blade.php";
                break;
            case 'seeder':
                $files[] = database_path("seeders/{$modelName}Seeder.php");
                break;
            case 'factory':
                $files[] = database_path("factories/{$modelName}Factory.php");
                break;
            case 'resource':
                $modelPluralPascal = GeneratorUtils::pluralPascalCase($model);
                $dir = $path ? app_path("/Http/Resources/$path/$modelPluralPascal") : app_path("/Http/Resources/$modelPluralPascal");
                $files[] = "$dir/{$modelName}Resource.php";
                $files[] = "$dir/{$modelName}Collection.php";
                break;
            case 'export':
                $exportPath = GeneratorUtils::getModelLocation(model: $request['model']);
                $files[] = app_path('Exports/'.($exportPath ? $exportPath.'/' : '').GeneratorUtils::pluralPascalCase($model).'Export.php');
                break;
            case 'import':
                $importPath = GeneratorUtils::getModelLocation(model: $request['model']);
                $files[] = app_path('Imports/'.($importPath ? $importPath.'/' : '').GeneratorUtils::pluralPascalCase($model).'Import.php');
                break;
            case 'enum':
                foreach ($this->enumFiles($request) as $files[]) {
                }
                break;
            case 'test':
                $files[] = base_path('tests/Feature/'.($path ? $path.'/' : '')."{$modelName}Test.php");
                break;
        }

        return $files;
    }

    /**
     * Absolute paths of enum files this request would generate.
     *
     * @param  array<string, mixed>  $request
     * @return array<int, string>
     */
    public function enumFiles(array $request): array
    {
        $files = [];
        $model = GeneratorUtils::setModelName($request['model'], 'default');

        foreach (($request['fields'] ?? []) as $i => $field) {
            if (! GeneratorUtils::usesGeneratedEnum($request, $i)) {
                continue;
            }

            $enumName = GeneratorUtils::singularPascalCase($model).GeneratorUtils::singularPascalCase(str($field)->snake());
            $files[] = app_path("Enums/{$enumName}.php");
        }

        return $files;
    }
}
