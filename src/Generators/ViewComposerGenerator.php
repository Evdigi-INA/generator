<?php

namespace EvdigiIna\Generator\Generators;

use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ViewComposerGenerator
{
    /**
     * Generate view composer on viewServiceProvider, if any belongsTo relation.
     *
     * @param  array<string, mixed>  $request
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

            if ($content === false) {
                throw new RuntimeException(message: "Unable to read {$path}.");
            }

            $composedKeys = [];

            foreach ($request['column_types'] as $i => $dataType) {
                if ($dataType == 'foreignId') {
                    // remove '/' or sub folders
                    $constrainModel = GeneratorUtils::setModelName(model: $request['constrains'][$i]);
                    $relationKey = GeneratorUtils::pluralCamelCase(string: $constrainModel);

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

                    // Skip a relation that is already composed, so a second run does not duplicate it
                    // and two foreign keys to the same model do not emit the same key twice.
                    if (in_array(needle: $relationKey, haystack: $composedKeys, strict: true)
                        || (str_contains(haystack: $content, needle: "'{$viewPathKey}".GeneratorUtils::pluralKebabCase(string: $model).".create'")
                            && str_contains(haystack: $content, needle: "key: '{$relationKey}'"))) {
                        continue;
                    }

                    $composedKeys[] = $relationKey;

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
            $lastBrace = $this->bootBodyEnd($content);

            if ($lastBrace === null) {
                return;
            }

            $lines = explode("\n", $this->dedent($template));
            $indented = implode("\n", array_map(fn (string $line): string => trim($line) === '' ? '' : '        '.$line, $lines));
            $viewProviderTemplate = substr(string: $content, offset: 0, length: $lastBrace)
                ."\n".$indented."\n    "
                .substr(string: $content, offset: $lastBrace);

            file_put_contents(filename: $path, data: $viewProviderTemplate);
        }
    }

    /**
     * Remove the stub's own indentation so the block lines up inside boot().
     */
    private function dedent(string $code): string
    {
        $lines = explode("\n", trim($code));
        $min = null;

        foreach ($lines as $line) {
            if (trim($line) === '') {
                continue;
            }

            $indent = strlen($line) - strlen(ltrim($line));
            $min = $min === null ? $indent : min($min, $indent);
        }

        if ($min === null || $min === 0) {
            return implode("\n", $lines);
        }

        return implode("\n", array_map(fn (string $line): string => substr($line, $min), $lines));
    }

    /**
     * Offset of the brace that closes boot(), because the composer has to live inside it.
     */
    private function bootBodyEnd(string $content): ?int
    {
        $boot = strpos(haystack: $content, needle: 'function boot');

        if ($boot === false) {
            return null;
        }

        $open = strpos(haystack: $content, needle: '{', offset: $boot);

        if ($open === false) {
            return null;
        }

        $depth = 0;
        $length = strlen($content);

        for ($offset = $open; $offset < $length; $offset++) {
            if ($content[$offset] === '{') {
                $depth++;
            } elseif ($content[$offset] === '}') {
                $depth--;

                if ($depth === 0) {
                    return $offset;
                }
            }
        }

        return null;
    }
}
