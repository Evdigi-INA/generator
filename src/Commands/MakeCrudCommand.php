<?php

declare(strict_types=1);

namespace EvdigiIna\Generator\Commands;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;

class MakeCrudCommand extends Command
{
    protected $signature = 'generator:crud
        {model? : The model name (e.g. Product)}
        {--fields= : Field definitions separated by commas. Format: name:type[:options]. Type-specific options: enum -> name:enum:opt1|opt2, file -> name:file:image[:sizeKB] or name:file:mimes:pdf|docx[:sizeKB], foreignId -> name:foreignId:RelatedModel. Modifiers (any position): required, unique}
        {--variant=default : Generator variant: default, api, single-form}
        {--soft-deletes : Add SoftDeletes trait to the model}
        {--tests : Generate Pest feature tests}
        {--seeders : Generate a seeder with one sample row}
        {--export : Generate an Excel export action and route}
    ';

    /**
     * The old name, kept so existing scripts keep working. Kept in the
     * make: namespace would hide it below make:crud in `php artisan list`,
     * so the generator: namespace is used and make:crud is an alias.
     *
     * @var array<int, string>
     */
    protected $aliases = ['make:crud'];

    protected $description = 'Generate a complete CRUD module';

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

        $existing = $generatorService->checkFilesAreSame($request);

        if (count($existing) > 0) {
            foreach ($existing as $conflict) {
                $this->error((string) reset($conflict));
            }

            $this->line('Delete the existing files or pick another model name.');

            return Command::FAILURE;
        }

        try {
            $generatorService->generate($request);
            $this->info("Module '{$model}' generated successfully!");
        } catch (ValidationException $e) {
            $errors = $e->errors();
            $this->error('Failed: '.(string) (reset($errors)[0] ?? $e->getMessage()));

            return Command::FAILURE;
        } catch (\Throwable $e) {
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

        $fieldString = $this->option('fields') ?? '';
        $this->assertValidFieldString($fieldString);

        $fields = $this->parseFields($fieldString);

        return [
            'model' => $model,
            'generate_type' => GeneratorType::ALL->value,
            'is_simple_generator' => true,
            'generate_variant' => $this->option('variant'),
            'soft_delete' => $this->option('soft-deletes'),
            'generate_tests' => $this->option('tests'),
            'generate_factory' => 'on',
            'generate_seeder' => $this->option('seeders') ? 'on' : null,
            'generate_export' => $this->option('export') ? 'on' : null,
            'fields' => $fields['fields'],
            'column_types' => $fields['column_types'],
            'input_types' => $fields['input_types'],
            'requireds' => $fields['requireds'],
            'uniques' => $fields['uniques'],
            'select_options' => $fields['select_options'],
            'constrains' => $fields['constrains'],
            'foreign_ids' => $fields['foreign_ids'],
            'on_update_foreign' => $fields['on_update_foreign'],
            'on_delete_foreign' => $fields['on_delete_foreign'],
            'min_lengths' => $fields['min_lengths'],
            'max_lengths' => $fields['max_lengths'],
            'mimes' => $fields['mimes'],
            'files_sizes' => $fields['files_sizes'],
            'file_types' => $fields['file_types'],
            'steps' => $fields['steps'],
            'default_values' => $fields['default_values'],
        ];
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
        ];
    }

    private function interactiveMode(GeneratorService $generatorService): int
    {
        $model = $this->ask('What is the model name? (e.g. Product)');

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
        $this->info('Define your fields. Leave name empty to finish.');
        do {
            $name = $this->ask('Field name (or empty to finish)');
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
            'soft_delete' => $this->option('soft-deletes'),
            'generate_tests' => $this->option('tests'),
            'generate_factory' => 'on',
            'generate_seeder' => $this->option('seeders') ? 'on' : null,
            'generate_export' => $this->option('export') ? 'on' : null,
        ]);

        return $this->runGeneration($generatorService, $request);
    }
}
