<?php

namespace EvdigiIna\Generator\Generators;

use Composer\InstalledVersions;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\Interfaces\GeneratorUtilsInterface;
use Exception;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class GeneratorUtils implements GeneratorUtilsInterface
{
    /**
     * Get template/stub file.
     */
    public static function getStub(string $path, ?string $target = null): string
    {
        $target ??= request('target', 'generate');

        $paths = [
            __DIR__."/../../stubs/{$target}/{$path}.stub",
            __DIR__."/../../stubs/shared/{$path}.stub",
            __DIR__."/../../stubs/shared/api/{$path}.stub",
            __DIR__."/../../stubs/generate/{$path}.stub",
        ];

        foreach ($paths as $stubPath) {
            if (file_exists($stubPath)) {
                $contents = file_get_contents($stubPath);

                if ($contents !== false) {
                    return $contents;
                }
            }
        }

        throw new RuntimeException("Stub not found: {$path} (target: {$target})");
    }

    /**
     * Get published files.
     */
    public static function getPublishedFiles(string $path): string
    {
        return __DIR__."/../../stubs/publish/$path";
    }

    /**
     * Check folder if not exist, then make folder.
     */
    public static function checkFolder(string $path): void
    {
        if (! file_exists($path)) {
            if (! mkdir(directory: $path, permissions: 0755, recursive: true)) {
                throw new RuntimeException("Could not create directory: {$path}");
            }
        }
    }

    /**
     * Convert string to singular pascal case.
     */
    public static function singularPascalCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return ucfirst(str(self::fromCamelCase($string))->camel());
        }

        return ucfirst(str(self::fromCamelCase(string: $string))->singular()->camel());
    }

    /**
     * Convert string to singular pascal case.
     */
    public static function pascalCase(string $string): string
    {
        return ucfirst(str(self::fromCamelCase($string))->camel());
    }

    /**
     * Convert string to plural pascal case.
     */
    public static function pluralPascalCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return ucfirst(str(self::fromCamelCase($string))->camel()).'s';
        }

        return ucfirst(str(self::fromCamelCase($string))->plural()->camel());
    }

    /**
     * Convert string to plural snake case.
     */
    public static function pluralSnakeCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return str(self::fromCamelCase($string))->snake()->lower().'s';
        }

        return str(self::fromCamelCase($string))->plural()->snake()->lower();
    }

    /**
     * Convert string to singular snake case.
     */
    public static function singularSnakeCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return str(self::fromCamelCase($string))->snake()->lower();
        }

        return str(self::fromCamelCase($string))->singular()->snake()->lower();
    }

    /**
     * Convert string to plural pascal case.
     */
    public static function pluralCamelCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return str(self::fromCamelCase($string))->camel().'s';
        }

        return str(self::fromCamelCase($string))->plural()->camel();
    }

    /**
     * Convert string to singular pascal case.
     */
    public static function singularCamelCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return str(self::fromCamelCase($string))->camel();
        }

        return str(self::fromCamelCase($string))->singular()->camel();
    }

    /**
     * Convert string to plural, kebab case, and lowercase.
     */
    public static function pluralKebabCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->kebab()->lower().'s';
        }

        return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->plural()->kebab()->lower();
    }

    /**
     * Convert string to kebab case, and lowercase.
     */
    public static function kebabCase(string $string): string
    {
        return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->kebab()->lower();
    }

    /**
     * Convert string to singular, kebab case, and lowercase.
     */
    public static function singularKebabCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->kebab()->lower();
        }

        return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->singular()->kebab()->lower();
    }

    /**
     * Convert string to singular, remove special characters, and lowercase.
     */
    public static function cleanSingularLowerCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->lower();
        }

        return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->singular()->lower();
    }

    /**
     * Remove special characters, and lowercase.
     */
    public static function cleanLowerCase(string $string): string
    {
        return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->lower();
    }

    /**
     * Convert string to plural, remove special characters, and uppercase every first letters.
     */
    public static function cleanPluralUcWords(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return ucwords(str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->lower()).'s';
        }

        return ucwords(str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->plural()->lower());
    }

    /**
     * Convert string to singular, remove special characters, and uppercase every first letters.
     */
    public static function cleanSingularUcWords(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return ucwords(str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->lower());
        }

        return ucwords(str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->singular()->lower());
    }

    /**
     * Remove special characters, and uppercase every first letters.
     */
    public static function cleanUcWords(string $string): string
    {
        return ucwords((string) preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)));
    }

    /**
     * Convert string to plural, remove special characters, and lowercase.
     */
    public static function cleanPluralLowerCase(string $string): string
    {
        /**
         * check string ended with 'ia' or 'ium'
         */
        if (self::checkStringEndWith($string)) {
            return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->lower().'s';
        }

        return str(preg_replace(pattern: '/[^A-Za-z0-9() -]/', replacement: ' ', subject: self::fromCamelCase($string)))->plural()->lower();
    }

    /**
     * Check if the given string ends with 'ia' or 'ium'.
     */
    public static function checkStringEndWith(string $string): bool
    {
        return str_ends_with(haystack: $string, needle: 'ia') || str_ends_with(haystack: $string, needle: 'ium');
    }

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
        return Schema::getColumnListing(self::pluralSnakeCase($table));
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
            $path .= self::pascalCase($arrModel[$i]);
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
        return str_replace(search: ' Id', replace: '', subject: self::cleanUcWords(string: $field));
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
            $entry = self::findEntryIgnoringCase(directory: $directory, name: self::pascalCase(string: $segment));

            if ($entry === null) {
                return null;
            }

            $location[] = $entry;
            $directory .= '/'.$entry;
        }

        $lastSegment = (string) end($segments);
        $candidates = array_unique([self::singularPascalCase(string: $lastSegment), self::pascalCase(string: $lastSegment)]);

        foreach ($candidates as $candidate) {
            $entry = self::findEntryIgnoringCase(directory: $directory, name: $candidate.'.php');

            if ($entry !== null) {
                return 'App\\Models\\'.implode(separator: '\\', array: [...$location, substr(string: $entry, offset: 0, length: -4)]);
            }
        }

        return null;
    }

    /**
     * Code that fills a foreignId column in a factory or seeder: the related model's
     * factory while it exists, otherwise an existing row of the related table, so the
     * generated code never references a factory class that is not there.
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
            return $model.'::factory()';
        }

        return $model.'::query()->inRandomOrder()->value(\'id\')';
    }

    /**
     * The predicted class of the model a foreignId constraint writes.
     */
    private static function modelLocationClassFromConstrain(string $constrain): string
    {
        $segments = self::constrainSegments(constrain: $constrain);
        $class = self::singularPascalCase(string: (string) array_pop($segments));
        $location = implode(separator: '\\', array: array_map(static fn (string $segment): string => self::pascalCase(string: $segment), $segments));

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
     * Converts camelCase string to have spaces between each.
     */
    public static function fromCamelCase(string $string): string
    {
        $a = preg_split(pattern: '/(?<=[a-z])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/x', subject: $string) ?: [];

        return trim(implode(separator: ' ', array: $a));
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
        if (self::checkStringEndWith($actualModelName)) {
            return self::pascalCase($actualModelName);
        }

        if ($style == 'pascal case') {
            return self::singularPascalCase($actualModelName);
        }

        return $actualModelName;
    }

    /**
     * Set default image and code to controller.
     *
     * @return array<string, string>
     */
    public static function setDefaultImage(?string $default, string $field, string $model): array
    {
        if ($default) {
            return [
                'image' => $default,
                /**
                 * Generated code:
                 *
                 *  if (!$generator->image || $generator->image == $defaultImage = 'https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg') return $defaultImage;
                 */
                'index_code' => 'if (!$'.self::singularCamelCase($model).'->'.str()->snake($field).' || $'.self::singularCamelCase($model).'->'.str()->snake($field)." == \$defaultImage = '".$default."') return \$defaultImage;",
                /**
                 * Generated code:
                 * !$book->cover || $book->cover == 'https://placehold.co/300?text=No+Image+Available'"
                 */
                'form_code' => '!$'.self::singularCamelCase($model).'->'.str()->snake($field).' || $'.self::singularCamelCase($model).'->'.str()->snake($field)." == '".$default."'",
            ];
        }

        if (config('generator.image.default')) {
            return [
                'image' => (string) config('generator.image.default'),
                /**
                 * Generated code:
                 *
                 *  if (!$generator->image == null) return 'https://placehold.co/300?text=No+Image+Available';
                 */
                'index_code' => 'if (!$'.self::singularCamelCase($model).'->'.str()->snake($field).") return '".config('generator.image.default')."';",
                /**
                 * Generated code:
                 *
                 *  !$book->photo
                 */
                'form_code' => '!$'.self::singularCamelCase($model).'->'.str()->snake($field),
            ];
        }

        return [
            'image' => 'https://placehold.co/300?text=No+Image+Available',
            'index_code' => 'if (!$'.self::singularCamelCase($model).'->'.str()->snake($field).") return 'https://placehold.co/300?text=No+Image+Available';",
            'form_code' => '!$'.self::singularCamelCase($model).'->'.str()->snake($field),
        ];
    }

    /**
     * Convert array from config to string like array.
     *
     * @param  array<int, string>  $sidebars
     */
    public static function convertArraySidebarToString(array $sidebars): string
    {
        return implode(', ', array_map(
            static fn (string $sidebar): string => "'{$sidebar}'",
            $sidebars
        ));
    }

    /**
     * Check if menu is active.
     *
     * @param  string|array<int, string>  $route
     */
    public static function isActiveMenu(string|array $route): string
    {
        $activeClass = ' active';

        if (is_string($route)) {
            if (request()->is(substr(string: "$route*", offset: 1))) {
                return $activeClass;
            }

            if (request()->is(str($route)->slug().'*')) {
                return $activeClass;
            }

            if (request()->segment(2) == str($route)->before('/')) {
                return $activeClass;
            }

            if (request()->segment(3) == str($route)->after('/')) {
                return $activeClass;
            }
        }

        if (is_array($route)) {
            foreach ($route as $value) {
                $actualRoute = str($value)->remove(' view')->plural();

                if (request()->is(substr(string: "$actualRoute*", offset: 1))) {
                    return $activeClass;
                }

                if (request()->is(str($actualRoute)->slug().'*')) {
                    return $activeClass;
                }

                if (request()->segment(2) == $actualRoute) {
                    return $activeClass;
                }

                if (request()->segment(3) == $actualRoute) {
                    return $activeClass;
                }
            }
        }

        return '';
    }

    /**
     * Check if generate api or blade view.
     */
    public static function isGenerateApi(): bool
    {
        return request()->filled('generate_variant') && request()->get('generate_variant') == 'api';
    }

    /**
     * Check if package exist in composer.
     */
    public static function checkPackage(string $name): bool
    {
        return InstalledVersions::isInstalled($name);
    }

    /**
     * Check if package exist in composer and return version.
     *
     * @throws Exception
     */
    public static function checkPackageVersion(string $name, bool $strict = false): string
    {
        $str = self::getComposerPackage($name);

        if (str_contains($str, '{')) {
            $message = 'The package '.$name.' is not installed.';

            if ($strict) {
                throw new Exception($message);
            }

            return $message;
        }

        return $str;
    }

    /**
     * Check package in composer.json
     */
    public static function getComposerPackage(string $name): string
    {
        $composer = file_get_contents(base_path('composer.json'));

        if ($composer === false) {
            throw new RuntimeException(message: 'Unable to read composer.json.');
        }

        // Str::after() returns the whole haystack when the needle is missing, which used
        // to make every absent package look installed.
        if (! str_contains($composer, '"'.$name.'"')) {
            return '{';
        }

        return str($composer)->after('"'.$name.'": "')->before('"');
    }

    /**
     * Set disk code for controller.
     */
    public static function setDiskCodeForController(string $name): string
    {
        return match (config('generator.image.disk')) {
            // '/images/';
            's3' => "'/".self::pluralKebabCase($name)."/'",

            // 'public_path('uploads/images/');
            'public' => "public_path('uploads/".self::pluralKebabCase($name)."/')",

            // 'storage_path('app/public/uploads/images/');
            default => "storage_path('app/public/uploads/".self::pluralKebabCase($name)."/')",
        };
    }

    /**
     * Set disk code for cast an image.
     */
    public static function setDiskCodeForCastImage(string $model, string $field): string
    {
        $fieldFolder = str($field)->kebab()->lower()->toString();

        return match (config('generator.image.disk')) {
            // \Illuminate\Support\Facades\Storage::disk('s3')->url('images/' . $generator->image);
            's3' => "\Illuminate\Support\Facades\Storage::disk('s3')->url(\$this->".self::singularCamelCase($field).'Path . $'.self::singularCamelCase($model).'->'.str($field)->snake().')',

            // asset('/uploads/photos/' . $generator->image);
            'public' => "asset('/uploads/".$fieldFolder."/' . $".self::singularCamelCase($model).'->'.str($field)->snake().')',

            // asset('storage/uploads/images/' . $generator->image)
            default => "asset('storage/uploads/".$fieldFolder."/' . $".self::singularCamelCase($model).'->'.str($field)->snake().')',
        };
    }

    /**
     * Check the type of generator and return the appropriate string value.
     */
    public static function checkGeneratorVariant(): string
    {
        if (self::isGenerateApi()) {
            return GeneratorVariant::API->value;
        }

        $variant = request()->get('generate_variant');

        if ($variant == GeneratorVariant::SINGLE_FORM->value || $variant == 'single') {
            return GeneratorVariant::SINGLE_FORM->value;
        }

        return GeneratorVariant::DEFAULT->value;
    }

    /**
     * Get the controller stub based on the generator variant.
     */
    public static function getControllerStubByGeneratorVariant(bool $withUploadFile = false): string
    {
        if ($withUploadFile) {
            return match (self::checkGeneratorVariant()) {
                GeneratorVariant::SINGLE_FORM->value => 'controllers/single-form-controller-with-upload-file',
                GeneratorVariant::API->value => 'controllers/controller-api-with-upload-file',
                default => 'controllers/controller-with-upload-file',
            };
        }

        return match (self::checkGeneratorVariant()) {
            GeneratorVariant::SINGLE_FORM->value => 'controllers/single-form-controller',
            GeneratorVariant::API->value => 'controllers/controller-api',
            default => 'controllers/controller',
        };
    }

    /**
     * @param  array<string, string|int|null>  $replaces
     */
    public static function replaceStub(array $replaces, string $stubName, string $tokenOpen = '{{', string $tokenClose = '}}'): string
    {
        $stub = self::getStub(path: $stubName);

        foreach ($replaces as $search => $value) {
            if (str(string: $search)->startsWith($tokenOpen) && ! str(string: $search)->endsWith($tokenClose) || ! str(string: $search)->startsWith($tokenOpen) && str(string: $search)->endsWith($tokenClose)) {
                throw new Exception("Invalid token open or close in search: $search");
            }

            $formattedSearch = (! str(string: $search)->startsWith($tokenOpen) && ! str(string: $search)->endsWith($tokenClose)) ? "$tokenOpen$search$tokenClose" : $search;

            $stub = str_replace(search: $formattedSearch, replace: (string) $value, subject: $stub);
        }

        return $stub;
    }

    /**
     * Supported database column types for generated migrations.
     *
     * @return array<int, string>
     */
    public static function columnTypes(): array
    {
        return [
            'string',
            'text',
            'char',
            'tinyText',
            'mediumText',
            'longText',
            'integer',
            'tinyInteger',
            'mediumInteger',
            'bigInteger',
            'decimal',
            'double',
            'float',
            'boolean',
            'date',
            'time',
            'year',
            'dateTime',
            'enum',
            'foreignId',
        ];
    }
}
