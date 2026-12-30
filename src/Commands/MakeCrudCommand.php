<?php

declare(strict_types=1);

namespace EvdigiIna\Generator\Commands;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\ExcelServiceProvider;

class MakeCrudCommand extends Command
{
    protected $signature = 'generator:crud
        {model? : The model name (e.g. Product)}
        {--fields= : Field definitions separated by commas. Format: name:type[:options]. Type-specific options: enum -> name:enum:opt1|opt2, file -> name:file:image[:sizeKB] or name:file:mimes:pdf|docx[:sizeKB], foreignId -> name:foreignId:RelatedModel. Modifiers (any position): required, unique}
        {--variant=default : Generator variant: default, api, single-form}
        {--soft-deletes : Add SoftDeletes trait to the model}
        {--tests : Generate Pest feature tests}
        {--seeders : Generate a seeder with one sample row}
        {--auth : Protect generated web routes with auth middleware}
        {--export : Generate an Excel export action and route}
        {--export-format= : Export download extension: xlsx, xls, or csv (defaults to generator.export.extension)}
        {--import : Generate an Excel import action and route}
        {--index-type= : Index page type: datatables or pagination (web default variant)}
        {--enum : Deprecated alias; PHP backed enums are generated for enum fields by default}
        {--no-enum : Skip generating PHP backed enums for enum fields}
        {--on-delete= : Foreign key on-delete action: 1=cascade, 2=restrict, 3=null, 0=none (foreignId fields without their own modifier)}
        {--on-update= : Foreign key on-update action: 1=cascade, 2=restrict, 3=null, 0=none}
        {--dry-run : Print the files that would be generated without writing or migrating anything}
        {--preset= : Load a JSON generator preset file instead of asking for options}
        {--save-preset= : Save this generation request as a JSON preset file}
        {--test-matrix : Fill all fields with the same 46 sample columns used by the web Load Test Matrix button}
    ';

    /**
     * The old name, kept so existing scripts keep working. Kept in the
     * make: namespace would hide it below make:crud in `php artisan list`,
     * so the generator: namespace is used and make:crud is an alias.
     *
     * @var array<int, string>
     */
    protected $aliases = ['make:crud'];

    protected $description = 'Generate CRUD files, routes, migration, and permissions for a model';

    public function handle(GeneratorService $generatorService): int
    {
        $model = $this->argument('model');

        if (! $model) {
            return $this->interactiveMode($generatorService);
        }

        try {
            $this->assertValidVariant((string) $this->option('variant'));
            $request = $this->buildRequest($model);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $first = reset($errors);
            $this->error('Failed: '.(string) ($first[0] ?? $e->getMessage()));

            return Command::FAILURE;
        }

        return $this->runGeneration($generatorService, $request);
    }

