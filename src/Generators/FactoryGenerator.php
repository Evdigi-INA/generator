<?php

namespace EvdigiIna\Generator\Generators;

class FactoryGenerator
{
    public function generate(array $request): void
    {
        if (isset($request['generate_factory'])) {
            $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
            $path = GeneratorUtils::getModelLocation(model: $request['model']);
            $modelNameSingularPascalCase = GeneratorUtils::singularPascalCase(string: $model);

            $fields = '';

            foreach ($request['fields'] as $i => $field) {
                $fakeValue = $this->fakeValue($request, $i);

                if ($fakeValue === null) {
                    continue;
                }

                $fields .= var_export(str()->snake($field), true).' => '.$fakeValue.",\r\n            ";
            }

            $modelPath = $path ? "$path\\" : '';

            $replaces = [
                'modelPath' => "App\Models\\$modelPath".$modelNameSingularPascalCase,
                'fields' => $fields,
                'modelNameSingularPascalCase' => $modelNameSingularPascalCase,
            ];

            $template = GeneratorUtils::replaceStub(replaces: $replaces, stubName: 'factory');

            file_put_contents(filename: app_path(path: '../database/factories/'.$modelNameSingularPascalCase.'Factory.php'), data: $template);
        }
    }

    /**
     * Fake value for a field, null when the field must be filled manually (foreign key).
     */
    private function fakeValue(array $request, int $index): ?string
    {
        $value = match ($request['column_types'][$index] ?? 'string') {
            'integer', 'tinyInteger', 'mediumInteger', 'bigInteger' => '$this->faker->numberBetween(1, 100)',
            'decimal', 'double', 'float' => '$this->faker->randomFloat(2, 1, 1000)',
            'boolean' => '$this->faker->boolean()',
            'date' => '$this->faker->date()',
            'time' => '$this->faker->time()',
            'year' => '$this->faker->year()',
            'dateTime' => '$this->faker->dateTime()->format("Y-m-d H:i:s")',
            'enum' => var_export(explode('|', (string) ($request['select_options'][$index] ?? ''))[0], true),
            'foreignId' => null,
            default => '$this->faker->word()',
        };

        return $value;
    }
}
