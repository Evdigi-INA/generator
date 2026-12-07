<?php

namespace EvdigiIna\Generator\Generators\Views;

use EvdigiIna\Generator\Generators\GeneratorUtils;

class ShowViewGenerator
{
    /**
     * Generate a show view.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
        $path = GeneratorUtils::getModelLocation(model: $request['model']);
        $pathOnDisk = GeneratorUtils::getModelLocationPath(model: $request['model']);

        $modelNamePluralKebabCase = GeneratorUtils::pluralKebabCase(string: $model);
        $modelNameSingularCamelCase = GeneratorUtils::singularCamelCase(string: $model);

        $row = $this->generateTableRows(request: $request, model: $model, modelName: $modelNameSingularCamelCase);

        $template = GeneratorUtils::replaceStub(
            replaces: [
                'modelNamePluralUcWords' => GeneratorUtils::cleanPluralUcWords(string: $model),
                'modelNameSingularLowerCase' => GeneratorUtils::cleanSingularLowerCase(string: $model),
                'modelNamePluralKebabCase' => $modelNamePluralKebabCase,
                'modelNameSingularCamelCase' => $modelNameSingularCamelCase,
                'row' => $row,
                'dateTimeFormat' => config(key: 'generator.format.datetime', default: 'Y-m-d H:i:s'),
            ],
            stubName: empty($request['is_simple_generator']) ? 'views/show' : 'views/simple/show'
        );

        $this->saveTemplate(template: $template, path: $path, modelName: $modelNamePluralKebabCase);
    }

    /**
     * Generate table rows for the view.
     *
     * @param  array<string, mixed>  $request
     */
    private function generateTableRows(array $request, string $model, string $modelName): string
    {
        $row = '';
        $totalFields = count(value: $request['fields']);
        $dateTimeFormat = config(key: 'generator.format.datetime', default: 'Y-m-d H:i:s');

        foreach ($request['fields'] as $i => $field) {
            if ($request['input_types'][$i] !== 'password') {
                $row .= $this->generateTableRow(request: $request, i: $i, field: $field, model: $model, modelName: $modelName, dateTimeFormat: $dateTimeFormat);

                if ($i + 1 !== $totalFields) {
                    $row .= "\n";
                }
            }
        }

        return $row;
    }

