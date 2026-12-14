<?php

namespace EvdigiIna\Generator\Generators;

use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Enums\RequestGeneratorEnum;

class RequestGenerator
{
    /**
     * Generate a request validation class file.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        $model = GeneratorUtils::setModelName($request['model'], 'default');
        $path = GeneratorUtils::getModelLocation($request['model']);
        $modelNamePluralPascalCase = GeneratorUtils::pluralPascalCase($model);
        $modelSingularPascalCase = GeneratorUtils::singularPascalCase($model);

        $namespace = $this->generateNamespace($path, $modelNamePluralPascalCase);
        $validations = $this->generateValidations($request, $model);

        $this->generateStoreRequest($namespace, $modelSingularPascalCase, $validations, $path);
        $this->generateUpdateRequest($namespace, $modelSingularPascalCase, $validations, $request, $path);
    }

    /**
     * Generate the namespace for the request classes.
     */
    protected function generateNamespace(string $path, string $model): string
    {
        return empty($path)
            ? "namespace App\Http\Requests\\$model;"
            : "namespace App\Http\Requests\\$path\\$model;";
    }

    /**
     * Generate validation rules for all fields.
     *
     * @param  array<string, mixed>  $request
     */
    protected function generateValidations(array $request, string $model): string
    {
        $validations = '';
        $totalFields = count($request['fields']);

        foreach ($request['fields'] as $i => $field) {
            $validations .= $this->buildFieldValidation($request, $model, $i, $field);

            if ($i + 1 != $totalFields) {
                $validations .= "\n\t\t\t";
            }
        }

        return $validations;
    }

    /**
     * Build validation rules for a single field.
     *
     * @param  array<string, mixed>  $request
     */
    protected function buildFieldValidation(array $request, string $model, int $index, string $field): string
    {
        $validation = "'".str($field)->snake()."' => ";
        $validation .= $request['requireds'][$index] == 'yes'
            ? '['.RequestGeneratorEnum::getRule('required')
            : '['.RequestGeneratorEnum::getRule('nullable');

        $validation = $this->addInputTypeValidations($validation, $request, $model, $index, $field);
        $validation = $this->addColumnTypeValidations($validation, $request, $index);
        $validation = $this->addLengthValidations($validation, $request, $index);
        $validation = $this->addUniqueValidation($validation, $request, $model, $index, $field);

        // Remove trailing comma and close array
        return substr($validation, 0, -2).'], ';
    }

    /**
     * Add validations based on input type.
     *
     * @param  array<string, mixed>  $request
     */
    protected function addInputTypeValidations(string $validation, array $request, string $model, int $index, string $field): string
    {
        switch ($request['input_types'][$index]) {
            case 'url':
                return $validation.RequestGeneratorEnum::getRule('url');
            case 'email':
                if (GeneratorUtils::checkGeneratorVariant() != GeneratorVariant::SINGLE_FORM->value) {
                    return $validation.$this->buildUniqueRule($model, $field);
                }

                return $validation;
            case 'date':
                return $validation.RequestGeneratorEnum::getRule('date');
            case 'week':
                return $validation.RequestGeneratorEnum::getRule('week');
            case 'time':
                return $validation.RequestGeneratorEnum::getRule('time');
            case 'month':
                return $validation.RequestGeneratorEnum::getRule('month');
            case 'datetime-local':
                return $validation.RequestGeneratorEnum::getRule('datetime');
            case 'password':
                return $validation.RequestGeneratorEnum::getRule('password');
            case 'file':
                return $this->addFileValidations($validation, $request, $index);
            case 'text':
            case 'textarea':
                return $validation.RequestGeneratorEnum::getRule('string');
            case 'number':
            case 'range':
                return $validation.RequestGeneratorEnum::getRule('numeric');
            default:
                return $validation;
        }
    }

    /**
     * Build unique rule for email/unique fields.
     */
    protected function buildUniqueRule(string $model, string $field): string
    {
        return RequestGeneratorEnum::unique($model, $field);
    }

    /**
     * Add file specific validations.
     *
     * @param  array<string, mixed>  $request
     */
    protected function addFileValidations(string $validation, array $request, int $index): string
    {
        if ($request['file_types'][$index] == 'image') {
            return $this->buildImageValidation($validation, $request, $index);
        }

        if ($request['file_types'][$index] == 'mimes') {
            return $this->buildMimesValidation($validation, $request, $index);
        }

        return $validation;
    }

    /**
     * Build image validation string.
     *
     * @param  array<string, mixed>  $request
     */
    protected function buildImageValidation(string $validation, array $request, int $index): string
    {
        $maxSize = $request['files_sizes'][$index] ?? config('generator.image.size_max', 1024);

        return $validation.RequestGeneratorEnum::image($maxSize);
    }

