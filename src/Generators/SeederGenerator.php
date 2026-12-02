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

            $fields = '';
            $totalField = count(value: $request['fields']);
            foreach ($request['fields'] as $i => $field) {
                $fields .= "'".$field."' => ";
                $fields .= $request['requireds'][$i] == 'yes' ? "''" : 'null';

                if ($i + 1 != $totalField) {
                    $fields .= ",\r\n\t\t\t";
                }
            }

            $modelPath = $path ? $path.'\\' : '';

            $template = GeneratorUtils::replaceStub(
                replaces: [
                    'modelPath' => "App\Models\\".$modelPath.$modelNameSingularPascalCase,
                    'namespaceLocation' => $path ? '\\'.$path : '',
                    'fields' => $fields,
                    'modelNameSingularPascalCase' => $modelNameSingularPascalCase,
                    'modelNameSingularCamelCase' => GeneratorUtils::singularCamelCase(string: $model),
                    'modelNamePluralCamelCase' => GeneratorUtils::pluralCamelCase(string: $model),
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

        $class = 'Database\\Seeders\\'.($path !== '' ? $path.'\\' : '').$model.'Seeder';

        if (str_contains($content, $class)) {
            return;
        }

        $lastBrace = strrpos(haystack: $content, needle: '}');

        if ($lastBrace === false) {
            return;
        }

        // The call has to land inside run(), not inside the class body.
        $runBrace = strrpos(haystack: substr(string: $content, offset: 0, length: $lastBrace), needle: '}');

        if ($runBrace === false) {
            return;
        }

        $lastBrace = $runBrace;
        $eol = str_contains($content, chr(13).chr(10)) ? chr(13).chr(10) : chr(10);
        $lastEol = strrpos(substr(string: $content, offset: 0, length: $lastBrace), needle: $eol);
        $lineStart = $lastEol === false ? 0 : $lastEol + strlen($eol);
        $braceIndent = substr(string: $content, offset: $lineStart, length: $lastBrace - $lineStart);
        $prefix = $lastEol === false ? $content : substr(string: $content, offset: 0, length: $lineStart);
        $line = ($lastEol === false ? $eol : '').'        $this->call(\''.$class.'\');'.$eol.$braceIndent;

        file_put_contents(filename: $databaseSeeder, data: $prefix.$line.substr(string: $content, offset: $lastBrace));
    }
}
