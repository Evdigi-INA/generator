<?php

declare(strict_types=1);

namespace EvdigiIna\Generator\Generators;

use EvdigiIna\Generator\Enums\GeneratorVariant;

class TestGenerator
{
    /**
     * @param  array<string, mixed>  $request
     */
    public function generate(array $request): void
    {
        if (empty($request['generate_tests'])) {
            return;
        }

        $model = GeneratorUtils::setModelName($request['model'], 'default');
        $name = GeneratorUtils::singularPascalCase($model);
        $pluralKebab = GeneratorUtils::pluralKebabCase($model);
        $singularCamel = GeneratorUtils::singularCamelCase($model);
        $pluralPascal = GeneratorUtils::pluralPascalCase($model);
        $location = GeneratorUtils::getModelLocation($request['model']);

        $path = $location !== '' ? base_path("tests/Feature/{$location}") : base_path('tests/Feature');
        GeneratorUtils::checkFolder($path);

        $allRequiredFields = $this->requiredFields($request);
        $pest = $this->usesPest();
        $indent = $pest ? 4 : 8;
        $hasFileFields = $this->hasFileFields($request);

        $usesFactory = $this->usesFactory($request);
        $singleForm = $this->isSingleForm();
        $isApi = GeneratorUtils::isGenerateApi();
        $generateImport = ($request['generate_import'] ?? '') === 'on';
        $hasImportTest = $generateImport && ! $singleForm;

        $content = GeneratorUtils::replaceStub(
            replaces: [
                '{{ modelName }}' => $name,
                '{{ modelLocation }}' => $location !== '' ? $location.'\\' : '',
                '{{ testNamespace }}' => 'Tests\\Feature'.($location !== '' ? '\\'.$location : ''),
                '{{ modelPluralPascal }}' => $pluralPascal,
                '{{ modelPluralKebab }}' => $pluralKebab,
                '{{ modelSingularCamel }}' => $singularCamel,
                '{{ modelSingularKebab }}' => GeneratorUtils::singularKebabCase($model),
                '{{ modelSingularSnake }}' => GeneratorUtils::singularSnakeCase($model),
                '{{ modelPluralSnake }}' => GeneratorUtils::pluralSnakeCase($model),
                '{{ urlPrefix }}' => $isApi ? 'api/' : '',
                '{{ storeAssertion }}' => $isApi ? 'assertCreated()' : "assertRedirect(route('{$pluralKebab}.index'))",
                '{{ updateAssertion }}' => $isApi ? 'assertOk()' : "assertRedirect(route('{$pluralKebab}.index'))",
                '{{ destroyResponseAssertion }}' => $isApi ? 'assertOk()' : "assertRedirect(route('{$pluralKebab}.index'))",
                '{{ createModelStmt }}' => $this->createModelStmt($request, $singularCamel, $name, $usesFactory, $indent),
                '{{ payloadStmt }}' => $this->payloadStmt($request, $name, $usesFactory, $indent),
                '{{ uploadFileImport }}' => $hasFileFields || $hasImportTest ? 'use Illuminate\\Http\\UploadedFile;' : '',
                '{{ extraImports }}' => $this->hasPasswordField($request) ? 'use Illuminate\\Support\\Facades\\Hash;' : '',
                '{{ validationTest }}' => $this->validationTest($request, $allRequiredFields, $pluralKebab, $pest, $isApi),
                '{{ extraTests }}' => $this->extraTests($request, $name, $pluralKebab, $pest, $singleForm, $isApi, $usesFactory),
                '{{ deleteAssertion }}' => empty($request['soft_delete']) ? 'assertModelMissing' : 'assertSoftDeleted',
                '{{ pestImports }}' => $pest ? $this->pestImports($singleForm, $request, $isApi) : '',
            ],
            stubName: $this->stubName($pest, $singleForm)
        );

        $content = preg_replace("/\n{3,}/", "\n\n", $content);

        file_put_contents("{$path}/{$name}Test.php", $content);
    }

    /**
     * Whether the single form variant is active. It only registers index and
     * store, so its test has two cases and needs fewer Pest function imports.
     */
    private function isSingleForm(): bool
    {
        return GeneratorUtils::checkGeneratorVariant() === GeneratorVariant::SINGLE_FORM->value;
    }

