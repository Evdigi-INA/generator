<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Exceptions\GeneratorRollbackException;
use EvdigiIna\Generator\Generators\ControllerGenerator;
use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\MigrationGenerator;
use EvdigiIna\Generator\Generators\RouteGenerator;
use EvdigiIna\Generator\Generators\SeederGenerator;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use EvdigiIna\Generator\Generators\TestGenerator;
use EvdigiIna\Generator\Generators\Views\IndexViewGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\Concerns\InteractsWithViews;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Random\RandomException;

class GeneratorTest extends TestCase
{
    use InteractsWithViews;

    protected function setUp(): void
    {
        parent::setUp();

        $this->afterApplicationCreated(function () {
            file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":0,"full_version_publish_count":2}');
        });

        $this->beforeApplicationDestroyed(function () {
            file_put_contents(storage_path('generator.cache'), '{"simple_version_publish_count":0,"full_version_publish_count":2}');
        });
    }

    #[Test]
    public function it_can_render_generator_create_page(): void
    {
        $this->withoutExceptionHandling();
        $this->get('/generators/create?for_test=1')->assertStatus(200)->assertSee('Generators');
    }

    #[Test]
    public function it_can_render_simple_generator_create_page(): void
    {
        $this->get('/simple-generators/create')->assertStatus(200);
    }

    #[Test]
    public function it_can_render_api_generator_create_page(): void
    {
        $this->get('/api-generators/create')->assertStatus(200)->assertSee('API Generators');
    }

    /**
     * The submit handler rebuilds the uniques array from .switch-uniques because
     * unchecked checkboxes are never serialized; without the class every row
     * would be missing and the parallel array validation would reject the form.
     */
    #[Test]
    public function it_marks_the_unique_checkboxes_for_the_submit_handler(): void
    {
        $this->get('/simple-generators/create')->assertStatus(200)->assertSee('switch-uniques');

        $this->get('/generators/create?for_test=1')->assertStatus(200)->assertSee('switch-uniques');
    }

    /**
     * A row with an unchecked unique sends "0" for its slot, which must be
     * accepted and must not generate a unique rule.
     */
    #[Test]
    public function it_accepts_a_zero_for_an_unchecked_unique(): void
    {
        $modelName = 'UncheckedUnique'.$this->generateRandomString();
        $payload = $this->generatorPayload($modelName);
        $payload['uniques'] = ['0'];

        $this->postJson('/simple-generators', $payload)->assertSuccessful();
    }

    /**
     * @throws RandomException
     */
    #[Test]
    public function it_can_create_new_module(): void
    {
        $this->withoutExceptionHandling();

        $modelName = 'Generator'.$this->generateRandomString();

        $this->postJson('/simple-generators', json_decode('{"requireds":["yes","yes","yes","yes","yes","yes","yes","no","no","no","yes","yes","no","no","yes","yes","yes","yes","yes","yes","yes","yes","yes","yes"],"_token":"LIV8Mj4vCRSIGWhbQFVcZax6jwnsZMS7JAWGhdTe","_method":"POST","model":"'.$modelName.'","generate_type":"all","generate_variant":"default","generate_seeder":"on","generate_factory":"on","fields":["q","w","e","r","t","y","u","i","o","p","a","s","d","f","g","h","j","k","l","z","x","c","v","b"],"column_types":["string","string","string","string","string","string","string","string","string","string","integer","integer","integer","integer","boolean","boolean","boolean","date","date","time","year","year","dateTime","enum"],"select_options":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,"PHP|Laravel"],"constrains":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"foreign_ids":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"on_update_foreign":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"on_delete_foreign":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"min_lengths":[null,null,null,null,null,null,null,null,null,null,null,"1",null,null,null,null,null,null,null,null,null,null,null,null],"max_lengths":[null,null,null,null,null,null,null,null,null,null,null,"100",null,null,null,null,null,null,null,null,null,null,null,null],"input_types":["text","textarea","email","tel","password","url","search","file","hidden","no-input","number","range","hidden","no-input","select","radio","datalist","date","month","time","select","datalist","datetime-local","select"],"file_types":[null,null,null,null,null,null,null,"image",null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"files_sizes":[null,null,null,null,null,null,null,"1024",null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"mimes":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"steps":[null,null,null,null,null,null,null,null,null,null,null,"1",null,null,null,null,null,null,null,null,null,null,null,null],"default_values":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null]}', true))->assertSuccessful();

        $this->withOutExceptionHandling();
    }

    /**
     * @throws RandomException
     */
    public function generateRandomString(int $length = 5): string
    {
        $characters = 'abcdefghijklmnopqrstuvwxyz';
        $charactersLength = strlen($characters);
        $randomString = '';

        for ($i = 0; $i < $length - 1; $i++) {
            $randomString .= $characters[random_int(0, $charactersLength - 1)];
        }

        // End on a consonant so the generated model name is never read as a plural.
        $consonants = 'bcdfghjklmnpqrtvwxyz';

        return $randomString.$consonants[random_int(0, strlen($consonants) - 1)];
    }

    #[Test]
    public function it_validates_required_fields_on_store(): void
    {
        $this->postJson('/simple-generators', [])
            ->assertStatus(422);
    }

    #[Test]
    public function it_rejects_parallel_arrays_that_are_shorter_than_the_fields(): void
    {
        $payload = $this->generatorPayload('ShortArray'.$this->generateRandomString());
        $payload['fields'] = ['name', 'slug'];
        $payload['input_types'] = ['text', 'text'];
        $payload['requireds'] = ['yes', 'yes'];
        $payload['column_types'] = ['string'];

        $this->postJson('/simple-generators', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('column_types');
    }

    #[Test]
    public function it_rejects_an_unknown_generate_variant(): void
    {
        $payload = $this->generatorPayload('UnknownVariant'.$this->generateRandomString());
        $payload['generate_variant'] = 'Default';

        $this->postJson('/simple-generators', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('generate_variant');
    }

    #[Test]
    public function it_accepts_target_field(): void
    {
        $modelName = 'TargetTest'.$this->generateRandomString();

        $response = $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'target' => 'generate',
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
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
        ]);

        $response->assertCreated();
    }

    #[Test]
    public function it_rejects_a_target_that_has_no_stubs(): void
    {
        $payload = $this->generatorPayload('TargetLivewire'.$this->generateRandomString());
        $payload['target'] = 'livewire';

        $this->postJson('/generators', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('target');
    }

    #[Test]
    public function it_can_generate_module_with_soft_deletes(): void
    {
        $modelName = 'SoftDeleteTest'.$this->generateRandomString();

        $response = $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'soft_delete' => '1',
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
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
        ]);

        $response->assertCreated();

