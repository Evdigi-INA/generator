<?php

namespace EvdigiIna\Generator\Generators;

class EnumGenerator
{
    /**
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        if (! isset($request['generate_enum']) || $request['generate_enum'] != 'on') {
            return;
        }

        $model = GeneratorUtils::setModelName($request['model'], 'default');

        foreach (($request['fields'] ?? []) as $i => $field) {
            if ((($request['column_types'][$i] ?? null) !== 'enum') || trim((string) ($request['select_options'][$i] ?? '')) === '') {
                continue;
            }

            $values = array_values(array_filter(array_map('trim', explode('|', (string) $request['select_options'][$i])), static fn ($value): bool => $value !== ''));
            $enumName = GeneratorUtils::singularPascalCase($model).GeneratorUtils::singularPascalCase(str($field)->snake());

            $cases = '';
            $labels = '';
            $used = [];

            foreach ($values as $position => $value) {
                $caseName = $this->caseName($value, $position);
                $base = $caseName;
                $suffix = 2;

                while (isset($used[$caseName])) {
                    $caseName = $base.$suffix++;
                }

                $used[$caseName] = true;

                $cases .= "    case $caseName = '$value';\n";
                $labels .= "            self::$caseName => '$value',\n";
            }

            $template = GeneratorUtils::replaceStub(stubName: 'enum', replaces: [
                'enumName' => $enumName,
                'cases' => rtrim($cases),
                'labels' => rtrim($labels),
            ]);

            GeneratorUtils::checkFolder(path: app_path(path: 'Enums'));
            file_put_contents(filename: app_path(path: "Enums/{$enumName}.php"), data: $template);
        }
    }

    protected function caseName(string $value, int $position): string
    {
        $words = preg_split('/[^a-zA-Z0-9]+/', trim($value)) ?: [];

        $name = implode('', array_map(static fn ($word): string => ucfirst(strtolower($word)), array_filter($words)));

        if ($name === '' || is_numeric($name[0])) {
            return 'Value'.($position + 1);
        }

        return ucfirst($name);
    }
}
