<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\ControllerGenerator;
use EvdigiIna\Generator\Generators\ExportExcelGenerator;
use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\ImportExcelGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorCoverageTestHelpers;

class ExportImportGenerationTest extends TestCase
{
    use GeneratorCoverageTestHelpers;

    #[Test]
    public function it_writes_the_export_class_inside_the_model_folder(): void
    {
        $exportPath = app_path('Exports/Admin/SubExportUnitsExport.php');
        $folder = app_path('Exports/Admin');

        try {
            (new ExportExcelGenerator)->generate([
                'model' => 'Admin/SubExportUnit',
                'fields' => ['title'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'generate_export' => 'on',
            ]);

            $this->assertFileExists($exportPath);
            $this->assertStringContainsString('namespace App\Exports\Admin;', $this->readFile($exportPath));
            $this->assertStringContainsString('use App\Models\Admin\SubExportUnit;', $this->readFile($exportPath));
        } finally {
            if (file_exists($exportPath)) {
                unlink($exportPath);
            }

            if (is_dir($folder)) {
                rmdir($folder);
            }
        }
    }

    #[Test]
    public function it_generates_an_export_class(): void
    {
        $path = app_path('Exports/CoverageItemsExport.php');
        @unlink($path);

        try {
            (new ExportExcelGenerator)->generate([
                'model' => 'coverage-item',
                'fields' => ['name', 'created_at'],
                'column_types' => ['string', 'dateTime'],
                'input_types' => ['text', 'datetime'],
                'constrains' => [null, null],
                'generate_export' => 'on',
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString('class CoverageItemsExport', $contents);
            $this->assertStringContainsString("'Name'", $contents);
            $this->assertStringContainsString("format('Y-m-d H:i:s')", $contents);
            $this->assertStringContainsString('App\Models\CoverageItem', $contents);
            $this->assertStringContainsString('public function query(): Builder|EloquentBuilder|Relation', $contents);
            $this->assertStringContainsString('use Illuminate\Database\Eloquent\Builder as EloquentBuilder;', $contents);
            $this->assertStringContainsString('use Illuminate\Database\Eloquent\Relations\Relation;', $contents);
            $this->assertStringNotContainsString('Illuminate\Contracts\Database\Eloquent\Builder', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_flattens_enum_and_json_columns_in_the_export_map(): void
    {
        $path = app_path('Exports/EnumJsonsExport.php');
        @unlink($path);

        try {
            (new ExportExcelGenerator)->generate([
                'model' => 'enum-json',
                'fields' => ['name', 'status', 'settings'],
                'column_types' => ['string', 'enum', 'json'],
                'input_types' => ['text', 'select', 'json'],
                'select_options' => [null, 'draft|published', null],
                'constrains' => [null, null, null],
                'generate_export' => 'on',
            ]);

            $contents = $this->readFile($path);

            // An enum-cast column must emit its backing value, not the object.
            $this->assertStringContainsString('$row->status?->value,', $contents);
            // A json-cast column must be encoded, not written as an array.
            $this->assertStringContainsString('json_encode(value: $row->settings)', $contents);
            // With enums explicitly disabled the value stays a plain string.
            @unlink($path);

            (new ExportExcelGenerator)->generate([
                'model' => 'enum-json',
                'fields' => ['name', 'status'],
                'column_types' => ['string', 'enum'],
                'input_types' => ['text', 'select'],
                'select_options' => [null, 'draft|published'],
                'constrains' => [null, null],
                'generate_export' => 'on',
                'generate_enum' => 'off',
            ]);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('$row->status,', $contents);
            $this->assertStringNotContainsString('$row->status?->value,', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_uses_the_configured_export_extension_for_the_download(): void
    {
        $generator = new ControllerGenerator;

        // Default from config.
        $this->assertStringContainsString(
            "download(fileName: 'widgets.xlsx', writerType: \\Maatwebsite\\Excel\\Excel::XLSX)",
            $generator->generateExportFunction(['model' => 'widget', 'generate_export' => 'on'])
        );

        // Per-generation override wins.
        $this->assertStringContainsString(
            "download(fileName: 'widgets.csv', writerType: \\Maatwebsite\\Excel\\Excel::CSV)",
            $generator->generateExportFunction(['model' => 'widget', 'generate_export' => 'on', 'export_extension' => 'csv'])
        );
        $this->assertStringContainsString(
            "download(fileName: 'widgets.xls', writerType: \\Maatwebsite\\Excel\\Excel::XLS)",
            $generator->generateExportFunction(['model' => 'widget', 'generate_export' => 'on', 'export_extension' => 'xls'])
        );

        // Config default is consulted when no override is given.
        config(['generator.export.extension' => 'xls']);
        $this->assertStringContainsString(
            "download(fileName: 'widgets.xls', writerType: \\Maatwebsite\\Excel\\Excel::XLS)",
            $generator->generateExportFunction(['model' => 'widget', 'generate_export' => 'on'])
        );
        config(['generator.export.extension' => 'xlsx']);

        // An unsupported value falls back to the safe default.
        $this->assertStringContainsString(
            "download(fileName: 'widgets.xlsx', writerType: \\Maatwebsite\\Excel\\Excel::XLSX)",
            $generator->generateExportFunction(['model' => 'widget', 'generate_export' => 'on', 'export_extension' => 'ods'])
        );
    }

    #[Test]
    public function it_maps_char_week_and_month_columns_as_raw_strings_in_the_export(): void
    {
        $path = app_path('Exports/MatrixProbesExport.php');
        @unlink($path);

        try {
            (new ExportExcelGenerator)->generate([
                'model' => 'matrix-probe',
                'fields' => ['week_char', 'month_char', 'event_at'],
                'column_types' => ['char', 'char', 'dateTime'],
                'input_types' => ['week', 'month', 'datetime-local'],
                'constrains' => [null, null, null],
                'generate_export' => 'on',
            ]);

            $contents = $this->readFile($path);

            $this->assertStringContainsString('$row->week_char,', $contents);
            $this->assertStringContainsString('$row->month_char,', $contents);
            $this->assertStringNotContainsString("?->format('Y-\WW')", $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_does_not_generate_an_export_without_the_flag(): void
    {
        $path = app_path('Exports/SkippedExport.php');
        @unlink($path);

        (new ExportExcelGenerator)->generate([
            'model' => 'skipped',
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'constrains' => [null],
        ]);

        $this->assertFileDoesNotExist($path);
    }

    #[Test]
    public function it_generates_a_round_trippable_import_class(): void
    {
        Schema::create('round_trip_users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        $model = 'RoundTripItem'.random_int(10000, 99999);
        $plural = GeneratorUtils::pluralPascalCase($model);
        $importPath = app_path("/Imports/{$plural}Import.php");
        $original = file_exists($importPath) ? $this->readFile($importPath) : null;

        try {
            (new ImportExcelGenerator)->generate([
                'model' => $model,
                'generate_import' => 'on',
                'fields' => ['name', 'email', 'photo', 'owner_id', 'active', 'born_month', 'settings', 'born_date', 'alarm_time', 'event_at'],
                'column_types' => ['string', 'string', 'string', 'foreignId', 'boolean', 'date', 'json', 'date', 'time', 'dateTime'],
                'input_types' => ['text', 'email', 'file', 'select', 'select', 'month', 'textarea', 'date', 'time', 'datetime-local'],
                'requireds' => ['yes', 'yes', 'yes', 'yes', 'yes', 'no', 'yes', 'yes', 'yes', 'yes', 'yes'],
                'constrains' => [null, null, null, 'round_trip_user', null, null, null, null, null, null],
            ]);

            $import = $this->readFile($importPath);

            $this->assertStringContainsString('public function model(array $row): Model|array|null', $import);
            $this->assertStringContainsString('use Illuminate\\Database\\Eloquent\\Model;', $import);
            $this->assertStringContainsString('public function prepareForValidation(array $row, $index): array', $import);
            $this->assertStringContainsString("RoundTripUser::where('name'", $import);
            $this->assertStringContainsString('use App\\Models\\RoundTripUser;', $import);
            $this->assertStringContainsString('generator.format.month', $import);
            $this->assertStringContainsString('generator.format.date', $import);
            $this->assertStringContainsString('generator.format.time', $import);
            $this->assertStringContainsString('generator.format.datetime', $import);
            $this->assertStringContainsString('json_decode', $import);
            $this->assertStringContainsString('array_key_exists', $import);
            $this->assertStringNotContainsString('placeholder.png', $import);
            $this->assertStringContainsString("'email' => ['required', 'email', Rule::unique(", $import);
            $this->assertStringContainsString('Rule::exists(', $import);
            $this->assertStringContainsString("'photo' => isset(", $import);
            $this->assertStringNotContainsString("'photo' => 'required'", $import);
            $this->assertStringNotContainsString("'photo' => 'nullable'", $import);

            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $import, flags: TOKEN_PARSE);
        } finally {
            if ($original === null) {
                @unlink($importPath);
            } else {
                file_put_contents($importPath, $original);
            }
            Schema::dropIfExists('round_trip_users');
        }
    }

    #[Test]
    public function it_generates_an_import_function_that_flashes_errors(): void
    {
        $model = 'RoundTripCtrl'.random_int(10000, 99999);
        $plural = GeneratorUtils::pluralPascalCase($model);
        $controllerPath = app_path("/Http/Controllers/{$model}Controller.php");
        $original = file_exists($controllerPath) ? $this->readFile($controllerPath) : null;

        try {
            request()->merge(['generate_variant' => GeneratorVariant::DEFAULT->value]);
            (new ControllerGenerator)->generate([
                'model' => $model,
                'generate_import' => 'on',
                'index_type' => 'pagination',
                'fields' => ['title'],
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

            $controller = $this->readFile($controllerPath);

            $this->assertStringContainsString('try {', $controller);
            $this->assertStringContainsString('catch (\\Throwable $e)', $controller);
            $this->assertStringContainsString("with(key: 'error'", $controller);
            $this->assertStringContainsString('ValidationException', $controller);
            $this->assertStringContainsString('QueryException', $controller);
            $this->assertStringContainsString('already exists or conflicts', $controller);
            $this->assertStringContainsString('Row :row, column :column: :message', $controller);
            $this->assertStringContainsString('and :count more error(s)', $controller);
            $this->assertStringContainsString('array_slice($messages, 0, 10)', $controller);
            $this->assertStringContainsString('(new '.$plural.'Import)', $controller);
        } finally {
            if ($original === null) {
                @unlink($controllerPath);
            } else {
                file_put_contents($controllerPath, $original);
            }
        }
    }

    #[Test]
    public function it_never_exports_imports_or_stores_a_plain_password_and_exports_foreign_keys_as_ids(): void
    {
        $name = 'SecretItem'.random_int(10000, 99999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $controllerPath = app_path("Http/Controllers/{$name}Controller.php");
        $factoryPath = base_path("database/factories/{$name}Factory.php");
        $importPath = app_path('Imports/'.GeneratorUtils::pluralPascalCase(string: $name).'Import.php');
        $exportPath = app_path('Exports/'.GeneratorUtils::pluralPascalCase(string: $name).'Export.php');

        $request = [
            'model' => str($name)->snake()->toString(),
            'generate_variant' => 'default',
            'fields' => ['secret', 'email', 'owner_id'],
            'column_types' => ['string', 'string', 'foreignId'],
            'input_types' => ['password', 'email', 'select'],
            'constrains' => [null, null, 'User'],
            'requireds' => ['yes', 'yes', 'yes'],
            'uniques' => [null, 'on', null],
            'select_options' => [null, null, null],
            'min_lengths' => [8, null, null],
            'max_lengths' => [null, null, null],
            'default_values' => [null, null, null],
            'generate_export' => 'on',
            'generate_import' => 'on',
            'generate_factory' => true,
        ];

        try {
            (new ControllerGenerator)->generate($request);
            (new FactoryGenerator)->generate($request);
            (new ImportExcelGenerator)->generate($request);
            (new ExportExcelGenerator)->generate($request);

            $controller = $this->readFile($controllerPath);
            $factory = $this->readFile($factoryPath);
            $import = $this->readFile($importPath);
            $export = $this->readFile($exportPath);

            $this->assertStringContainsString("\$request->filled('secret') ? bcrypt(\$request->secret) : null", $controller);
            $this->assertStringContainsString("'secret' => bcrypt(\$this->faker", $factory);
            $this->assertStringContainsString('use Illuminate\\Validation\\Rule;', $import);
            $this->assertStringNotContainsString("'secret' =>", $import);
            $this->assertStringContainsString("'email' => ['required', 'email', Rule::unique(", $import);
            $this->assertSame(1, substr_count($import, 'Rule::unique('));
            $this->assertStringContainsString("Rule::exists('users', 'id')", $import);
            $this->assertStringNotContainsString('placeholder.png', $import);
            $this->assertStringNotContainsString('$row->secret', $export);
            $this->assertStringContainsString('$row->owner_id,', $export);
            $this->assertStringNotContainsString('$row->owner?->name', $export);
        } finally {
            @unlink($controllerPath);
            @unlink($factoryPath);
            @unlink($importPath);
            @unlink($exportPath);
            @unlink(app_path("Http/Requests/{$plural}/Store{$name}Request.php"));
            @unlink(app_path("Http/Requests/{$plural}/Update{$name}Request.php"));
            @rmdir(app_path("Http/Requests/{$plural}"));
        }
    }
}
