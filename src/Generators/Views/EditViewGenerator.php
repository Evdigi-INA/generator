<?php

namespace EvdigiIna\Generator\Generators\Views;

use EvdigiIna\Generator\Generators\GeneratorUtils;

class EditViewGenerator
{
    /**
     * Generate an edit view.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
        $path = GeneratorUtils::getModelLocation(model: $request['model']);
        $pathOnDisk = GeneratorUtils::getModelLocationPath(model: $request['model']);

        $modelNamePluralKebabCase = GeneratorUtils::pluralKebabCase(string: $model);
        $modelNameSingularLowerCase = GeneratorUtils::cleanSingularLowerCase(string: $model);
        $modelNameSingularCamelCase = GeneratorUtils::singularCamelCase(string: $model);

        $template = GeneratorUtils::replaceStub(
            replaces: [
                'modelNamePluralUcWords' => GeneratorUtils::cleanPluralUcWords(string: $model),
                'modelNameSingularLowerCase' => $modelNameSingularLowerCase,
                'modelNamePluralKebabCase' => $modelNamePluralKebabCase,
                'modelNameSingularCamelCase' => $modelNameSingularCamelCase,
                'enctype' => in_array(needle: 'file', haystack: $request['input_types']) ? ' enctype="multipart/form-data"' : '',
                'viewPath' => $path != '' ? str_replace(search: '\\', replace: '.', subject: strtolower(string: $pathOnDisk)).'.' : '',
                'imagePreviewJs' => $this->imagePreviewJs(request: $request),
            ],
            stubName: empty($request['is_simple_generator']) ? 'views/edit' : 'views/simple/edit'
        );

        if (! $path) {
            GeneratorUtils::checkFolder(path: resource_path(path: "/views/$modelNamePluralKebabCase"));
            file_put_contents(filename: resource_path(path: "/views/$modelNamePluralKebabCase/edit.blade.php"), data: $template);
        } else {
            $fullPath = resource_path(path: '/views/'.strtolower(string: $pathOnDisk)."/$modelNamePluralKebabCase");
            GeneratorUtils::checkFolder(path: $fullPath);
            file_put_contents(filename: $fullPath.'/edit.blade.php', data: $template);
        }
    }

    /**
     * Script that live-previews a chosen image in the form. Only included
     * when the form actually contains an image file input.
     *
     * @param  array<string, mixed>  $request
     */
    private function imagePreviewJs(array $request): string
    {
        foreach ($request['input_types'] as $i => $inputType) {
            if ($inputType === 'file' && ($request['file_types'][$i] ?? 'image') === 'image') {
                if (! empty($request['is_simple_generator'])) {
                    return '<script>
        document.addEventListener(\'DOMContentLoaded\', function () {
            document.querySelectorAll(\'input[type="file"][accept^="image/"]\').forEach(function (input) {
                input.addEventListener(\'change\', function () {
                    const preview = document.querySelector(\'img[data-preview-for="\' + input.id + \'"]\');

                    if (!preview || !input.files || !input.files[0]) {
                        return;
                    }

                    const reader = new FileReader();

                    reader.onload = function (e) {
                        preview.src = e.target.result;
                    };

                    reader.readAsDataURL(input.files[0]);
                });
            });
        });
    </script>';
                }

                return GeneratorUtils::getStub(path: 'views/forms/image-preview-js');
            }
        }

        return '';
    }
}
