<?php

namespace EvdigiIna\Generator\Generators\Views\Concerns;

use EvdigiIna\Generator\Generators\GeneratorUtils;

trait GeneratesInputs
{
    /**
     * Generate a select input with options.
     */
    protected function generateSelectInput(string $field, string $options, string $required): string
    {
        $fieldUcWords = GeneratorUtils::foreignKeyLabel(field: $field);

        return GeneratorUtils::replaceStub(
            replaces: [
                'options' => $options,
                'fieldUcWords' => $fieldUcWords,
                'fieldKebabCase' => $this->getFieldKebabCase(field: $field),
                'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
                'fieldSpaceLowercase' => GeneratorUtils::cleanLowerCase(string: $field),
                'nullable' => $this->isRequired(required: $required),
            ],
            stubName: 'views/forms/select'
        );
    }

    /**
     * Generate a datalist input with options.
     */
    protected function generateDatalistInput(string $field, string $options, string $required, string $modelNameSingularCamelCase, string $accessor = ''): string
    {
        $fieldUcWords = GeneratorUtils::foreignKeyLabel(field: $field);

        $fieldSnakeCase = $this->getFieldSnakeCase(field: $field);

        return GeneratorUtils::replaceStub(
            replaces: [
                'fieldUcWords' => $fieldUcWords,
                'fieldSnakeCase' => $fieldSnakeCase,
                'options' => $options,
                'fieldKebabCase' => $this->getFieldKebabCase(field: $field),
                'fieldCamelCase' => str(string: $field)->camel(),
                'nullable' => $this->isRequired(required: $required),
                'value' => '{{ '.$this->buildValueExpression(model: $modelNameSingularCamelCase, field: $fieldSnakeCase, defaultValue: null, accessor: $accessor).' }}',
            ],
            stubName: 'views/forms/datalist'
        );
    }

    /**
     * Generate a radio input with options.
     *
     * @param  array<int, string>  $options
     */
    protected function generateRadioInput(string $field, array $options, string $required, string $modelNameSingularCamelCase, string $accessor = ''): string
    {
        $result = "\t<div class=\"col-md-6\">\n\t<p class=\"mb-1\">".GeneratorUtils::cleanUcWords(string: $field)."</p>\n";

        foreach ($options as $value) {
            $result .= GeneratorUtils::replaceStub(
                replaces: [
                    'value' => $value,
                    'optionKebabCase' => str(string: strtolower(string: $value))->kebab(),
                    'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
                    'optionLowerCase' => GeneratorUtils::cleanSingularLowerCase(string: $value),
                    'checked' => $this->buildCheckedExpression(model: $modelNameSingularCamelCase, field: $field, optionValue: "'$value'", accessor: $accessor),
                    'nullable' => $this->isRequired(required: $required),
                ],
                stubName: 'views/forms/radio'
            );
        }

        return $result."\t</div>\n";
    }

    /**
     * Generate a select input with options for a boolean field.
     *
     * The options will be "Yes" and "No".
     * The selected value will be determined by the value of the given field in the model.
     * If the default value is empty, the old value will be used as a fallback.
     * If the old value is also empty, the field will be empty.
     */
    protected function generateBooleanSelectInput(string $field, string $modelNameSingularCamelCase, string $required): string
    {
        $options = GeneratorUtils::replaceStub(
            replaces: [
                'modelNameSingularCamelCase' => $modelNameSingularCamelCase,
                'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
            ],
            stubName: 'views/forms/option-boolean'
        );

        return $this->generateSelectInput(
            field: $field,
            options: $options,
            required: $required,
        );
    }

