<?php

namespace EvdigiIna\Generator\Generators;

use Illuminate\Support\Facades\Schema;

class ViewComposerGenerator
{
    /**
     * Generate view composer on viewServiceProvider, if any belongsTo relation.
     */
    public function generate(array $request): void
    {
        if (in_array(needle: 'foreignId', haystack: $request['column_types'], strict: true)) {
            $template = '';

            $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
            $viewPath = GeneratorUtils::getModelLocation(model: $request['model']);
            $path = app_path(path: 'Providers/ViewComposerServiceProvider.php');

            if (! file_exists($path)) {
                return;
            }

            $content = file_get_contents(filename: $path);

            foreach ($request['column_types'] as $i => $dataType) {
                if ($dataType == 'foreignId') {
                    // remove '/' or sub folders
                    $constrainModel = GeneratorUtils::setModelName(model: $request['constrains'][$i]);

                    $relatedModelPath = GeneratorUtils::getModelLocation(model: $request['constrains'][$i]);
                    $table = GeneratorUtils::pluralSnakeCase(string: $constrainModel);

                    if ($relatedModelPath != '') {
                        $relatedModelPath = "\App\Models\\$relatedModelPath\\$constrainModel";
                    } else {
                        $relatedModelPath = "\App\Models\\".GeneratorUtils::singularPascalCase(string: $constrainModel);
                    }

                    $allColumns = Schema::hasTable($table) ? Schema::getColumnListing($table) : [];

                    $fieldsSelect = isset($allColumns[1]) ? "'id', '{$allColumns[1]}'" : "'id'";

                    $viewPathKey = $viewPath != '' ? str_replace(search: '\\', replace: '.', subject: strtolower(string: $viewPath)).'.' : '';

                    // Skip a relation that is already composed, so a second run does not duplicate it.
                    if (str_contains($content, "'{$viewPathKey}".GeneratorUtils::pluralKebabCase(string: $model).".create'")) {
                        continue;
                    }

                    if ($i > 1) {
                        $template .= "\t\t";
                    }

                    $template .= GeneratorUtils::replaceStub(
                        replaces: [
                            'modelNamePluralKebabCase' => GeneratorUtils::pluralKebabCase(string: $model),
                            'constrainsPluralCamelCase' => GeneratorUtils::pluralCamelCase(string: $constrainModel),
                            'constrainsSingularPascalCase' => GeneratorUtils::singularPascalCase(string: $constrainModel),
                            'fieldsSelect' => $fieldsSelect,
                            'relatedModelPath' => $relatedModelPath,
                            'viewPath' => $viewPath != '' ? str_replace(search: '\\', replace: '.', subject: strtolower(string: $viewPath)).'.' : '',
                        ],
                        stubName: 'view-composer'
                    );
                }
            }
            if ($template === '') {
                return;
            }

            $lastBrace = strrpos(haystack: $content, needle: '}');

            if ($lastBrace === false) {
                return;
            }
            $viewProviderTemplate = substr(string: $content, offset: 0, length: $lastBrace)."\n\n\t\t".$template."\n\t}\n}\n".substr(string: $content, offset: $lastBrace + 1);

            file_put_contents(filename: $path, data: $viewProviderTemplate);
        }
    }
}
