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
            $prepareForValidation = '';
            $totalFields = count($request['fields']);

            foreach ($request['fields'] as $i => $field) {
                $snake = str(string: $field)->snake();

                if (in_array(needle: $request['column_types'][$i] ?? '', haystack: ['file'], strict: true) || ($request['input_types'][$i] ?? '') == 'file') {
                    $fields .= "'{$snake}' => isset(\$row['{$snake}']) && filled(\$row['{$snake}']) ? basename(parse_url((string) \$row['{$snake}'], PHP_URL_PATH) ?? (string) \$row['{$snake}']) : 'placeholder.png'";

                    if ($i + 1 < $totalFields) {
                        $fields .= ",\n            ";
                    }

                    continue;
                }

                $fields .= "'{$snake}' => \$row['{$snake}'] ?? null";

                if ($i + 1 < $totalFields) {
                    $fields .= ",\n            ";
                }

                $requiredRule = ($request['requireds'][$i] ?? null) == 'yes' ? 'required' : 'nullable';
                $rules .= "'{$snake}' => '{$requiredRule}'";

                // Mirror the migration/Request unique constraint (email inputs are
                // always unique) so duplicates fail per-row validation with a
                // "Row X, column Y" message instead of a raw SQLSTATE error.
                if (($request['input_types'][$i] ?? '') === 'email' || ! empty($request['uniques'][$i])) {
                    $table = GeneratorUtils::pluralSnakeCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default'));
                    $rules .= ",
            '{$snake}' => 'unique:{$table},{$snake}'";
                }

                if ($i + 1 < $totalFields) {
                    $rules .= ",\n            ";
                }

                $prepareForValidation .= $this->prepareForValidationLine(request: $request, index: $i, snake: (string) $snake);
            }

            $template = GeneratorUtils::replaceStub(stubName: 'import', replaces: [
                'modelPath' => 'App\\Models\\'.($path ? $path.'\\' : '').$modelNameSingularPascalCase,
                'modelName' => $modelNameSingularPascalCase,
                'modelNamePlural' => GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                'namespaceLocation' => $path ? '\\'.$path : '',
                'fields' => $fields,
                'rules' => $rules,
                'prepareForValidation' => rtrim(string: $prepareForValidation, characters: "\n"),
                'additionalImports' => $this->additionalImports(request: $request),
            ]);

            $importFolder = $path ? 'Imports/'.GeneratorUtils::getModelLocationPath(model: $request['model']) : 'Imports';
            GeneratorUtils::checkFolder(path: app_path(path: $importFolder));

            file_put_contents(filename: app_path(path: $importFolder.'/'.GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')).'Import.php'), data: $template);
        }
    }

    /**
     * Extra `use` lines the generated import needs for foreign key resolution.
     *
     * @param  array<string, mixed>  $request
     */
    protected function additionalImports(array $request): string
    {
        $imports = '';

        foreach ($request['fields'] as $i => $field) {
            if (($request['column_types'][$i] ?? '') != 'foreignId') {
                continue;
            }

            $constrain = (string) ($request['constrains'][$i] ?? '');

            if ($constrain === '') {
                continue;
            }

            $constrainPath = GeneratorUtils::getModelLocation(model: $constrain);
            $constrainName = GeneratorUtils::setModelName(model: $constrain);
            $fullyQualified = 'App\\Models\\'.($constrainPath ? $constrainPath.'\\' : '').$constrainName;
            $useLine = "use {$fullyQualified};\n";

            if (! str_contains(haystack: $imports, needle: $useLine)) {
                $imports .= $useLine;
            }
        }

        return $imports;
    }

    /**
     * One prepareForValidation() statement normalizing an exported value back
     * to the format the database column expects, or '' when none is needed.
     *
     * @param  array<string, mixed>  $request
     */
    protected function prepareForValidationLine(array $request, int $index, string $snake): string
    {
        $columnType = $request['column_types'][$index] ?? '';
        $inputType = $request['input_types'][$index] ?? '';
        $indent = '        ';

        if ($columnType == 'foreignId') {
            $constrain = (string) ($request['constrains'][$index] ?? '');

            if ($constrain === '') {
                return '';
            }

            $constrainModel = GeneratorUtils::setModelName(model: $constrain);
            $displayColumn = GeneratorUtils::getColumnAfterId(table: GeneratorUtils::setModelName(model: $constrain, style: 'default'));

            return $indent."if (isset(\$row['{$snake}']) && filled(\$row['{$snake}']) && ! is_numeric(\$row['{$snake}'])) {\n"
                .$indent."    \$row['{$snake}'] = {$constrainModel}::where('{$displayColumn}', \$row['{$snake}'])->value('id');\n"
                .$indent."}\n";
        }

        if ($columnType == 'boolean') {
            return $indent."if (array_key_exists('{$snake}', \$row)) {\n"
                .$indent."    \$row['{$snake}'] = in_array(\$row['{$snake}'], [true, 1, '1', 'TRUE', 'True', 'true', 'Yes', 'yes'], true) ? true : (in_array(\$row['{$snake}'], [false, 0, '0', 'FALSE', 'False', 'false', '', null, 'No', 'no'], true) ? false : \$row['{$snake}']);\n"
                .$indent."}\n";
        }

        if ($columnType == 'json') {
            return $indent."if (isset(\$row['{$snake}']) && is_string(\$row['{$snake}']) && str_starts_with(trim(\$row['{$snake}']), '[')) {\n"
                .$indent."    \$decoded = json_decode(json: \$row['{$snake}'], associative: true);\n"
                .$indent."    \$row['{$snake}'] = is_array(\$decoded) ? \$decoded : \$row['{$snake}'];\n"
                .$indent."}\n";
        }

        if ($columnType == 'date' && $inputType == 'month') {
            return $indent."if (isset(\$row['{$snake}']) && filled(\$row['{$snake}'])) {\n"
                .$indent."    try { \$row['{$snake}'] = Carbon::createFromFormat(format: config(key: 'generator.format.month', default: 'Y/m'), time: (string) \$row['{$snake}'])->format(format: 'Y-m'); } catch (\\Throwable) {}\n"
                .$indent."}\n";
        }

        if ($columnType == 'date') {
            return $indent."if (isset(\$row['{$snake}']) && filled(\$row['{$snake}'])) {\n"
                .$indent."    try { \$row['{$snake}'] = Carbon::createFromFormat(format: config(key: 'generator.format.date', default: 'Y-m-d'), time: (string) \$row['{$snake}'])->format(format: 'Y-m-d'); } catch (\\Throwable) {}\n"
                .$indent."}\n";
        }

        if ($columnType == 'time') {
            return $indent."if (isset(\$row['{$snake}']) && filled(\$row['{$snake}'])) {\n"
                .$indent."    try { \$row['{$snake}'] = Carbon::createFromFormat(format: config(key: 'generator.format.time', default: 'H:i'), time: (string) \$row['{$snake}'])->format(format: 'H:i:s'); } catch (\\Throwable) {}\n"
                .$indent."}\n";
        }

        if ($columnType == 'dateTime') {
            return $indent."if (isset(\$row['{$snake}']) && filled(\$row['{$snake}'])) {\n"
                .$indent."    try { \$row['{$snake}'] = Carbon::createFromFormat(format: config(key: 'generator.format.datetime', default: 'Y-m-d H:i:s'), time: (string) \$row['{$snake}'])->format(format: 'Y-m-d H:i:s'); } catch (\\Throwable) {}\n"
                .$indent."}\n";
        }

        return '';
    }
}