    /**
     * Generate a datalist input with options for a boolean field.
     *
     * The options will be "Yes" and "No".
     * The selected value will be determined by the value of the given field in the model.
     * If the default value is empty, the old value will be used as a fallback.
     * If the old value is also empty, the field will be empty.
     */
    protected function generateBooleanDatalistInput(string $field, string $modelNameSingularCamelCase, string $required): string
    {
        $options = GeneratorUtils::replaceStub(
            replaces: [
                'modelNameSingularCamelCase' => $modelNameSingularCamelCase,
                'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
            ],
            stubName: 'views/forms/option-boolean'
        );

        return $this->generateDatalistInput(
            field: $field,
            options: $options,
            required: $required,
            modelNameSingularCamelCase: $modelNameSingularCamelCase
        );
    }

    /**
     * Generate a radio input with options for a boolean field.
     *
     * The options will be "True" and "False".
     * The selected value will be determined by the value of the given field in the model.
     * If the default value is empty, the old value will be used as a fallback.
     * If the old value is also empty, the field will be empty.
     */
    protected function generateBooleanRadioInput(string $field, string $modelNameSingularCamelCase): string
    {
        return GeneratorUtils::replaceStub(replaces: [
            'fieldUcWords' => GeneratorUtils::cleanUcWords(string: $field),
            'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
            'fieldKebabCase' => $this->getFieldKebabCase(field: $field),
            'modelNameSingularCamelCase' => $modelNameSingularCamelCase,
        ], stubName: 'views/forms/radio-boolean');
    }

    /**
     * Generate a textarea input field.
     *
     * This method generates a textarea input field with validation for a given
     * model attribute. It applies necessary transformations to the field name
     * and model name to fit the required template format.
     */
    protected function generateTextareaInput(string $field, string $modelNameSingularCamelCase, string $required, ?string $defaultValue = null): string
    {
        $fieldSnakeCase = $this->getFieldSnakeCase(field: $field);

        return GeneratorUtils::replaceStub(
            replaces: [
                'fieldKebabCase' => $this->getFieldKebabCase(field: $field),
                'fieldUppercase' => GeneratorUtils::cleanUcWords(string: $field),
                'modelName' => $modelNameSingularCamelCase,
                'nullable' => $this->isRequired(required: $required),
                'fieldSnakeCase' => $fieldSnakeCase,
                'formatValue' => $this->getFormattedValue(
                    defaultValue: $defaultValue,
                    modelNameSingularCamelCase: $modelNameSingularCamelCase,
                    fieldSnakeCase: $fieldSnakeCase
                ),
            ],
            stubName: 'views/forms/textarea'
        );
    }

    /**
     * Generate a file input with validation for a given model attribute.
     *
     * Image files (file_types=image) keep the image preview, other files
     * (file_types=mimes) get a download link instead so a PDF or DOCX is
     * never rendered inside an <img> tag.
     *
     * @param  array<string, mixed>  $request
     */
    protected function generateFileInput(array $request, int $index, string $field, string $modelNameSingularCamelCase, string $required, ?string $defaultValue): string
    {
        $rawMimes = $request['mimes'][$index] ?? '';
        $extensions = is_array($rawMimes) ? implode(',', $rawMimes) : (string) $rawMimes;
        $accept = implode(',', array_map(
            static fn (string $extension): string => '.'.ltrim(trim($extension), '.'),
            explode(',', $extensions)
        ));

        return GeneratorUtils::replaceStub(
            replaces: [
                'modelCamelCase' => $modelNameSingularCamelCase,
                'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
                'fieldLowercase' => GeneratorUtils::cleanSingularLowerCase(string: $field),
                'fieldUcWords' => GeneratorUtils::cleanUcWords(string: $field),
                'nullable' => $required == 'yes' ? ' {{ isset($'.$modelNameSingularCamelCase."?->id) ? '' : ' required' }}" : '',
                'fieldKebabCase' => $this->getFieldKebabCase(field: $field),
                'defaultImage' => config(key: 'generator.image.default', default: $defaultValue),
                'accept' => $accept !== '.' ? $accept : '.pdf,.doc,.docx,.xls,.xlsx',
            ],
            stubName: match (true) {
                ($request['file_types'][$index] ?? 'image') === 'image' => 'views/forms/image',
                ! empty($request['is_simple_generator']) => 'views/forms/file-simple',
                default => 'views/forms/file',
            }
        );
    }

