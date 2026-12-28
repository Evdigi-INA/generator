<?php

namespace EvdigiIna\Generator\Generators;

class FactoryGenerator
{
    /**
     * @param  array<string, mixed>  $request
     */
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
            $factoryPath = $path ? GeneratorUtils::getModelLocationPath(model: $request['model']).'/' : '';

            $replaces = [
                'modelPath' => "App\Models\\$modelPath".$modelNameSingularPascalCase,
                'fields' => $fields,
                'namespaceLocation' => $path ? '\\'.$path : '',
                'modelNameSingularPascalCase' => $modelNameSingularPascalCase,
            ];

            $template = GeneratorUtils::replaceStub(replaces: $replaces, stubName: 'factory');

            GeneratorUtils::checkFolder(database_path(path: 'factories/'.$factoryPath));

            file_put_contents(filename: database_path(path: 'factories/'.$factoryPath.$modelNameSingularPascalCase.'Factory.php'), data: $template);
        }
    }

    /**
     * Fake value for a field, null when the field must be filled manually (foreign key).
     *
     * @param  array<string, mixed>  $request
     */
    private function fakeValue(array $request, int $index): ?string
    {
        $byInput = match ($request['input_types'][$index] ?? '') {
            'week' => '$this->faker->date(\'Y-\\WW\')',
            'month' => '$this->faker->date(\'Y-m\')',
            'color' => '$this->faker->hexColor()',
            'email' => '$this->faker->email()',
            'url' => '$this->faker->url()',
            'tel' => '$this->faker->phoneNumber()',
            'datetime-local' => '$this->faker->dateTime()->format(\'Y-m-d\\TH:i\')',
            'password' => 'bcrypt($this->faker->password(minLength: 8))',
            default => null,
        };

        if ($byInput !== null) {
            return $byInput;
        }

        // A range input with min/max must stay inside its own bounds, or the
        // generated test payload fails the between rule most of the time.
        if (($request['input_types'][$index] ?? '') === 'range') {
            $min = $request['min_lengths'][$index] ?? null;
            $max = $request['max_lengths'][$index] ?? null;

            if ($min !== null && $min !== '' && $max !== null && $max !== '') {
                return '$this->faker->numberBetween('.(int) $min.', '.(int) $max.')';
            }
        }

        $value = match ($request['column_types'][$index] ?? 'string') {
            'integer', 'tinyInteger', 'mediumInteger', 'bigInteger', 'unsignedInteger', 'unsignedBigInteger' => '$this->faker->numberBetween(1, 100)',
            'uuid' => '$this->faker->uuid()',
            'json' => 'json_encode($this->faker->words(3, true))',
            'decimal', 'double', 'float' => '$this->faker->randomFloat(2, 1, 1000)',
            'boolean' => '$this->faker->boolean()',
            'date' => '$this->faker->date()',
            'time' => '$this->faker->dateTime()->format(\'H:i\')',
            'year' => '$this->faker->year()',
            'dateTime' => '$this->faker->dateTime()->format("Y-m-d H:i:s")',
            'enum' => $this->enumValue($request, $index),
            'foreignId' => $this->relatedFactory($request, $index),
            default => '$this->faker->word()',
        };

        return $value;
    }

    /**
     * Pick a random value among the enum's allowed options, so the generated
     * factory yields a valid value instead of always the first one.
     *
     * @param  array<string, mixed>  $request
     */
    private function enumValue(array $request, int $index): string
    {
        $options = array_map(
            static fn (string $option): string => var_export($option, true),
            explode('|', (string) ($request['select_options'][$index] ?? '')),
        );

        return '$this->faker->randomElement(['.implode(', ', $options).'])';
    }

    /**
     * Delegate to GeneratorUtils::foreignKeyValue(), which falls back to an existing row
     * when the related model ships without a factory.
     *
     * @param  array<string, mixed>  $request
     */
    private function relatedFactory(array $request, int $index): ?string
    {
        return GeneratorUtils::foreignKeyValue(constrain: $request['constrains'][$index] ?? null);
    }
}
