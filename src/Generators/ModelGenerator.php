<?php

namespace EvdigiIna\Generator\Generators;

class ModelGenerator
{
    /**
     * Generate a model file.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        $path = GeneratorUtils::getModelLocation(model: $request['model']);
        $pathOnDisk = GeneratorUtils::getModelLocationPath(model: $request['model']);
        $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
        $modelNameSingularPascalCase = GeneratorUtils::singularPascalCase(string: $model);

        $fields = '[';
        $casts = '[';
        $enumCasts = [];
        $relations = '';
        $totalFields = count(value: $request['fields']);
        $dateTimeFormat = config(key: 'generator.format.datetime') ?? 'Y-m-d H:i:s';
        $protectedHidden = '';
        $castImages = '';
        $imageConstants = '';

        if (in_array(needle: 'password', haystack: $request['input_types'])) {
            $protectedHidden .= <<<'PHP'
            /**
                 * The attributes that should be hidden for serialization.
                 *
                 * @var string[]
                */
                protected $hidden = [
            PHP;
        }

        $namespace = ! $path ? 'namespace App\\Models;' : "namespace App\\Models\\$path;";

        foreach ($request['fields'] as $i => $field) {
            $fields .= match ($i + 1 != $totalFields) {
                true => "'".str()->snake($field)."', ",
                default => "'".str()->snake($field)."']",
            };

            if ($request['input_types'][$i] == 'password') {
                $protectedHidden .= "'".str()->snake($field)."', ";
            }

            $columnType = $request['column_types'][$i];
            $inputType = $request['input_types'][$i];

            // week/month keep the raw 'YYYY-Www' / 'YYYY-MM' string unless the column
            // itself is a date; a string column has no date to cast and formatting it
            // would crash show views when faker-style words land in the field.
            $isRawWeekMonth = in_array(needle: $inputType, haystack: ['week', 'month'], strict: true)
                && $columnType !== 'date';

            switch ($columnType) {
                case 'date':
                    // A date column with a month input stores and submits 'Y-m',
                    // but must still parse as a real date in the database, so a
                    // single date:Y-m cast lives here (the input_types switch
                    // below must not add a second one).
                    if ($inputType == 'month') {
                        $casts .= "'".str()->snake($field)."' => 'date:Y-m', ";
                    } elseif ($inputType != 'month') {
                        $dateFormat = config(key: 'generator.format.date') ?? 'd/m/Y';
                        $casts .= "'".str()->snake($field)."' => 'date:$dateFormat', ";
                    }
                    break;
                case 'time':
                    $timeFormat = config(key: 'generator.format.time') ?? 'H:i';
                    $casts .= "'".str()->snake($field)."' => 'datetime:$timeFormat', ";
                    break;
                case 'year':
                    $casts .= "'".str()->snake($field)."' => 'integer', ";
                    break;
                case 'dateTime':
                    $casts .= "'".str()->snake($field)."' => 'datetime:$dateTimeFormat', ";
                    break;
                case 'float':
                    $casts .= "'".str()->snake($field)."' => 'float', ";
                    break;
                case 'boolean':
                    $casts .= "'".str()->snake($field)."' => 'boolean', ";
                    break;
                case 'double':
                    $casts .= "'".str()->snake($field)."' => 'double', ";
                    break;
                case 'enum':
                    if (isset($request['generate_enum']) && $request['generate_enum'] == 'on') {
                        $enumName = $modelNameSingularPascalCase.GeneratorUtils::singularPascalCase(str($field)->snake());
                        $casts .= "'".str()->snake($field)."' => \\App\\Enums\\$enumName::class, ";
                        $enumCasts[$enumName] = true;
                    }
                    break;
                case 'uuid':
                    $casts .= "'".str()->snake($field)."' => 'string', ";
                    break;
                case 'json':
                    $casts .= "'".str()->snake($field)."' => 'array', ";
                    break;
                case 'unsignedInteger':
                case 'unsignedBigInteger':
                    $casts .= "'".str()->snake($field)."' => 'integer', ";
                    break;
                case 'foreignId':
                    $constrainPath = GeneratorUtils::getModelLocation($request['constrains'][$i]);
                    $constrainName = GeneratorUtils::setModelName($request['constrains'][$i]);

                    /**
                     * Named after the column, not the related model, so two foreign keys to
                     * the same table do not produce the same method twice.
                     */
                    $relationName = GeneratorUtils::relationNameFromField(field: $field);

                    $foreignKey = $request['foreign_ids'][$i] ?? str()->snake($field);

                    if ($i > 0) {
                        $relations .= "\t";
                    }

                    /**
                     * will generate something like:
                     * \App\Models\Main\Product::class
                     *              or
                     *  \App\Models\Product::class
                     */
                    $constrainPath = match ($constrainPath) {
                        '' => "\\App\\Models\\$constrainName",
                        default => "\\App\\Models\\$constrainPath\\$constrainName",
                    };

                    /**
                     * will generate something like:
                     *
                     * public function product()
                     * {
                     *     return $this->belongsTo(\App\Models\Main\Product::class, foreignKey: 'product_id')
                     *                              or
                     *     return $this->belongsTo(\App\Models\Product::class, foreignKey: 'product_id')
                     * }
                     */
                    $relations .= "\n\tpublic function ".$relationName."(): \Illuminate\Database\Eloquent\Relations\BelongsTo\n\t{\n\t\treturn \$this->belongsTo(related: ".$constrainPath."::class, foreignKey: '".$foreignKey."');\n\t}";
                    break;
            }

            switch ($inputType) {
                case 'month':
                    // The date:Y-m cast for a date column already lives in the
                    // column_types switch above; only non-date columns need one
                    // here (and raw string months on char/string need none).
                    if ($isRawWeekMonth) {
                        break;
                    }
                    if ($columnType !== 'date') {
                        $castFormat = config(key: 'generator.format.month') ? config(key: 'generator.format.month') : 'm/Y';
                        $casts .= "'".str()->snake($field)."' => 'date:$castFormat', ";
                    }
                    break;
                case 'week':
                    if (! $isRawWeekMonth) {
                        $casts .= "'".str()->snake($field)."' => 'date:Y-\WW', ";
                    }
                    break;
                case 'file':
                    $disk = config(key: 'generator.image.disk') ?? 'storage.public';
                    $fieldPascalUpper = strtoupper(GeneratorUtils::pascalCase(string: $field));
                    $fieldFolder = str(string: $field)->kebab()->lower()->toString();
                    $imageConstants .= "    public const {$fieldPascalUpper}_PATH = '{$fieldFolder}';\n";
                    $castImages .= GeneratorUtils::replaceStub(replaces: [
                        'fieldCamelCase' => str(string: $field)->camel(),
                        'path' => $fieldFolder,
                        'disk' => $disk,
                        'defaultImage' => config(key: 'generator.image.default', default: 'https://placehold.co/300?text=No+Image+Available'),
                        'fieldSnakeCase' => str()->snake($field),
                        'fieldPascalCase' => GeneratorUtils::pascalCase(string: $field),
                        'fieldPascalUpper' => $fieldPascalUpper,
                    ], stubName: 'model-cast')."\n\t";
                    break;
            }

            // integer/bigInteger/tinyInteger/
            if (str_contains(haystack: $request['column_types'][$i], needle: 'integer')) {
                $casts .= "'".str()->snake($field)."' => 'integer', ";
            }

            if (in_array(needle: $request['column_types'][$i], haystack: ['string', 'text', 'char']) && $request['input_types'][$i] != 'week' && $request['input_types'][$i] != 'file') {
                $casts .= "'".str()->snake($field)."' => 'string', ";
            }
        }

