<?php

namespace EvdigiIna\Generator\Generators\Support;

use Composer\InstalledVersions;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use Exception;
use RuntimeException;

class PackageInfo
{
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
}
