<?php

namespace EvdigiIna\Generator\Generators;

use Composer\InstalledVersions;
use EvdigiIna\Generator\Generators\Interfaces\GeneratorUtilsInterface;
use EvdigiIna\Generator\Generators\Support\DiskCode;
use EvdigiIna\Generator\Generators\Support\ModelLocation;
use EvdigiIna\Generator\Generators\Support\PackageInfo;
use EvdigiIna\Generator\Generators\Support\StringCase;
use Exception;
use RuntimeException;

class GeneratorUtils implements GeneratorUtilsInterface
{
    /**
     * Get template/stub file.
     */
    public static function getStub(string $path, ?string $target = null): string
    {
        $target ??= request('target', 'generate');

        // Host customizations (from `generator:publish-stubs`) win over the
        // packaged stubs so users can override generated output without forking.
        $publishedPath = resource_path("stubs/generator/$path.stub");

        if (file_exists($publishedPath)) {
            $contents = file_get_contents($publishedPath);

            if ($contents !== false) {
                return $contents;
            }
        }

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

    public static function singularPascalCase(string $string): string
    {
        return StringCase::singularPascalCase(string: $string);
    }

    public static function pascalCase(string $string): string
    {
        return StringCase::pascalCase(string: $string);
    }

    public static function pluralPascalCase(string $string): string
    {
        return StringCase::pluralPascalCase(string: $string);
    }

    public static function pluralSnakeCase(string $string): string
    {
        return StringCase::pluralSnakeCase(string: $string);
    }

    public static function singularSnakeCase(string $string): string
    {
        return StringCase::singularSnakeCase(string: $string);
    }

    public static function pluralCamelCase(string $string): string
    {
        return StringCase::pluralCamelCase(string: $string);
    }

    public static function singularCamelCase(string $string): string
    {
        return StringCase::singularCamelCase(string: $string);
    }

    public static function pluralKebabCase(string $string): string
    {
        return StringCase::pluralKebabCase(string: $string);
    }

    public static function kebabCase(string $string): string
    {
        return StringCase::kebabCase(string: $string);
    }

    public static function singularKebabCase(string $string): string
    {
        return StringCase::singularKebabCase(string: $string);
    }

    public static function cleanSingularLowerCase(string $string): string
    {
        return StringCase::cleanSingularLowerCase(string: $string);
    }

    public static function cleanLowerCase(string $string): string
    {
        return StringCase::cleanLowerCase(string: $string);
    }

    public static function cleanPluralUcWords(string $string): string
    {
        return StringCase::cleanPluralUcWords(string: $string);
    }

    public static function cleanSingularUcWords(string $string): string
    {
        return StringCase::cleanSingularUcWords(string: $string);
    }

    public static function cleanUcWords(string $string): string
    {
        return StringCase::cleanUcWords(string: $string);
    }

    public static function cleanPluralLowerCase(string $string): string
    {
        return StringCase::cleanPluralLowerCase(string: $string);
    }

    public static function checkStringEndWith(string $string): bool
    {
        return StringCase::checkStringEndWith(string: $string);
    }

    public static function getColumnAfterId(string $table): string
    {
        return ModelLocation::getColumnAfterId(table: $table);
    }

    public static function selectColumnAfterIdAndIdItself(string $table): string
    {
        return ModelLocation::selectColumnAfterIdAndIdItself(table: $table);
    }

    public static function getModelLocation(string $model): string
    {
        return ModelLocation::getModelLocation(model: $model);
    }

    public static function relationNameFromField(string $field): string
    {
        return ModelLocation::relationNameFromField(field: $field);
    }

    public static function foreignKeyLabel(string $field): string
    {
        return ModelLocation::foreignKeyLabel(field: $field);
    }

    public static function toDirectorySeparators(string $path): string
    {
        return ModelLocation::toDirectorySeparators(path: $path);
    }

    public static function getModelLocationPath(string $model): string
    {
        return ModelLocation::getModelLocationPath(model: $model);
    }

    public static function expectedRelatedModelLocation(string $constrain): string
    {
        return ModelLocation::expectedRelatedModelLocation(constrain: $constrain);
    }

    public static function relatedTableName(?string $constrain): ?string
    {
        return ModelLocation::relatedTableName(constrain: $constrain);
    }

    public static function relatedModelClass(?string $constrain): ?string
    {
        return ModelLocation::relatedModelClass(constrain: $constrain);
    }

    public static function foreignKeyValue(?string $constrain): ?string
    {
        return ModelLocation::foreignKeyValue(constrain: $constrain);
    }

    public static function fromCamelCase(string $string): string
    {
        return StringCase::fromCamelCase(string: $string);
    }

    public static function setModelName(string $model, string $style = 'pascal case'): string
    {
        return ModelLocation::setModelName(model: $model, style: $style);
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
        return PackageInfo::isGenerateApi();
    }

    public static function checkPackage(string $name): bool
    {
        return PackageInfo::checkPackage(name: $name);
    }

    public static function checkPackageVersion(string $name, bool $strict = false): string
    {
        return PackageInfo::checkPackageVersion(name: $name, strict: $strict);
    }

    public static function getComposerPackage(string $name): string
    {
        return PackageInfo::getComposerPackage(name: $name);
    }

    public static function setDiskCodeForController(string $name): string
    {
        return DiskCode::setDiskCodeForController(name: $name);
    }

    public static function setDiskCodeForCastImage(string $model, string $field): string
    {
        return DiskCode::setDiskCodeForCastImage(model: $model, field: $field);
    }

    /**
     * Check the type of generator and return the appropriate string value.
     */
    public static function checkGeneratorVariant(): string
    {
        return PackageInfo::checkGeneratorVariant();
    }

    public static function getControllerStubByGeneratorVariant(bool $withUploadFile = false): string
    {
        return PackageInfo::getControllerStubByGeneratorVariant(withUploadFile: $withUploadFile);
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

        // Stamp PHP output with the generating package version so generated files
        // can be traced back to the generator that produced them.
        if (str_starts_with($stub, '<?php')) {
            $version = InstalledVersions::isInstalled('evdigiina/generator')
                ? InstalledVersions::getVersion('evdigiina/generator')
                : 'unknown';
            $stub = preg_replace(
                pattern: '/^<\?php/',
                replacement: "<?php\n\n// Generated by evdigi/generator v{$version} at ".now()->format('Y-m-d H:i:s'),
                subject: $stub,
                limit: 1
            ) ?? $stub;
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
            'uuid',
            'json',
            'unsignedInteger',
            'unsignedBigInteger',
            'foreignId',
        ];
    }

    /**
     * Column types that never appear as generated form inputs; they are filled
     * by the application or the database, so factory/request generators skip
     * or special-case them.
     *
     * @return array<int, string>
     */
    public static function serverGeneratedColumnTypes(): array
    {
        return ['uuid', 'json', 'unsignedInteger', 'unsignedBigInteger'];
    }

    /**
     * Whether the given field should be cast/validated against a generated PHP enum.
     *
     * @param  array<string, mixed>  $request
     */
    public static function usesGeneratedEnum(array $request, int $index): bool
    {
        return ($request['generate_enum'] ?? 'on') !== 'off'
            && ($request['column_types'][$index] ?? null) === 'enum'
            && trim((string) ($request['select_options'][$index] ?? '')) !== '';
    }

    /**
     * Publishable stub roots (excluding the separate stubs/publish system).
     *
     * @return array<int, string>
     */
    public static function publishableStubRoots(): array
    {
        return ['generate', 'shared'];
    }
}