    /**
     * Generate a single table row.
     *
     * @param  array<string, mixed>  $request
     */
    private function generateTableRow(array $request, int $i, string $field, string $model, string $modelName, string $dateTimeFormat): string
    {
        $fieldUcWords = GeneratorUtils::cleanUcWords(string: $field);
        $fieldSnakeCase = str(string: $field)->snake();
        $columnType = $request['column_types'][$i] ?? 'string';
        $row = '';

        if ($request['input_types'][$i] == 'week' && $columnType !== 'date') {
            return "<tr>
                    <td class=\"fw-bold\">{{ __(key: '$fieldUcWords') }}</td>
                    <td>{{ $".$modelName."->$fieldSnakeCase }}</td>
                </tr>";
        }

        if ($request['input_types'][$i] == 'month' && $columnType !== 'date') {
            return "<tr>
                    <td class=\"fw-bold\">{{ __(key: '$fieldUcWords') }}</td>
                    <td>{{ $".$modelName."->$fieldSnakeCase }}</td>
                </tr>";
        }

        if (isset($request['file_types'][$i]) && $request['file_types'][$i] === 'image') {
            $row .= $this->generateImageRow(field: $field, model: $model, fieldUcWords: $fieldUcWords);
        } elseif ($request['input_types'][$i] === 'file') {
            $row .= $this->generateFileRow(field: $field, model: $model, fieldUcWords: $fieldUcWords);
        } else {
            $row .= match ($request['column_types'][$i]) {
                'foreignId' => $this->generateForeignIdRow(request: $request, i: $i, modelName: $modelName),
                'date' => $this->generateDateRow(request: $request, i: $i, modelName: $modelName, fieldUcWords: $fieldUcWords, fieldSnakeCase: $fieldSnakeCase),
                'dateTime' => "<tr>
                                <td class=\"fw-bold\">{{ __(key: '$fieldUcWords') }}</td>
                                <td>{{ isset($".$modelName."->$fieldSnakeCase) ? $".$modelName.'->'.$fieldSnakeCase."?->format(\"$dateTimeFormat\") : '' }}</td>
                               </tr>",
                'boolean' => $this->generateBooleanRow(field: $field, model: $model),
                'time' => $this->generateTimeRow(modelName: $modelName, fieldUcWords: $fieldUcWords, fieldSnakeCase: $fieldSnakeCase),
                default => $this->generateDefaultRow(request: $request, i: $i, modelName: $modelName, fieldUcWords: $fieldUcWords, fieldSnakeCase: $fieldSnakeCase, columnType: $columnType),
            };
        }

        return $row;
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function generateDefaultRow(array $request, int $i, string $modelName, string $fieldUcWords, string $fieldSnakeCase, string $columnType = 'string'): string
    {
        if ($request['input_types'][$i] == 'week' && $columnType === 'date') {
            $weekFormat = config(key: 'generator.format.week', default: 'Y-\WW');

            return "<tr>
                    <td class=\"fw-bold\">{{ __(key: '$fieldUcWords') }}</td>
                    <td>{{ isset($".$modelName."->$fieldSnakeCase) ? $".$modelName.'->'.$fieldSnakeCase."?->format(\"$weekFormat\") : '' }}</td>
                </tr>";
        }

        if ($request['input_types'][$i] == 'color') {
            return $this->generateColorRow(field: $fieldUcWords, model: $modelName);
        }

        return "<tr>
                    <td class=\"fw-bold\">{{ __(key: '$fieldUcWords') }}</td>
                    <td>{{ $".$modelName."->$fieldSnakeCase }}</td>
                </tr>";
    }

    /**
     * Generate a row for image fields.
     */
    private function generateImageRow(string $field, string $model, string $fieldUcWords): string
    {
        return GeneratorUtils::replaceStub(
            replaces: [
                'fieldUcWords' => $fieldUcWords,
                'fieldSnakeCase' => str($field)->snake()->toString(),
                'modelCamelCase' => GeneratorUtils::singularCamelCase($model),
            ],
            stubName: 'views/show/image'
        );
    }

    /**
     * Generate a row for non-image file fields (PDF, DOCX, ...).
     */
    private function generateFileRow(string $field, string $model, string $fieldUcWords): string
    {
        return GeneratorUtils::replaceStub(
            replaces: [
                'fieldUcWords' => $fieldUcWords,
                'fieldSnakeCase' => str($field)->snake()->toString(),
                'modelCamelCase' => GeneratorUtils::singularCamelCase($model),
            ],
            stubName: 'views/show/file'
        );
    }

    private function generateColorRow(string $field, string $model): string
    {
        return GeneratorUtils::replaceStub(
            replaces: [
                'fieldUcWords' => GeneratorUtils::cleanUcWords($field),
                'fieldSnakeCase' => str($field)->snake()->toString(),
                'modelCamelCase' => GeneratorUtils::singularCamelCase($model),
            ],
            stubName: 'views/show/color'
        );
    }

    private function generateBooleanRow(string $field, string $model): string
    {
        return GeneratorUtils::replaceStub(
            replaces: [
                'fieldUcWords' => GeneratorUtils::cleanUcWords($field),
                'fieldSnakeCase' => str($field)->snake()->toString(),
                'modelCamelCase' => GeneratorUtils::singularCamelCase($model),
            ],
            stubName: 'views/show/boolean'
        );
    }

    /**
     * Generate a row for foreign ID fields.
     *
     * @param  array<string, mixed>  $request
     */
    private function generateForeignIdRow(array $request, int $i, string $modelName): string
    {
        $constrainModel = GeneratorUtils::setModelName(model: $request['constrains'][$i], style: 'default');
        $relationName = GeneratorUtils::relationNameFromField(field: $request['fields'][$i]);

        return "<tr>
                    <td class=\"fw-bold\">{{ __(key: '".GeneratorUtils::cleanSingularUcWords(string: $constrainModel)."') }}</td>
                    <td>{{ $".$modelName.'->'.$relationName.' ? $'.$modelName.'->'.$relationName.'->'.GeneratorUtils::getColumnAfterId($constrainModel)." : '' }}</td>
                </tr>";
    }

    /**
     * Generate a row for date fields.
     *
     * @param  array<string, mixed>  $request
     */
    private function generateDateRow(array $request, int $i, string $modelName, string $fieldUcWords, string $fieldSnakeCase): string
    {
        $dateFormat = match ($request['input_types'][$i]) {
            'month' => config(key: 'generator.format.month', default: 'Y/m'),
            default => config(key: 'generator.format.date', default: 'd/m/Y'),
        };

        return "<tr>
                    <td class=\"fw-bold\">{{ __(key: '$fieldUcWords') }}</td>
                    <td>{{ isset($".$modelName."->$fieldSnakeCase) ? $".$modelName.'->'.$fieldSnakeCase."?->format(\"$dateFormat\") : '' }}</td>
                </tr>";
    }

    /**
     * Generate a row for time fields.
     */
    private function generateTimeRow(string $modelName, string $fieldUcWords, string $fieldSnakeCase): string
    {
        $timeFormat = config(key: 'generator.format.time', default: 'H:i');

        return "<tr>
                    <td class=\"fw-bold\">{{ __(key: '$fieldUcWords') }}</td>
                    <td>{{ isset($".$modelName."->$fieldSnakeCase) ? $".$modelName.'->'.$fieldSnakeCase."?->format(\"$timeFormat\") : '' }}</td>
                </tr>";
    }

    /**
     * Save the generated template to the specified path.
     */
    private function saveTemplate(string $template, string $path, string $modelName): void
    {
        $folder = str_replace(search: '\\', replace: '/', subject: $path);
        $viewPath = $path ? resource_path(path: '/views/'.strtolower(string: $folder)."/$modelName") : resource_path(path: "/views/$modelName");
        GeneratorUtils::checkFolder(path: $viewPath);
        file_put_contents(filename: "$viewPath/show.blade.php", data: $template);
    }
}