    /**
     * The Pest function imports the generated test needs, ordered alphabetically
     * like the `use function` block in a hand-written Pest test. The delete
     * assertion import follows the soft-delete flag, and update/show helpers
     * are only needed for the full CRUD variant.
     *
     * @param  array<string, mixed>  $request
     */
    private function pestImports(bool $singleForm, array $request, bool $isApi = false): string
    {
        $lines = [
            'use function Pest\Laravel\actingAs;',
            'use function Pest\Laravel\assertDatabaseCount;',
        ];

        if ($singleForm) {
            $lines[] = 'use function Pest\Laravel\assertDatabaseHas;';
            $lines[] = 'use function Pest\Laravel\get;'
                ."\n".'use function Pest\Laravel\post;';

            if ($isApi) {
                $lines[] = 'use function Pest\Laravel\postJson;';
            }

            return implode("\n", $lines)."\n";
        }

        $lines[] = 'use function Pest\Laravel\assertDatabaseHas;';
        $lines[] = empty($request['soft_delete'])
            ? 'use function Pest\Laravel\assertModelMissing;'
            : 'use function Pest\Laravel\assertSoftDeleted;';
        $lines[] = 'use function Pest\Laravel\delete;';
        $lines[] = 'use function Pest\Laravel\get;';
        $lines[] = 'use function Pest\Laravel\post;';

        if ($isApi) {
            $lines[] = 'use function Pest\Laravel\postJson;';
        }

        $lines[] = 'use function Pest\Laravel\put;';

        return implode("\n", $lines)."\n";
    }

    /**
     * The single form variant only registers index and store, so its test has two cases.
     */
    private function stubName(bool $pest, bool $singleForm): string
    {
        if ($singleForm) {
            return $pest ? 'test-single-form' : 'test-single-form-phpunit';
        }

        return $pest ? 'test' : 'test-phpunit';
    }

    /**
     * Pest runs the test file itself, PHPUnit needs a class, and every Pest project
     * has tests/Pest.php, so that file is the marker we trust.
     */
    private function usesPest(): bool
    {
        return file_exists(base_path('tests/Pest.php'));
    }