        if ($protectedHidden != '') {
            // remove "', " and then change to "'" in the of array for better code.
            // $protectedHidden  = str_replace("', ", "'", $protectedHidden);
            $protectedHidden = substr(string: $protectedHidden, offset: 0, length: -2).'];';
        }

        if ($imageConstants !== '') {
            $imageConstants .= "    public const DISK = '".(config(key: 'generator.image.disk') ?? 'storage.public')."';\n";
        }

        $casts .= <<<PHP
        'created_at' => 'datetime:$dateTimeFormat', 'updated_at' => 'datetime:$dateTimeFormat'
        PHP;

        $casts .= ']';

        $template = GeneratorUtils::replaceStub(replaces: [
            'modelName' => $modelNameSingularPascalCase,
            'fields' => $fields,
            'casts' => $casts,
            'relations' => $relations,
            'namespace' => $namespace,
            'protectedHidden' => $protectedHidden,
            'pluralSnakeCase' => GeneratorUtils::pluralSnakeCase(string: $model),
            'castImages' => $castImages,
            'imageConstants' => $imageConstants,
            'importCastImage' => $castImages !== ''
                ? "use Illuminate\Database\Eloquent\Casts\Attribute;\nuse App\Generators\Services\ImageServiceV2;\n"
                : '',
            'importEnumCasts' => $enumCasts !== [] ? implode('', array_map(static fn (string $name): string => 'use App\\Enums\\'.$name.";\n", array_keys($enumCasts))) : '',
            'hasSoftDelete' => ! empty($request['soft_delete'])
                ? 'use SoftDeletes;'
                : '',
            'importSoftDelete' => ! empty($request['soft_delete'])
                ? "use Illuminate\\Database\\Eloquent\\SoftDeletes;\n"
                : '',
        ], stubName: 'model');

        if (! $path) {
            file_put_contents(filename: app_path(path: "/Models/$modelNameSingularPascalCase.php"), data: $template);
        } else {
            $fullPath = app_path(path: "/Models/$pathOnDisk");
            GeneratorUtils::checkFolder(path: $fullPath);
            file_put_contents(filename: "$fullPath/$modelNameSingularPascalCase.php", data: $template);
        }
    }

    /**
     * @return array<string, string>
     */
    public function setReturnComment(string $disk): array
    {
        switch ($disk) {
            case 'storage.public':
            case 'storage':
            case 's3':
                return [
                    'public_path' => '//',
                    'storage_public_s3' => '',
                    'storage_local' => '//',
                ];
            case 'storage.local':
                return [
                    'public_path' => '//',
                    'storage_public_s3' => '//',
                    'storage_local' => '',
                ];
            default:
                return [
                    'public_path' => '',
                    'storage_public_s3' => '//',
                    'storage_local' => '//',
                ];
        }
    }
}
