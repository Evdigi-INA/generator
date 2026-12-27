<?php

namespace EvdigiIna\Generator\Generators\Views;

use EvdigiIna\Generator\Generators\GeneratorUtils;

class IndexViewGenerator
{
    /**
     * Generate an index view.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
        $path = GeneratorUtils::getModelLocation(model: $request['model']);
        $pathOnDisk = GeneratorUtils::getModelLocationPath(model: $request['model']);

        $modelNamePluralUcWords = GeneratorUtils::cleanPluralUcWords($model);
        $modelNamePluralKebabCase = GeneratorUtils::pluralKebabCase($model);
        $modelNamePluralLowerCase = GeneratorUtils::cleanPluralLowerCase($model);
        $modelNamePluralCamelCase = GeneratorUtils::pluralCamelCase($model);
        $modelNameSingularLowercase = GeneratorUtils::cleanSingularLowerCase($model);

        $usePagination = isset($request['index_type']) && $request['index_type'] === 'pagination' && ! empty($request['generate_type']) && $request['generate_type'] != 'api' && GeneratorUtils::checkGeneratorVariant() != GeneratorUtils::isGenerateApi();

        if ($usePagination) {
            $this->generatePaginationView($request, $model, $path, $pathOnDisk);

            return;
        }

        $thColumns = '';
        $tdColumns = '';
        $totalFields = count($request['fields']);

        foreach ($request['fields'] as $i => $field) {
            if ($request['input_types'][$i] != 'password') {
                /**
                 * will generate something like:
                 * <th>{{ __(key: 'Price') }}</th>
                 */
                if ($request['column_types'][$i] != 'foreignId') {
                    $thColumns .= "<th>{{ __(key: '".GeneratorUtils::cleanUcWords($field)."') }}</th>";
                }

