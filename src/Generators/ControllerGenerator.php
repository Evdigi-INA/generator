<?php

namespace EvdigiIna\Generator\Generators;

use EvdigiIna\Generator\Enums\GeneratorVariant;

class ControllerGenerator
{
    /**
     * Generate a controller file.
     *
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        $model = GeneratorUtils::setModelName(model: $request['model'], style: 'default');
        $path = GeneratorUtils::getModelLocation(model: $request['model']);
        $pathOnDisk = GeneratorUtils::getModelLocationPath(model: $request['model']);

        $modelNameSingularCamelCase = GeneratorUtils::singularCamelCase(string: $model);
        $modelNamePluralCamelCase = GeneratorUtils::pluralCamelCase(string: $model);
        $modelNamePluralKebabCase = GeneratorUtils::pluralKebabCase(string: $model);
        $modelNameSpaceLowercase = GeneratorUtils::cleanSingularLowerCase(string: $model);
        $modelNameSingularPascalCase = GeneratorUtils::singularPascalCase(string: $model);
        $modelNamePluralPascalCase = GeneratorUtils::pluralPascalCase(string: $model);
        $modelNameCleanSingular = GeneratorUtils::cleanSingularLowerCase(string: $model);
        $modelNameCleanPlural = GeneratorUtils::cleanPluralLowerCase(string: $model);

        $query = "$modelNameSingularPascalCase::query()";

        $searchableTypes = ['string', 'char', 'text', 'tinyText', 'mediumText', 'longText', 'varchar'];
        $searchConditions = [];

        foreach ($request['fields'] as $i => $field) {
            if (in_array($request['column_types'][$i], $searchableTypes, true)) {
                $searchConditions[] = str($field)->snake();
            }
        }

        $searchQuery = '';

        if ($searchConditions !== []) {
            $searchQuery = "->when(request('search'), fn (Builder \$q) => \$q->where(fn (Builder \$q) => ";

            foreach ($searchConditions as $position => $column) {
                $searchQuery .= ($position === 0 ? '$q->where(' : '->orWhere(')."'$column', 'like', '%' . request('search') . '%')";
            }

            $searchQuery .= '))';
        }

        $usePagination = isset($request['index_type']) && $request['index_type'] === 'pagination' && ! GeneratorUtils::isGenerateApi() && GeneratorUtils::checkGeneratorVariant() != GeneratorVariant::SINGLE_FORM->value;

        $useBuilderImport = $searchQuery !== '' ? "\nuse Illuminate\\Database\\Eloquent\\Builder;" : '';

        // searchQuery is a chain fragment (`->when(...))`); the standalone API
        // stub appends its own `;` while the pagination chain continues.
        $indexSearchQuery = $searchQuery;

        $viewPrefix = $path != '' ? str_replace(search: '\\', replace: '.', subject: strtolower(string: $path)).'.' : '';

        $indexReturn = $usePagination
            ? "        \$$modelNamePluralCamelCase = $query$indexSearchQuery".'->latest()->paginate(15)->appends(request()->query());'."\n\n        return view(view: '{$viewPrefix}{$modelNamePluralKebabCase}.index', data: compact(var_name: '$modelNamePluralCamelCase'));"
            : "        return view(view: '{$viewPrefix}{$modelNamePluralKebabCase}.index');";

        switch ($path) {
            case '':
                $namespace = "namespace App\Http\Controllers;\n";

                if (GeneratorUtils::isGenerateApi()) {
                    $namespace = "namespace App\Http\Controllers\Api;\n\nuse App\Http\Controllers\Controller;";
                }

                /**
                 * will generate something like:
                 *
                 * use App\Http\Requests\{StoreProductRequest, UpdateProductRequest};
                 */
                $requestPath = match (GeneratorUtils::checkGeneratorVariant()) {
                    GeneratorVariant::SINGLE_FORM->value => "App\Http\Requests\\$modelNamePluralPascalCase\Store".$modelNameSingularPascalCase.'Request',
                    default => "App\Http\Requests\\$modelNamePluralPascalCase\{Store".$modelNameSingularPascalCase.'Request, Update'.$modelNameSingularPascalCase.'Request}'
                };

                break;
            default:
                /**
                 * Will generate something like:
                 *
                 * namespace App\Http\Controllers\Inventory;
                 *
                 * use App\Http\Controllers\Controller;
                 */
                $namespace = "namespace App\Http\Controllers\\$path;\n\nuse App\Http\Controllers\Controller;";

