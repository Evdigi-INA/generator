<?php

namespace EvdigiIna\Generator\Generators\Support;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class ModelLocation
{
    /**
     * Get 1 column after id on the table.
     */
    public static function getColumnAfterId(string $table): string
    {
        return self::columnListing($table)[1] ?? 'id';
    }

    /**
     * Select id and column after id on the table.
     */
    public static function selectColumnAfterIdAndIdItself(string $table): string
    {
        $columns = self::columnListing($table);

        return isset($columns[1]) ? "id,{$columns[1]}" : 'id';
    }

    /**
     * Column names of a table, looked up by the plural snake name the migration creates.
     *
     * @return array<int, string>
     */
    private static function columnListing(string $table): array
    {
        return Schema::getColumnListing(StringCase::pluralSnakeCase($table));
    }

    /**
     * Get model location or path if contains '/'.
     */
    public static function getModelLocation(string $model): string
    {
        $arrModel = explode(separator: '/', string: str_replace(search: '\\', replace: '/', subject: $model));
        $totalArrModel = count($arrModel);

        /**
         * Keep the folder names as they are written, because they have to match the
         * real namespace: Admin/Category lives in app/Models/Admin, not App/Models/Admins.
         */
        $path = '';
        for ($i = 0; $i < $totalArrModel - 1; $i++) {
            $path .= StringCase::pascalCase($arrModel[$i]);
            if ($i + 1 != $totalArrModel - 1) {
                $path .= '\\';
            }
        }

        return $path;
    }

    /**
     * Name Eloquent uses for the belongsTo relation of a foreign key column.
     * Derived from the column so two foreign keys to the same table stay distinct.
     */
    public static function relationNameFromField(string $field): string
    {
        $field = str()->snake($field);

        return (string) (str($field)->endsWith('_id') ? str($field)->beforeLast('_id')->camel() : str($field)->camel());
    }

    /**
     * Column label for a foreign key, taken from the column so two foreign keys to the
     * same table do not read the same: created_by_id is "Created By", not "User".
     */
    public static function foreignKeyLabel(string $field): string
    {
        return str_replace(search: ' Id', replace: '', subject: StringCase::cleanUcWords(string: $field));
    }

    /**
     * A path with the namespace separator used by getModelLocation() turned into a
     * directory separator, which is what the filesystem helpers expect on every OS.
     */
    public static function toDirectorySeparators(string $path): string
    {
        return str_replace(search: chr(92), replace: '/', subject: $path);
    }

    /**
     * A model location usable as a filesystem path.
     */
    public static function getModelLocationPath(string $model): string
    {
        return self::toDirectorySeparators(path: self::getModelLocation(model: $model));
    }

    /**
     * The model location a foreignId constraint is expected to write, e.g. "Master/Product"
     * for "master/product", "master_product" or "Master\\Product".
     *
     * This is only the expectation. relatedModelClass() tells whether a model there exists.
     */
    public static function expectedRelatedModelLocation(string $constrain): string
    {
        return str_replace(search: '\\', replace: '/', subject: self::modelLocationClassFromConstrain(constrain: $constrain));
    }

    /**
     * The database table a foreignId constraint points at, taken from the model itself
     * when it is loadable, so a model with a custom $table constrains the right table.
     *
     * Null means the table cannot be read and the caller has to fall back to deriving it
     * from the model name.
     */
    public static function relatedTableName(?string $constrain): ?string
    {
        $relatedModel = self::relatedModelClass(constrain: $constrain);

        if ($relatedModel === null || ! class_exists(class: $relatedModel)) {
            return null;
        }

        $instance = new $relatedModel;

        return $instance instanceof Model ? $instance->getTable() : null;
    }

