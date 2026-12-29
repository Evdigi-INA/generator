<?php

namespace Tests;

use EvdigiIna\Generator\Generators\EnumGenerator;
use EvdigiIna\Generator\Generators\ModelGenerator;
use EvdigiIna\Generator\Generators\RequestGenerator;
use EvdigiIna\Generator\Generators\TestGenerator;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorCoverageTestHelpers;

class EnumAndTestPayloadGenerationTest extends TestCase
{
    use GeneratorCoverageTestHelpers;

    #[Test]
    public function it_bypasses_cast_sensitive_fields_in_the_test_payload(): void
    {
        $model = 'CastBypass'.random_int(100000, 999999);
        $path = base_path("tests/Feature/{$model}Test.php");
        @unlink($path);

        try {
            (new TestGenerator)->generate([
                'model' => $model,
                'fields' => ['secret', 'doc', 'start_week', 'start_month', 'alarm', 'starts_at', 'stock'],
                'column_types' => ['string', 'string', 'char', 'char', 'time', 'dateTime', 'tinyInteger'],
                'input_types' => ['password', 'file', 'week', 'month', 'time', 'datetime-local', 'range'],
                'requireds' => ['yes', 'yes', 'yes', 'yes', 'yes', 'yes', 'yes'],
                'uniques' => [null, null, null, null, null, null, null],
                'file_types' => [null, 'mimes', null, null, null, null, null],
                'mimes' => [null, 'pdf,docx', null, null, null, null, null],
                'files_sizes' => [null, '1024', null, null, null, null, null],
                'min_lengths' => [null, null, null, null, null, null, 0],
                'max_lengths' => [null, null, null, null, null, null, 10],
                'constrains' => [null, null, null, null, null, null, null],
                'generate_factory' => true,
                'generate_tests' => true,
            ]);

            $contents = $this->readFile($path);

            // Password uses a literal plus confirmation, file mimes carry the
            // real MIME, and cast-sensitive fields use faker literals instead
            // of make()->only() (the model cast would corrupt them).
            $this->assertStringContainsString("\$payload['secret'] = 'password123';", $contents);
            $this->assertStringContainsString("\$payload['secret_confirmation'] = 'password123';", $contents);
            $this->assertStringContainsString("UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf')", $contents);
            $this->assertStringContainsString("\$payload['alarm'] = fake()->dateTime()->format('H:i');", $contents);
            $this->assertStringContainsString("\$payload['starts_at'] = fake()->dateTime()->format('Y-m-d\\TH:i');", $contents);
            // The secret must not ride along inside make()->only([...]); it is
            // assigned as a literal above (the validation-error list still
            // names it, so the check targets the only([...]) clause only).
            $this->assertDoesNotMatchRegularExpression("/only\\(\\[[^\\]]*'secret'/", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_casts_a_date_month_column_once_with_the_input_format(): void
    {
        $model = 'DateMonthCast'.random_int(100000, 999999);
        $path = app_path("Models/{$model}.php");
        @unlink($path);

        try {
            (new ModelGenerator)->generate([
                'model' => $model,
                'fields' => ['label', 'born'],
                'column_types' => ['char', 'date'],
                'input_types' => ['month', 'month'],
            ]);

            $contents = $this->readFile($path);

            $this->assertSame(1, substr_count($contents, "'born' => 'date:Y-m'"));
            $this->assertStringNotContainsString("'label' => 'date:", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_skips_generated_enum_casts_and_rules_when_enum_options_are_empty(): void
    {
        $model = 'EmptyEnum'.random_int(100000, 999999);
        $modelPath = app_path("Models/{$model}.php");
        $storePath = app_path("Http/Requests/{$model}s/Store{$model}Request.php");
        $updatePath = app_path("Http/Requests/{$model}s/Update{$model}Request.php");
        $enumPath = app_path("Enums/{$model}Status.php");
        $requestDir = app_path("Http/Requests/{$model}s");
        @unlink($modelPath);
        @unlink($enumPath);

        try {
            $request = [
                'model' => $model,
                'fields' => ['status'],
                'column_types' => ['enum'],
                'input_types' => ['select'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => [''],
                'constrains' => [null],
            ];

            (new ModelGenerator)->generate($request);
            (new RequestGenerator)->generate($request);
            (new EnumGenerator)->generate($request);

            $this->assertStringNotContainsString($model.'Status', $this->readFile($modelPath));
            $this->assertStringNotContainsString('Rule::enum', $this->readFile($storePath));
            $this->assertStringNotContainsString('Rule::enum', $this->readFile($updatePath));
            $this->assertFileDoesNotExist($enumPath);
        } finally {
            @unlink($modelPath);
            @unlink($storePath);
            @unlink($updatePath);
            @unlink($enumPath);

            if (is_dir($requestDir)) {
                @rmdir($requestDir);
            }
        }
    }

    #[Test]
    public function it_generates_enums_by_default_and_skips_them_when_disabled(): void
    {
        $model = 'DefaultEnum'.random_int(100000, 999999);
        $modelPath = app_path("Models/{$model}.php");
        $storePath = app_path("Http/Requests/{$model}s/Store{$model}Request.php");
        $updatePath = app_path("Http/Requests/{$model}s/Update{$model}Request.php");
        $enumPath = app_path("Enums/{$model}Status.php");
        $requestDir = app_path("Http/Requests/{$model}s");
        @unlink($modelPath);
        @unlink($enumPath);

        try {
            $request = [
                'model' => $model,
                'fields' => ['status'],
                'column_types' => ['enum'],
                'input_types' => ['select'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => ['draft|published'],
                'constrains' => [null],
            ];

            (new ModelGenerator)->generate($request);
            (new RequestGenerator)->generate($request);
            (new EnumGenerator)->generate($request);

            $this->assertStringContainsString($model.'Status::class', $this->readFile($modelPath));
            $this->assertStringContainsString('Rule::enum', $this->readFile($storePath));
            $this->assertFileExists($enumPath);

            @unlink($modelPath);
            @unlink($storePath);
            @unlink($updatePath);
            @unlink($enumPath);

            $disabled = array_merge($request, ['generate_enum' => 'off']);

            (new ModelGenerator)->generate($disabled);
            (new RequestGenerator)->generate($disabled);
            (new EnumGenerator)->generate($disabled);

            $this->assertStringNotContainsString($model.'Status', $this->readFile($modelPath));
            $this->assertStringNotContainsString('Rule::enum', $this->readFile($storePath));
            $this->assertFileDoesNotExist($enumPath);
        } finally {
            @unlink($modelPath);
            @unlink($storePath);
            @unlink($updatePath);
            @unlink($enumPath);

            if (is_dir($requestDir)) {
                @rmdir($requestDir);
            }
        }
    }
}