    /**
     * Build mimes validation string. Uses the `file` rule so the value must be an
     * uploaded file, `mimetypes` (real MIME sniffing, works for docx/xlsx which
     * are ZIP containers and fail the `mimes` extension guess), and `max` for the
     * size limit in kilobytes. The old `'size:X'` string meant an exact file size
     * and rejected every real upload.
     *
     * @param  array<string, mixed>  $request
     */
    protected function buildMimesValidation(string $validation, array $request, int $index): string
    {
        // The web form and the command both send one comma separated string per row.
        $extensions = is_array($request['mimes'][$index])
            ? implode(',', $request['mimes'][$index])
            : (string) $request['mimes'][$index];
        $size = $request['files_sizes'][$index] ?? config('generator.file.size_max', 1024);

        $mimeTypes = implode(',', array_map(
            static fn (string $extension): string => self::mimeTypeForExtension(trim($extension)),
            explode(',', $extensions)
        ));

        return $validation."'file', 'mimetypes:$mimeTypes', 'max:$size', ";
    }

    /**
     * Best-effort MIME type for a file extension. Unknown extensions fall back to
     * the extension itself so Laravel's `mimetypes` rule still receives something.
     */
    public static function mimeTypeForExtension(string $extension): string
    {
        return match (strtolower($extension)) {
            'pdf' => 'application/pdf',
            'doc' => 'application/msword',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'xls' => 'application/vnd.ms-excel',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'csv' => 'text/csv',
            'txt' => 'text/plain',
            'zip' => 'application/zip',
            default => $extension,
        };
    }

    /**
     * Add validations based on column type.
     *
     * @param  array<string, mixed>  $request
     */
    protected function addColumnTypeValidations(string $validation, array $request, int $index): string
    {
        switch ($request['column_types'][$index]) {
            case 'enum':
                return $validation.$this->buildEnumValidation(request: $request, index: $index);
            case 'uuid':
                return $validation."'uuid', ";
            case 'json':
                return $validation."'array', ";
            case 'unsignedInteger':
            case 'unsignedBigInteger':
                return $validation.RequestGeneratorEnum::getRule('numeric');
            case 'boolean':
                return $validation.RequestGeneratorEnum::getRule('boolean');
            case 'year':
                return $validation.RequestGeneratorEnum::getRule('year');
            case 'foreignId':
                return $this->addForeignKeyValidation($validation, $request, $index);
            default:
                return $validation;
        }
    }

    /**
     * Build validation for enum fields.
     *
     * @param  array<string, mixed>  $request
     */
    protected function buildEnumValidation(array $request, int $index): string
    {
        if (isset($request['generate_enum']) && $request['generate_enum'] == 'on') {
            $model = GeneratorUtils::setModelName($request['model'], 'default');
            $enumName = GeneratorUtils::singularPascalCase($model).GeneratorUtils::singularPascalCase(str($request['fields'][$index])->snake());

            return "Rule::enum(\\App\\Enums\\$enumName::class), ";
        }

        $options = explode('|', $request['select_options'][$index]);

        return RequestGeneratorEnum::in($options);
    }

    /**
     * Add foreign key validation.
     *
     * @param  array<string, mixed>  $request
     */
    protected function addForeignKeyValidation(string $validation, array $request, int $index): string
    {
        $table = GeneratorUtils::relatedTableName(constrain: $request['constrains'][$index] ?? null);

        if ($table !== null) {
            return $validation.RequestGeneratorEnum::exists($table, resolved: true);
        }

        $constrainModel = GeneratorUtils::setModelName($request['constrains'][$index] ?? '');

        return $validation.RequestGeneratorEnum::exists($constrainModel);
    }

    /**
     * Add length validations (min, max, between).
     *
     * @param  array<string, mixed>  $request
     */
    protected function addLengthValidations(string $validation, array $request, int $index): string
    {
        $min = $request['min_lengths'][$index] ?? 0;
        $max = $request['max_lengths'][$index] ?? 0;

        if ($this->shouldAddBetweenRule($request, $index)) {
            return $validation.RequestGeneratorEnum::between($min, $max);
        }

        if (in_array($request['column_types'][$index], ['string', 'text', 'char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext']) && $min && $max) {
            return $validation.RequestGeneratorEnum::min($min).RequestGeneratorEnum::max($max);
        }

        return $validation;
    }

    /**
     * Add unique validation rule for the field if checked.
     *
     * @param  array<string, mixed>  $request
     */
    protected function addUniqueValidation(string $validation, array $request, string $model, int $index, string $field): string
    {
        // Email inputs already carry Rule::unique() from buildUniqueRule(), so a
        // checked unique box must not add a second plain rule without ignore().
        if (! empty($request['uniques'][$index]) && ($request['input_types'][$index] ?? null) !== 'email') {
            $tableName = GeneratorUtils::pluralSnakeCase($model);

            return $validation."'unique:{$tableName},".str($field)->snake()."', ";
        }

        return $validation;
    }

    /**
     * Check if between rule should be added.
     *
     * @param  array<string, mixed>  $request
     */
    protected function shouldAddBetweenRule(array $request, int $index): bool
    {
        return $request['input_types'][$index] == 'range' && $request['max_lengths'][$index];
    }

    /**
     * Generate and save the store request file.
     */
    protected function generateStoreRequest(string $namespace, string $model, string $validations, string $location = ''): void
    {
        $storeRequestTemplate = GeneratorUtils::replaceStub([
            'modelNamePascalCase' => "Store$model",
            'fields' => $validations,
            'namespace' => $namespace,
        ], 'request');

        $this->saveRequestFile("Store{$model}Request.php", $storeRequestTemplate, $model, $location);
    }

