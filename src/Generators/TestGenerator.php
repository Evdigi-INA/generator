<?php

declare(strict_types=1);

namespace EvdigiIna\Generator\Generators;

class TestGenerator
{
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

        $path = base_path("tests/Feature/{$pluralPascal}");
        GeneratorUtils::checkFolder($path);

        $indexes = $this->requiredFieldIndexes($request);
        $payload = $this->payloadLines($request, $indexes);

        $content = GeneratorUtils::replaceStub(
            replaces: [
                '{{ modelName }}' => $name,
                '{{ modelPluralPascal }}' => $pluralPascal,
                '{{ modelPluralKebab }}' => $pluralKebab,
                '{{ modelPluralKebabCase }}' => $pluralKebab,
                '{{ modelSingularCamel }}' => $singularCamel,
                '{{ modelSingularKebab }}' => GeneratorUtils::singularKebabCase($model),
                '{{ modelPluralSnake }}' => GeneratorUtils::pluralSnakeCase($model),
                '{{ payload }}' => $payload,
                '{{ validationTest }}' => $this->validationTest($request, $indexes, $pluralKebab),
                '{{ deleteAssertion }}' => empty($request['soft_delete']) ? 'assertModelMissing' : 'assertSoftDeleted',
            ],
            stubName: 'test'
        );

        file_put_contents("{$path}/{$name}Test.php", $content);
    }

    /**
     * Only fields that are actually required are posted, so the test cannot fail
     * on a nullable field or on a field the form does not submit.
     *
     * @return array<int, int>
     */
    private function requiredFieldIndexes(array $request): array
    {
        $indexes = [];

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') === 'yes') {
                $indexes[] = $index;
            }
        }

        if ($indexes === [] && isset($request['fields'][0])) {
            $indexes[] = 0;
        }

        return $indexes;
    }

    /**
     * @param  array<int, int>  $indexes
     */
    private function payloadLines(array $request, array $indexes): string
    {
        $lines = '';

        foreach ($indexes as $index) {
            $field = $request['fields'][$index];
            $value = $this->valueFor($request, $index);

            $lines .= "            '".$field."' => ".$value.",\n";
        }

        return $lines;
    }

    /**
     * A value that passes the generated validation rules for the given column.
     */
    private function valueFor(array $request, int $index): string
    {
        $field = (string) $request['fields'][$index];

        if (! empty($request['uniques'][$index]) && str_contains($field, 'email')) {
            return "'".str()->snake($field).'_'.'@example.com'."'";
        }

        return match ($request['column_types'][$index] ?? 'string') {
            'integer', 'tinyInteger', 'mediumInteger', 'bigInteger' => '1',
            'decimal', 'double', 'float' => '1.5',
            'boolean' => 'true',
            'date' => "'2024-01-01'",
            'time' => "'10:00:00'",
            'year' => "'2024'",
            'dateTime' => "'2024-01-01 10:00:00'",
            'enum' => var_export(explode('|', (string) ($request['select_options'][$index] ?? ''))[0], true),
            'foreignId' => $this->relatedRecord($request, $index),
            default => "'Test ".$field."'",
        };
    }

    private function relatedRecord(array $request, int $index): string
    {
        $constrain = (string) ($request['constrains'][$index] ?? '');

        if ($constrain === '') {
            return '1';
        }

        return '\\App\\Models\\'.GeneratorUtils::singularPascalCase(GeneratorUtils::setModelName($constrain, 'default')).'::factory()->create()->id';
    }

    /**
     * @param  array<int, int>  $indexes
     */
    private function validationTest(array $request, array $indexes, string $pluralKebab): string
    {
        $required = [];

        foreach ($indexes as $index) {
            if (($request['requireds'][$index] ?? 'no') === 'yes') {
                $required[] = "'".$request['fields'][$index]."'";
            }
        }

        if ($required === []) {
            return '';
        }

        return "it('validates required fields', function () {\n"
            ."    \$response = \$this->post('/{$pluralKebab}', []);\n\n"
            .'    $response->assertSessionHasErrors(['.implode(', ', $required)."]);\n"
            ."});\n";
    }
}
