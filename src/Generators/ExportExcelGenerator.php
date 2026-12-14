<?php

namespace EvdigiIna\Generator\Generators;

class ExportExcelGenerator
{
    /**
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        if (isset($request['generate_export']) && $request['generate_export'] == 'on') {
            $path = GeneratorUtils::getModelLocation(model: $request['model']);
            $modelPath = $path ? "$path\\" : '';
            $modelNameSingularPascalCase = GeneratorUtils::singularPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default'));

            $headings = '';
            $map = '';
            $relations = '';

            if (in_array(needle: 'foreignId', haystack: $request['column_types'])) {
                $relations .= 'with(relations: [';

                foreach ($request['constrains'] as $i => $c) {
                    if ($c) {
                        // remove path or '/' if exists
                        $constrainName = GeneratorUtils::setModelName(model: $request['constrains'][$i]);

                        $constrainSnakeCase = GeneratorUtils::relationNameFromField(field: $request['fields'][$i]);
                        $selectedColumns = GeneratorUtils::selectColumnAfterIdAndIdItself(table: $constrainName);

                        /**
                         * will generate something like:
                         *
                         * 'user:id,name',
                         */
                        $relations .= "'$constrainSnakeCase:$selectedColumns', ";
                    }
                }

                $relations .= '])';
            } else {
                $relations .= 'query()';
            }

            foreach ($request['fields'] as $i => $f) {
                if ($i >= 1) {
                    $headings .= "\t\t\t";
                    $map .= "\t\t\t";
                }

                /**
                 * will generate something like:
                 *
                 * $row->user?->name,
                 */
                switch ($request['column_types'][$i]) {
                    case 'foreignId':
                        $constrainModel = GeneratorUtils::setModelName(model: $request['constrains'][$i], style: 'default');

                        $map .= '$row->'.GeneratorUtils::relationNameFromField(field: $f).'?->'.GeneratorUtils::getColumnAfterId(table: $constrainModel).',';
                        $headings .= "'".GeneratorUtils::foreignKeyLabel(field: $f)."',";
                        break;
                    case 'time':
                        $map .= '$row->'.str(string: $f)->snake()."?->format('".config(key: 'generator.format.time', default: 'H:i')."'),";
                        $headings .= "'".GeneratorUtils::cleanSingularUcWords(string: $f)."',";
                        break;
                    case 'dateTime':
                        $map .= '$row->'.str(string: $f)->snake()."?->format('".config(key: 'generator.format.datetime', default: 'Y-m-d-H:i')."'),";
                        $headings .= "'".GeneratorUtils::cleanSingularUcWords(string: $f)."',";
                        break;
                    case 'date':
                        if ($request['input_types'][$i] == 'date') {
                            $map .= '$row->'.str(string: $f)->snake()."?->format('".config(key: 'generator.format.date', default: 'Y-m-d')."'),";
                            $headings .= "'".GeneratorUtils::cleanSingularUcWords(string: $f)."',";
                        } else {
                            $map .= '$row->'.str(string: $f)->snake()."?->format('".config(key: 'generator.format.month', default: 'Y-m')."'),";
                            $headings .= "'".GeneratorUtils::cleanSingularUcWords(string: $f)."',";
                        }
                        break;
                    case 'char':
                        // week/month/color on char columns are raw strings (no date cast).
                        $map .= '$row->'.str(string: $f)->snake().',';
                        $headings .= "'".GeneratorUtils::cleanSingularUcWords(string: $f)."',";
                        break;
                    case 'enum':
                        // An enum column cast to a PHP enum returns an object, which
                        // PhpSpreadsheet cannot bind; write its backing value instead.
                        if (isset($request['generate_enum']) && $request['generate_enum'] == 'on') {
                            $map .= '$row->'.str(string: $f)->snake().'?->value,';
                        } else {
                            $map .= '$row->'.str(string: $f)->snake().',';
                        }

                        $headings .= "'".GeneratorUtils::cleanSingularUcWords(string: $f)."',";
                        break;
                    case 'json':
                        // A json column is cast to an array, so it needs encoding
                        // before it can be written to a cell.
                        $jsonField = str(string: $f)->snake();
                        $map .= '$row->'.$jsonField.' ? json_encode(value: $row->'.$jsonField.') : null,';
                        $headings .= "'".GeneratorUtils::cleanSingularUcWords(string: $f)."',";
                        break;
                    default:
                        $map .= '$row->'.str(string: $f)->snake().',';
                        $headings .= "'".GeneratorUtils::cleanSingularUcWords(string: $f)."',";
                        break;
                }

                if ($i + 1 < count(value: $request['fields'])) {
                    $headings .= "\n";
                    $map .= "\n";
                }
            }

            $template = GeneratorUtils::replaceStub(stubName: 'export', replaces: [
                'modelPath' => "App\Models\\".$modelPath.$modelNameSingularPascalCase,
                'modelName' => $modelNameSingularPascalCase,
                'headings' => $headings,
                'map' => $map,
                'relations' => $relations,
                'modelNamePlural' => GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                'namespaceLocation' => $path ? '\\'.$path : '',
                'dateTimeFormat' => config(key: 'generator.format.datetime', default: 'Y-m-d H:i:s'),
            ]);

            $exportFolder = $path ? 'Exports/'.GeneratorUtils::getModelLocationPath(model: $request['model']) : 'Exports';

            GeneratorUtils::checkFolder(path: app_path(path: $exportFolder));

            file_put_contents(filename: app_path(path: $exportFolder.'/'.GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')).'Export.php'), data: $template);
        }
    }
}