    /**
     * Only fields that are actually required are posted, so the test cannot fail
     * on a nullable field or on a field the form does not submit.
     *
     * @param  array<string, mixed>  $request
     */
    private function requiredFields(array $request): string
    {
        $fields = [];

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') === 'yes') {
                $fields[] = $request['fields'][$index];
            }
        }

        if ($fields === [] && isset($request['fields'][0])) {
            $fields[] = $request['fields'][0];
        }

        return implode(', ', array_map(fn (string $field): string => "'".$field."'", $fields));
    }

    /**
     * The stub posts required fields through factory->make()->only([...]), but
     * a file/image field cannot be a plain string from the factory: it must be
     * an UploadedFile. File fields are therefore excluded from that list and
     * instead assigned via UploadedFile::fake() right after. Password, enum and
     * cast-sensitive date/time fields are also excluded: they are assigned raw
     * literals by castSensitivePayload() (see payloadStmt()).
     *
     * @param  array<string, mixed>  $request
     */
    private function onlyRequiredFields(array $request): string
    {
        $fields = [];

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') !== 'yes') {
                continue;
            }

            if (($request['input_types'][$index] ?? '') === 'file') {
                continue;
            }

            if (($request['input_types'][$index] ?? '') === 'password') {
                continue;
            }

            if (($request['column_types'][$index] ?? '') === 'enum') {
                continue;
            }

            if (in_array($request['input_types'][$index] ?? '', ['week', 'month', 'time', 'datetime-local', 'range'], true)) {
                continue;
            }

            $fields[] = $request['fields'][$index];
        }

        return implode(', ', array_map(fn (string $field): string => "'".$field."'", $fields));
    }

    /**
     * Whether any field is submitted as a file upload, which requires the
     * UploadedFile import and an UploadedFile::fake() payload entry.
     *
     * @param  array<string, mixed>  $request
     */
    private function hasFileFields(array $request): bool
    {
        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['input_types'][$index] ?? '') === 'file') {
                return true;
            }
        }

        return false;
    }

    /**
     * Build the UploadedFile::fake() assignment lines for every required file
     * field, indented to sit right below the factory->make()->only([...]) line.
     *
     * @param  array<string, mixed>  $request
     */
    private function fileFieldsPayload(array $request, int $indent): string
    {
        $pad = str_repeat(' ', $indent);
        $lines = [];

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') !== 'yes') {
                continue;
            }

            $field = $request['fields'][$index];
            $fileType = $request['file_types'][$index] ?? '';

            if (($request['input_types'][$index] ?? '') !== 'file') {
                continue;
            }

            if ($fileType === 'image') {
                $lines[] = "\$payload['{$field}'] = UploadedFile::fake()->image('{$field}.jpg');";
            } elseif ($fileType === 'mimes') {
                // The validator checks real MIME types (mimetypes rule), so the
                // fake upload must carry the matching MIME, not the default
                // application/octet-stream, or validation always rejects it.
                $mimes = explode(separator: ',', string: (string) ($request['mimes'][$index] ?? ''));
                $firstMime = trim($mimes[0]);
                $extension = $firstMime !== '' ? $firstMime : 'pdf';
                $mimeType = RequestGenerator::mimeTypeForExtension($extension);
                $lines[] = "\$payload['{$field}'] = UploadedFile::fake()->create('{$field}.{$extension}', 100, '{$mimeType}');";
            }
        }

        if ($lines === []) {
            return '';
        }

        return $pad.implode("\n".$pad, $lines)."\n";
    }

    /**
     * Whether a factory was generated for this model. Without one, Model::factory()
     * throws at runtime, so the test must build records from array literals instead.
     *
     * @param  array<string, mixed>  $request
     */
    private function usesFactory(array $request): bool
    {
        return ! empty($request['generate_factory']);
    }

    /**
     * Statement that creates a persisted model for the list/show/update/delete cases.
     * Uses the factory when one exists, otherwise falls back to an inline array literal
     * so the test still runs without a factory file.
     *
     * @param  array<string, mixed>  $request
     */
    private function createModelStmt(array $request, string $singularCamel, string $name, bool $usesFactory, int $indent): string
    {
        $pad = str_repeat(' ', $indent);

        if ($usesFactory) {
            return $pad.'$'.$singularCamel.' = '.$name.'::factory()->create();';
        }

        return $pad.'$'.$singularCamel.' = '.$name.'::create(['."\n"
            .$this->fieldEntries($request, $indent + 4)."\n"
            .$pad.'    ]);';
    }

    /**
     * Raw payload lines for fields the model cast would corrupt before
     * validation. make()->only() returns getAttribute() values, so date/time
     * casts rewrite partial inputs (month 'Y-m' becomes a full date, time
     * 'H:i' gains today's date, datetime-local loses its 'T'), enum casts
     * return enum objects that request bags cannot hold, and the validator
     * then rejects them. These fields bypass the factory and use raw literals
     * instead. Password fields also need a literal plus confirmation, because
     * the confirmed rule cannot match a random hash.
     *
     * @param  array<string, mixed>  $request
     */
    private function castSensitivePayload(array $request, int $indent): string
    {
        $pad = str_repeat(' ', $indent);
        $lines = [];

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') !== 'yes') {
                continue;
            }

            $field = $request['fields'][$index];
            $inputType = $request['input_types'][$index] ?? '';

            if ($inputType === 'password') {
                $lines[] = "\$payload['{$field}'] = 'password123';";
                $lines[] = "\$payload['{$field}_confirmation'] = 'password123';";

                continue;
            }

            if (($request['column_types'][$index] ?? '') === 'enum') {
                $lines[] = "\$payload['{$field}'] = ".$this->fieldValue($request, (int) $index, true).';';

                continue;
            }

            if (! in_array($inputType, ['week', 'month', 'time', 'datetime-local', 'range'], true)) {
                continue;
            }

            $lines[] = "\$payload['{$field}'] = ".$this->fieldValue($request, (int) $index, true).';';
        }

        if ($lines === []) {
            return '';
        }

        return $pad.implode("\n".$pad, $lines)."\n";
    }

    /**
     * The $payload assignment for create/update. With a factory it uses
     * make()->only([...]) plus UploadedFile::fake() lines for file fields; without
     * one it builds a plain array literal so no factory file is required.
     *
     * @param  array<string, mixed>  $request
     */
    private function payloadStmt(array $request, string $name, bool $usesFactory, int $indent): string
    {
        $pad = str_repeat(' ', $indent);

        if ($usesFactory) {
            $line = $pad.'$payload = '.$name.'::factory()->make()->only(['.$this->onlyRequiredFields($request).']);';
            $fileLines = rtrim($this->fileFieldsPayload($request, $indent), "\n");
            $rawLines = rtrim($this->castSensitivePayload($request, $indent), "\n");

            $extra = implode("\n", array_filter([$fileLines, $rawLines]));

            return $extra === '' ? $line : $line."\n".$extra;
        }

        return $pad.'$payload = ['."\n"
            .$this->fieldEntries($request, $indent + 4, forPayload: true)."\n"
            .$pad.'    ];';
    }

    /**
     * Literal value for one field. File fields become UploadedFile::fake() in the
     * payload array (required for multipart validation) and a plain string path when
     * creating a persisted model. Non-file fields use fake() helpers matching type.
     *
     * @param  array<string, mixed>  $request
     */
    private function fieldValue(array $request, int $index, bool $forPayload): string
    {
        $field = $request['fields'][$index] ?? '';
        $inputType = $request['input_types'][$index] ?? '';

        if ($inputType === 'file') {
            $fileType = $request['file_types'][$index] ?? '';

            if ($fileType === 'image') {
                return $forPayload
                    ? "UploadedFile::fake()->image('{$field}.jpg')"
                    : "'{$field}.jpg'";
            }

            $mimes = explode(separator: ',', string: (string) ($request['mimes'][$index] ?? ''));
            $firstMime = trim($mimes[0]);
            $extension = $firstMime !== '' ? $firstMime : 'pdf';

            return $forPayload
                ? "UploadedFile::fake()->create('{$field}.{$extension}', 100, '".RequestGenerator::mimeTypeForExtension($extension)."')"
                : "'{$field}.{$extension}'";
        }

        if ($inputType === 'range') {
            $min = (int) ($request['min_lengths'][$index] ?? 0);
            $max = (int) ($request['max_lengths'][$index] ?? 100);

            if ($max < $min) {
                $max = $min;
            }

            return "fake()->numberBetween({$min}, {$max})";
        }

        $byInput = match ($inputType) {
            'week' => 'fake()->date(\'Y-\\WW\')',
            'month' => 'fake()->date(\'Y-m\')',
            'color' => 'fake()->hexColor()',
            'email' => 'fake()->email()',
            'url' => 'fake()->url()',
            'time' => 'fake()->dateTime()->format(\'H:i\')',
            'date' => 'fake()->date()',
            'datetime-local' => 'fake()->dateTime()->format(\'Y-m-d\\TH:i\')',
            'tel' => 'fake()->phoneNumber()',
            'password' => 'fake()->password(minLength: 8)',
            default => null,
        };

        if ($byInput !== null) {
            return $byInput;
        }

        return match ($request['column_types'][$index] ?? 'string') {
            'integer', 'tinyInteger', 'mediumInteger', 'bigInteger' => 'fake()->randomNumber()',
            'decimal', 'double', 'float' => 'fake()->randomFloat(2, 1, 1000)',
            'boolean' => 'fake()->boolean()',
            'date' => 'fake()->date()',
            'time' => 'fake()->dateTime()->format(\'H:i\')',
            'year' => 'fake()->year()',
            'dateTime' => 'fake()->dateTime()->format(\'Y-m-d H:i:s\')',
            'enum' => $this->enumValue($request, $index),
            'foreignId' => '1',
            default => 'fake()->word()',
        };
    }

    /**
     * A random value among the enum's allowed options, so the generated test payload
     * holds a valid value instead of always the first one.
     *
     * @param  array<string, mixed>  $request
     */
    private function enumValue(array $request, int $index): string
    {
        $options = array_map(
            static fn (string $option): string => var_export($option, true),
            explode('|', (string) ($request['select_options'][$index] ?? '')),
        );

        return 'fake()->randomElement(['.implode(', ', $options).'])';
    }

    /**
     * Array-literal entries for every required (non-file, or file in payload context)
     * field, each indented and comma-terminated, used only when no factory exists.
     *
     * @param  array<string, mixed>  $request
     */
    private function fieldEntries(array $request, int $indent, bool $forPayload = false): string
    {
        $pad = str_repeat(' ', $indent);
        $lines = [];

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') !== 'yes') {
                continue;
            }

            $lines[] = $pad."'".$request['fields'][$index]."' => ".$this->fieldValue($request, (int) $index, $forPayload).',';
        }

        return implode("\n", $lines);
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function hasPasswordField(array $request): bool
    {
        return $this->firstFieldIndexByInputType($request, 'password') !== null;
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function firstFieldIndexByInputType(array $request, string $inputType): ?int
    {
        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['input_types'][$index] ?? '') === $inputType) {
                return (int) $index;
            }
        }

        return null;
    }

    /**
     * Extra generated tests for the module's non-CRUD behavior: DataTables ajax,
     * export/import endpoints, password hashing/hiding, and hidden field persistence.
     *
     * @param  array<string, mixed>  $request
     */
    private function extraTests(array $request, string $name, string $pluralKebab, bool $pest, bool $singleForm, bool $isApi, bool $usesFactory): string
    {
        $indent = $pest ? 4 : 8;
        $pad = str_repeat(' ', $indent);
        $model = GeneratorUtils::setModelName($request['model'], 'default');
        $singularCamel = GeneratorUtils::singularCamelCase($model);
        $pluralSnake = GeneratorUtils::pluralSnakeCase($model);
        $urlPrefix = $isApi ? 'api/' : '';
        $requestCall = $pest ? '' : '$this->';
        $blocks = [];

        if (! $singleForm && ! $isApi) {
            $body = $this->createModelStmt($request, $singularCamel, $name, $usesFactory, $indent)."\n\n"
                .$pad."\$response = {$requestCall}get('/{$pluralKebab}', ['X-Requested-With' => 'XMLHttpRequest']);\n\n"
                .$pad.'$response->assertOk()->assertJsonStructure([\'data\']);'."\n";

            $blocks[] = $this->wrapTest(
                pestName: 'returns '.$pluralKebab.' as datatables json',
                phpName: 'test_it_returns_datatables_json',
                body: $body,
                pest: $pest,
            );
        }

        if (($request['generate_export'] ?? '') === 'on') {
            $extension = $request['export_extension'] ?? config('generator.export.extension', 'xlsx');
            $extension = in_array($extension, ['csv', 'xls', 'xlsx'], true) ? $extension : 'xlsx';
            $body = $this->createModelStmt($request, $singularCamel, $name, $usesFactory, $indent)."\n\n"
                .$pad."\$response = {$requestCall}get(route('{$pluralKebab}.export'));\n\n"
                .$pad."\$response->assertOk()->assertDownload('{$pluralKebab}.{$extension}');\n";

            $blocks[] = $this->wrapTest(
                pestName: 'downloads '.$pluralKebab.' export',
                phpName: 'test_it_downloads_export',
                body: $body,
                pest: $pest,
            );
        }

        if (($request['generate_import'] ?? '') === 'on' && ! $singleForm) {
            $body = $pad."\$file = UploadedFile::fake()->createWithContent('{$pluralKebab}.csv', \"Header\\n\");\n"
                .$pad."\$response = {$requestCall}post(route('{$pluralKebab}.import'), ['file' => \$file]);\n\n"
                .$pad."\$response->assertRedirect();\n";

            $blocks[] = $this->wrapTest(
                pestName: 'imports '.$pluralKebab.' from a csv file',
                phpName: 'test_it_imports_from_csv',
                body: $body,
                pest: $pest,
            );
        }

        $passwordIndex = $this->firstFieldIndexByInputType($request, 'password');

        if ($passwordIndex !== null) {
            $field = $request['fields'][$passwordIndex];
            $storeAssertion = $isApi ? 'assertCreated()' : "assertRedirect(route('{$pluralKebab}.index'))";
            $payload = $this->payloadStmt($request, $name, $usesFactory, $indent);
            $body = $payload."\n"
                .$pad."\$payload['{$field}'] = 'password123';\n"
                .$pad."\$payload['{$field}_confirmation'] = 'password123';\n\n"
                .$pad."\$response = {$requestCall}post('/{$urlPrefix}{$pluralKebab}', \$payload);\n"
                .$pad.'$response->'.$storeAssertion.";\n\n"
                .$pad."\$model = {$name}::query()->latest('id')->first();\n\n";

            if ($pest) {
                $body .= $pad."expect(Hash::check('password123', \$model->{$field}))->toBeTrue();\n"
                    .$pad."expect(\$model->toArray())->not->toHaveKey('{$field}');\n";
            } else {
                $body .= $pad."\$this->assertTrue(Hash::check('password123', \$model->{$field}));\n"
                    .$pad."\$this->assertArrayNotHasKey('{$field}', \$model->toArray());\n";
            }

            $blocks[] = $this->wrapTest(
                pestName: 'hashes the password and hides it from serialization',
                phpName: 'test_it_hashes_and_hides_password',
                body: $body,
                pest: $pest,
            );
        }

        $hiddenIndex = $this->firstFieldIndexByInputType($request, 'hidden');

        if ($hiddenIndex !== null) {
            $field = $request['fields'][$hiddenIndex];
            $storeAssertion = $isApi ? 'assertCreated()' : "assertRedirect(route('{$pluralKebab}.index'))";
            $payload = $this->payloadStmt($request, $name, $usesFactory, $indent);
            $body = $payload."\n"
                .$pad.'$hiddenValue = '.$this->fieldValue($request, $hiddenIndex, true).";\n"
                .$pad."\$payload['{$field}'] = \$hiddenValue;\n\n"
                .$pad."\$response = {$requestCall}post('/{$urlPrefix}{$pluralKebab}', \$payload);\n"
                .$pad.'$response->'.$storeAssertion.";\n\n"
                .$pad."\$model = {$name}::query()->latest('id')->first();\n\n"
                .$pad.($pest ? '' : '$this->')."assertDatabaseHas('{$pluralSnake}', [\n"
                .$pad."    'id' => \$model->id,\n"
                .$pad."    '{$field}' => \$hiddenValue,\n"
                .$pad."]);\n";

            if (! $singleForm && ! $isApi) {
                $body .= "\n".$pad."{$requestCall}get('/{$pluralKebab}/'.\$model->id.'/edit')\n"
                    .$pad."    ->assertOk()\n"
                    .$pad."    ->assertSee('name=\"{$field}\"', escape: false);\n";
            }

            $blocks[] = $this->wrapTest(
                pestName: 'persists hidden fields and renders them in the edit form',
                phpName: 'test_it_persists_and_renders_hidden_fields',
                body: $body,
                pest: $pest,
            );
        }

        return implode("\n", $blocks);
    }

    private function wrapTest(string $pestName, string $phpName, string $body, bool $pest): string
    {
        if ($pest) {
            return "it('{$pestName}', function () {\n{$body}});\n";
        }

        return "    public function {$phpName}(): void\n    {\n{$body}    }\n";
    }

    /**
     * @param  array<string, mixed>  $request
     */
    private function validationTest(array $request, string $requiredFields, string $pluralKebab, bool $pest, bool $isApi = false): string
    {
        $hasRequiredField = false;

        foreach (array_keys($request['fields'] ?? []) as $index) {
            if (($request['requireds'][$index] ?? 'no') === 'yes') {
                $hasRequiredField = true;
            }
        }

        if (! $hasRequiredField || $requiredFields === '') {
            return '';
        }

        $url = $isApi ? "api/{$pluralKebab}" : $pluralKebab;
        $requestMethod = $isApi ? 'postJson' : 'post';
        $assertion = $isApi ? 'assertJsonValidationErrors' : 'assertSessionHasErrors';

        if (! $pest) {
            return "    public function test_it_validates_required_fields(): void\n"
                ."    {\n"
                ."        \$response = \$this->{$requestMethod}('/{$url}', []);\n\n"
                .'        $response->'.$assertion.'(['.$requiredFields."]);\n"
                ."    }\n";
        }

        return "it('validates required fields', function () {\n"
            ."    \$response = {$requestMethod}('/{$url}', []);\n\n"
            .'    $response->'.$assertion.'(['.$requiredFields."]);\n"
            ."});\n";
    }
}