    /**
     * Generate a range input with options.
     *
     * The input will be a range type with min, max and step attributes.
     * The selected value will be determined by the value of the given field in the model.
     * If the default value is empty, the old value will be used as a fallback.
     * If the old value is also empty, the field will be empty.
     */
    protected function generateRangeInput(string $field, string $required, ?string $min, ?string $max, ?string $step, ?string $defaultValue = null): string
    {
        return GeneratorUtils::replaceStub(
            replaces: [
                'min' => $min,
                'max' => $max,
                'step' => $step ? 'step="'.$step.'"' : '',
                'value' => $defaultValue !== null && $defaultValue !== '' ? 'value="'.$defaultValue.'"' : '',
                'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
                'fieldUcWords' => GeneratorUtils::cleanUcWords(string: $field),
                'fieldKebabCase' => $this->getFieldKebabCase(field: $field),
                'nullable' => $this->isRequired(required: $required),
            ],
            stubName: 'views/forms/range'
        );
    }

    /**
     * Generate a hidden input with options.
     *
     * The input will be a hidden type and will have a default value.
     */
    protected function generateHiddenInput(string $fieldSnakeCase, string $modelNameSingularCamelCase, ?string $defaultValue): string
    {
        return GeneratorUtils::replaceStub(
            replaces: [
                'fieldSnakeCase' => $fieldSnakeCase,
                'value' => '{{ '.$this->buildValueExpression(model: $modelNameSingularCamelCase, field: $fieldSnakeCase, defaultValue: $defaultValue).' }}',
            ],
            stubName: 'views/forms/hidden'
        );
    }

    /**
     * Generate a password input with options.
     *
     * The input will be a password type and will have a confirmation input.
     * The selected value will be determined by the value of the given field in the model.
     * If the default value is empty, the old value will be used as a fallback.
     * If the old value is also empty, the field will be empty.
     */
    protected function generatePasswordInput(string $field, string $required, string $modelNameSingularCamelCase
    ): string {
        return GeneratorUtils::replaceStub(
            replaces: [
                'model' => $modelNameSingularCamelCase,
                'fieldUcWords' => GeneratorUtils::cleanUcWords(string: $field),
                'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
                'fieldKebabCase' => $this->getFieldKebabCase(field: $field),
                'isNullable' => $required === 'yes' ? '{{ empty($'.GeneratorUtils::singularCamelCase(string: $modelNameSingularCamelCase).") ? ' required' : '' }}" : '',
            ],
            stubName: 'views/forms/password'
        );
    }

    /**
     * Set input type from .stub file.
     *
     * @param  array<string, mixed>  $request
     */
    public function setInputTypeTemplate(string $field, array $request, string $formatValue): string
    {
        return GeneratorUtils::replaceStub(
            replaces: [
                'fieldKebabCase' => $this->getFieldKebabCase(field: $field),
                'fieldUcWords' => GeneratorUtils::cleanUcWords(string: $field),
                'fieldSnakeCase' => $this->getFieldSnakeCase(field: $field),
                'nullable' => $this->isRequired(required: $request['requireds']),
                'type' => $request['input_types'],
                'value' => $formatValue,
            ],
            stubName: 'views/forms/input'
        );
    }

    /**
     * Return the given field as snake case.
     */
    protected function getFieldSnakeCase(string $field): string
    {
        return str(string: $field)->snake();
    }

    /**
     * Return the given field as kebab case.
     */
    protected function getFieldKebabCase(string $field): string
    {
        return str(string: $field)->kebab();
    }

    /**
     * Check if the given field is required.
     */
    protected function isRequired(string $required): string
    {
        return $required === 'yes' ? ' required' : '';
    }
}
