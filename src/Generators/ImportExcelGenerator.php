<?php

namespace EvdigiIna\Generator\Generators;

class ImportExcelGenerator
{
    /**
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        if (isset($request['generate_import']) && $request['generate_import'] == 'on') {
            $path = GeneratorUtils::getModelLocation(model: $request['model']);
            $modelNameSingularPascalCase = GeneratorUtils::singularPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default'));

            $fields = '';
            $rules = '';
            $totalFields = count($request['fields']);

            foreach ($request['fields'] as $i => $field) {
                $snake = str(string: $field)->snake();

                if (in_array(needle: $request['column_types'][$i] ?? '', haystack: ['file'], strict: true)) {
                    continue;
                }

                $fields .= "'{$snake}' => \$row['{$snake}'] ?? null";

                if ($i + 1 < $totalFields) {
                    $fields .= ",\n            ";
                }

                $requiredRule = ($request['requireds'][$i] ?? null) == 'yes' ? 'required' : 'nullable';
                $rules .= "'{$snake}' => '{$requiredRule}'";

                if ($i + 1 < $totalFields) {
                    $rules .= ",\n            ";
                }
            }

            $template = GeneratorUtils::replaceStub(stubName: 'import', replaces: [
                'modelPath' => 'App\\Models\\'.($path ? $path.'\\' : '').$modelNameSingularPascalCase,
                'modelName' => $modelNameSingularPascalCase,
                'modelNamePlural' => GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                'namespaceLocation' => $path ? '\\'.$path : '',
                'fields' => $fields,
                'rules' => $rules,
            ]);

            $importFolder = $path ? 'Imports/'.GeneratorUtils::getModelLocationPath(model: $request['model']) : 'Imports';
            GeneratorUtils::checkFolder(path: app_path(path: $importFolder));

            file_put_contents(filename: app_path(path: $importFolder.'/'.GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')).'Import.php'), data: $template);
        }
    }
}
