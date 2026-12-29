<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\RequestGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorCoverageTestHelpers;

class ValidationForeignKeyTest extends TestCase
{
    use GeneratorCoverageTestHelpers;

    #[Test]
    public function it_keeps_mimes_files_optional_and_email_unique_on_update(): void
    {
        $storePath = app_path('Http/Requests/CoverageDocs/StoreCoverageDocRequest.php');
        $updatePath = app_path('Http/Requests/CoverageDocs/UpdateCoverageDocRequest.php');
        $dir = app_path('Http/Requests/CoverageDocs');

        try {
            (new RequestGenerator)->generate([
                'model' => 'CoverageDoc',
                'fields' => ['email_address', 'attachment'],
                'column_types' => ['string', 'string'],
                'input_types' => ['email', 'file'],
                'file_types' => [null, 'mimes'],
                'files_sizes' => [null, '1024'],
                'mimes' => [null, 'pdf,docx'],
                'requireds' => ['yes', 'yes'],
                'uniques' => [1, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $update = $this->readFile($updatePath);

            // A checked unique box on an email input must not add a second plain
            // unique rule: Rule::unique()->ignore() already handles the check.
            $this->assertStringNotContainsString("'unique:coverage_docs,email_address'", $update);
            $this->assertStringContainsString('->ignore(', $update);

            // A required non-image file becomes optional on update so edits
            // keep the stored file when no new upload is attached.
            $this->assertStringContainsString("'attachment' => ['nullable'", $update);
            $this->assertStringContainsString("'attachment' => ['required'", $this->readFile($storePath));
        } finally {
            @unlink($storePath);
            @unlink($updatePath);

            if (is_dir($dir)) {
                @rmdir($dir);
            }
        }
    }

    #[Test]
    public function it_accepts_pdf_and_office_uploads_for_a_mimes_field(): void
    {
        $path = app_path('Http/Requests/CoverageDocs/StoreCoverageDocRequest.php');
        $dir = app_path('Http/Requests/CoverageDocs');

        try {
            (new RequestGenerator)->generate([
                'model' => 'CoverageDoc',
                'fields' => ['attachment'],
                'column_types' => ['string'],
                'input_types' => ['file'],
                'file_types' => ['mimes'],
                'files_sizes' => ['2048'],
                'mimes' => ['pdf,docx,xlsx'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => [null],
                'constrains' => [null],
            ]);

            $contents = $this->readFile($path);
            $this->assertStringContainsString("'mimetypes:application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'", $contents);
            $this->assertStringContainsString("'max:2048'", $contents);
            $this->assertStringNotContainsString("'mimes:", $contents);
            $this->assertStringNotContainsString("'size:", $contents);

            $rules = [
                'application/pdf' => 'report.pdf',
                'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => 'report.docx',
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => 'report.xlsx',
            ];

            foreach ($rules as $mime => $name) {
                $validator = Validator::make(
                    ['attachment' => UploadedFile::fake()->create($name, 100, $mime)],
                    ['attachment' => ['required', 'file', "mimetypes:$mime", 'max:2048']]
                );
                $this->assertTrue($validator->passes(), "Failed for $name ($mime)");
            }
        } finally {
            @unlink($path);
            @unlink($dir.'/UpdateCoverageDocRequest.php');

            if (is_dir($dir)) {
                @rmdir($dir);
            }
        }
    }

    #[Test]
    public function it_rejects_a_foreign_id_without_a_related_model(): void
    {
        $modelName = 'OrphanField';

        $payload = $this->orphanPayload($modelName);
        $payload['fields'] = ['title', 'category_id'];
        $payload['column_types'] = ['string', 'foreignId'];
        $payload['input_types'] = ['text', 'select'];
        $payload['constrains'] = [null, null];

        $response = $this->postJson('/api-generators', $payload);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['constrains.1']);
        $this->assertFileDoesNotExist(app_path("Models/{$modelName}.php"));
        $this->assertSame([], glob(database_path('/migrations/*_create_'.GeneratorUtils::pluralSnakeCase($modelName).'_table.php')));
    }

    #[Test]
    public function it_rejects_a_related_model_that_does_not_exist(): void
    {
        $modelName = 'TypoRelated'.random_int(100000, 999999);

        $payload = $this->orphanPayload($modelName);
        $payload['fields'] = ['title', 'product_id'];
        $payload['column_types'] = ['string', 'foreignId'];
        $payload['input_types'] = ['text', 'select'];
        $payload['requireds'] = ['yes', 'no'];
        $payload['select_options'] = [null, null];
        $payload['constrains'] = [null, 'Matser/Product'];
        $payload['foreign_ids'] = [null, 'id'];
        $payload['on_update_foreign'] = [null, null];
        $payload['on_delete_foreign'] = [null, null];
        $payload['min_lengths'] = [null, null];
        $payload['max_lengths'] = [null, null];
        $payload['default_values'] = [null, null];

        $response = $this->postJson('/api-generators', $payload);

        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['constrains.1']);
        $this->assertSame(
            'The related model "Matser/Product" of field "product_id" does not exist. Expected a model like App\\Models\\Matser\\Product, or an existing table.',
            $response->json('errors')['constrains.1'][0] ?? null
        );
        $this->assertFileDoesNotExist(app_path("Models/{$modelName}.php"));
    }

    #[Test]
    public function it_rejects_a_table_only_constraint_on_the_web_form(): void
    {
        $modelName = 'TableOnly'.random_int(100000, 999999);
        $table = 'orphan_table_'.random_int(100000, 999999);

        Schema::create($table, function (Blueprint $blueprint): void {
            $blueprint->id();
        });

        $payload = $this->orphanPayload($modelName);
        $payload['fields'] = ['title', 'orphan_id'];
        $payload['column_types'] = ['string', 'foreignId'];
        $payload['input_types'] = ['text', 'select'];
        $payload['requireds'] = ['yes', 'no'];
        $payload['select_options'] = [null, null];
        $payload['constrains'] = [null, $table];
        $payload['foreign_ids'] = [null, null];
        $payload['on_update_foreign'] = [null, null];
        $payload['on_delete_foreign'] = [null, null];
        $payload['min_lengths'] = [null, null];
        $payload['max_lengths'] = [null, null];
        $payload['default_values'] = [null, null];

        try {
            $response = $this->postJson('/api-generators', $payload);

            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['constrains.1']);

            $message = (string) ($response->json('errors')['constrains.1'][0] ?? '');
            $this->assertStringContainsString('does not exist', $message);
            $this->assertStringContainsString('Expected a model like', $message);
            $this->assertStringNotContainsString('or an existing table', $message);
            $this->assertFileDoesNotExist(app_path("Models/{$modelName}.php"));
        } finally {
            Schema::dropIfExists($table);
        }
    }

    #[Test]
    public function it_finds_a_related_model_written_without_the_right_case_or_separator(): void
    {
        $modelName = 'CaseTolerant'.random_int(100000, 999999);
        $table = GeneratorUtils::pluralSnakeCase($modelName);
        $relatedPath = app_path('Models/MasterProduct.php');

        file_put_contents($relatedPath, "<?php\n\nnamespace App\\Models;\n\nuse Illuminate\\Database\\Eloquent\\Model;\n\nclass MasterProduct extends Model\n{\n}\n");

        Schema::create('master_products', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        $this->withoutExceptionHandling();

        try {
            $response = $this->postJson('/simple-generators', [
                'model' => $modelName,
                'generate_type' => GeneratorType::ALL->value,
                'generate_variant' => GeneratorVariant::DEFAULT->value,
                'fields' => ['title', 'master_product_id'],
                'column_types' => ['string', 'foreignId'],
                'input_types' => ['text', 'select'],
                'requireds' => ['yes', 'no'],
                'select_options' => [null, null],
                'constrains' => [null, 'masterproduct'],
                'foreign_ids' => [null, null],
                'on_update_foreign' => [null, null],
                'on_delete_foreign' => [null, null],
                'min_lengths' => [null, null],
                'max_lengths' => [null, null],
                'uniques' => [null, null],
                'file_types' => [null, null],
                'mimes' => [null, null],
                'default_values' => [null, null],
            ]);

            $response->assertCreated();

            $migration = (glob(database_path("/migrations/*_create_{$table}_table.php")) ?: [])[0] ?? '';
            $this->assertStringContainsString("->constrained('master_products')", (string) $this->readFile($migration));
            $model = $this->readFile(app_path("Models/{$modelName}.php"));
            $this->assertStringContainsString('MasterProduct::class', $model);
            $this->assertStringContainsString("foreignKey: 'master_product_id'", $model);
        } finally {
            @unlink($relatedPath);
            Schema::dropIfExists('master_products');
        }
    }

    #[Test]
    public function it_tells_the_command_which_field_needs_a_related_model(): void
    {
        $this->artisanCommand('generator:crud', [
            'model' => 'OrphanCommand',
            '--fields' => 'title:string,category_id:foreignId',
        ])
            ->expectsOutputToContain('is a foreignId')
            ->assertFailed();
    }
}
