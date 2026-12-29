<?php

namespace Tests;

use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\MigrationGenerator;
use EvdigiIna\Generator\Generators\SeederGenerator;
use EvdigiIna\Generator\Generators\TestGenerator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorTestHelpers;

class GeneratorMigrationPersistenceTest extends TestCase
{
    use GeneratorTestHelpers;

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
