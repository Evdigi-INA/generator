<?php

namespace EvdigiIna\Generator\Generators;

use RuntimeException;

class SeederGenerator
{
    /**
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        if (isset($request['generate_seeder'])) {
            $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
            $path = GeneratorUtils::getModelLocation(model: $request['model']);
            $modelNameSingularPascalCase = GeneratorUtils::singularPascalCase(string: $model);
            $usesFactory = $this->usesFactory($request);

            $seedBody = $usesFactory
                ? $this->factoryBody($modelNameSingularPascalCase)
                : $this->manualBody($request, $modelNameSingularPascalCase);

            $modelPath = $path ? $path.'\\' : '';

            $template = GeneratorUtils::replaceStub(
                replaces: [
                    'modelPath' => "App\Models\\".$modelPath.$modelNameSingularPascalCase,
                    'namespaceLocation' => $path ? '\\'.$path : '',
                    'seedBody' => $seedBody,
                    'modelNameSingularPascalCase' => $modelNameSingularPascalCase,
                ],
                stubName: 'seeder'
            );

            $seederPath = $path ? GeneratorUtils::getModelLocationPath(model: $request['model']).'/' : '';
            GeneratorUtils::checkFolder(database_path(path: 'seeders/'.$seederPath));

            file_put_contents(filename: database_path(path: 'seeders/'.$seederPath.$modelNameSingularPascalCase.'Seeder.php'), data: $template);

            $this->registerInDatabaseSeeder($path, $modelNameSingularPascalCase);
        }
    }

    /**
     * Whether a factory was generated for this model. When one exists the seeder
     * delegates to it; otherwise records are built from an inline faker array so
     * `db:seed` still works without a factory class.
     *
     * @param  array<string, mixed>  $request
     */
    private function usesFactory(array $request): bool
    {
        return ! empty($request['generate_factory']);
    }

    /**
     * Seed body that fills the table through the model's factory.
     */
    private function factoryBody(string $modelNameSingularPascalCase): string
    {
        return '        '.$modelNameSingularPascalCase.'::factory()->count(10)->create();';
    }

    /**
     * Seed body that inserts a single record built from an inline array of faker
     * values, used when no factory was generated.
     *
     * @param  array<string, mixed>  $request
     */
    private function manualBody(array $request, string $modelNameSingularPascalCase): string
    {
        $fields = '';
        $totalField = count(value: $request['fields']);

        foreach ($request['fields'] as $i => $field) {
            $fields .= "'".$field."' => ".$this->fakeValue($request, $i);

            if ($i + 1 != $totalField) {
                $fields .= ",\n                ";
            }
        }

        $pluralCamel = GeneratorUtils::pluralCamelCase(string: $modelNameSingularPascalCase);
        $singularCamel = GeneratorUtils::singularCamelCase(string: $modelNameSingularPascalCase);

        return '        $'.$pluralCamel.' = [
            [
                '.$fields.',
            ],
        ];