                if ($request['input_types'][$i] == 'file' && ($request['file_types'][$i] ?? 'image') === 'image') {
                    /**
                     * will generate something like:
                     * {
                     *    data: 'photo',
                     *    name: 'photo',
                     *    orderable: false,
                     *    searchable: false,
                     *    render: function(data) {
                     *        return `<div class="avatar">
                     *            <img src="${data}" alt="Photo"/>
                     *        </div>`;
                     *    }
                     * },
                     */
                    $imgStyle = '';
                    if (isset($request['is_simple_generator'])) {
                        $imgStyle = 'class="rounded" width="50" height="40" style="object-fit: cover"';
                    }

                    $tdColumns .= "{
                    data: '".str()->snake($field)."',
                    name: '".str()->snake($field)."',
                    orderable: false,
                    searchable: false,
                    render: function(data) {
                        return `<div class=\"avatar\">
                            <img src=\"".'$'.'{data}" alt="'.GeneratorUtils::cleanSingularUcWords($field)."\" $imgStyle />
                        </div>`;
                        }
                    },";
                } elseif ($request['input_types'][$i] == 'file') {
                    $tdColumns .= GeneratorUtils::replaceStub(
                        replaces: [
                            'fieldSnakeCase' => str()->snake($field),
                        ],
                        stubName: 'views/index/file'
                    );
                } elseif ($request['input_types'][$i] == 'color') {
                    $tdColumns .= GeneratorUtils::replaceStub(
                        replaces: [
                            'fieldSnakeCase' => str()->snake($field),
                        ],
                        stubName: 'views/index/color'
                    );
                } elseif ($request['column_types'][$i] == 'boolean') {
                    $tdColumns .= GeneratorUtils::replaceStub(
                        replaces: [
                            'fieldSnakeCase' => str()->snake($field),
                        ],
                        stubName: 'views/index/boolean'
                    );
                } elseif ($request['column_types'][$i] == 'foreignId') {
                    // remove '/' or sub folders
                    $constrainModel = GeneratorUtils::setModelName($request['constrains'][$i], 'default');

                    $thColumns .= "<th>{{ __(key: '".GeneratorUtils::foreignKeyLabel($field)."') }}</th>";

                    /**
                     * will generate something like:
                     * {
                     *    data: 'user',
                     *    name: 'user.name'
                     * }
                     */
                    $relationName = GeneratorUtils::relationNameFromField(field: $field);

                    $tdColumns .= "{
                    data: '".$relationName."',
                    name: '".$relationName.'.'.GeneratorUtils::getColumnAfterId($constrainModel)."'
                },";
                } else {
                    /**
                     * will generate something like:
                     * {
                     *    data: 'price',
                     *    name: 'price'
                     * }
                     */
                    $tdColumns .= "{
                    data: '".str()->snake($field)."',
                    name: '".str()->snake($field)."',
                },";
                }

                if ($i + 1 != $totalFields) {
                    // add new line and tab
                    $thColumns .= "\n\t\t\t\t\t\t\t\t\t\t\t";
                    $tdColumns .= "\n\t\t\t\t";
                }
            }
        }

        $template = GeneratorUtils::replaceStub(
            replaces: [
                'modelNamePluralUcWords' => $modelNamePluralUcWords,
                'modelNamePluralKebabCase' => $modelNamePluralKebabCase,
                'modelNameSingularLowerCase' => $modelNameSingularLowercase,
                'modelNamePluralLowerCase' => $modelNamePluralLowerCase,
                'modelNamePluralCamelCase' => $modelNamePluralCamelCase,
                'modelNameSingularClean' => $modelNameSingularLowercase,
                'thColumns' => $thColumns,
                'tdColumns' => $tdColumns,
                'exportButton' => $this->generateExportButton(request: $request),
                'importButton' => $this->generateImportButton(request: $request),
            ],
            stubName: empty($request['is_simple_generator']) ? 'views/index' : 'views/simple/index'
        );

        switch ($path) {
            case '':
                GeneratorUtils::checkFolder(resource_path("/views/$modelNamePluralKebabCase"));
                file_put_contents(resource_path("/views/$modelNamePluralKebabCase/index.blade.php"), $template);
                break;
            default:
                $fullPath = resource_path('/views/'.strtolower(string: $pathOnDisk)."/$modelNamePluralKebabCase");
                GeneratorUtils::checkFolder($fullPath);
                file_put_contents("$fullPath/index.blade.php", $template);
                break;
        }
    }

    /**
     * @param  array<string, mixed>  $request
     */
    public function generateImportButton(array $request): string
    {
        if (isset($request['generate_import']) && $request['generate_import'] == 'on') {
            return GeneratorUtils::replaceStub(
                replaces: [
                    'modelNamePluralKebabCase' => GeneratorUtils::pluralKebabCase(GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                    'modelNameSingularClean' => GeneratorUtils::cleanSingularLowerCase(GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                ],
                stubName: 'views/import-button'
            );
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $request
     */
    protected function generatePaginationView(array $request, string $model, string $path, string $pathOnDisk): void
    {
        $modelNamePluralUcWords = GeneratorUtils::cleanPluralUcWords($model);
        $modelNamePluralKebabCase = GeneratorUtils::pluralKebabCase($model);
        $modelNamePluralLowerCase = GeneratorUtils::cleanPluralLowerCase($model);
        $modelNamePluralCamelCase = GeneratorUtils::pluralCamelCase($model);

        $viewPrefix = $path != '' ? str_replace(search: '\\', replace: '.', subject: strtolower(string: $pathOnDisk)).'.' : '';
        $thColumns = '';
        $tdRows = '';

        foreach ($request['fields'] as $i => $field) {
            if ($request['input_types'][$i] == 'password') {
                continue;
            }

            if ($request['column_types'][$i] != 'foreignId') {
                $thColumns .= "<th>{{ __(key: '".GeneratorUtils::cleanUcWords($field)."') }}</th>";
            } else {
                $constrainModel = GeneratorUtils::setModelName($request['constrains'][$i] ?? '', 'default');
                $thColumns .= "<th>{{ __(key: '".GeneratorUtils::foreignKeyLabel($field)."') }}</th>";
            }

            $cell = $this->paginationCell($request, $i, $field);
            $tdRows .= '    <td>'.$cell.'</td>';

            if ($i + 1 != count($request['fields'])) {
                $thColumns .= "\n                                    ";
                $tdRows .= "\n";
            }
        }

        $thColumns .= "\n                                    <th>{{ __(key: 'Created At') }}</th>\n                                    <th>{{ __(key: 'Action') }}</th>";
        $tdRows .= '    <td>{{ $item->created_at }}</td>'."\n    @include('{$viewPrefix}{$modelNamePluralKebabCase}.include.action', ['model' => \$item])";

        $template = GeneratorUtils::replaceStub(
            replaces: [
                'modelNamePluralUcWords' => $modelNamePluralUcWords,
                'modelNamePluralKebabCase' => $modelNamePluralKebabCase,
                'modelNamePluralLowerCase' => $modelNamePluralLowerCase,
                'modelNamePluralCamelCase' => $modelNamePluralCamelCase,
                'modelNameSingularClean' => GeneratorUtils::cleanSingularLowerCase($model),
                'thColumns' => $thColumns,
                'tdRows' => $tdRows,
                'exportButton' => $this->generateExportButton(request: $request),
                'importButton' => $this->generateImportButton(request: $request),
            ],
            stubName: empty($request['is_simple_generator']) ? 'views/index-pagination' : 'views/simple/index-pagination'
        );

        if ($path === '') {
            GeneratorUtils::checkFolder(resource_path("/views/$modelNamePluralKebabCase"));
            file_put_contents(resource_path("/views/$modelNamePluralKebabCase/index.blade.php"), $template);
        } else {
            $fullPath = resource_path('/views/'.strtolower(string: $pathOnDisk)."/$modelNamePluralKebabCase");
            GeneratorUtils::checkFolder($fullPath);
            file_put_contents("$fullPath/index.blade.php", $template);
        }
    }

    /**
     * @param  array<string, mixed>  $request
     */
    protected function paginationCell(array $request, int $index, string $field): string
    {
        $snake = str()->snake($field);

        if ($request['input_types'][$index] == 'file' && ($request['file_types'][$index] ?? 'image') === 'image') {
            return "{!! \$item->$snake ? '<img src=\"'.\$item->$snake.'\" width=\"50\" height=\"40\" style=\"object-fit: cover\">' : '' !!}";
        }

        if ($request['input_types'][$index] == 'file') {
            return "{!! \$item->$snake ? '<a href=\"'.\$item->$snake.'\" target=\"_blank\" class=\"btn btn-outline-primary btn-sm\"><i class=\"bi bi-file-earmark-arrow-down\"></i></a>' : '' !!}";
        }

        if (($request['input_types'][$index] ?? '') == 'color') {
            return "{!! \$item->$snake ? '<span class=\"d-inline-block rounded border align-middle me-1\" style=\"width:24px;height:24px;background-color:'.e(\$item->$snake).'\"></span> '.e(\$item->$snake) : '' !!}";
        }

        if ($request['column_types'][$index] == 'boolean') {
            return '{{ $item->'.$snake.' ? __(\'Yes\') : __(\'No\') }}';
        }

        if ($request['column_types'][$index] == 'foreignId') {
            $relationName = GeneratorUtils::relationNameFromField(field: $field);
            $constrainModel = GeneratorUtils::setModelName($request['constrains'][$index] ?? '', 'default');
            $columnAfterId = GeneratorUtils::getColumnAfterId(table: $constrainModel);

            return '{{ $item->'.$relationName.'?->'.$columnAfterId.' ?? \'\' }}';
        }

        if (in_array($request['column_types'][$index], ['date', 'time', 'dateTime'], true)) {
            return '{{ $item->'.$snake.'?->format(config(key: \'generator.format.date\', default: \'d/m/Y\')) ?? \'\' }}';
        }

        if (GeneratorUtils::usesGeneratedEnum(request: $request, index: $index)) {
            return '{{ $item->'.$snake.'?->label() ?? $item->'.$snake.' }}';
        }

        return '{{ $item->'.$snake.' }}';
    }

    /**
     * @param  array<string, mixed>  $request
     */
    public function generateExportButton(array $request): string
    {
        if (isset($request['generate_export']) && $request['generate_export'] == 'on') {
            return GeneratorUtils::replaceStub(
                replaces: [
                    'modelNamePluralKebabCase' => GeneratorUtils::pluralKebabCase(GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                    'modelNameSingularClean' => GeneratorUtils::cleanSingularLowerCase(GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                ],
                stubName: 'views/export-button'
            );
        }

        return '';
    }
}
