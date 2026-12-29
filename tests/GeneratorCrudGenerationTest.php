<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorTestHelpers;

class GeneratorCrudGenerationTest extends TestCase
{
    use GeneratorTestHelpers;

    #[Test]
    public function it_can_create_new_module(): void
    {
        $this->withoutExceptionHandling();

        $modelName = 'Generator'.$this->generateRandomString();

        $this->postJson('/simple-generators', json_decode('{"requireds":["yes","yes","yes","yes","yes","yes","yes","no","no","no","yes","yes","no","no","yes","yes","yes","yes","yes","yes","yes","yes","yes","yes"],"_token":"LIV8Mj4vCRSIGWhbQFVcZax6jwnsZMS7JAWGhdTe","_method":"POST","model":"'.$modelName.'","generate_type":"all","generate_variant":"default","generate_seeder":"on","generate_factory":"on","fields":["q","w","e","r","t","y","u","i","o","p","a","s","d","f","g","h","j","k","l","z","x","c","v","b"],"column_types":["string","string","string","string","string","string","string","string","string","string","integer","integer","integer","integer","boolean","boolean","boolean","date","date","time","year","year","dateTime","enum"],"select_options":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,"PHP|Laravel"],"constrains":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"foreign_ids":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"on_update_foreign":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"on_delete_foreign":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"min_lengths":[null,null,null,null,null,null,null,null,null,null,null,"1",null,null,null,null,null,null,null,null,null,null,null,null],"max_lengths":[null,null,null,null,null,null,null,null,null,null,null,"100",null,null,null,null,null,null,null,null,null,null,null,null],"input_types":["text","textarea","email","tel","password","url","search","file","hidden","no-input","number","range","hidden","no-input","select","radio","datalist","date","month","time","select","datalist","datetime-local","select"],"file_types":[null,null,null,null,null,null,null,"image",null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"files_sizes":[null,null,null,null,null,null,null,"1024",null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"mimes":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null],"steps":[null,null,null,null,null,null,null,null,null,null,null,"1",null,null,null,null,null,null,null,null,null,null,null,null],"default_values":[null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null,null]}', true))->assertSuccessful();

        $this->withOutExceptionHandling();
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
}
