<?php

namespace EvdigiIna\Generator\Generators\Support;

/**
 * String-case & cleaning helpers extracted from GeneratorUtils.
 *
 * Internal support — GeneratorUtils is the public facade, do not call this directly.
 */
class StringCase
{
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
        return str_ends_with(haystack: $string, needle: 'ia') || str_ends_with(haystack: $string, needle: 'ium') || str_ends_with(haystack: strtolower($string), needle: 'art');
    }

    /**
     * Converts camelCase string to have spaces between each.
     */
    public static function fromCamelCase(string $string): string
    {
        $a = preg_split(pattern: '/(?<=[a-z])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/x', subject: $string) ?: [];

        return trim(implode(separator: ' ', array: $a));
    }
}
