<?php

declare(strict_types=1);

namespace EvdigiIna\Generator\Generators;

use EvdigiIna\Generator\Enums\GeneratorVariant;

class TestGenerator
{
    /**
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        if (empty($request['generate_tests'])) {
            return;
        }

        $model = GeneratorUtils::setModelName($request['model'], 'default');
        $name = GeneratorUtils::singularPascalCase($model);
        $pluralKebab = GeneratorUtils::pluralKebabCase($model);
        $singularCamel = GeneratorUtils::singularCamelCase($model);
        $pluralPascal = GeneratorUtils::pluralPascalCase($model);
        $location = GeneratorUtils::getModelLocation($request['model']);

        $path = base_path("tests/Feature/{$pluralPascal}");
        GeneratorUtils::checkFolder($path);

        $requiredFields = $this->requiredFields($request);
        $pest = $this->usesPest();

        $content = GeneratorUtils::replaceStub(
            replaces: [
                '{{ modelName }}' => $name,
                '{{ modelLocation }}' => $location !== '' ? $location.'\\' : '',
                '{{ modelPluralPascal }}' => $pluralPascal,
                '{{ modelPluralKebab }}' => $pluralKebab,
                '{{ modelSingularCamel }}' => $singularCamel,
                '{{ modelSingularKebab }}' => GeneratorUtils::singularKebabCase($model),
                '{{ modelSingularSnake }}' => GeneratorUtils::singularSnakeCase($model),
                '{{ modelPluralSnake }}' => GeneratorUtils::pluralSnakeCase($model),
                '{{ requiredFields }}' => $requiredFields,
                '{{ validationTest }}' => $this->validationTest($request, $requiredFields, $pluralKebab, $pest),
                '{{ deleteAssertion }}' => empty($request['soft_delete']) ? 'assertModelMissing' : 'assertSoftDeleted',
            ],
            stubName: $this->stubName($pest)
        );

        $content = preg_replace("/\n{3,}/", "\n\n", $content);

        file_put_contents("{$path}/{$name}Test.php", $content);
    }

    /**
     * The single form variant only registers index and store, so its test has two cases.
     */
    private function stubName(bool $pest): string
    {
        $singleForm = GeneratorUtils::checkGeneratorVariant() === GeneratorVariant::SINGLE_FORM->value;

        if ($singleForm) {
            return $pest ? 'test-single-form' : 'test-single-form-phpunit';
        }

        return $pest ? 'test' : 'test-phpunit';
    }

    /**
     * Pest runs the test file itself, PHPUnit needs a class, and every Pest project
     * has tests/Pest.php, so that file is the marker we trust.
     */
    private function usesPest(): bool
    {
        return file_exists(base_path('tests/Pest.php'));
    }

    /**
     * Only fields that are actually required are posted, so the test cannot fail
     * on a nullable field or on a field the form does not submit.
     *
     * @param  array<string, mixed>  $request
     */
    private function requiredFields(array $request): string
    {
        $fields = [];

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') === 'yes') {
                $fields[] = $request['fields'][$index];
            }
        }

        if ($fields === [] && isset($request['fields'][0])) {
            $fields[] = $request['fields'][0];
        }

        return implode(', ', array_map(fn (string $field): string => "'".$field."'", $fields));
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function validationTest(array $request, string $requiredFields, string $pluralKebab, bool $pest): string
    {
        $hasRequiredField = false;

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') === 'yes') {
                $hasRequiredField = true;
            }
        }

        if (! $hasRequiredField || $requiredFields === '') {
            return '';
        }

        if (! $pest) {
            return "    public function test_it_validates_required_fields(): void\n"
                ."    {\n"
                ."        \$response = \$this->post('/{$pluralKebab}', []);\n\n"
                .'        $response->assertSessionHasErrors(['.$requiredFields."]);\n"
                ."    }\n";
        }

        return "it('validates required fields', function () {\n"
            ."    \$response = \$this->post('/{$pluralKebab}', []);\n\n"
            .'    $response->assertSessionHasErrors(['.$requiredFields."]);\n"
            ."});\n";
    }
}