        foreach ($'.$pluralCamel.' as $'.$singularCamel.') {
            '.$modelNameSingularPascalCase.'::create($'.$singularCamel.');
        }';
    }

    /**
     * A faker expression for one field, matching the column type. File fields hold a
     * plain path string because a seeder cannot upload an actual file.
     *
     * @param  array<string, mixed>  $request
     */
    private function fakeValue(array $request, int $index): string
    {
        if (($request['input_types'][$index] ?? '') === 'file') {
            return "'".$request['fields'][$index].".jpg'";
        }

        $byInput = match ($request['input_types'][$index] ?? '') {
            'week' => 'fake()->date(\'Y-\\WW\')',
            'month' => 'fake()->date(\'Y-m\')',
            'color' => 'fake()->hexColor()',
            'email' => 'fake()->email()',
            'url' => 'fake()->url()',
            'tel' => 'fake()->phoneNumber()',
            'datetime-local' => 'fake()->dateTime()->format(\'Y-m-d\\TH:i\')',
            'password' => 'fake()->password(minLength: 8)',
            default => null,
        };

        if ($byInput !== null) {
            return $byInput;
        }

        return match ($request['column_types'][$index] ?? 'string') {
            'integer', 'tinyInteger', 'mediumInteger', 'bigInteger' => 'fake()->numberBetween(1, 100)',
            'decimal', 'double', 'float' => 'fake()->randomFloat(2, 1, 1000)',
            'boolean' => 'fake()->boolean()',
            'date' => 'fake()->date()',
            'time' => 'fake()->dateTime()->format(\'H:i\')',
            'year' => 'fake()->year()',
            'dateTime' => "fake()->dateTime()->format('Y-m-d H:i:s')",
            'enum' => $this->enumValue($request, $index),
            'foreignId' => $this->relatedValue($request, $index) ?? '1',
            default => 'fake()->word()',
        };
    }

    /**
     * A random value among the enum's allowed options, so the seeder holds a valid
     * value instead of always the first one.
     *
     * @param  array<string, mixed>  $request
     */
    private function enumValue(array $request, int $index): string
    {
        $options = array_map(
            static fn (string $option): string => var_export($option, true),
            explode('|', (string) ($request['select_options'][$index] ?? '')),
        );

        return 'fake()->randomElement(['.implode(', ', $options).'])';
    }

    /**
     * Use the related model's factory when it exists, otherwise an existing row, so the
     * seeded foreign key never points at a factory class that is not there.
     *
     * @param  array<string, mixed>  $request
     */
    private function relatedValue(array $request, int $index): ?string
    {
        return GeneratorUtils::foreignKeyValue(constrain: $request['constrains'][$index] ?? null);
    }

    /**
     * Without this, `php artisan db:seed` never runs the new seeder and the caller has to
     * know the namespaced class name by heart.
     */
    private function registerInDatabaseSeeder(string $path, string $model): void
    {
        $databaseSeeder = database_path(path: 'seeders/DatabaseSeeder.php');

        if (! file_exists($databaseSeeder)) {
            return;
        }

        $content = file_get_contents(filename: $databaseSeeder);

        if ($content === false) {
            throw new RuntimeException(message: "Unable to read {$databaseSeeder}.");
        }

        $fqcn = 'Database\\Seeders\\'.($path !== '' ? $path.'\\' : '').$model.'Seeder';
        $import = 'use '.$fqcn.';';

        if (! str_contains($content, $import)) {
            $content = $this->addImport($content, $import);
        }

        $callClass = $model.'Seeder::class';

        if (! str_contains($content, $callClass)) {
            $content = $this->addCall($content, $callClass);
        }

        file_put_contents(filename: $databaseSeeder, data: $content);
    }

    private function addImport(string $content, string $import): string
    {
        $needle = "\nclass ";
        $pos = strpos($content, $needle);

        if ($pos === false) {
            return $content;
        }

        return substr($content, 0, $pos + 1).$import."\n".substr($content, $pos + 1);
    }

    private function addCall(string $content, string $callClass): string
    {
        $lastBrace = strrpos(haystack: $content, needle: '}');

        if ($lastBrace === false) {
            return $content;
        }

        // The call has to land inside run(), not inside the class body.
        $runBrace = strrpos(haystack: substr(string: $content, offset: 0, length: $lastBrace), needle: '}');

        if ($runBrace === false) {
            return $content;
        }

        $lastBrace = $runBrace;
        $eol = str_contains($content, chr(13).chr(10)) ? chr(13).chr(10) : chr(10);
        $lastEol = strrpos(substr(string: $content, offset: 0, length: $lastBrace), needle: $eol);
        $lineStart = $lastEol === false ? 0 : $lastEol + strlen($eol);
        $braceIndent = substr(string: $content, offset: $lineStart, length: $lastBrace - $lineStart);
        $prefix = $lastEol === false ? $content : substr(string: $content, offset: 0, length: $lineStart);
        $line = ($lastEol === false ? $eol : '').'        $this->call(class: '.$callClass.');'.$eol.$braceIndent;

        return $prefix.$line.substr($content, $lastBrace);
    }
}