                if (GeneratorUtils::isGenerateApi()) {
                    $namespace = "namespace App\Http\Controllers\Api\\$path;\n\nuse App\Http\Controllers\Controller;";
                }

                /**
                 * Will generate something like:
                 *
                 * use App\Http\Requests\Inventory\{StoreProductRequest, UpdateProductRequest};
                 */
                $requestPath = match (GeneratorUtils::checkGeneratorVariant()) {
                    GeneratorVariant::SINGLE_FORM->value => "App\Http\Requests\\$path\\$modelNamePluralPascalCase\Store".$modelNameSingularPascalCase.'Request',
                    default => "App\Http\Requests\\$path\\$modelNamePluralPascalCase\{Store".$modelNameSingularPascalCase.'Request, Update'.$modelNameSingularPascalCase.'Request}'
                };

                break;
        }

        $relations = '';
        $apiQuery = 'query()';
        $addColumns = '';

        if (
            in_array(needle: 'text', haystack: $request['column_types']) ||
            in_array(needle: 'longText', haystack: $request['column_types'])
        ) {
            $limitText = config(key: 'generator.format.limit_text') ?? 200;

            /**
             * will generate something like:
             *
             *  ->addColumn(name: 'address', content: fn($row) => str(string: $row->address)->limit(100))
             */
            foreach ($request['column_types'] as $i => $type) {
                if (in_array(needle: $type, haystack: ['text', 'longText'])) {
                    $addColumns .= "->addColumn(name: '".str(string: $request['fields'][$i])->snake()."', content: fn(\$row): ?string => str(string: \$row->".str(string: $request['fields'][$i])->snake().")->limit($limitText))\n\t\t\t\t";
                }
            }
        }

        // non-image file columns always resolve to the accessor placeholder, so fall back to null when empty
        foreach ($request['input_types'] as $i => $input) {
            if ($input === 'file' && ($request['file_types'][$i] ?? 'image') !== 'image') {
                $fieldSnakeCase = str(string: $request['fields'][$i])->snake();
                $addColumns .= "->editColumn(name: '".$fieldSnakeCase."', content: fn (\$row): ?string => filled(value: \$row->getRawOriginal(key: '".$fieldSnakeCase."')) ? \$row->".$fieldSnakeCase." : null)\n\t\t\t\t";
            }
        }

        // load the relations for create, show, and edit
        if (in_array(needle: 'foreignId', haystack: $request['column_types'])) {
            $constrainRelations = [];

            foreach ($request['constrains'] as $i => $constrain) {
                if ($constrain != null) {
                    $constrainName = GeneratorUtils::setModelName(model: $request['constrains'][$i]);
                    $relationName = GeneratorUtils::relationNameFromField(field: $request['fields'][$i]);
                    $selectedColumns = GeneratorUtils::selectColumnAfterIdAndIdItself(table: $constrainName);
                    $columnAfterId = GeneratorUtils::getColumnAfterId(table: $constrainName);

                    $constrainRelations[] = "'$relationName:$selectedColumns'";
                    $addColumns .= "->addColumn(name: '$relationName', content: fn(\$row): ?string => \$row?->".$relationName."?->$columnAfterId ?? '')\n\t\t\t\t";
                }
            }

            $relationList = implode(', ', $constrainRelations);

            if (GeneratorUtils::isGenerateApi()) {
                $relations = "with(relations: [$relationList])->";
                $apiQuery = "with(relations: [$relationList])";
                $query = "$modelNameSingularPascalCase::query()";
                // Replace query with with() if there are relations
                if (! empty($constrainRelations)) {
                    $query = "$modelNameSingularPascalCase::with(relations: [$relationList])";
                }
            } else {
                $relations = '$'.$modelNameSingularCamelCase."->load(relations: [$relationList]);\n\n\t\t";
                $query = ! empty($constrainRelations)
                    ? "$modelNameSingularPascalCase::with(relations: [$relationList])"
                    : "$modelNameSingularPascalCase::query()";
            }
        }

        /**
         * will generate something like:
         *
         * User::create(attributes: $request->validated());
         * $user->update(attributes: $request->validated());
         */
        $insertDataAction = match (GeneratorUtils::isGenerateApi()) {
            true => "$$modelNameSingularCamelCase = $modelNameSingularPascalCase::create(attributes: \$request->validated());",
            false => "$modelNameSingularPascalCase::create(attributes: \$request->validated());",
        };

        $updateDataAction = "\${$modelNameSingularCamelCase}->update(attributes: \$request->validated());";
        $requestValidatedAttr = '';

        /**
         * Only date columns need the Y-m value expanded to a full date;
         * char/string month columns keep the raw 'Y-m' string as-is.
         */
        $hasDateMonth = false;

        foreach ($request['input_types'] as $i => $input) {
            if ($input == 'month' && ($request['column_types'][$i] ?? null) === 'date') {
                $hasDateMonth = true;

                break;
            }
        }

        if (in_array(needle: 'password', haystack: $request['input_types']) || $hasDateMonth) {
            /**
             * * will generate something like:
             *
             *  User::create(attributes: $validated);
             *  $user->update(attributes: $validated);
             */
            $insertDataAction = "$modelNameSingularPascalCase::create(attributes: \$validated);";
            $updateDataAction = "\${$modelNameSingularCamelCase}->update(attributes: \$validated);";
            $requestValidatedAttr = "\$validated = \$request->validated();\n";
        }

        $passwordFieldStore = '';
        $passwordFieldUpdate = '';
        if (in_array(needle: 'password', haystack: $request['input_types'])) {
            $passwordFieldStore .= $requestValidatedAttr;
            $passwordFieldUpdate .= $requestValidatedAttr;

            foreach ($request['input_types'] as $i => $input) {
                if ($input === 'password') {
                    /**
                     * will generate something like:
                     *
                     * $validated['password'] = bcrypt($request->password);
                     */
                    $passwordFieldStore .= "\t\t\$validated['".str(string: $request['fields'][$i])->snake()."'] = \$request->filled('".str(string: $request['fields'][$i])->snake()."') ? bcrypt(\$request->".str(string: $request['fields'][$i])->snake().") : null;\n";

                    $passwordFieldUpdate .= '
        if (!$request->'.str()->snake($request['fields'][$i]).") {
            unset(\$validated['".str()->snake($request['fields'][$i])."']);
        } else {
            \$validated['".str()->snake($request['fields'][$i])."'] = bcrypt(\$request->".str()->snake($request['fields'][$i]).");
        }\n";
                }
            }
        }

        /**
         * Generate code for insert input type month with relations: datatype date.
         * by default will get an error, cause invalid format.
         */
        $inputMonths = '';
        if ($hasDateMonth) {
            if (! in_array(needle: 'password', haystack: $request['input_types'])) {
                /**
                 * don't concat string if any input type password, cause already concat ahead.
                 */
                $inputMonths .= $requestValidatedAttr;
            }

            foreach ($request['input_types'] as $i => $input) {
                if ($input == 'month' && ($request['column_types'][$i] ?? null) === 'date') {
                    /**
                     * will generate something like:
                     *
                     * $validated['month'] = $request->month ? \Carbon\Carbon::createFromFormat('Y-m', $request->month)->toDateTimeString() : null;
                     *
                     * Only date columns need the Y-m value expanded to a full date;
                     * char/string month columns keep the raw 'Y-m' string as-is.
                     */
                    $inputMonths .= "\t\t\$validated['".str($request['fields'][$i])->snake()."'] = \$request->".str($request['fields'][$i])->snake()." ? \Carbon\Carbon::createFromFormat(format: 'Y-m', time: \$request->".str($request['fields'][$i])->snake().")->toDateTimeString() : null;\n";
                }
            }
        }

        /**
         * Generate a codes for upload file.
         */
        switch (in_array(needle: 'file', haystack: $request['input_types'])) {
            case true:
                $storeCode = '';
                $updateCode = '';
                $assignImageDelete = '';
                $deleteImageCodes = '';

                /**
                 *    if (!$generator->image) {
                 *     $generator->image = 'https://placehold.co/300?text=No+Image+Available';
                 *    } else {
                 *      $generator->image =  asset('/uploads/images/' . $generator->image);
                 *    }
                 *
                 *    return $generator;
                 * })
                 */
                foreach ($request['input_types'] as $i => $input) {
                    if ($input == 'file') {

                        //  Generated code: $image = $generator->image;
                        $assignImageDelete .= '$'.str(string: $request['fields'][$i])->camel().' = $'.GeneratorUtils::singularCamelCase(string: $model).'->'.str(string: $request['fields'][$i])->snake().";\n\t\t\t";

                        //  Generated code: $this->imageService->delete("$this->imagePath$image", disk: $this->disk);
                        $deleteImageCodes .= GeneratorUtils::replaceStub(replaces: [
                            'fieldCamelCase' => str(string: $request['fields'][$i])->camel(),
                            'fieldPascalUpper' => strtoupper(GeneratorUtils::pascalCase(string: $request['fields'][$i])),
                            'modelNameSingularPascalCase' => $modelNameSingularPascalCase,
                        ], stubName: 'controllers/upload-files/delete')."\n\t\t\t";

                        $storeCode .= $this->generateUploadImageCode(
                            field: $request['fields'][$i],
                            path: 'store',
                            model: $modelNameSingularCamelCase,
                            modelNameSingularPascalCase: $modelNameSingularPascalCase
                        );

                        $updateCode .= $this->generateUploadImageCode(
                            field: $request['fields'][$i],
                            path: 'update',
                            model: $modelNameSingularCamelCase,
                            modelNameSingularPascalCase: $modelNameSingularPascalCase
                        );
                    }
                }

                /**
                 * Remove $validated = $request->validated(); because is already exist in template (.stub)
                 */
                $passwordFieldStore = str_replace(search: '$validated = $request->validated();', replace: '', subject: $passwordFieldStore);
                $passwordFieldUpdate = str_replace(search: '$validated = $request->validated();', replace: '', subject: $passwordFieldUpdate);

                $inputMonths = str_replace(search: '$validated = $request->validated();', replace: '', subject: $inputMonths);
                $updateDataAction = "\${$modelNameSingularCamelCase}->update(attributes: \$validated);";

                if (GeneratorUtils::checkGeneratorVariant() == GeneratorVariant::SINGLE_FORM->value) {
                    /**
                     *  if($product) {
                     *      $product->update($validated);
                     *  } else {
                     *      Product::create(attributes: $validated);
                     *  }
                     */
                    $singleFormUpdateDataAction = "$modelNameSingularPascalCase::updateOrCreate(attributes: ['id' => $".$modelNameSingularCamelCase.'?->id], values: '.(str_contains(haystack: $updateDataAction, needle: '$request->validated()') ? '$request->validated()' : '$validated').');';

                    $updateDataAction = $singleFormUpdateDataAction;
                }

                /**
                 * controller with relations: upload file code
                 */
                $template = GeneratorUtils::replaceStub(
                    replaces: [
                        'modelNameSingularPascalCase' => $modelNameSingularPascalCase,
                        'modelNameSingularCamelCase' => $modelNameSingularCamelCase,
                        'modelNamePluralCamelCase' => $modelNamePluralCamelCase,
                        'modelNamePluralKebabCase' => $modelNamePluralKebabCase,
                        'modelNameSpaceLowercase' => $modelNameSpaceLowercase,
                        'storeCode' => $storeCode,
                        'updateCode' => $updateCode,
                        'loadRelation' => $relations,
                        'addColumns' => $addColumns,
                        'query' => $query,
                        'searchQuery' => $searchQuery,
                        'apiQuery' => $apiQuery,
                        'indexReturn' => $indexReturn,
                        'namespace' => $namespace,
                        'requestPath' => $requestPath,
                        'modelPath' => $path != '' ? "App\Models\\$path\\$modelNameSingularPascalCase" : "App\Models\\$modelNameSingularPascalCase",
                        'viewPath' => $path != '' ? str_replace(search: '\\', replace: '.', subject: strtolower(string: $path)).'.' : '',
                        'passwordFieldStore' => $passwordFieldStore,
                        'passwordFieldUpdate' => $passwordFieldUpdate,
                        'updateDataAction' => $updateDataAction,
                        'inputMonths' => $inputMonths,
                        'resourceApiPath' => $path != '' ? "App\Http\Resources\\$path\\$modelNamePluralPascalCase" : "App\Http\Resources\\$modelNamePluralPascalCase",
                        'modelNameCleanSingular' => $modelNameCleanSingular,
                        'modelNameCleanPlural' => $modelNameCleanPlural,
                        'relations' => $relations,
                        'assignImageDelete' => $assignImageDelete,
                        'deleteImageCodes' => $deleteImageCodes,
                        'middlewareName' => GeneratorUtils::isGenerateApi() ? "'auth:sanctum'," : "'auth',",
                        'useExportNamespace' => $this->generateExportNamespace(request: $request),
                        'exportFunction' => $this->generateExportFunction(request: $request),
                        'importFunction' => $this->generateImportFunction(request: $request),
                        'useImportNamespace' => $this->generateImportNamespace(request: $request),
                        'useBuilderImport' => $useBuilderImport,
                    ],
                    stubName: GeneratorUtils::getControllerStubByGeneratorVariant(withUploadFile: true)
                );
                break;
            default:
                if (GeneratorUtils::checkGeneratorVariant() == GeneratorVariant::SINGLE_FORM->value) {
                    /**
                     *  if($product) {
                     *      $product->update(attributes: $validated);
                     *  } else {
                     *      Product::create(attributes: $validated);
                     *  }
                     *
                     * Product::updateOrCreate(['id' => $product?->id], $validated);
                     */
                    $singleFormUpdateDataAction = "$modelNameSingularPascalCase::updateOrCreate(attributes: ['id' => $".$modelNameSingularCamelCase.'?->id], values: '.(str_contains(haystack: $updateDataAction, needle: '$request->validated()') ? '$request->validated()' : '$validated').');';

                    $updateDataAction = $singleFormUpdateDataAction;
                }

                /**
                 * default controller
                 */
                $template = GeneratorUtils::replaceStub(replaces: [
                    'modelNameSingularPascalCase' => $modelNameSingularPascalCase,
                    'modelNameSingularCamelCase' => $modelNameSingularCamelCase,
                    'modelNamePluralCamelCase' => $modelNamePluralCamelCase,
                    'modelNamePluralKebabCase' => $modelNamePluralKebabCase,
                    'modelNameSpaceLowercase' => $modelNameSpaceLowercase,
                    'loadRelation' => $relations,
                    'addColumns' => $addColumns,
                    'query' => $query,
                    'searchQuery' => $searchQuery,
                    'apiQuery' => $apiQuery,
                    'indexReturn' => $indexReturn,
                    'namespace' => $namespace,
                    'requestPath' => $requestPath,
                    'modelPath' => $path != '' ? "App\Models\\$path\\$modelNameSingularPascalCase" : "App\Models\\$modelNameSingularPascalCase",
                    'viewPath' => $path != '' ? str_replace(search: '\\', replace: '.', subject: strtolower($path)).'.' : '',
                    'passwordFieldStore' => $passwordFieldStore,
                    'passwordFieldUpdate' => $passwordFieldUpdate,
                    'insertDataAction' => $insertDataAction,
                    'updateDataAction' => $updateDataAction,
                    'inputMonths' => $inputMonths,
                    'resourceApiPath' => $path != '' ? "App\Http\Resources\\$path\\$modelNamePluralPascalCase" : "App\Http\Resources\\$modelNamePluralPascalCase",
                    'modelNameCleanSingular' => $modelNameCleanSingular,
                    'modelNameCleanPlural' => $modelNameCleanPlural,
                    'relations' => $relations,
                    'middlewareName' => GeneratorUtils::isGenerateApi() ? "'auth:sanctum'," : "'auth',",
                    'exportFunction' => $this->generateExportFunction(request: $request),
                    'importFunction' => $this->generateImportFunction(request: $request),
                    'useExportNamespace' => $this->generateExportNamespace(request: $request),
                    'useImportNamespace' => $this->generateImportNamespace(request: $request),
                    'useBuilderImport' => $useBuilderImport,
                ], stubName: GeneratorUtils::getControllerStubByGeneratorVariant());
                break;
        }

        if (GeneratorUtils::checkGeneratorVariant() == GeneratorVariant::SINGLE_FORM->value) {
            $template = str_replace(search: 'created successfully', replace: 'updated successfully', subject: $template);
        }

        /**
         * Create a controller file.
         */
        if (! $path) {
            match (GeneratorUtils::isGenerateApi()) {
                true => GeneratorUtils::checkFolder(path: app_path(path: '/Http/Controllers/Api')),
                default => GeneratorUtils::checkFolder(path: app_path(path: '/Http/Controllers')),
            };

            $controllerPath = GeneratorUtils::isGenerateApi() ? "/Api/{$modelNameSingularPascalCase}Controller.php" : "/{$modelNameSingularPascalCase}Controller.php";

            file_put_contents(filename: app_path(path: "/Http/Controllers$controllerPath"), data: $template);
        } else {
            $fullPath = GeneratorUtils::isGenerateApi() ? app_path(path: "/Http/Controllers/Api/$pathOnDisk/") : app_path(path: "/Http/Controllers/$pathOnDisk/");
            GeneratorUtils::checkFolder(path: $fullPath);

            file_put_contents(filename: "$fullPath{$modelNameSingularPascalCase}Controller.php", data: $template);
        }
    }

    /**
     * Generate an upload file code.
     */
    protected function generateUploadImageCode(string $field, string $path, ?string $model, string $modelNameSingularPascalCase): string
    {
        $replaces = [
            'fieldSnakeCase' => str()->snake($field),
            'fieldSingularCamelCase' => str(string: $field)->camel(),
            'defaultImage' => '$'.GeneratorUtils::singularCamelCase(string: $model ?? '').'?->'.str(string: $field)->snake(),
            'fieldCamelCase' => str(string: $field)->camel(),
            'disk' => config(key: 'generator.image.disk') ?? 'storage.public',
            'fieldPascalUpper' => strtoupper(GeneratorUtils::pascalCase(string: $field)),
            'modelNameSingularPascalCase' => $modelNameSingularPascalCase,
        ];

        if ($model) {
            $replaces['modelNameSingularCamelCase'] = $model;
        }

        return GeneratorUtils::replaceStub(
            replaces: $replaces,
            stubName: "controllers/upload-files/$path"
        );
    }

    /**
     * Generate a cast image code.
     */
    public function generateCastImageCode(string $field, string $path, string $model): string
    {
        $replaces = [
            'modelNamePluralCamelCase' => GeneratorUtils::pluralCamelCase(string: $model),
            'modelNameSingularCamelCase' => GeneratorUtils::singularCamelCase(string: $model),
            'field' => $field,
            'defaultImage' => config(key: 'generator.image.default', default: 'https://placehold.co/300?text=No+Image+Available'),
            'castImage' => GeneratorUtils::setDiskCodeForCastImage(model: $model, field: $field),
        ];

        return GeneratorUtils::replaceStub(
            replaces: $replaces,
            stubName: "/controllers/upload-files/cast-image-$path"
        );
    }

    /**
     * Generate an export function.
     *
     * @param  array<string, mixed>  $request
     */
    public function generateExportFunction(array $request): string
    {
        if (isset($request['generate_export']) && $request['generate_export'] == 'on') {
            $template = GeneratorUtils::replaceStub(replaces: [
                'modelPluralPascalCase' => GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                'modelPluralKebabCase' => GeneratorUtils::pluralKebabCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                'exportExtension' => $this->exportExtension(request: $request),
                'exportWriterType' => match ($this->exportExtension(request: $request)) {
                    'csv' => 'CSV',
                    'xls' => 'XLS',
                    default => 'XLSX',
                },
            ], stubName: 'controllers/export-function');

            return $template;
        }

        return '';
    }

    /**
     * The file extension used by the generated export download.
     *
     * Laravel-Excel resolves the writer from this extension through the
     * Extension Detector, so it must stay one of the supported formats.
     *
     * @param  array<string, mixed>  $request
     */
    protected function exportExtension(array $request): string
    {
        $extension = $request['export_extension'] ?? config(key: 'generator.export.extension', default: 'xlsx');

        return in_array(needle: $extension, haystack: ['csv', 'xls', 'xlsx'], strict: true) ? $extension : 'xlsx';
    }

    /**
     * @param  array<string, mixed>  $request
     */
    public function generateExportNamespace(array $request): string
    {
        if (isset($request['generate_export']) && $request['generate_export'] == 'on') {
            $path = GeneratorUtils::getModelLocation(model: $request['model']);
            $pathOnDisk = GeneratorUtils::getModelLocationPath(model: $request['model']);
            $namespace = $path ? "App\\Exports\\$path" : 'App\\Exports';
            $exportClass = GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default'));

            return "\nuse $namespace\\".$exportClass.'Export;'."\nuse Symfony\\Component\\HttpFoundation\\BinaryFileResponse;";
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $request
     */
    public function generateImportFunction(array $request): string
    {
        if (isset($request['generate_import']) && $request['generate_import'] == 'on') {
            $template = GeneratorUtils::replaceStub(replaces: [
                'modelPluralPascalCase' => GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
                'modelNameCleanPlural' => GeneratorUtils::cleanPluralLowerCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default')),
            ], stubName: 'controllers/import-function');

            return $template;
        }

        return '';
    }

    /**
     * @param  array<string, mixed>  $request
     */
    public function generateImportNamespace(array $request): string
    {
        if (isset($request['generate_import']) && $request['generate_import'] == 'on') {
            $path = GeneratorUtils::getModelLocation(model: $request['model']);
            $namespace = $path ? "App\\Imports\\$path" : 'App\\Imports';
            $importClass = GeneratorUtils::pluralPascalCase(string: GeneratorUtils::setModelName(model: $request['model'], style: 'default'));

            return "\nuse $namespace\\".$importClass.'Import;'."\nuse Illuminate\\Http\\Request;";
        }

        return '';
    }
}