    /**
     * Generate and save the update request file.
     *
     * @param  array<string, mixed>  $request
     */
    protected function generateUpdateRequest(string $namespace, string $model, string $validations, array $request, string $location = ''): void
    {
        $updateValidations = $this->prepareUpdateValidations($validations, $request);

        $updateRequestTemplate = GeneratorUtils::replaceStub([
            'modelNamePascalCase' => "Update$model",
            'fields' => $updateValidations,
            'namespace' => $namespace,
        ], 'request');

        if (GeneratorUtils::checkGeneratorVariant() != GeneratorVariant::SINGLE_FORM->value) {
            $this->saveRequestFile("Update{$model}Request.php", $updateRequestTemplate, $model, $location);
        }
    }

    /**
     * Prepare validations for update request.
     *
     * @param  array<string, mixed>  $request
     */
    protected function prepareUpdateValidations(string $validations, array $request): string
    {
        $updateValidations = $validations;
        $updateValidations = $this->handlePasswordFields($updateValidations, $request);
        $updateValidations = $this->handleImageFields($updateValidations, $request);
        $updateValidations = $this->handleStringUniqueFields($updateValidations, $request);

        return $this->handleEmailFields($updateValidations, $request);
    }

    /**
     * Skip the current record when a plain unique rule is checked, so saving an
     * unchanged value on update does not fail with "already taken".
     *
     * @param  array<string, mixed>  $request
     */
    protected function handleStringUniqueFields(string $validations, array $request): string
    {
        $segment = GeneratorUtils::isGenerateApi() ? 3 : 2;
        $table = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($request['model'], 'default'));

        foreach ($request['uniques'] ?? [] as $index => $unique) {
            if (empty($unique)) {
                continue;
            }

            $column = str($request['fields'][$index])->snake();
            $validations = str_replace(
                "'unique:{$table},{$column}'",
                "'unique:{$table},{$column},'.request()->segment(index: {$segment})",
                $validations
            );
        }

        return $validations;
    }

    /**
     * Handle password fields for update request.
     *
     * @param  array<string, mixed>  $request
     */
    protected function handlePasswordFields(string $validations, array $request): string
    {
        foreach ($request['input_types'] as $index => $input) {
            if ($input == 'password' && $request['requireds'][$index] == 'yes') {
                $validations = str_replace(
                    "'".$request['fields'][$index]."' => ['required'",
                    "'".$request['fields'][$index]."' => ['nullable'",
                    $validations
                );
            }
        }

        return $validations;
    }

    /**
     * Handle image fields for update request.
     *
     * @param  array<string, mixed>  $request
     */
    protected function handleImageFields(string $validations, array $request): string
    {
        foreach ($request['input_types'] as $index => $input) {
            if (
                $input === 'file' &&
                $request['requireds'][$index] == 'yes'
            ) {
                $validations = str_replace(
                    "'".$request['fields'][$index]."' => ['required'",
                    "'".$request['fields'][$index]."' => ['nullable'",
                    $validations
                );
            }
        }

        return $validations;
    }

    /**
     * Handle email fields for update request.
     *
     * @param  array<string, mixed>  $request
     */
    protected function handleEmailFields(string $validations, array $request): string
    {
        $ignoreTemplate = "')->ignore(id: request()->segment(index: ".(GeneratorUtils::isGenerateApi() ? 3 : 2).'))';
        foreach ($request['input_types'] as $index => $input) {
            if ($input == 'email') {
                $validations = str_replace(
                    "column: '".str($request['fields'][$index])->snake()."')",
                    "column: '".str($request['fields'][$index])->snake().$ignoreTemplate,
                    $validations
                );
            }
        }

        return $validations;
    }

    /**
     * Save the request file to the appropriate location.
     */
    protected function saveRequestFile(string $filename, string $content, string $model, string $location = ''): void
    {
        $modelPluralPascalCase = GeneratorUtils::pluralPascalCase($model);
        $location = $location !== '' ? $location.'/' : '';
        $path = app_path("/Http/Requests/{$location}$modelPluralPascalCase");
        GeneratorUtils::checkFolder($path);

        $content = $this->importRuleFilePasswordClass($content);

        file_put_contents("$path/$filename", $content);
    }

    /**
     * Ensures that the necessary Laravel validation classes are imported.
     */
    protected function importRuleFilePasswordClass(string $validation): string
    {
        $replacements = [
            '{{ruleImport}}' => str_contains($validation, 'Rule::')
                ? "use Illuminate\Validation\Rule;\n"
                : '',
            '{{passwordImport}}' => str_contains($validation, 'Password::')
                ? "use Illuminate\Validation\Rules\Password;\n"
                : '',
            '{{fileImport}}' => str_contains($validation, 'File::')
                ? "use Illuminate\Validation\Rules\File;\n"
                : '',
        ];

        return str_replace(
            array_keys($replacements),
            array_values($replacements),
            $validation
        );
    }
}