    /**
     * Shared conflict check + generate + error reporting for both CLI paths.
     *
     * @param  array<string, mixed>  $request
     */
    private function runGeneration(GeneratorService $generatorService, array $request): int
    {
        $model = (string) ($request['model'] ?? '');

        // Normalize the variant on the request so generators that read it from
        // the request (isGenerateApi / checkGeneratorVariant) agree with
        // $request['generate_variant'] — previously --variant=api diverged here
        // and produced web output instead of API.
        request()->merge(['generate_variant' => $request['generate_variant'] ?? 'default']);

        if (($request['generate_export'] ?? null) === 'on'
            && ! class_exists(ExcelServiceProvider::class)) {
            $this->warn('Export was requested, but maatwebsite/excel is not installed. The generated export code will only work after you run: composer require maatwebsite/excel');
        }

        $existing = $generatorService->checkFilesAreSame($request);

        if (count($existing) > 0) {
            foreach ($existing as $conflict) {
                $this->error((string) reset($conflict));
            }

            $this->line('Delete the existing files or pick another model name.');

            return Command::FAILURE;
        }

        if ($this->option('dry-run')) {
            $files = $generatorService->previewFiles($request);
            $this->info('Dry run: would generate '.count($files).' file(s); nothing written:');

            foreach ($files as $file) {
                $this->line('  '.$file);
            }

            return Command::SUCCESS;
        }

        if ($presetPath = $this->option('save-preset')) {
            $presetPath = (string) $presetPath;
            $this->savePreset($presetPath, $request);
            $this->info("Preset saved to {$presetPath}");
        }

        $bar = null;

        try {
            $steps = $generatorService->generationStepLabels($request);
            $bar = $this->output->createProgressBar(max: max(count($steps), 1));
            $bar->setFormat(format: ' %current%/%max% [%bar%] %percent:3s%% %message%');
            $bar->setMessage(message: 'Generating...');
            $bar->start();

            $generatorService->generate($request, function (string $message) use ($bar): void {
                $bar->setMessage(message: $message);
                $bar->advance();
            });

            $bar->setMessage(message: 'Done');
            $bar->finish();
            $this->newLine();
            $this->info("Generated '{$model}'.");

            foreach ($generatorService->warnings as $warning) {
                $this->warn($warning);
            }
        } catch (ValidationException $e) {
            if ($bar !== null) {
                $bar->finish();
                $this->newLine();
            }

            $errors = $e->errors();
            $this->error('Failed: '.(string) (reset($errors)[0] ?? $e->getMessage()));

            return Command::FAILURE;
        } catch (\Throwable $e) {
            if ($bar !== null) {
                $bar->finish();
                $this->newLine();
            }

            $this->error("Failed: {$e->getMessage()}");

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    /**
     * WebUI validates variant against the same three values (variant rule
     * in StoreGeneratorRequest), so an unknown CLI value must fail loudly
     * instead of silently generating the default variant.
     */
    private function assertValidVariant(string $variant): void
    {
        if (! in_array($variant, ['default', 'api', 'single-form'], true)) {
            throw ValidationException::withMessages([
                'variant' => "Unknown variant '{$variant}'. Choose default, api, or single-form.",
            ]);
        }
    }

    /**
     * Reject traversal before setModelName()/getModelLocation() turn it into a path.
     * Digits are allowed: the suite generates unique names like CliTest123456.
     */
    private function assertValidModelName(string $model): void
    {
        if (! preg_match('/^[A-Za-z0-9_\/]+$/', $model)) {
            throw ValidationException::withMessages([
                'model' => 'The model may only contain letters, numbers, underscores, and slashes for nesting (e.g. Admin/Product).',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRequest(string $model): array
    {
        $this->assertValidModelName($model);

        if ($presetPath = $this->option('preset')) {
            $preset = $this->loadPreset((string) $presetPath);

            return array_merge($preset, [
                'model' => $model,
                'generate_type' => $preset['generate_type'] ?? GeneratorType::ALL->value,
                'is_simple_generator' => $preset['is_simple_generator'] ?? true,
                'with_auth' => (bool) $this->option('auth'),
            ]);
        }

        if ($this->option('test-matrix')) {
            $fields = $this->testMatrixFields();
        } else {
            $fieldString = $this->option('fields') ?? '';
            $this->assertValidFieldString($fieldString);
            $fields = $this->parseFields($fieldString);
        }

        return array_merge([
            'model' => $model,
            'generate_type' => GeneratorType::ALL->value,
            'is_simple_generator' => true,
            'with_auth' => (bool) $this->option('auth'),
            'generate_variant' => $this->option('variant'),
            'soft_delete' => $this->option('soft-deletes') || $this->option('test-matrix'),
            'generate_tests' => $this->option('tests') || $this->option('test-matrix'),
            'generate_factory' => 'on',
            'generate_seeder' => $this->option('seeders') || $this->option('test-matrix') ? 'on' : null,
            'generate_export' => $this->option('export') || $this->option('test-matrix') ? 'on' : null,
            'generate_import' => $this->option('import') || $this->option('test-matrix') ? 'on' : null,
            'generate_enum' => $this->option('no-enum') ? 'off' : 'on',
            'index_type' => $this->option('index-type') ?: null,
            'export_extension' => $this->option('export-format') ?: null,
        ], $this->withFieldDefaults($fields));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function withFieldDefaults(array $fields): array
    {
        $fields['indexes'] ??= array_fill(0, count($fields['fields'] ?? []), null);
        $fields['default_values'] ??= array_fill(0, count($fields['fields'] ?? []), null);

        return $fields;
    }

    /**
     * @return array<string, mixed>
     */
    private function loadPreset(string $path): array
    {
        if (! file_exists($path)) {
            throw ValidationException::withMessages([
                'preset' => "Preset file not found: {$path}",
            ]);
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        if (! is_array($decoded)) {
            throw ValidationException::withMessages([
                'preset' => "Preset file is not valid JSON: {$path}",
            ]);
        }

        foreach (['generate_variant', 'fields', 'column_types', 'input_types'] as $key) {
            if (! isset($decoded[$key])) {
                throw ValidationException::withMessages([
                    'preset' => "Preset file is missing required key: {$key}",
                ]);
            }
        }

        return $this->withFieldDefaults($decoded);
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function savePreset(string $path, array $request): void
    {
        file_put_contents($path, json_encode($request, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * The same 46 sample columns the web Load Test Matrix button fills,
     * expressed in the --fields string format so both paths stay in sync.
     * Keep this list in step with views/include/js/test-matrix-js.blade.php.
     *
     * @return array<string, mixed>
     */
    private function testMatrixFields(): array
    {
        /** @var array<int, array{0: string, 1: string, 2: string, 3: array<string, string>}> $rows */
        $rows = [
            ['name_text', 'string', 'text', ['required' => 'yes']],
            ['name_textarea', 'string', 'textarea', []],
            ['email_address', 'string', 'email', ['unique' => '1']],
            ['phone_tel', 'string', 'tel', []],
            ['secret_password', 'string', 'password', []],
            ['website_url', 'string', 'url', []],
            ['keyword_search', 'string', 'search', []],
            ['photo_image', 'string', 'file', ['fileType' => 'image', 'fileSize' => '2048']],
            ['document_file', 'string', 'file', ['fileType' => 'mimes', 'mimes' => 'pdf,docx', 'fileSize' => '1024']],
            ['token_hidden', 'string', 'hidden', []],
            ['skipped_noinput', 'string', 'no-input', []],
            ['bio_text', 'text', 'textarea', []],
            ['bio_text_single', 'text', 'text', []],
            ['code_char', 'char', 'text', ['maxLength' => '10']],
            ['color_char', 'char', 'color', []],
            ['week_char', 'char', 'week', []],
            ['month_char', 'char', 'month', []],
            ['excerpt_tiny', 'tinyText', 'textarea', []],
            ['content_medium', 'mediumText', 'textarea', []],
            ['body_long', 'longText', 'textarea', []],
            ['status_select', 'enum', 'select', ['options' => 'draft|published|archived']],
            ['status_radio', 'enum', 'radio', ['options' => 'a|b|c']],
            ['status_datalist', 'enum', 'datalist', ['options' => 'x|y|z']],
            ['flag_select', 'boolean', 'select', []],
            ['flag_radio', 'boolean', 'radio', []],
            ['flag_datalist', 'boolean', 'datalist', []],
            ['graduation_select', 'year', 'select', []],
            ['intake_datalist', 'year', 'datalist', []],
            ['user_select', 'foreignId', 'select', ['constrain' => 'User', 'onUpdate' => '1', 'onDelete' => '1']],
            ['editor_datalist', 'foreignId', 'datalist', ['constrain' => 'User', 'onUpdate' => '0', 'onDelete' => '3']],
            ['qty_number', 'integer', 'number', []],
            ['qty_range', 'integer', 'range', ['minLength' => '1', 'maxLength' => '100', 'step' => '5']],
            ['qty_hidden', 'integer', 'hidden', []],
            ['qty_skip', 'integer', 'no-input', []],
            ['stock_tiny', 'tinyInteger', 'number', []],
            ['stock_range', 'tinyInteger', 'range', ['minLength' => '0', 'maxLength' => '10', 'step' => '1']],
            ['rank_medium', 'mediumInteger', 'number', []],
            ['views_big', 'bigInteger', 'number', []],
            ['price_decimal', 'decimal', 'number', []],
            ['score_double', 'double', 'number', []],
            ['rating_float', 'float', 'number', []],
            ['ratio_hidden', 'float', 'hidden', []],
            ['born_date', 'date', 'date', []],
            ['born_month', 'date', 'month', []],
            ['alarm_time', 'time', 'time', []],
            ['event_at', 'dateTime', 'datetime-local', []],
        ];

        $fields = [
            'fields' => [],
            'column_types' => [],
            'input_types' => [],
            'requireds' => [],
            'uniques' => [],
            'select_options' => [],
            'constrains' => [],
            'foreign_ids' => [],
            'on_update_foreign' => [],
            'on_delete_foreign' => [],
            'min_lengths' => [],
            'max_lengths' => [],
            'mimes' => [],
            'files_sizes' => [],
            'file_types' => [],
            'steps' => [],
            'default_values' => [],
            'indexes' => [],
        ];

        foreach ($rows as [$field, $column, $input, $extra]) {
            $fields['fields'][] = $field;
            $fields['column_types'][] = $column;
            $fields['input_types'][] = $input;
            $fields['requireds'][] = $extra['required'] ?? 'no';
            $fields['uniques'][] = $extra['unique'] ?? null;
            $fields['select_options'][] = $extra['options'] ?? null;
            $fields['constrains'][] = $extra['constrain'] ?? null;
            $fields['foreign_ids'][] = null;
            $fields['on_update_foreign'][] = $extra['onUpdate'] ?? null;
            $fields['on_delete_foreign'][] = $extra['onDelete'] ?? null;
            $fields['min_lengths'][] = $extra['minLength'] ?? null;
            $fields['max_lengths'][] = $extra['maxLength'] ?? null;
            $fields['mimes'][] = $extra['mimes'] ?? null;
            $fields['files_sizes'][] = $extra['fileSize'] ?? null;
            $fields['file_types'][] = $extra['fileType'] ?? null;
            $fields['steps'][] = $extra['step'] ?? null;
            $fields['default_values'][] = null;
            $fields['indexes'][] = $extra['index'] ?? null;
        }

        return $fields;
    }

    /**
     * Same rules as the web form: names unique, letters/underscores only, never 'id' (web also
     * requires each name and type, but the CLI default type is string by design).
     */
    private function assertValidFieldString(string $fieldString): void
    {
        if ($fieldString === '') {
            return;
        }

        $names = [];

        foreach (explode(',', $fieldString) as $raw) {
            $name = explode(':', $raw)[0];

            if ($name === '' || ! preg_match('/^[A-Za-z_]+$/', $name) || $name === 'id') {
                throw ValidationException::withMessages([
                    'fields' => "Field '{$name}' is invalid. Use letters and underscores only, and not 'id'.",
                ]);
            }

            if (in_array($name, $names, true)) {
                throw ValidationException::withMessages([
                    'fields' => "Duplicate field name: '{$name}'.",
                ]);
            }

            $names[] = $name;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function parseFields(string $fieldString): array
    {
        if (empty($fieldString)) {
            return [
                'fields' => ['name'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => [null],
                'constrains' => [null],
                'foreign_ids' => [null],
                'on_update_foreign' => [null],
                'on_delete_foreign' => [null],
                'min_lengths' => [null],
                'max_lengths' => [null],
                'mimes' => [null],
                'files_sizes' => [null],
                'file_types' => [null],
                'steps' => [null],
                'default_values' => [null],
                'indexes' => [null],
            ];
        }

        $fields = explode(',', $fieldString);
        $names = [];
        $types = [];
        $inputTypes = [];
        $requireds = [];
        $uniques = [];
        $selectOptions = [];
        $constrains = [];
        $foreignIds = [];
        $onUpdateForeign = [];
        $onDeleteForeign = [];
        $minLengths = [];
        $maxLengths = [];
        $mimes = [];
        $fileSizes = [];
        $fileTypes = [];
        $steps = [];
        $defaultValues = [];
        $indexes = [];

        $columnTypes = (new GeneratorService)->columnTypes();

        foreach ($fields as $raw) {
            $parts = explode(':', $raw);
            $type = $parts[1] ?? 'string';
            $param = $parts[2] ?? null;

            // Same whitelist the web UI enforces on column_types; an unknown CLI type
            // would otherwise sail through into the migration as-is.
            if (! in_array($type, $columnTypes, true) && $type !== 'file') {
                throw ValidationException::withMessages([
                    'fields' => "Unknown column type '{$type}'.",
                ]);
            }

            $fileType = null;
            $mime = null;
            $fileSize = null;

            if ($type === 'file') {
                $fileType = in_array($parts[2] ?? 'image', ['image', 'mimes'], true) ? $parts[2] : 'image';
                $fileSize = $fileType === 'image'
                    ? ($parts[3] ?? null)
                    : ($parts[4] ?? null);
                $mime = $fileType === 'mimes' ? str_replace('|', ',', $parts[3] ?? 'pdf') : null;
            }

            $names[] = $parts[0];
            $types[] = $type === 'file' ? 'string' : $type;
            $inputTypes[] = match ($type) {
                'text' => 'textarea',
                'boolean', 'enum', 'foreignId' => 'select',
                'date', 'dateTime' => 'date',
                'decimal', 'double', 'float', 'integer' => 'number',
                'file' => 'file',
                default => 'text',
            };
            $requireds[] = in_array('required', $parts) ? 'yes' : 'no';
            $uniques[] = in_array('unique', $parts) ? '1' : null;
            $selectOptions[] = $type === 'enum' ? $param : null;
            $constrains[] = $type === 'foreignId' ? $param : null;
            $foreignIds[] = null;
            $onUpdateForeign[] = null;
            $onDeleteForeign[] = null;
            $minLengths[] = null;
            $maxLengths[] = null;
            $mimes[] = $mime;
            $fileSizes[] = $fileSize ?? ($type === 'file' ? (string) config(key: 'generator.image.size_max', default: 1024) : null);
            $fileTypes[] = $fileType;
            $steps[] = null;
            $defaultValues[] = null;
            $indexes[] = in_array('index', $parts, true) ? 'index' : (in_array('fulltext', $parts, true) ? 'fulltext' : null);
        }

        if ($globalOnDelete = $this->option('on-delete')) {
            $onDeleteForeign = array_map(fn () => $globalOnDelete, $names);
        }
        if ($globalOnUpdate = $this->option('on-update')) {
            $onUpdateForeign = array_map(fn () => $globalOnUpdate, $names);
        }

        return [
            'fields' => $names,
            'column_types' => $types,
            'input_types' => $inputTypes,
            'requireds' => $requireds,
            'uniques' => $uniques,
            'select_options' => $selectOptions,
            'constrains' => $constrains,
            'foreign_ids' => $foreignIds,
            'on_update_foreign' => $onUpdateForeign,
            'on_delete_foreign' => $onDeleteForeign,
            'min_lengths' => $minLengths,
            'max_lengths' => $maxLengths,
            'mimes' => $mimes,
            'files_sizes' => $fileSizes,
            'file_types' => $fileTypes,
            'steps' => $steps,
            'default_values' => $defaultValues,
            'indexes' => $indexes,
        ];
    }

    private function interactiveMode(GeneratorService $generatorService): int
    {
        $model = $this->ask('Model name (e.g. Product)');

        if (! $model) {
            $this->error('Model name is required.');

            return Command::FAILURE;
        }

        try {
            $this->assertValidModelName($model);
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $first = reset($errors);
            $this->error((string) ($first[0] ?? 'Invalid model name.'));

            return Command::FAILURE;
        }

        $variant = $this->choice('Generator variant', ['default', 'single-form', 'api'], 0);

        $fields = [];
        $this->info('Add fields one at a time. Leave the name empty when you are done.');
        do {
            $name = $this->ask('Field name (empty to finish)');
            if (! $name) {
                break;
            }
            if (! preg_match('/^[A-Za-z_]+$/', (string) $name) || $name === 'id') {
                $this->error("Field '{$name}' is invalid. Use letters and underscores only, and not 'id'.");

                continue;
            }
            $type = $this->anticipate("Type for '{$name}'", ['string', 'integer', 'text', 'boolean', 'date', 'decimal', 'foreignId', 'enum', 'file']);

            $suffix = '';
            if ($type === 'enum') {
                $options = $this->ask("Options for '{$name}' (pipe-separated, e.g. draft|published)");
                if (! $options) {
                    $this->error("Enum '{$name}' needs options.");

                    continue;
                }
                $suffix = ':'.$options;
            }
            if ($type === 'foreignId') {
                $related = $this->ask("Related model for '{$name}' (e.g. Category)");
                if (! $related) {
                    $this->error("ForeignId '{$name}' needs a related model.");

                    continue;
                }
                $suffix = ':'.$related;
            }
            if ($type === 'file') {
                $fileType = $this->choice("File type for '{$name}'", ['image', 'mimes'], 0);
                $suffix = $fileType === 'image' ? ':image:'.($this->ask('Max size in KB', '1024') ?: '1024') : ':mimes:'.$this->ask('Allowed mimes (pipe-separated, e.g. pdf|docx)', 'pdf').':'.($this->ask('Max size in KB', '1024') ?: '1024');
            }
            $fields[] = $name.':'.$type.$suffix;
        } while (true);

        $parsedFields = $this->parseFields(implode(',', $fields));

        $request = array_merge($parsedFields, [
            'model' => $model,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => $variant,
            'is_simple_generator' => true,
            'with_auth' => (bool) $this->option('auth'),
            'soft_delete' => $this->option('soft-deletes'),
            'generate_tests' => $this->option('tests'),
            'generate_factory' => 'on',
            'generate_seeder' => $this->option('seeders') ? 'on' : null,
            'generate_export' => $this->option('export') ? 'on' : null,
        ]);

        return $this->runGeneration($generatorService, $request);
    }
}