        $modelPath = app_path("Models/$modelName.php");
        $this->assertFileExists($modelPath);
        $modelContent = $this->readFile($modelPath);
        $this->assertStringContainsString('use Illuminate\Database\Eloquent\SoftDeletes;', $modelContent);
        $this->assertStringContainsString('use SoftDeletes;', $modelContent);
    }

    #[Test]
    public function it_can_generate_module_with_unique_validation(): void
    {
        $modelName = 'UniqueTest'.$this->generateRandomString();

        $response = $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['email', 'name'],
            'column_types' => ['string', 'string'],
            'input_types' => ['email', 'text'],
            'requireds' => ['yes', 'yes'],
            'uniques' => ['1', null],
            'select_options' => [null, null],
            'constrains' => [null, null],
            'foreign_ids' => [null, null],
            'on_update_foreign' => [null, null],
            'on_delete_foreign' => [null, null],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'mimes' => [null, null],
            'files_sizes' => [null, null],
            'file_types' => [null, null],
            'steps' => [null, null],
            'default_values' => [null, null],
        ]);

        $response->assertCreated();

        $modelPath = app_path("Models/$modelName.php");
        $this->assertFileExists($modelPath);
        $modelContent = $this->readFile($modelPath);
        $this->assertStringContainsString("class $modelName extends Model", $modelContent);

        $pluralPascal = GeneratorUtils::pluralPascalCase($modelName);
        $requestPath = app_path("Http/Requests/{$pluralPascal}/Store{$modelName}Request.php");
        $this->assertFileExists($requestPath);
        $requestContent = $this->readFile($requestPath);
        // Email inputs carry one Rule::unique() from buildUniqueRule(); a checked
        // unique box must not add a second plain 'unique:' rule.
        $this->assertStringContainsString('Rule::unique', $requestContent);
        $this->assertStringContainsString("column: 'email'", $requestContent);
        $this->assertStringNotContainsString("'unique:", $requestContent);
    }

    #[Test]
    public function it_ignores_the_current_record_on_update_for_unique_fields(): void
    {
        $modelName = 'UpdateUnique'.$this->generateRandomString();

        $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['name', 'slug'],
            'column_types' => ['string', 'string'],
            'input_types' => ['text', 'text'],
            'requireds' => ['yes', 'yes'],
            'uniques' => ['1', null],
            'select_options' => [null, null],
            'constrains' => [null, null],
            'foreign_ids' => [null, null],
            'on_update_foreign' => [null, null],
            'on_delete_foreign' => [null, null],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'mimes' => [null, null],
            'files_sizes' => [null, null],
            'file_types' => [null, null],
            'steps' => [null, null],
            'default_values' => [null, null],
        ])->assertCreated();

        $table = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($modelName, 'default'));
        $updateRequest = app_path('Http/Requests/'.GeneratorUtils::pluralPascalCase($modelName)."/Update{$modelName}Request.php");

        $this->assertStringContainsString(
            "'unique:{$table},name,'.request()->segment(index: 2)",
            (string) $this->readFile($updateRequest)
        );
    }

    #[Test]
    public function it_can_generate_module_with_tests(): void
    {
        $modelName = 'TestGen'.$this->generateRandomString();

        $response = $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'generate_tests' => '1',
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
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
        ]);

        $response->assertCreated();

        $testPath = base_path('tests/Feature/'.GeneratorUtils::singularPascalCase($modelName).'Test.php');
        $this->assertFileExists($testPath);
        $testContent = $this->readFile($testPath);
        $this->assertStringContainsString('namespace Tests\\Feature;', $testContent);
    }

    #[Test]
    public function it_can_store_simple_module_with_minimal_fields(): void
    {
        $modelName = 'SimpleTest'.$this->generateRandomString();

        $response = $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['name', 'description'],
            'column_types' => ['string', 'text'],
            'input_types' => ['text', 'textarea'],
            'requireds' => ['yes', 'no'],
            'select_options' => [null, null],
            'constrains' => [null, null],
            'foreign_ids' => [null, null],
            'on_update_foreign' => [null, null],
            'on_delete_foreign' => [null, null],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'mimes' => [null, null],
            'files_sizes' => [null, null],
            'file_types' => [null, null],
            'steps' => [null, null],
            'default_values' => [null, null],
        ]);

        $response->assertCreated()
            ->assertJson(['message' => 'success']);
    }

    #[Test]
    public function it_detects_file_conflict_on_duplicate_generation(): void
    {
        $modelName = 'ConflictTest'.$this->generateRandomString();

        $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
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
        ])->assertCreated();

        $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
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
        ])->assertStatus(403);
    }

    #[Test]
    public function it_generates_nullable_foreign_id_on_the_last_field(): void
    {
        $modelName = 'ForeignTest'.$this->generateRandomString();

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
        });

        // The web form only accepts a real model, not a bare table name.
        file_put_contents(app_path('Models/Category.php'), "<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
}
");

        $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['name', 'category_id'],
            'column_types' => ['string', 'foreignId'],
            'input_types' => ['text', 'select'],
            'requireds' => ['yes', 'no'],
            'select_options' => [null, null],
            'constrains' => [null, 'Category'],
            'foreign_ids' => [null, 'id'],
            'on_update_foreign' => [null, '1'],
            'on_delete_foreign' => [null, '3'],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'mimes' => [null, null],
            'files_sizes' => [null, null],
            'file_types' => [null, null],
            'steps' => [null, null],
            'default_values' => [null, null],
        ])->assertCreated();

        $tableName = GeneratorUtils::pluralSnakeCase($modelName);
        $migrationFile = glob(base_path("database/migrations/*_create_{$tableName}_table.php"))[0] ?? null;

        $this->assertNotNull($migrationFile);

        $migration = $this->readFile($migrationFile);

        $this->assertStringContainsString("->constrained('categories')", $migration);
        $this->assertStringContainsString('->nullable()', $migration);
        $this->assertStringContainsString('->cascadeOnUpdate()', $migration);
        $this->assertStringContainsString('->nullOnDelete()', $migration);
    }

    #[Test]
    public function it_names_the_table_when_the_migration_already_exists(): void
    {
        GeneratorUtils::checkFolder(database_path('migrations'));
        $migrationPath = database_path('migrations/2098_01_01_000000_create_data_table.php');
        file_put_contents($migrationPath, '<?php

// an existing migration for the data table
');

        try {
            $existing = (new GeneratorService)->checkFilesAreSame(['model' => 'datum', 'column_types' => []]);
            $this->assertStringContainsString(
                'The table "data" is already used by 2098_01_01_000000_create_data_table.php',
                $existing[0]['migration']
            );
        } finally {
            @unlink($migrationPath);
        }
    }

    #[Test]
    public function it_refuses_to_overwrite_an_existing_model(): void
    {
        $modelName = 'OverwriteTest'.$this->generateRandomString();
        $modelPath = app_path('Models/'.GeneratorUtils::singularPascalCase($modelName).'.php');

        file_put_contents($modelPath, '<?php');

        try {
            $response = $this->postJson('/generators', $this->generatorPayload($modelName));

            $response->assertForbidden();
            $this->assertStringContainsString(
                GeneratorUtils::singularPascalCase($modelName).' model already exists',
                (string) $response->getContent()
            );
        } finally {
            @unlink($modelPath);
        }
    }

    #[Test]
    public function it_reports_the_rolled_back_files_when_generation_fails(): void
    {
        $this->mock(GeneratorService::class, function ($mock): void {
            $mock->shouldReceive('checkFilesAreSame')->andReturn([]);
            $mock->shouldReceive('generate')->andThrow(new GeneratorRollbackException(
                'Generator failed and rolled back: boom',
                ['/project/app/Models/RollbackX.php', '/project/app/Http/Controllers/RollbackXController.php'],
            ));
        });

        $this->postJson('/generators', $this->generatorPayload('RollbackX'))
            ->assertStatus(500)
            ->assertJson([
                'message' => 'Generator failed and rolled back: boom',
                'rolled_back_files' => ['RollbackX.php', 'RollbackXController.php'],
            ]);
    }

    #[Test]
    public function it_rejects_model_names_that_could_escape_the_models_directory(): void
    {
        foreach (['../Evil', 'Admin/../../Evil', '..\\Evil', 'Evil\0Name'] as $modelName) {
            $this->postJson('/simple-generators', [
                'model' => $modelName,
                'generate_type' => GeneratorType::ALL->value,
                'generate_variant' => GeneratorVariant::DEFAULT->value,
                'fields' => ['name'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['yes'],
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
            ])->assertStatus(422);
        }

        $this->assertFileDoesNotExist(base_path('app/Evil.php'));
        $this->assertFileDoesNotExist(base_path('Evil.php'));
    }

    #[Test]
    public function it_rejects_duplicate_and_reserved_field_names(): void
    {
        $payload = [
            'model' => 'Duplicate'.'Field'.$this->generateRandomString(),
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'column_types' => ['string', 'string'],
            'input_types' => ['text', 'text'],
            'requireds' => ['yes', 'yes'],
            'select_options' => [null, null],
            'constrains' => [null, null],
            'foreign_ids' => [null, null],
            'on_update_foreign' => [null, null],
            'on_delete_foreign' => [null, null],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'mimes' => [null, null],
            'files_sizes' => [null, null],
            'file_types' => [null, null],
            'steps' => [null, null],
            'default_values' => [null, null],
        ];

        $this->postJson('/simple-generators', [...$payload, 'fields' => ['name', 'name']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields.0');

        $this->postJson('/simple-generators', [...$payload, 'fields' => ['id', 'name']])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fields.0');
    }

    #[Test]
    public function it_names_relations_after_the_column_when_two_foreign_keys_share_a_table(): void
    {
        $modelName = 'RelationTest'.$this->generateRandomString();

        Schema::create('categories', function (Blueprint $table): void {
            $table->id();
        });

        // The web form only accepts a real model, not a bare table name.
        file_put_contents(app_path('Models/Category.php'), "<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
}
");

        $this->postJson('/simple-generators', [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'fields' => ['name', 'category_id', 'parent_category_id'],
            'column_types' => ['string', 'foreignId', 'foreignId'],
            'input_types' => ['text', 'select', 'select'],
            'requireds' => ['yes', 'no', 'no'],
            'select_options' => [null, null, null],
            'constrains' => [null, 'Category', 'Category'],
            'foreign_ids' => [null, 'id', 'id'],
            'on_update_foreign' => [null, '1', '1'],
            'on_delete_foreign' => [null, '2', '2'],
            'min_lengths' => [null, null, null],
            'max_lengths' => [null, null, null],
            'mimes' => [null, null, null],
            'files_sizes' => [null, null, null],
            'file_types' => [null, null, null],
            'steps' => [null, null, null],
            'default_values' => [null, null, null],
        ])->assertCreated();

        $modelFile = glob(base_path('app/Models/'.GeneratorUtils::singularPascalCase($modelName).'.php'))[0] ?? null;

        $this->assertNotNull($modelFile);

        $model = $this->readFile($modelFile);

        $this->assertStringContainsString('public function category(', $model);
        $this->assertStringContainsString('public function parentCategory(', $model);
        $this->assertSame(1, substr_count($model, 'public function category('));
    }

    #[Test]
    public function it_runs_only_the_generated_migration(): void
    {
        $unrelated = database_path('migrations/2026_01_01_000000_create_should_not_run_table.php');

        file_put_contents($unrelated, <<<'PHP'
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('should_not_run', function (Blueprint $table) {
            $table->id();
        });
    }
};
PHP);

        try {
            $this->postJson('/generators', $this->generatorPayload('PendingTest'.$this->generateRandomString()))
                ->assertCreated();

            $this->assertFalse(Schema::hasTable('should_not_run'));
        } finally {
            @unlink($unrelated);
        }
    }

    #[Test]
    public function it_keeps_an_existing_table_when_the_generated_migration_fails(): void
    {
        $modelName = 'ExistingTable'.$this->generateRandomString();
        $table = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($modelName, 'default'));

        Schema::create($table, function ($table): void {
            $table->id();
            $table->string('kept');
        });

        try {
            $this->postJson('/generators', $this->generatorPayload($modelName))->assertStatus(500);

            $this->assertTrue(Schema::hasTable($table));
            $migrations = config('database.migrations');
            $migrations = is_array($migrations) ? ($migrations['table'] ?? 'migrations') : ($migrations ?: 'migrations');

            $this->assertSame(0, DB::table($migrations)
                ->where('migration', 'like', '%_create_'.$table.'_table')
                ->count());
        } finally {
            Schema::dropIfExists($table);
        }
    }

    #[Test]
    public function it_refuses_to_overwrite_an_existing_view(): void
    {
        $modelName = 'ViewOverwrite'.$this->generateRandomString();
        $viewPath = base_path('resources/views/'.GeneratorUtils::pluralKebabCase($modelName).'/create.blade.php');

        GeneratorUtils::checkFolder(dirname($viewPath));
        file_put_contents($viewPath, 'existing view');

        try {
            $response = $this->postJson('/generators', $this->generatorPayload($modelName));

            $response->assertForbidden();
            $this->assertStringContainsString('create.blade.php already exists', (string) $response->getContent());
        } finally {
            @unlink($viewPath);
            @rmdir(dirname($viewPath));
        }
    }

    #[Test]
    public function it_generates_the_api_variant(): void
    {
        $modelName = 'ApiVariant'.$this->generateRandomString();
        $singular = GeneratorUtils::singularPascalCase($modelName);
        $plural = GeneratorUtils::pluralPascalCase($modelName);
        $routesPath = base_path('routes/api.php');
        $routesExisted = file_exists($routesPath);
        $routesBackup = $routesExisted ? $this->readFile($routesPath) : null;

        // The API variant refuses to run until the application looks like it installed the API.
        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $bootstrapBackup = $this->readFile($bootstrapPath);
        $composerBackup = $this->readFile($composerPath);

        file_put_contents($bootstrapPath, $bootstrapBackup.'
// api api.php api:
');
        file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
        file_put_contents($routesPath, '<?php
');

        $payload = $this->generatorPayload($modelName);
        $payload['generate_variant'] = GeneratorVariant::API->value;

        try {
            $this->postJson('/api-generators', $payload)->assertCreated();

            $this->assertFileExists(app_path("/Http/Resources/$plural/{$singular}Resource.php"));
            $this->assertFileExists(app_path("/Http/Resources/$plural/{$singular}Collection.php"));
            $this->assertFileExists(app_path("/Http/Controllers/Api/{$singular}Controller.php"));
            $this->assertStringContainsString('Route::apiResource(', $this->readFile($routesPath));
            $this->assertDirectoryDoesNotExist(resource_path('views/'.GeneratorUtils::pluralKebabCase($modelName)));
        } finally {
            foreach ([
                app_path("/Http/Resources/$plural/{$singular}Resource.php"),
                app_path("/Http/Resources/$plural/{$singular}Collection.php"),
                app_path("/Http/Controllers/Api/{$singular}Controller.php"),
                app_path("/Models/{$singular}.php"),
                database_path("/factories/{$singular}Factory.php"),
                database_path("/seeders/{$singular}Seeder.php"),
                base_path('tests/Feature/'.$singular.'Test.php'),
                app_path('Exports/'.$plural.'Export.php'),
            ] as $file) {
                @unlink($file);
            }

            @rmdir(app_path("/Http/Resources/$plural"));
            @rmdir(app_path('/Http/Controllers/Api'));

            foreach (glob(database_path('/migrations/*_create_'.GeneratorUtils::pluralSnakeCase($modelName).'_table.php')) ?: [] as $file) {
                @unlink($file);
            }

            file_put_contents($bootstrapPath, $bootstrapBackup);
            file_put_contents($composerPath, $composerBackup);

            if ($routesExisted) {
                file_put_contents($routesPath, $routesBackup);
            } else {
                @unlink($routesPath);
            }

            Schema::dropIfExists(GeneratorUtils::pluralSnakeCase($modelName));
        }
    }

    #[Test]
    public function it_honors_the_api_variant_from_the_simple_generator_form(): void
    {
        // Regression: SimpleGeneratorController used to force generate_variant to
        // DEFAULT while generators read the variant from request(), so choosing the
        // API variant on the simple form produced a mix of default + API output.
        $modelName = 'SimpleApi'.(string) random_int(100000, 999999);
        $singular = GeneratorUtils::singularPascalCase($modelName);
        $plural = GeneratorUtils::pluralPascalCase($modelName);
        $routesPath = base_path('routes/api.php');
        $routesExisted = file_exists($routesPath);
        $routesBackup = $routesExisted ? $this->readFile($routesPath) : null;

        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $bootstrapBackup = $this->readFile($bootstrapPath);
        $composerBackup = $this->readFile($composerPath);

        file_put_contents($bootstrapPath, $bootstrapBackup."\n// api api.php api:\n");
        file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
        file_put_contents($routesPath, '<?php'."\n");

        $payload = $this->generatorPayload($modelName);
        $payload['generate_variant'] = GeneratorVariant::API->value;

        try {
            $this->postJson('/simple-generators', $payload)->assertCreated();

            $this->assertFileExists(app_path("/Http/Controllers/Api/{$singular}Controller.php"));
            $this->assertFileExists(app_path("/Http/Resources/$plural/{$singular}Resource.php"));
            $this->assertStringContainsString("Route::apiResource('".GeneratorUtils::pluralKebabCase($modelName), $this->readFile($routesPath));
        } finally {
            foreach ([app_path("/Http/Resources/$plural/{$singular}Resource.php"),
                app_path("/Http/Resources/$plural/{$singular}Collection.php"),
                app_path("/Http/Controllers/Api/{$singular}Controller.php"),
                app_path("/Models/{$singular}.php"),
                database_path("/factories/{$singular}Factory.php"),
                database_path("/seeders/{$singular}Seeder.php"),
            ] as $file) {
                @unlink($file);
            }

            @rmdir(app_path("/Http/Resources/$plural"));
            @rmdir(app_path('/Http/Controllers/Api'));

            file_put_contents($bootstrapPath, $bootstrapBackup);
            file_put_contents($composerPath, $composerBackup);

            if ($routesExisted) {
                file_put_contents($routesPath, $routesBackup);
            } else {
                @unlink($routesPath);
            }

            Schema::dropIfExists(GeneratorUtils::pluralSnakeCase($modelName));
        }
    }

    #[Test]
    public function it_does_not_add_the_same_route_twice(): void
    {
        $modelName = 'RouteDup'.$this->generateRandomString();
        $routeFile = base_path('routes/web.php');
        $existed = file_exists($routeFile);
        $backup = $existed ? $this->readFile($routeFile) : null;

        $request = $this->generatorPayload($modelName);
        $route = '/routes/'.GeneratorUtils::pluralKebabCase($modelName);

        try {
            (new RouteGenerator)->generate($request);
            (new RouteGenerator)->generate($request);

            $contents = $this->readFile($routeFile);

            $this->assertSame(1, substr_count($contents, "Route::resource('".GeneratorUtils::pluralKebabCase($modelName)."'"));
            $this->assertSame(1, substr_count($contents, GeneratorUtils::pluralKebabCase($modelName)));
        } finally {
            if ($existed) {
                file_put_contents($routeFile, $backup);
            } else {
                @unlink($routeFile);
            }
        }

        $this->assertNotSame('', $route);
    }

    #[Test]
    public function it_restores_the_route_file_when_the_migration_fails(): void
    {
        $modelName = 'RouteRollback'.$this->generateRandomString();
        $routeFile = base_path('routes/web.php');
        $backup = file_exists($routeFile) ? $this->readFile($routeFile) : null;

        $request = $this->generatorPayload($modelName);
        // Two columns with the same name reach the database, so the migration step fails.
        $request['fields'] = ['name', 'name'];
        $request['column_types'] = ['string', 'string'];
        $request['validation_rules'] = ['required', 'required'];
        $request['input_types'] = ['text', 'text'];

        try {
            (new GeneratorService)->generate($request);

            $this->fail('The generator should have thrown.');
        } catch (GeneratorRollbackException) {
            $current = file_exists($routeFile) ? $this->readFile($routeFile) : null;

            $this->assertSame($backup, $current);
            $this->assertStringNotContainsString(GeneratorUtils::pluralKebabCase($modelName), (string) $current);
        } finally {
            if ($backup !== null) {
                file_put_contents($routeFile, $backup);
            }
        }
    }

    #[Test]
    public function it_restores_the_files_that_were_rewritten_when_the_migration_fails(): void
    {
        $modelName = 'SharedRollback'.$this->generateRandomString();
        $configFile = config_path('generator.php');
        $sidebarFile = resource_path('views/layouts/sidebar.blade.php');
        $configBackup = (string) $this->readFile($configFile);
        $sidebarBackup = file_exists($sidebarFile) ? (string) $this->readFile($sidebarFile) : null;

        $request = $this->generatorPayload($modelName);
        $request['fields'] = ['name', 'name'];
        $request['column_types'] = ['string', 'string'];
        $request['input_types'] = ['text', 'text'];
        $request['requireds'] = ['yes', 'yes'];

        try {
            (new GeneratorService)->generate($request);

            $this->fail('The generator should have thrown.');
        } catch (GeneratorRollbackException) {
            $this->assertSame($configBackup, (string) $this->readFile($configFile));

            if ($sidebarBackup !== null) {
                $this->assertSame($sidebarBackup, (string) $this->readFile($sidebarFile));
            }
        } finally {
            file_put_contents($configFile, $configBackup);

            if ($sidebarBackup !== null) {
                file_put_contents($sidebarFile, $sidebarBackup);
            }
        }
    }

    #[Test]
    public function it_imports_the_image_service_only_when_a_model_has_a_file_field(): void
    {
        $withoutFile = 'NoImageImport'.$this->generateRandomString();
        $this->postJson('/simple-generators', $this->generatorPayload($withoutFile))->assertCreated();

        $this->assertStringNotContainsString(
            'use App\Generators\Services\ImageServiceV2;',
            (string) $this->readFile(app_path("Models/$withoutFile.php"))
        );

        $withFile = 'ImageImport'.$this->generateRandomString();
        $payload = $this->generatorPayload($withFile);
        $payload['fields'] = ['photo'];
        $payload['input_types'] = ['file'];
        $payload['file_types'] = ['image'];
        $payload['files_sizes'] = ['1024'];

        $this->postJson('/simple-generators', $payload)->assertCreated();

        $model = (string) $this->readFile(app_path("Models/$withFile.php"));
        $this->assertStringContainsString('use App\Generators\Services\ImageServiceV2;', $model);
        $this->assertStringContainsString('public const PHOTO_PATH', $model);
        $this->assertStringContainsString('public const DISK', $model);
        $this->assertStringContainsString('self::PHOTO_PATH', $model);
        $this->assertStringContainsString('self::DISK', $model);
    }

    #[Test]
    public function it_falls_back_to_the_public_disk_when_the_config_is_missing(): void
    {
        $app = $this->app;
        $this->assertInstanceOf(Application::class, $app);
        $config = $app['config'];
        $disk = $config->get('generator.image.disk');
        $modelName = 'DefaultDisk'.$this->generateRandomString();

        unset($config['generator.image.disk']);

        try {
            $payload = $this->generatorPayload($modelName);
            $payload['fields'] = ['photo'];
            $payload['input_types'] = ['file'];
            $payload['file_types'] = ['image'];
            $payload['files_sizes'] = ['1024'];

            $this->postJson('/simple-generators', $payload)->assertCreated();

            $model = (string) $this->readFile(app_path("Models/$modelName.php"));
            $this->assertStringContainsString("public const DISK = 'storage.public';", $model);
            $this->assertStringNotContainsString("public const DISK = 'storage.local';", $model);
        } finally {
            $config->set('generator.image.disk', $disk);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function generatorPayload(string $modelName): array
    {
        return [
            'model' => $modelName,
            'generate_type' => GeneratorType::ALL->value,
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'header' => 'new',
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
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

    #[Test]
    public function it_does_not_confuse_a_similar_migration_with_the_generated_one(): void
    {
        GeneratorUtils::checkFolder(database_path('migrations'));
        $migrationPath = database_path('migrations/2099_01_01_000000_create_posts_comments_table.php');
        file_put_contents($migrationPath, '<?php

// an existing migration for another table that starts with the same words
');

        try {
            $existing = (new GeneratorService)->checkFilesAreSame(['model' => 'post', 'column_types' => []]);

            $this->assertArrayNotHasKey('migration', $existing);
        } finally {
            @unlink($migrationPath);
        }
    }

    #[Test]
    public function it_protects_the_export_route_only_in_the_full_version(): void
    {
        $routeFile = base_path('routes/web.php');
        $original = $this->readFile($routeFile);

        try {
            (new RouteGenerator)->generate(['model' => 'export-guard', 'generate_export' => 'on']);

            $this->assertStringContainsString("->name('export-guards.export')->middleware('auth');", $this->readFile($routeFile));
        } finally {
            file_put_contents($routeFile, $original);
        }

        try {
            (new RouteGenerator)->generate(['model' => 'export-simple', 'generate_export' => 'on', 'is_simple_generator' => 1]);

            $this->assertStringContainsString("->name('export-simples.export');", $this->readFile($routeFile));
            $this->assertStringNotContainsString("export-simples.export')->middleware", $this->readFile($routeFile));
        } finally {
            file_put_contents($routeFile, $original);
        }
    }

    #[Test]
    public function it_leaves_the_api_export_route_unprotected(): void
    {
        $routeFile = base_path('routes/api.php');
        $original = file_exists($routeFile) ? $this->readFile($routeFile) : null;
        GeneratorUtils::checkFolder(base_path('routes'));
        file_put_contents($routeFile, "<?php

use Illuminate\Support\Facades\Route;
");
        request()->merge(['generate_variant' => 'api']);

        try {
            (new RouteGenerator)->generate(['model' => 'api-export', 'generate_export' => 'on']);

            $contents = $this->readFile($routeFile);

            $this->assertStringContainsString("->name('api-exports.export');", $contents);
            $this->assertStringNotContainsString("middleware('auth')", $contents);
        } finally {
            if ($original === null) {
                @unlink($routeFile);
            } else {
                file_put_contents($routeFile, $original);
            }

            request()->merge(['generate_variant' => 'default']);
        }
    }

    #[Test]
    public function it_writes_extra_tests_for_ajax_export_import_password_and_hidden_fields(): void
    {
        $name = 'ExtraTests'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');
        $kebab = GeneratorUtils::pluralKebabCase(str($name)->snake()->toString());
        $pestMarker = base_path('tests/Pest.php');
        $hadPest = file_exists($pestMarker);
        $pestContents = $hadPest ? $this->readFile($pestMarker) : null;

        try {
            if ($hadPest) {
                @unlink($pestMarker);
            }

            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'generate_export' => 'on',
                'generate_import' => 'on',
                'export_extension' => 'csv',
                'fields' => ['title', 'secret', 'token_hidden'],
                'column_types' => ['string', 'string', 'string'],
                'input_types' => ['text', 'password', 'hidden'],
                'requireds' => ['yes', 'yes', 'yes'],
                'uniques' => [null, null, null],
                'select_options' => [null, null, null],
                'constrains' => [null, null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString('test_it_returns_datatables_json', $contents);
            $this->assertStringContainsString("'X-Requested-With' => 'XMLHttpRequest'", $contents);
            $this->assertStringContainsString('test_it_downloads_export', $contents);
            $this->assertStringContainsString("assertDownload('{$kebab}.csv')", $contents);
            $this->assertStringContainsString('test_it_imports_from_csv', $contents);
            $this->assertStringContainsString('use Illuminate\\Http\\UploadedFile;', $contents);
            $this->assertStringContainsString('use Illuminate\\Support\\Facades\\Hash;', $contents);
            $this->assertStringContainsString('test_it_hashes_and_hides_password', $contents);
            $this->assertStringContainsString("Hash::check('password123'", $contents);
            $this->assertStringContainsString('test_it_persists_and_renders_hidden_fields', $contents);
        } finally {
            @unlink($path);

            if ($hadPest) {
                file_put_contents($pestMarker, $pestContents);
            }
        }
    }

    #[Test]
    public function it_does_not_generate_ajax_or_import_tests_for_the_single_form_variant(): void
    {
        $name = 'SingleExtra'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');
        $pestMarker = base_path('tests/Pest.php');
        $hadPest = file_exists($pestMarker);
        $pestContents = $hadPest ? $this->readFile($pestMarker) : null;
        $routeFile = base_path('routes/web.php');
        $routes = $this->readFile($routeFile);
        request()->merge(['generate_variant' => 'single-form']);

        try {
            if ($hadPest) {
                @unlink($pestMarker);
            }

            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'generate_export' => 'on',
                'generate_import' => 'on',
                'fields' => ['title'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => [null],
                'constrains' => [null],
            ]);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('test_it_downloads_export', $contents);
            $this->assertStringNotContainsString('test_it_returns_datatables_json', $contents);
            $this->assertStringNotContainsString('test_it_imports_from_csv', $contents);

            (new RouteGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_import' => 'on',
                'is_simple_generator' => 1,
            ]);

            $this->assertStringNotContainsString('.import', $this->readFile($routeFile));
        } finally {
            @unlink($path);
            file_put_contents($routeFile, $routes);
            request()->merge(['generate_variant' => 'default']);

            if ($hadPest) {
                file_put_contents($pestMarker, $pestContents);
            }
        }
    }

    #[Test]
    public function it_writes_a_test_that_matches_the_generated_validation(): void
    {
        $name = 'Generated'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'soft_delete' => 'on',
                'fields' => ['title', 'price'],
                'column_types' => ['string', 'decimal'],
                'requireds' => ['yes', 'no'],
                'uniques' => [null, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString("->make()->only(['title'])", $contents);
            $this->assertStringNotContainsString("'price'", $contents);
            $this->assertStringContainsString('test_it_validates_required_fields', $contents);
            $this->assertStringContainsString("assertSessionHasErrors(['title'])", $contents);
            $this->assertStringContainsString('assertSoftDeleted', $contents);
            $this->assertStringNotContainsString('assertModelMissing', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_writes_an_api_test_that_hits_the_api_prefix_with_json_assertions(): void
    {
        $name = 'GeneratedApi'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');
        request()->merge(['generate_variant' => 'api']);

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'fields' => ['title', 'price'],
                'column_types' => ['string', 'decimal'],
                'requireds' => ['yes', 'no'],
                'uniques' => [null, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString("get('/api/", $contents);
            $this->assertStringContainsString("post('/api/", $contents);
            $this->assertStringContainsString("put('/api/", $contents);
            $this->assertStringContainsString("delete('/api/", $contents);
            $this->assertStringContainsString('$response->assertCreated();', $contents);
            $this->assertStringContainsString('$response->assertOk();', $contents);
            $this->assertStringNotContainsString('assertRedirect', $contents);
            $this->assertStringContainsString("postJson('/api/", $contents);
            $this->assertStringContainsString("assertJsonValidationErrors(['title'])", $contents);
            $this->assertStringNotContainsString('assertSessionHasErrors', $contents);

            if (file_exists(base_path('tests/Pest.php'))) {
                $this->assertStringContainsString('use function Pest\\Laravel\\postJson;', $contents);
            }
        } finally {
            @unlink($path);
            request()->merge(['generate_variant' => 'default']);
        }
    }

    #[Test]
    public function it_uses_an_uploaded_file_for_a_required_image_field(): void
    {
        $name = 'ImageField'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'fields' => ['title', 'photo'],
                'column_types' => ['string', 'string'],
                'input_types' => ['text', 'file'],
                'file_types' => [null, 'image'],
                'files_sizes' => [null, '1024'],
                'requireds' => ['yes', 'yes'],
                'uniques' => [null, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString('use Illuminate\Http\UploadedFile;', $contents);
            $this->assertStringContainsString("->only(['title'])", $contents);
            $this->assertStringContainsString("\$payload['photo'] = UploadedFile::fake()->image('photo.jpg');", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_assigns_enum_fields_as_raw_values_in_the_generated_test_payload(): void
    {
        $name = 'EnumField'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'generate_factory' => 'on',
                'fields' => ['title', 'status'],
                'column_types' => ['string', 'enum'],
                'input_types' => ['text', 'select'],
                'requireds' => ['yes', 'yes'],
                'uniques' => [null, null],
                'select_options' => [null, 'draft|published'],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString("->only(['title'])", $contents);
            $this->assertStringContainsString("\$payload['status'] = fake()->randomElement(['draft', 'published']);", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_uses_an_array_literal_when_no_factory_is_generated(): void
    {
        $name = 'NoFactory'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'fields' => ['title'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => [null],
                'constrains' => [null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringNotContainsString($name.'::factory()', $contents);
            $this->assertStringContainsString($name.'::create([', $contents);
            $this->assertStringContainsString("'title' => fake()->word()", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_builds_an_array_literal_payload_for_a_required_image_field_without_a_factory(): void
    {
        $name = 'NoFactoryImage'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        try {
            (new TestGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'generate_tests' => true,
                'fields' => ['title', 'photo'],
                'column_types' => ['string', 'string'],
                'input_types' => ['text', 'file'],
                'file_types' => [null, 'image'],
                'files_sizes' => [null, '1024'],
                'requireds' => ['yes', 'yes'],
                'uniques' => [null, null],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $contents = $this->readFile($path);

            $this->assertStringNotContainsString($name.'::factory()', $contents);
            $this->assertStringContainsString('use Illuminate\Http\UploadedFile;', $contents);
            $this->assertStringContainsString("UploadedFile::fake()->image('photo.jpg')", $contents);
            $this->assertStringContainsString('$payload = [', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_writes_a_pest_test_only_when_the_project_uses_pest(): void
    {
        $name = 'PestChoice'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');
        $pestMarker = base_path('tests/Pest.php');

        $request = [
            'model' => str($name)->snake()->toString(),
            'generate_tests' => true,
            'generate_factory' => 'on',
            'fields' => ['title'],
            'column_types' => ['string'],
            'requireds' => ['yes'],
            'uniques' => [null],
            'select_options' => [null],
            'constrains' => [null],
        ];

        GeneratorUtils::checkFolder(base_path('tests'));

        try {
            file_put_contents($pestMarker, "<?php

uses(Tests\TestCase::class)->in('Feature');
");
            (new TestGenerator)->generate($request);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('uses(RefreshDatabase::class);', $contents);
            $this->assertStringContainsString("it('can create a", $contents);
            $this->assertStringContainsString('use function Pest\Laravel\actingAs;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\assertDatabaseCount;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\assertDatabaseHas;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\assertModelMissing;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\delete;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\get;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\post;', $contents);
            $this->assertStringContainsString('use function Pest\Laravel\put;', $contents);
            $this->assertStringContainsString('actingAs(User::factory()->create());', $contents);
            $this->assertStringContainsString("get('/", $contents);
            $this->assertStringContainsString("post('/", $contents);
            $this->assertStringNotContainsString('$this->actingAs(', $contents);
            $this->assertStringNotContainsString('$this->get(', $contents);
            $this->assertStringNotContainsString('$this->post(', $contents);

            @unlink($pestMarker);
            (new TestGenerator)->generate($request);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('extends TestCase', $contents);
            $this->assertStringContainsString('public function test_it_can_create_a_', $contents);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
        } finally {
            @unlink($path);
            @unlink($pestMarker);
        }
    }

    #[Test]
    public function it_writes_a_syntactically_valid_test_for_every_generator_variant(): void
    {
        $pestMarker = base_path('tests/Pest.php');
        GeneratorUtils::checkFolder(base_path('tests'));

        $name = 'VariantSyntax'.$this->generateRandomString();
        $path = base_path('tests/Feature/'.$name.'Test.php');

        $request = [
            'model' => str($name)->snake()->toString(),
            'generate_tests' => true,
            'generate_factory' => 'on',
            'fields' => ['title', 'photo', 'document', 'secret', 'born', 'quantity'],
            'column_types' => ['string', 'string', 'string', 'string', 'string', 'integer'],
            'input_types' => ['text', 'file', 'file', 'password', 'month', 'range'],
            'file_types' => [null, 'image', 'mimes', null, null, null],
            'mimes' => [null, null, 'pdf', null, null, null],
            'min_lengths' => [null, null, null, null, null, '0'],
            'max_lengths' => [null, null, null, null, null, '10'],
            'requireds' => ['yes', 'yes', 'yes', 'yes', 'yes', 'yes'],
            'uniques' => [null, null, null, null, null, null],
            'select_options' => [null, null, null, null, null, null],
            'constrains' => [null, null, null, null, null, null],
        ];

        try {
            file_put_contents($pestMarker, "<?php\n\nuses(Tests\\TestCase::class)->in('Feature');\n");

            foreach (['default', 'api', 'single-form'] as $variant) {
                foreach ([true, false] as $pest) {
                    if ($pest === false) {
                        @unlink($pestMarker);
                    } else {
                        file_put_contents($pestMarker, "<?php\n\nuses(Tests\\TestCase::class)->in('Feature');\n");
                    }

                    request()->merge(['generate_variant' => $variant]);
                    (new TestGenerator)->generate($request);

                    $contents = $this->readFile($path);
                    $label = $variant.' + '.($pest ? 'pest' : 'phpunit');

                    try {
                        /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
                        token_get_all(code: $contents, flags: TOKEN_PARSE);
                    } catch (\ParseError $exception) {
                        $this->fail("The {$label} test stub is not valid PHP: {$exception->getMessage()}");
                    }

                    $this->assertStringContainsString("UploadedFile::fake()->image('photo.jpg')", $contents, $label);
                    $this->assertStringContainsString("UploadedFile::fake()->create('document.pdf', 100, 'application/pdf')", $contents, $label);
                    $this->assertStringContainsString('fake()->numberBetween(0, 10)', $contents, $label);

                    if ($pest) {
                        $this->assertStringContainsString('uses(RefreshDatabase::class);', $contents, $label);
                        $this->assertStringContainsString("it('can create a", $contents, $label);
                        $this->assertStringNotContainsString('extends TestCase', $contents, $label);
                        $this->assertStringContainsString('use function Pest\\Laravel\\actingAs;', $contents, $label);
                    } else {
                        $this->assertStringContainsString('extends TestCase', $contents, $label);
                        $this->assertStringContainsString('public function test_it_can_create_a_', $contents, $label);
                        $this->assertStringContainsString('$this->actingAs(', $contents, $label);
                        $this->assertStringNotContainsString('use function Pest', $contents, $label);
                    }

                    if ($variant === 'api') {
                        $this->assertStringContainsString("'/api/", $contents, $label);
                        $this->assertStringContainsString('assertCreated()', $contents, $label);
                        $this->assertStringContainsString('postJson', $contents, $label);
                        $this->assertStringNotContainsString('assertRedirect', $contents, $label);
                        $this->assertStringNotContainsString('assertSessionHasErrors', $contents, $label);
                    } else {
                        $this->assertStringNotContainsString("'/api/", $contents, $label);
                        $this->assertStringContainsString('assertRedirect(route(', $contents, $label);
                        $this->assertStringContainsString('assertSessionHasErrors', $contents, $label);
                    }

                    if ($variant === 'single-form') {
                        $this->assertStringContainsString(
                            $pest ? "it('can list" : 'test_it_can_list_',
                            $contents,
                            $label
                        );
                        $this->assertStringNotContainsString('can update a', $contents, $label);
                        $this->assertStringNotContainsString('delete(', $contents, $label);
                    }
                }
            }
        } finally {
            @unlink($pestMarker);
            @unlink($path);
            request()->merge(['generate_variant' => 'default']);
        }
    }

    #[Test]
    public function it_marks_a_migration_unique_and_keeps_a_zero_default(): void
    {
        $name = 'MigrationFlags'.$this->generateRandomString();

        $path = (new MigrationGenerator)->generate([
            'model' => str($name)->snake()->toString(),
            'fields' => ['code', 'position'],
            'column_types' => ['string', 'integer'],
            'input_types' => ['text', 'number'],
            'requireds' => ['yes', 'no'],
            'uniques' => ['1', null],
            'select_options' => [null, null],
            'constrains' => [null, null],
            'default_values' => [null, '0'],
        ]);

        try {
            $contents = $this->readFile($path);

            $this->assertStringContainsString("->string('code')->unique()", $contents);
            $this->assertStringContainsString("->default('0')", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_does_not_treat_a_max_length_as_decimal_precision(): void
    {
        $name = 'MigrationPrecision'.$this->generateRandomString();

        $path = (new MigrationGenerator)->generate([
            'model' => str($name)->snake()->toString(),
            'fields' => ['price'],
            'column_types' => ['decimal'],
            'input_types' => ['number'],
            'requireds' => ['yes'],
            'uniques' => [null],
            'select_options' => [null],
            'constrains' => [null],
            'max_lengths' => ['8'],
            'default_values' => [null],
        ]);

        try {
            $contents = $this->readFile($path);

            $this->assertStringContainsString("->decimal('price')", $contents);
            $this->assertStringNotContainsString("->decimal('price', 8)", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_never_writes_a_hardcoded_iso_week_value(): void
    {
        $name = 'Weekly'.$this->generateRandomString();
        $model = str($name)->snake()->toString();
        $request = [
            'model' => $name,
            'fields' => ['title', 'start_week'],
            'column_types' => ['string', 'char'],
            'input_types' => ['text', 'week'],
            'requireds' => ['yes', 'yes'],
            'uniques' => [null, null],
            'constrains' => [null, null],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'generate_factory' => true,
            'generate_seeder' => true,
            'generate_tests' => true,
        ];

        $testPath = base_path('tests/Feature/'.$name.'Test.php');
        $factoryPath = base_path('database/factories/'.$name.'Factory.php');
        $seederPath = base_path('database/seeders/'.$name.'Seeder.php');

        try {
            (new TestGenerator)->generate($request);
            (new FactoryGenerator)->generate($request);
            (new SeederGenerator)->generate($request);

            $this->assertStringContainsString("fake()->date('Y-\\WW')", $this->readFile($testPath));
            $this->assertStringContainsString("\$this->faker->date('Y-\\WW')", $this->readFile($factoryPath));

            foreach ([$testPath, $factoryPath, $seederPath] as $path) {
                $this->assertDoesNotMatchRegularExpression("/'\d{4}-W\d{2}'/", $this->readFile($path));
            }
        } finally {
            @unlink($testPath);
            @unlink($factoryPath);
            @unlink($seederPath);
        }
    }

    #[Test]
    public function it_never_overwrites_a_migration_from_the_same_second(): void
    {
        Carbon::setTestNow('2026-01-01 00:00:00');
        $name = 'MigrationSame'.$this->generateRandomString();
        $payload = [
            'model' => str($name)->snake()->toString(),
            'fields' => ['title'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
            'uniques' => [null],
            'select_options' => [null],
            'constrains' => [null],
            'default_values' => [null],
        ];

        $first = (new MigrationGenerator)->generate($payload);
        $second = (new MigrationGenerator)->generate($payload);

        try {
            $this->assertNotSame($first, $second);
            $this->assertFileExists($first);
            $this->assertFileExists($second);
        } finally {
            Carbon::setTestNow();
            @unlink($first);
            @unlink($second);
        }
    }

    #[Test]
    public function it_generates_import_pagination_enum_and_new_column_types(): void
    {
        $modelName = 'PhaseB'.$this->generateRandomString();
        $payload = $this->generatorPayload($modelName);
        $payload = array_merge($payload, [
            'fields' => ['title', 'status', 'ref', 'settings', 'qty'],
            'column_types' => ['string', 'enum', 'uuid', 'json', 'unsignedBigInteger'],
            'input_types' => ['text', 'select', 'text', 'textarea', 'number'],
            'requireds' => ['yes', 'yes', 'no', 'no', 'no'],
            'select_options' => [null, 'draft|published', null, null, null],
            'constrains' => [null, null, null, null, null],
            'foreign_ids' => [null, null, null, null, null],
            'on_update_foreign' => [null, null, null, null, null],
            'on_delete_foreign' => [null, null, null, null, null],
            'min_lengths' => [null, null, null, null, null],
            'max_lengths' => [null, null, null, null, null],
            'mimes' => [null, null, null, null, null],
            'files_sizes' => [null, null, null, null, null],
            'file_types' => [null, null, null, null, null],
            'steps' => [null, null, null, null, null],
            'default_values' => [null, null, null, null, null],
            'indexes' => ['index', null, null, 'fulltext', null],
            'generate_import' => 'on',
            'index_type' => 'pagination',
        ]);

        $this->withoutExceptionHandling();

        $this->postJson('/simple-generators', $payload)->assertCreated();

        $model = GeneratorUtils::singularPascalCase($modelName);
        $plural = GeneratorUtils::pluralPascalCase($modelName);
        $kebab = GeneratorUtils::pluralKebabCase($modelName);

        $modelPath = app_path("/Models/{$model}.php");
        $controllerPath = app_path("/Http/Controllers/{$model}Controller.php");
        $indexPath = resource_path("/views/{$kebab}/index.blade.php");
        $importPath = app_path("/Imports/{$plural}Import.php");
        $enumPath = app_path("/Enums/{$model}Status.php");

        $this->assertStringContainsString('Generated by evdigi/generator', (string) file_get_contents($modelPath));
        $this->assertStringContainsString("'title' => 'string'", (string) file_get_contents($modelPath));
        $this->assertStringContainsString("'ref' => 'string'", (string) file_get_contents($modelPath));
        $this->assertStringContainsString("'settings' => 'array'", (string) file_get_contents($modelPath));
        $this->assertStringContainsString("'qty' => 'integer'", (string) file_get_contents($modelPath));
        $this->assertStringContainsString('use App\\Enums\\'.$model.'Status;', (string) file_get_contents($modelPath));
        $this->assertStringContainsString("'status' => ".$model.'Status::class', (string) file_get_contents($modelPath));

        $controller = (string) file_get_contents($controllerPath);
        $this->assertStringContainsString('function import(Request $request)', $controller);
        $this->assertStringContainsString('(new '.$plural.'Import)', $controller);
        $this->assertStringContainsString('paginate(15)', $controller);
        $this->assertStringContainsString("request('search')", $controller);
        $this->assertStringNotContainsString('; $q->orWhere', $controller);

        $index = (string) file_get_contents($indexPath);
        $this->assertStringContainsString('<!doctype html>', $index);
        $this->assertStringNotContainsString("@extends('layouts.app')", $index);
        $this->assertStringNotContainsString('<x-alert></x-alert>', $index);
        $this->assertStringContainsString("@if (session('success'))", $index);
        $this->assertStringContainsString('justify-content-between', $index);
        $this->assertStringContainsString('max-width: 320px', $index);
        $this->assertStringContainsString("@include('{$kebab}.include.action'", $index);
        $this->assertStringNotContainsString("<td>@include('{$kebab}.include.action'", $index);
        $this->assertStringContainsString('name="search"', $index);
        $this->assertStringContainsString('->links(', $index);
        $this->assertStringContainsString(".import')", $index);

        $this->assertFileExists($importPath);
        $this->assertFileExists($enumPath);
        $this->assertStringContainsString('enum '.$model.'Status', (string) file_get_contents($enumPath));
        $this->assertStringContainsString("'draft'", (string) file_get_contents($enumPath));

        $migrations = glob(database_path('migrations/*create_'.GeneratorUtils::pluralSnakeCase($model).'_table.php')) ?: [];
        $this->assertNotEmpty($migrations);
        $migration = (string) file_get_contents($migrations[0]);
        $this->assertStringContainsString('$table->uuid(', $migration);
        $this->assertStringContainsString('$table->json(', $migration);
        $this->assertStringContainsString('$table->unsignedBigInteger(', $migration);
        $this->assertStringContainsString('->index()', $migration);
    }

    #[Test]
    public function it_renders_file_fields_as_download_buttons_in_the_pagination_view(): void
    {
        $generator = new IndexViewGenerator;
        $cell = (new \ReflectionMethod($generator, 'paginationCell'))->invoke($generator, [
            'column_types' => ['string', 'string'],
            'input_types' => ['text', 'file'],
            'file_types' => [null, 'mimes'],
        ], 1, 'document_file');

        $this->assertStringContainsString('bi-file-earmark-arrow-down', $cell);
        $this->assertStringContainsString('btn btn-outline-primary btn-sm', $cell);
        $this->assertStringContainsString('target="_blank"', $cell);
    }

    #[Test]
    public function it_chains_multiple_search_conditions_without_semicolons(): void
    {
        $payload = [
            'model' => 'SearchChain',
            'generate_variant' => GeneratorVariant::DEFAULT->value,
            'index_type' => 'pagination',
            'fields' => ['title', 'body'],
            'column_types' => ['string', 'text'],
            'input_types' => ['text', 'textarea'],
            'requireds' => ['yes', 'no'],
            'select_options' => [null, null],
            'constrains' => [null, null],
            'foreign_ids' => [null, null],
            'on_update_foreign' => [null, null],
            'on_delete_foreign' => [null, null],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'mimes' => [null, null],
            'files_sizes' => [null, null],
            'file_types' => [null, null],
            'steps' => [null, null],
            'default_values' => [null, null],
        ];

        request()->merge(['generate_variant' => GeneratorVariant::DEFAULT->value]);

        (new ControllerGenerator)->generate($payload);

        $controller = (string) file_get_contents(app_path('/Http/Controllers/SearchChainController.php'));

        $this->assertStringContainsString('$q->where(', $controller);
        $this->assertStringContainsString("->where('title', 'like', '%' . request('search') . '%')->orWhere('body', 'like', '%' . request('search') . '%')", $controller);
        $this->assertStringNotContainsString('; $q->orWhere', $controller);
    }

    #[Test]
    public function it_generates_api_search_in_the_api_controller(): void
    {
        $payload = [
            'model' => 'Product',
            'generate_variant' => GeneratorVariant::API->value,
            'fields' => ['title', 'description'],
            'column_types' => ['string', 'text'],
            'input_types' => ['text', 'textarea'],
            'requireds' => ['yes', 'no'],
            'select_options' => [null, null],
            'constrains' => [null, null],
            'foreign_ids' => [null, null],
            'on_update_foreign' => [null, null],
            'on_delete_foreign' => [null, null],
            'min_lengths' => [null, null],
            'max_lengths' => [null, null],
            'mimes' => [null, null],
            'files_sizes' => [null, null],
            'file_types' => [null, null],
            'steps' => [null, null],
            'default_values' => [null, null],
        ];

        request()->merge(['generate_variant' => GeneratorVariant::API->value]);

        (new ControllerGenerator)->generate($payload);

        $controller = (string) file_get_contents(app_path('/Http/Controllers/Api/ProductController.php'));

        $this->assertStringContainsString("request('search')", $controller);
        $this->assertStringContainsString('orWhere', $controller);
    }

    #[Test]
    public function it_previews_files_for_the_dry_run_option(): void
    {
        $modelName = 'DryRun'.$this->generateRandomString();
        $payload = $this->generatorPayload($modelName);
        $payload['generate_variant'] = GeneratorVariant::DEFAULT->value;

        $files = (new GeneratorService)->previewFiles($payload);

        $this->assertNotEmpty($files);
        $this->assertStringContainsString($modelName, implode("\n", $files));
    }

    #[Test]
    public function it_persists_and_reads_back_uuid_json_and_unsigned_columns(): void
    {
        $modelName = 'TypedCol'.$this->generateRandomString();
        $payload = $this->generatorPayload($modelName);
        $payload = array_merge($payload, [
            'fields' => ['title', 'ref', 'settings', 'qty', 'big_qty'],
            'column_types' => ['string', 'uuid', 'json', 'unsignedInteger', 'unsignedBigInteger'],
            'input_types' => ['text', 'text', 'textarea', 'number', 'number'],
            'requireds' => ['yes', 'no', 'no', 'no', 'no'],
            'select_options' => [null, null, null, null, null],
            'constrains' => [null, null, null, null, null],
            'foreign_ids' => [null, null, null, null, null],
            'on_update_foreign' => [null, null, null, null, null],
            'on_delete_foreign' => [null, null, null, null, null],
            'min_lengths' => [null, null, null, null, null],
            'max_lengths' => [null, null, null, null, null],
            'mimes' => [null, null, null, null, null],
            'files_sizes' => [null, null, null, null, null],
            'file_types' => [null, null, null, null, null],
            'steps' => [null, null, null, null, null],
            'default_values' => [null, null, null, null, null],
        ]);

        $this->postJson('/simple-generators', $payload)->assertCreated();

        $singular = GeneratorUtils::singularPascalCase($modelName);
        $table = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($modelName, 'default'));
        $this->assertTrue(Schema::hasTable($table), 'Generated migration did not create table: '.$table);

        // Skeleton cannot autoload App\ models, so load the generated file directly.
        $modelFile = app_path("/Models/{$singular}.php");
        $this->assertFileExists($modelFile);
        require_once $modelFile;

        $modelClass = "App\\Models\\{$singular}";
        $this->assertTrue(class_exists($modelClass));

        $uuid = (string) Str::uuid();
        $record = $modelClass::create([
            'title' => 'typed',
            'ref' => $uuid,
            'settings' => ['theme' => 'dark', 'limit' => 3],
            'qty' => 42,
            'big_qty' => 4294967296,
        ]);

        $fresh = $modelClass::find($record->getKey());
        $this->assertSame($uuid, $fresh->ref);
        $this->assertSame(['theme' => 'dark', 'limit' => 3], $fresh->settings);
        $this->assertSame(42, $fresh->qty);
        $this->assertSame(4294967296, $fresh->big_qty);
    }

    #[Test]
    public function it_emits_a_fulltext_index_only_for_textual_columns(): void
    {
        // SQLite cannot create fulltext indexes (the base grammar throws),
        // so this stays a migration-text test: the generator must emit
        // ->fullText() for textual columns and silently skip anything else.
        $modelName = 'FulltextDoc'.$this->generateRandomString();

        $migrationPath = (new MigrationGenerator)->generate([
            'model' => $modelName,
            'fields' => ['title', 'body', 'views'],
            'column_types' => ['string', 'text', 'integer'],
            'input_types' => ['text', 'textarea', 'number'],
            'requireds' => ['yes', 'yes', 'yes'],
            'select_options' => [null, null, null],
            'uniques' => [null, null, null],
            'default_values' => [null, null, null],
            'indexes' => ['fulltext', 'fulltext', 'fulltext'],
        ]);

        try {
            $migration = $this->readFile($migrationPath);

            $this->assertStringContainsString("\$table->string('title')->fullText();", $migration);
            $this->assertStringContainsString("\$table->text('body')->fullText();", $migration);
            $this->assertStringContainsString("\$table->integer('views');", $migration);
            $this->assertSame(2, substr_count($migration, 'fullText'));
        } finally {
            @unlink($migrationPath);
        }
    }

    #[Test]
    public function it_persists_nullable_and_default_column_values(): void
    {
        $modelName = 'NullDef'.$this->generateRandomString();
        $payload = $this->generatorPayload($modelName);
        $payload = array_merge($payload, [
            'fields' => ['title', 'nickname', 'status'],
            'column_types' => ['string', 'string', 'string'],
            'input_types' => ['text', 'text', 'text'],
            'requireds' => ['yes', 'no', 'no'],
            'select_options' => [null, null, null],
            'constrains' => [null, null, null],
            'foreign_ids' => [null, null, null],
            'on_update_foreign' => [null, null, null],
            'on_delete_foreign' => [null, null, null],
            'min_lengths' => [null, null, null],
            'max_lengths' => [null, null, null],
            'mimes' => [null, null, null],
            'files_sizes' => [null, null, null],
            'file_types' => [null, null, null],
            'steps' => [null, null, null],
            'default_values' => [null, null, 'draft'],
        ]);

        $this->postJson('/simple-generators', $payload)->assertCreated();

        $singular = GeneratorUtils::singularPascalCase($modelName);
        $table = GeneratorUtils::pluralSnakeCase(GeneratorUtils::setModelName($modelName, 'default'));
        $this->assertTrue(Schema::hasTable($table), 'Generated migration did not create table: '.$table);

        $migrations = glob(database_path('migrations/*create_'.$table.'_table.php')) ?: [];
        $this->assertNotEmpty($migrations);
        $migration = $this->readFile($migrations[0]);
        $this->assertStringContainsString("\$table->string('nickname')->nullable();", $migration);
        $this->assertStringContainsString("\$table->string('status')->nullable()->default('draft');", $migration);

        // Skeleton cannot autoload App\ models, so load the generated file directly.
        $modelFile = app_path("/Models/{$singular}.php");
        $this->assertFileExists($modelFile);
        require_once $modelFile;

        $modelClass = "App\\Models\\{$singular}";
        $record = $modelClass::create(['title' => 'hello']);

        $fresh = $modelClass::find($record->getKey());
        $this->assertNull($fresh->nickname);
        $this->assertSame('draft', $fresh->status);
    }
}
