<?php

namespace EvdigiIna\Generator\Generators\Views\Concerns;

use EvdigiIna\Generator\Generators\GeneratorUtils;

trait GeneratesImagePreview
{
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
