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

            $fields = [];
            $rules = [];
            $prepareForValidation = '';
            $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');

            foreach ($request['fields'] as $i => $field) {
                $snake = (string) str(string: $field)->snake();

                if (($request['input_types'][$i] ?? '') === 'password') {
                    continue;
                }

                if (in_array(needle: $request['column_types'][$i] ?? '', haystack: ['file'], strict: true) || ($request['input_types'][$i] ?? '') == 'file') {
                    $fields[] = "'{$snake}' => isset(\$row['{$snake}']) && filled(\$row['{$snake}']) ? basename(parse_url((string) \$row['{$snake}'], PHP_URL_PATH) ?? (string) \$row['{$snake}']) : null";

                    continue;
                }

                $fields[] = "'{$snake}' => \$row['{$snake}'] ?? null";
                $rules[] = "'{$snake}' => [".$this->buildRules(request: $request, index: $i, snake: $snake, model: $model).'],';
                $prepareForValidation .= $this->prepareForValidationLine(request: $request, index: $i, snake: $snake);
            }

            $fields = implode(",\n            ", $fields);
            $rules = implode("\n            ", $rules);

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
     * Build a single validation rule array body for an imported row field.
     *
     * @param  array<string, mixed>  $request
     */
    protected function buildRules(array $request, int $index, string $snake, string $model): string
    {
        $rules = [($request['requireds'][$index] ?? null) == 'yes' ? "'required'" : "'nullable'"];
        $input = $request['input_types'][$index] ?? '';
        $column = $request['column_types'][$index] ?? 'string';
        $table = GeneratorUtils::pluralSnakeCase(string: $model);

        $rules = array_merge($rules, match ($input) {
            'url' => ["'url'"],
            'email' => ["'email'"],
            'date' => ["'date_format:Y-m-d'"],
            'month' => ["'date_format:Y-m'"],
            'time' => ["'date_format:H:i:s'"],
            'datetime-local' => ["'date_format:Y-m-d H:i:s'"],
            'week' => ["'string'"],
            'text', 'textarea' => ["'string'"],
            'number', 'range' => ["'numeric'"],
            default => [],
        });

        $rules = array_merge($rules, match ($column) {
            'enum' => [$this->enumRule(request: $request, index: $index, model: $model, snake: $snake)],
            'uuid' => ["'uuid'"],
            'json' => ["'array'"],
            'unsignedInteger', 'unsignedBigInteger' => ["'numeric'"],
            'boolean' => ["'boolean'"],
            'year' => ["'numeric'", "'date_format:Y'"],
            'foreignId' => [$this->foreignKeyRule(request: $request, index: $index)],
            default => [],
        });

        $min = $request['min_lengths'][$index] ?? 0;
        $max = $request['max_lengths'][$index] ?? 0;

        if ($input === 'range' && $max) {
            $rules[] = "'between:{$min},{$max}'";
        } elseif (in_array($column, ['string', 'text', 'char', 'varchar', 'tinytext', 'mediumtext', 'longtext'], true) && $min && $max) {
            $rules[] = "'min:{$min}'";
            $rules[] = "'max:{$max}'";
        }

        if ($input === 'email' || ! empty($request['uniques'][$index])) {
            $rules[] = "Rule::unique('{$table}', '{$snake}')";
        }

        return implode(', ', array_unique($rules));
    }

    /**
     * Enum validation rule matching the generated enum when present.
     *
     * @param  array<string, mixed>  $request
     */
    private function enumRule(array $request, int $index, string $model, string $snake): string
    {
        if (GeneratorUtils::usesGeneratedEnum(request: $request, index: $index)) {
            $enumName = GeneratorUtils::singularPascalCase($model).GeneratorUtils::singularPascalCase($snake);

            return "Rule::enum(\\App\\Enums\\{$enumName}::class)";
        }

        $options = array_map(
            static fn (string $option): string => var_export($option, true),
            explode('|', (string) ($request['select_options'][$index] ?? '')),
        );

        return 'Rule::in(['.implode(', ', $options).'])';
    }

    /**
     * Existing related row rule for a foreign key import column.
     *
     * @param  array<string, mixed>  $request
     */
    private function foreignKeyRule(array $request, int $index): string
    {
        $constrain = (string) ($request['constrains'][$index] ?? '');
        $table = GeneratorUtils::relatedTableName(constrain: $constrain)
            ?? GeneratorUtils::pluralSnakeCase(string: GeneratorUtils::setModelName(model: $constrain));

        return "Rule::exists('{$table}', 'id')";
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