    /**
     * The related model class a foreignId constraint really points at.
     *
     * Matching ignores case and separators, so "masterproduct", "master_product" and
     * "master/product" all find App\Models\MasterProduct or App\Models\Master\Product,
     * whichever exists inside app/Models.
     *
     * Null means no model of the application matches the constraint.
     */
    public static function relatedModelClass(?string $constrain): ?string
    {
        $segments = self::constrainSegments(constrain: trim((string) $constrain));

        if ($segments === []) {
            return null;
        }

        $directory = app_path(path: 'Models');
        $location = [];

        foreach (array_slice($segments, 0, -1) as $segment) {
            $entry = self::findEntryIgnoringCase(directory: $directory, name: StringCase::pascalCase(string: $segment));

            if ($entry === null) {
                return null;
            }

            $location[] = $entry;
            $directory .= '/'.$entry;
        }

        $lastSegment = (string) end($segments);
        $candidates = array_unique([StringCase::singularPascalCase(string: $lastSegment), StringCase::pascalCase(string: $lastSegment)]);

        foreach ($candidates as $candidate) {
            $entry = self::findEntryIgnoringCase(directory: $directory, name: $candidate.'.php');

            if ($entry !== null) {
                return 'App\\Models\\'.implode(separator: '\\', array: [...$location, substr(string: $entry, offset: 0, length: -4)]);
            }
        }

        return null;
    }

    /**
     * Code that fills a foreignId column in a factory or seeder: reuse an existing
     * row of the related table first and fall back to its factory only when the
     * table is empty, so seeding never duplicates parent records and generated code
     * still never references a factory class that is not there.
     *
     * Null means the relation is unknown and the column must be filled by hand.
     */
    public static function foreignKeyValue(?string $constrain): ?string
    {
        $constrain = trim((string) $constrain);

        if ($constrain === '') {
            return null;
        }

        $modelClass = self::relatedModelClass(constrain: $constrain)
            ?? 'App\\Models\\'.self::modelLocationClassFromConstrain(constrain: $constrain);

        $location = str_starts_with(haystack: $modelClass, needle: 'App\\Models\\')
            ? substr(string: $modelClass, offset: strlen(string: 'App\\Models\\'))
            : $modelClass;

        $segments = explode(separator: '\\', string: $location);
        $class = (string) array_pop($segments);
        $namespace = implode(separator: '\\', array: $segments);
        $model = '\\'.$modelClass;
        $factory = database_path(path: 'factories/'.($namespace !== '' ? self::toDirectorySeparators(path: $namespace).'/' : '').$class.'Factory.php');

        if (file_exists(filename: $factory)) {
            return $model.'::query()->inRandomOrder()->value(\'id\') ?? '.$model.'::factory()';
        }

        return $model.'::query()->inRandomOrder()->value(\'id\')';
    }

    /**
     * The predicted class of the model a foreignId constraint writes.
     */
    private static function modelLocationClassFromConstrain(string $constrain): string
    {
        $segments = self::constrainSegments(constrain: $constrain);
        $class = StringCase::singularPascalCase(string: (string) array_pop($segments));
        $location = implode(separator: '\\', array: array_map(static fn (string $segment): string => StringCase::pascalCase(string: $segment), $segments));

        return ($location !== '' ? $location.'\\' : '').$class;
    }

    /**
     * @return array<int, string>
     */
    private static function constrainSegments(string $constrain): array
    {
        return array_values(array_filter(
            explode(separator: '/', string: self::toDirectorySeparators(path: $constrain)),
            static fn (string $segment): bool => trim($segment) !== ''
        ));
    }

    /**
     * The file or folder name of a directory, matched without caring about the written case.
     */
    private static function findEntryIgnoringCase(string $directory, string $name): ?string
    {
        if (! is_dir(filename: $directory)) {
            return null;
        }

        foreach (scandir(directory: $directory) ?: [] as $entry) {
            if (strtolower(string: $entry) === strtolower(string: $name)) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * Set model name from the latest of array(if exists).
     */
    public static function setModelName(string $model, string $style = 'pascal case'): string
    {
        $arrModel = explode(separator: '/', string: $model);
        $totalArrModel = count($arrModel);

        /**
         * get the latest index value of array
         */
        $actualModelName = $arrModel[$totalArrModel - 1];

        /**
         * check string ended with 'ia' or 'ium'
         */
        if (StringCase::checkStringEndWith($actualModelName)) {
            return StringCase::pascalCase($actualModelName);
        }

        if ($style == 'pascal case') {
            return StringCase::singularPascalCase($actualModelName);
        }

        return $actualModelName;
    }
}
