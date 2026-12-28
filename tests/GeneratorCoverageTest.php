<?php

namespace Tests;

use EvdigiIna\Generator\Enums\GeneratorType;
use EvdigiIna\Generator\Enums\GeneratorVariant;
use EvdigiIna\Generator\Generators\ControllerGenerator;
use EvdigiIna\Generator\Generators\EnumGenerator;
use EvdigiIna\Generator\Generators\ExportExcelGenerator;
use EvdigiIna\Generator\Generators\FactoryGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\ImportExcelGenerator;
use EvdigiIna\Generator\Generators\ModelGenerator;
use EvdigiIna\Generator\Generators\PermissionGenerator;
use EvdigiIna\Generator\Generators\RequestGenerator;
use EvdigiIna\Generator\Generators\ResourceApiGenerator;
use EvdigiIna\Generator\Generators\SeederGenerator;
use EvdigiIna\Generator\Generators\Services\GeneratorService;
use EvdigiIna\Generator\Generators\TestGenerator;
use EvdigiIna\Generator\Generators\ViewComposerGenerator;
use EvdigiIna\Generator\Generators\Views\CreateViewGenerator;
use EvdigiIna\Generator\Generators\Views\EditViewGenerator;
use EvdigiIna\Generator\Generators\Views\FormViewGenerator;
use EvdigiIna\Generator\Generators\Views\IndexViewGenerator;
use EvdigiIna\Generator\Generators\Views\ShowViewGenerator;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\Test;

class GeneratorCoverageTest extends TestCase
{
    private string $permissionPath = '';

    private string $composerPath = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->permissionPath = config_path('permission.php');
        $this->composerPath = app_path('Providers/ViewComposerServiceProvider.php');
    }

    #[Test]
    public function it_appends_a_permission_group_to_the_config_file_once(): void
    {
        $original = $this->readOrNull($this->permissionPath);
        file_put_contents($this->permissionPath, "<?php\n\nreturn [\n    'permissions' => [\n        ['group' => 'existing', 'access' => []]\n    ],\n];\n");

        try {
            $generator = new PermissionGenerator;
            $generator->generate(['model' => 'permission-item', 'column_types' => []]);
            $generator->generate(['model' => 'permission-item', 'column_types' => []]);

            $contents = $this->readFile($this->permissionPath);
            $config = include $this->permissionPath;
            $plural = GeneratorUtils::pluralSnakeCase(string: 'permission-item');
            $singular = GeneratorUtils::singularSnakeCase(string: 'permission-items');

            $this->assertSame(1, substr_count($contents, "'group' => '".$plural."'"));
            $this->assertCount(2, $config['permissions']);
            $this->assertSame('existing', $config['permissions'][0]['group']);
            $this->assertSame($plural, $config['permissions'][1]['group']);
            $this->assertSame(
                [$singular.' view', $singular.' create', $singular.' edit', $singular.' delete'],
                $config['permissions'][1]['access']
            );
        } finally {
            $this->restoreFile($this->permissionPath, $original);
        }
    }

    #[Test]
    public function it_gives_a_single_form_module_only_the_permissions_it_uses(): void
    {
        $original = $this->readOrNull($this->permissionPath);
        file_put_contents($this->permissionPath, "<?php

return [
    'permissions' => [
        ['group' => 'existing', 'access' => []],
    ],
];
");

        request()->merge(['generate_variant' => 'single-form']);

        try {
            (new PermissionGenerator)->generate(['model' => 'single-permission', 'column_types' => []]);

            $config = include $this->permissionPath;
            $singular = GeneratorUtils::singularSnakeCase(string: 'single-permissions');

            $this->assertSame([$singular.' view', $singular.' create'], $config['permissions'][1]['access']);
        } finally {
            request()->merge(['generate_variant' => null]);
            $this->restoreFile($this->permissionPath, $original);
        }
    }

    #[Test]
    public function it_appends_a_permission_group_to_a_trailing_comma_crlf_config(): void
    {
        $original = $this->readOrNull($this->permissionPath);
        $eol = "\r\n";
        $config = '<?php'.$eol.$eol.'return ['.$eol
            ."    'permissions' => [".$eol
            .'        ['.$eol
            ."            'group' => 'existing',".$eol
            ."            'access' => [".$eol
            ."                'existing view',".$eol
            .'            ],'.$eol
            .'        ],'.$eol
            .'    ],'.$eol
            .'];'.$eol;

        file_put_contents($this->permissionPath, $config);

        try {
            (new PermissionGenerator)->generate(['model' => 'crlf-item', 'column_types' => []]);

            $contents = $this->readFile($this->permissionPath);
            $parsed = include $this->permissionPath;

            $this->assertStringContainsString("'group' => 'crlf-items'", $contents);
            $this->assertCount(2, $parsed['permissions']);
            $this->assertSame('crlf-items', $parsed['permissions'][1]['group']);
            $this->assertStringNotContainsString(",\r\n\r\n", $contents);
        } finally {
            $this->restoreFile($this->permissionPath, $original);
        }
    }

    #[Test]
    public function it_does_nothing_when_the_permission_config_is_missing(): void
    {
        $original = $this->readOrNull($this->permissionPath);
        @unlink($this->permissionPath);

        try {
            (new PermissionGenerator)->generate(['model' => 'missing-permission', 'column_types' => []]);

            $this->assertFileDoesNotExist($this->permissionPath);
        } finally {
            $this->restoreFile($this->permissionPath, $original);
        }
    }

    #[Test]
    public function it_composes_a_relation_once(): void
    {
        Schema::create('composer_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
        });

        GeneratorUtils::checkFolder(app_path('Providers'));
        $original = $this->readOrNull($this->composerPath);
        file_put_contents($this->composerPath, "<?php\n\nnamespace App\Providers;\n\nclass ViewComposerServiceProvider\n{\n\tpublic function boot(): void\n\t{\n\t}\n}\n");

        $request = [
            'model' => 'composer-item',
            'column_types' => ['string', 'foreignId'],
            'constrains' => [null, 'composer_category'],
            'fields' => ['name', 'composer_category_id'],
        ];

        try {
            (new ViewComposerGenerator)->generate($request);
            (new ViewComposerGenerator)->generate($request);

            $contents = $this->readFile($this->composerPath);

            $this->assertSame(1, substr_count($contents, "'composer-items.create'"));

            // The composer must land inside boot(), otherwise the provider does not parse.
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
            $this->assertStringContainsString("'composerCategories'", $contents);
            $this->assertStringContainsString('->get()', $contents);
        } finally {
            $this->restoreFile($this->composerPath, $original);
            Schema::dropIfExists('composer_categories');
        }
    }

    #[Test]
    public function it_skips_the_view_composer_when_the_provider_is_missing(): void
    {
        $original = $this->readOrNull($this->composerPath);
        @unlink($this->composerPath);

        try {
            (new ViewComposerGenerator)->generate([
                'model' => 'no-provider',
                'column_types' => ['foreignId'],
                'constrains' => ['user'],
                'fields' => ['user_id'],
            ]);

            $this->assertFileDoesNotExist($this->composerPath);
        } finally {
            $this->restoreFile($this->composerPath, $original);
        }
    }

    #[Test]
    public function it_generates_a_parseable_api_index_with_relations_and_search(): void
    {
        // Regression: apiQuery for relations ended in `->` and the API stubs
        // placed `latest()` without `->`, producing `->->when(...)...))latest()`
        // (ParseError) whenever foreign keys + searchable columns were present.
        request()->merge(['generate_variant' => 'api']);

        $path = app_path('Http/Controllers/Api/ApiParseCheckController.php');

        try {
            (new ControllerGenerator)->generate([
                'model' => 'ApiParseCheck',
                'generate_variant' => 'api',
                'fields' => ['title', 'user_id'],
                'column_types' => ['string', 'foreignId'],
                'input_types' => ['text', 'select'],
                'requireds' => ['yes', 'no'],
                'select_options' => [null, null],
                'constrains' => [null, 'User'],
                'foreign_ids' => [null, null],
                'on_update_foreign' => [null, null],
                'on_delete_foreign' => [null, null],
                'indexes' => [null, null],
                'min_lengths' => [null, null],
                'max_lengths' => [null, null],
                'mimes' => [null, null],
                'files_sizes' => [null, null],
                'file_types' => [null, null],
                'steps' => [null, null],
                'default_values' => [null, null],
            ]);

            $controller = $this->readFile($path);

            $this->assertStringContainsString("->when(request('search')", $controller);
            $this->assertStringContainsString('->latest()->paginate', $controller);
            $this->assertStringNotContainsString('->->', $controller);

            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $controller, flags: TOKEN_PARSE);
        } finally {
            @unlink($path);
            request()->merge(['generate_variant' => 'default']);
        }
    }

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
    public function it_converts_only_date_month_columns_to_a_full_date_in_the_controller(): void
    {
        $model = 'MonthConvert'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralPascalCase(string: $model);
        $path = app_path("Http/Controllers/{$model}Controller.php");
        @unlink($path);

        try {
            (new ControllerGenerator)->generate([
                'model' => $model,
                'fields' => ['label', 'month_note', 'born'],
                'column_types' => ['char', 'string', 'date'],
                'input_types' => ['month', 'month', 'month'],
                'requireds' => ['no', 'no', 'no'],
                'generate_type' => GeneratorType::ALL->value,
                'generate_variant' => GeneratorVariant::DEFAULT->value,
            ]);

            $controller = $this->readFile($path);

            $this->assertStringNotContainsString("\$validated['label']", $controller);
            $this->assertStringNotContainsString("\$validated['month_note']", $controller);
            $this->assertStringContainsString("\$validated['born']", $controller);
            $this->assertStringContainsString('toDateTimeString', $controller);
        } finally {
            @unlink($path);
            @unlink(app_path("Http/Requests/{$plural}/Store{$model}Request.php"));
            @unlink(app_path("Http/Requests/{$plural}/Update{$model}Request.php"));
            @rmdir(app_path("Http/Requests/{$plural}"));
        }
    }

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
    public function it_respects_range_bounds_in_the_factory(): void
    {
        $model = 'RangeBound'.random_int(100000, 999999);
        $path = base_path("database/factories/{$model}Factory.php");
        @unlink($path);

        try {
            (new FactoryGenerator)->generate([
                'model' => $model,
                'fields' => ['stock'],
                'column_types' => ['tinyInteger'],
                'input_types' => ['range'],
                'min_lengths' => [0],
                'max_lengths' => [10],
                'generate_factory' => true,
            ]);

            $this->assertStringContainsString("'stock' => \$this->faker->numberBetween(0, 10)", $this->readFile($path));
        } finally {
            @unlink($path);
        }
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
    public function it_generates_api_resources(): void
    {
        request()->merge(['generate_variant' => 'api']);

        $resourcePath = app_path('Http/Resources/CoverageApis/CoverageApiResource.php');
        $collectionPath = app_path('Http/Resources/CoverageApis/CoverageApiCollection.php');

        try {
            (new ResourceApiGenerator)->generate(['model' => 'coverage-api', 'column_types' => []]);

            $this->assertFileExists($resourcePath);
            $this->assertFileExists($collectionPath);
            $this->assertStringContainsString('namespace App\Http\Resources\CoverageApis;', $this->readFile($resourcePath));
            $this->assertStringContainsString("'coverage-apis'", $this->readFile($collectionPath));
        } finally {
            @unlink($resourcePath);
            @unlink($collectionPath);
            @rmdir(app_path('Http/Resources/CoverageApis'));
            request()->merge(['generate_variant' => 'default']);
        }
    }

    #[Test]
    public function it_skips_api_resources_for_the_blade_variant(): void
    {
        request()->merge(['generate_variant' => 'default']);

        (new ResourceApiGenerator)->generate(['model' => 'skipped-ap', 'column_types' => []]);

        $this->assertDirectoryDoesNotExist(app_path('Http/Resources/SkippedAps'));
    }

    private function readOrNull(string $path): ?string
    {
        return file_exists($path) ? $this->readFile($path) : null;
    }

    private function restoreFile(string $path, ?string $original): void
    {
        if ($original === null) {
            @unlink($path);

            return;
        }

        file_put_contents($path, $original);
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
    public function it_resolves_a_related_model_inside_a_sub_folder(): void
    {
        Schema::create('sub_composer_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        GeneratorUtils::checkFolder(base_path('database/factories/Admin'));
        GeneratorUtils::checkFolder(app_path('Models/Admin'));
        $factoryPath = base_path('database/factories/Admin/SubComposerCategoryFactory.php');
        $modelPath = base_path('app/Models/Admin/SubComposerCategory.php');
        file_put_contents($factoryPath, "<?php

namespace Database\Factories\Admin;

use App\Models\Admin\SubComposerCategory;

class SubComposerCategoryFactory extends \Illuminate\Database\Eloquent\Factories\Factory
{
    public function definition(): array
    {
        return ['name' => 'x'];
    }
}
");
        file_put_contents($modelPath, "<?php

namespace App\Models\Admin;

class SubComposerCategory extends \Illuminate\Database\Eloquent\Model
{
    protected \$table = 'sub_composer_categories';
}
");

        $request = [
            'model' => 'SubComposerItem',
            'column_types' => ['string', 'foreignId'],
            'fields' => ['title', 'sub_composer_category_id'],
            'constrains' => [null, 'Admin/SubComposerCategory'],
            'input_types' => ['text', 'select'],
            'requireds' => ['yes', 'yes'],
            'uniques' => [null, null],
            'select_options' => [null, null],
            'generate_factory' => true,
        ];

        try {
            // Skeleton CI tidak selalu menyediakan provider ini; siapkan dari
            // stub agar test tidak bergantung pada file historis skeleton.
            GeneratorUtils::checkFolder(app_path('Providers'));
            copy(__DIR__.'/../stubs/publish/providers/full-version/ViewComposerServiceProvider.stub', app_path('Providers/ViewComposerServiceProvider.php'));
            (new FactoryGenerator)->generate($request);
            (new ViewComposerGenerator)->generate($request);

            $factory = $this->readFile(base_path('database/factories/SubComposerItemFactory.php'));
            $this->assertStringContainsString("'sub_composer_category_id' => \App\Models\Admin\SubComposerCategory::query()->inRandomOrder()->value('id') ?? \App\Models\Admin\SubComposerCategory::factory()", $factory);

            $provider = $this->readFile(app_path('Providers/ViewComposerServiceProvider.php'));
            $this->assertStringContainsString('\App\Models\Admin\SubComposerCategory::select', $provider);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $provider, flags: TOKEN_PARSE);
        } finally {
            @unlink($factoryPath);
            @unlink($modelPath);
            @unlink(base_path('database/factories/SubComposerItemFactory.php'));
            @rmdir(base_path('database/factories/Admin'));
            copy(__DIR__.'/../stubs/publish/providers/full-version/ViewComposerServiceProvider.stub', app_path('Providers/ViewComposerServiceProvider.php'));
            Schema::dropIfExists('sub_composer_categories');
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

    #[Test]
    public function it_keeps_a_model_in_a_sub_folder_in_the_same_place(): void
    {
        $request = [
            'model' => 'Admin/SubUnit',
            'fields' => ['title'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
            'uniques' => [null],
            'select_options' => [null],
            'constrains' => [null],
            'min_lengths' => [null],
            'max_lengths' => [null],
            'generate_factory' => true,
            'generate_tests' => true,
            'generate_variant' => 'default',
        ];

        $requestFile = app_path('Http/Requests/Admin/SubUnits/StoreSubUnitRequest.php');
        $factoryFile = database_path('factories/Admin/SubUnitFactory.php');
        $testFile = base_path('tests/Feature/Admin/SubUnitTest.php');
        $viewFile = resource_path('views/admin/sub-units/create.blade.php');

        try {
            (new RequestGenerator)->generate($request);
            (new FactoryGenerator)->generate($request);
            (new TestGenerator)->generate($request);
            (new CreateViewGenerator)->generate($request);

            $this->assertStringContainsString('namespace App\Http\Requests\Admin\SubUnits;', $this->readFile($requestFile));
            $this->assertStringContainsString('namespace Database\Factories\Admin;', $this->readFile($factoryFile));
            $this->assertStringContainsString('use App\Models\Admin\SubUnit;', $this->readFile($factoryFile));
            $this->assertStringContainsString('use App\Models\Admin\SubUnit;', $this->readFile($testFile));
            $this->assertFileExists($viewFile);
        } finally {
            @unlink($requestFile);
            @rmdir(dirname($requestFile));
            @unlink($factoryFile);
            @rmdir(dirname($factoryFile));
            @unlink($testFile);
            @rmdir(dirname($testFile));
            @unlink($viewFile);
            @unlink(resource_path('views/admin/sub-units/include/form.blade.php'));
            @rmdir(resource_path('views/admin/sub-units/include'));
            @rmdir(dirname($viewFile));
        }
    }

    #[Test]
    public function it_generates_raw_values_for_week_month_and_color_inputs(): void
    {
        $factoryPath = base_path('database/factories/ScheduleFactory.php');

        try {
            (new FactoryGenerator)->generate([
                'model' => 'Schedule',
                'fields' => ['start_week', 'start_month', 'theme'],
                'column_types' => ['char', 'char', 'char'],
                'input_types' => ['week', 'month', 'color'],
                'requireds' => ['yes', 'yes', 'yes'],
                'uniques' => [null, null, null],
                'constrains' => [null, null, null],
                'generate_factory' => true,
            ]);

            $factory = $this->readFile($factoryPath);
            $this->assertStringNotContainsString("'start_week' => \$this->faker->word()", $factory);
            $this->assertStringContainsString("'start_week' => \$this->faker->date('Y-\\WW')", $factory);
            $this->assertDoesNotMatchRegularExpression("/'start_week' => '\\d{4}-W\\d{2}'/", $factory);
            $this->assertStringContainsString("'start_month' => \$this->faker->date('Y-m')", $factory);
            $this->assertStringContainsString("'theme' => \$this->faker->hexColor()", $factory);
        } finally {
            @unlink($factoryPath);
        }
    }

    #[Test]
    public function it_uses_an_existing_row_when_the_related_model_has_no_factory(): void
    {
        $factoryPath = base_path('database/factories/VisitorFactory.php');
        $relatedFactory = base_path('database/factories/DepartmentFactory.php');
        @unlink($factoryPath);
        @unlink($relatedFactory);

        $request = [
            'model' => 'Visitor',
            'fields' => ['name', 'department_id'],
            'column_types' => ['string', 'foreignId'],
            'input_types' => ['text', 'select'],
            'requireds' => ['yes', 'yes'],
            'uniques' => [null, null],
            'select_options' => [null, null],
            'constrains' => [null, 'departments'],
            'generate_factory' => true,
            'generate_seeder' => true,
        ];

        try {
            (new FactoryGenerator)->generate($request);

            $factory = $this->readFile($factoryPath);
            $this->assertStringContainsString("'department_id' => \\App\\Models\\Department::query()->inRandomOrder()->value('id')", $factory);
            $this->assertStringNotContainsString('Department::factory()', $factory);

            file_put_contents(filename: $relatedFactory, data: "<?php\n\nnamespace Database\\Factories;\n\nuse Illuminate\\Database\\Eloquent\\Factories\\Factory;\n\nclass DepartmentFactory extends Factory\n{\n    public function definition(): array\n    {\n        return [];\n    }\n}\n");

            (new FactoryGenerator)->generate($request);

            $factory = $this->readFile($factoryPath);
            $this->assertStringContainsString("'department_id' => \\App\\Models\\Department::query()->inRandomOrder()->value('id') ?? \\App\\Models\\Department::factory()", $factory);
        } finally {
            @unlink($factoryPath);
            @unlink($relatedFactory);
            @unlink(base_path('database/seeders/VisitorSeeder.php'));
        }
    }

    #[Test]
    public function it_fills_a_seeder_foreign_key_with_the_related_factory_instead_of_a_hardcoded_id(): void
    {
        $relatedFactory = base_path('database/factories/DepartmentFactory.php');
        $seederPath = base_path('database/seeders/VisitorSeeder.php');
        @unlink($relatedFactory);
        @unlink($seederPath);

        $request = [
            'model' => 'Visitor',
            'fields' => ['name', 'department_id'],
            'column_types' => ['string', 'foreignId'],
            'constrains' => [null, 'departments'],
            'generate_seeder' => true,
        ];

        try {
            (new SeederGenerator)->generate($request);

            $seeder = $this->readFile($seederPath);
            $this->assertStringContainsString("'department_id' => \\App\\Models\\Department::query()->inRandomOrder()->value('id')", $seeder);
            $this->assertStringNotContainsString("'department_id' => '1'", $seeder);
            $this->assertStringNotContainsString('Department::factory()', $seeder);

            file_put_contents(filename: $relatedFactory, data: "<?php\n\nnamespace Database\\Factories;\n\nuse Illuminate\\Database\\Eloquent\\Factories\\Factory;\n\nclass DepartmentFactory extends Factory\n{\n    public function definition(): array\n    {\n        return [];\n    }\n}\n");

            (new SeederGenerator)->generate($request);

            $seeder = $this->readFile($seederPath);
            $this->assertStringContainsString("'department_id' => \\App\\Models\\Department::query()->inRandomOrder()->value('id') ?? \\App\\Models\\Department::factory()", $seeder);
        } finally {
            @unlink($relatedFactory);
            @unlink($seederPath);
        }
    }

    #[Test]
    public function it_resolves_a_related_model_inside_a_sub_folder_from_a_constraint(): void
    {
        $factoryPath = base_path('database/factories/VisitorFactory.php');
        $seederPath = base_path('database/seeders/VisitorSeeder.php');
        $relatedFactory = base_path('database/factories/Master/ProductFactory.php');

        GeneratorUtils::checkFolder(base_path('database/factories/Master'));
        @unlink($relatedFactory);
        @unlink($factoryPath);
        @unlink($seederPath);

        $request = [
            'model' => 'Visitor',
            'fields' => ['name', 'product_id'],
            'column_types' => ['string', 'foreignId'],
            'input_types' => ['text', 'select'],
            'constrains' => [null, 'Master/Product'],
            'generate_factory' => true,
            'generate_seeder' => true,
        ];

        try {
            $seederRequest = $request;
            unset($seederRequest['generate_factory']);

            (new FactoryGenerator)->generate($request);
            (new SeederGenerator)->generate($seederRequest);

            // Without a factory the relation is read from the sub folder as well.
            $this->assertStringContainsString("'product_id' => \\App\\Models\\Master\\Product::query()->inRandomOrder()->value('id')", $this->readFile($factoryPath));
            $this->assertStringContainsString("'product_id' => \\App\\Models\\Master\\Product::query()->inRandomOrder()->value('id')", $this->readFile($seederPath));

            file_put_contents(filename: $relatedFactory, data: "<?php\n\nnamespace Database\\Factories\\Master;\n\nuse Illuminate\\Database\\Eloquent\\Factories\\Factory;\n\nclass ProductFactory extends Factory\n{\n    public function definition(): array\n    {\n        return [];\n    }\n}\n");

            (new FactoryGenerator)->generate($request);
            (new SeederGenerator)->generate($seederRequest);

            $this->assertStringContainsString("'product_id' => \\App\\Models\\Master\\Product::query()->inRandomOrder()->value('id') ?? \\App\\Models\\Master\\Product::factory()", $this->readFile($factoryPath));
            $this->assertStringContainsString("'product_id' => \\App\\Models\\Master\\Product::query()->inRandomOrder()->value('id') ?? \\App\\Models\\Master\\Product::factory()", $this->readFile($seederPath));

            // Laravel resolves App\Models\Master\Product to Database\Factories\Master\ProductFactory.
            // Proved here by the generated factory's namespace/class, which is exactly the target
            // Laravel's "Factory" name resolver looks up on App\Models\Master\Product::factory().
            $this->assertStringContainsString('namespace Database\\Factories\\Master;', $this->readFile($relatedFactory));
            $this->assertStringContainsString('class ProductFactory extends Factory', $this->readFile($relatedFactory));
        } finally {
            @unlink($relatedFactory);
            @rmdir(base_path('database/factories/Master'));
            @unlink($factoryPath);
            @unlink($seederPath);
        }
    }

    #[Test]
    public function it_picks_a_random_value_from_all_enum_options_in_the_factory(): void
    {
        $factoryPath = base_path('database/factories/ArticleFactory.php');

        try {
            (new FactoryGenerator)->generate([
                'model' => 'Article',
                'fields' => ['status'],
                'column_types' => ['enum'],
                'input_types' => ['select'],
                'requireds' => ['yes'],
                'uniques' => [null],
                'select_options' => ['science|sci-fi|novel'],
                'constrains' => [null],
                'generate_factory' => true,
            ]);

            $factory = $this->readFile($factoryPath);
            $this->assertStringContainsString("'status' => \$this->faker->randomElement(['science', 'sci-fi', 'novel'])", $factory);
            $this->assertStringNotContainsString("'status' => 'science'", $factory);
        } finally {
            @unlink($factoryPath);
        }
    }

    #[Test]
    public function it_references_the_model_image_constants_from_the_controller(): void
    {
        $request = [
            'model' => 'Widget',
            'fields' => ['name', 'image'],
            'column_types' => ['string', 'string'],
            'input_types' => ['text', 'file'],
            'requireds' => ['yes', 'yes'],
            'file_types' => [null, 'image'],
            'files_sizes' => [null, '1024'],
            'generate_seeder' => false,
        ];

        $controllerPath = app_path('Http/Controllers/WidgetController.php');
        $modelPath = app_path('Models/Widget.php');

        try {
            (new ControllerGenerator)->generate($request);
            (new ModelGenerator)->generate($request);

            $controller = $this->readFile($controllerPath);
            $model = $this->readFile($modelPath);

            // The controller only knows the service, not the path/disk.
            $this->assertStringContainsString('public function __construct(public ImageServiceV2 $imageService)', $controller);
            $this->assertStringNotContainsString('$this->imagePath', $controller);
            $this->assertStringNotContainsString('$this->disk', $controller);

            // The controller pulls the path and disk from the model constants.
            $this->assertStringContainsString('path: Widget::IMAGE_PATH', $controller);
            $this->assertStringContainsString('disk: Widget::DISK', $controller);

            // The model defines the constants once.
            $this->assertStringContainsString("public const IMAGE_PATH = 'image';", $model);
            $this->assertStringContainsString("public const DISK = '", $model);
            $this->assertStringContainsString('path: self::IMAGE_PATH', $model);
            $this->assertStringContainsString('disk: self::DISK', $model);

            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $controller, flags: TOKEN_PARSE);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $model, flags: TOKEN_PARSE);
        } finally {
            @unlink($controllerPath);
            @unlink($modelPath);
        }
    }

    #[Test]
    public function it_places_the_seeder_next_to_the_model_folder(): void
    {
        $request = [
            'model' => 'Admin/SubLedger',
            'fields' => ['title'],
            'column_types' => ['string'],
            'requireds' => ['yes'],
            'generate_seeder' => true,
        ];

        $path = database_path('seeders/Admin/SubLedgerSeeder.php');
        $seeder = database_path('seeders/DatabaseSeeder.php');
        $seederBackup = file_exists($seeder) ? $this->readFile($seeder) : null;

        if ($seederBackup === null) {
            GeneratorUtils::checkFolder(path: database_path('seeders'));
            file_put_contents($seeder, "<?php\n\nnamespace Database\\Seeders;\n\nuse Illuminate\\Database\\Seeder;\n\nclass DatabaseSeeder extends Seeder\n{\n    public function run(): void\n    {\n        //\n    }\n}\n");
        }

        try {
            (new SeederGenerator)->generate($request);

            $contents = $this->readFile($path);

            $this->assertStringContainsString('namespace Database\Seeders\Admin;', $contents);
            $this->assertStringContainsString('use App\Models\Admin\SubLedger;', $contents);
            // The record must be created once, not twice with the same values.
            $this->assertSame(1, substr_count($contents, 'SubLedger::create('));

            $databaseSeeder = $this->readFile($seeder);
            $this->assertStringContainsString('use Database\Seeders\Admin\SubLedgerSeeder;', $databaseSeeder);
            $this->assertStringContainsString('$this->call(class: SubLedgerSeeder::class);', $databaseSeeder);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $databaseSeeder, flags: TOKEN_PARSE);

            (new SeederGenerator)->generate($request);
            $databaseSeederAgain = $this->readFile($seeder);
            $this->assertSame(1, substr_count($databaseSeederAgain, 'SubLedgerSeeder::class'));
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
        } finally {
            if ($seederBackup === null) {
                @unlink($seeder);
            } else {
                file_put_contents($seeder, $seederBackup);
            }

            @unlink($path);
            @rmdir(dirname($path));
        }
    }

    #[Test]
    public function it_uses_the_factory_when_one_was_generated(): void
    {
        $request = [
            'model' => 'Widget',
            'fields' => ['name', 'price'],
            'column_types' => ['string', 'integer'],
            'requireds' => ['yes', 'yes'],
            'generate_seeder' => true,
            'generate_factory' => true,
        ];

        $path = database_path('seeders/WidgetSeeder.php');

        try {
            (new SeederGenerator)->generate($request);

            $contents = $this->readFile($path);
            $this->assertStringContainsString('Widget::factory()->create();', $contents);
            $this->assertStringNotContainsString('foreach ($', $contents);
            $this->assertStringNotContainsString('Widget::create(', $contents);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_builds_a_manual_faker_array_without_a_factory(): void
    {
        $request = [
            'model' => 'Widget',
            'fields' => ['name', 'price', 'image'],
            'column_types' => ['string', 'integer', 'string'],
            'input_types' => ['text', 'number', 'file'],
            'file_types' => [null, null, 'image'],
            'requireds' => ['yes', 'yes', 'no'],
            'generate_seeder' => true,
        ];

        $path = database_path('seeders/WidgetSeeder.php');

        try {
            (new SeederGenerator)->generate($request);

            $contents = $this->readFile($path);
            $this->assertStringNotContainsString('::factory()', $contents);
            $this->assertStringContainsString('$widgets = [', $contents);
            $this->assertStringContainsString('Widget::create(', $contents);
            $this->assertStringContainsString("'name' => fake()->word()", $contents);
            $this->assertStringContainsString("'price' => fake()->numberBetween(1, 100)", $contents);
            $this->assertStringContainsString("'image' => 'image.jpg'", $contents);
            /** @phpstan-ignore function.resultUnused (the call only validates the syntax) */
            token_get_all(code: $contents, flags: TOKEN_PARSE);
        } finally {
            @unlink($path);
        }
    }

    #[Test]
    public function it_generates_the_api_variant_for_a_model_in_a_sub_folder(): void
    {
        $routesPath = base_path('routes/api.php');
        $bootstrapPath = base_path('bootstrap/app.php');
        $composerPath = base_path('composer.json');
        $routesBackup = file_exists($routesPath) ? $this->readFile($routesPath) : null;
        $bootstrapBackup = $this->readFile($bootstrapPath);
        $composerBackup = $this->readFile($composerPath);

        file_put_contents($bootstrapPath, $bootstrapBackup.'
// api api.php api:
');
        file_put_contents($composerPath, '{"require":{"laravel/sanctum":"^4.0"}}');
        file_put_contents($routesPath, '<?php
');

        $request = [
            'model' => 'Admin/ApiUnit',
            'fields' => ['title'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'requireds' => ['yes'],
            'uniques' => [null],
            'select_options' => [null],
            'constrains' => [null],
            'generate_variant' => 'api',
        ];

        try {
            (new GeneratorService)->generate($request);

            $this->assertStringContainsString('namespace App\Http\Controllers\Api\Admin;', $this->readFile(app_path('Http/Controllers/Api/Admin/ApiUnitController.php')));
            $this->assertStringContainsString(
                'namespace App\Http\Resources\Admin\ApiUnits;',
                $this->readFile(app_path('Http/Resources/Admin/ApiUnits/ApiUnitResource.php'))
            );
            $this->assertFileExists(app_path('Http/Requests/Admin/ApiUnits/StoreApiUnitRequest.php'));
            $this->assertStringContainsString(
                "Route::apiResource('api-units', App\\Http\\Controllers\\Api\\Admin\\ApiUnitController::class",
                $this->readFile($routesPath)
            );
            $this->assertDirectoryDoesNotExist(resource_path('views/admin/api-units'));
        } finally {
            foreach ([
                app_path('Http/Controllers/Api/Admin/ApiUnitController.php'),
                app_path('Http/Resources/Admin/ApiUnits/ApiUnitResource.php'),
                app_path('Http/Resources/Admin/ApiUnits/ApiUnitCollection.php'),
                app_path('Http/Requests/Admin/ApiUnits/StoreApiUnitRequest.php'),
                app_path('Http/Requests/Admin/ApiUnits/UpdateApiUnitRequest.php'),
                app_path('Models/Admin/ApiUnit.php'),
            ] as $file) {
                @unlink($file);
            }

            @rmdir(app_path('Http/Resources/Admin/ApiUnits'));
            @rmdir(app_path('Http/Resources/Admin'));
            @rmdir(app_path('Http/Requests/Admin/ApiUnits'));
            @rmdir(app_path('Http/Requests/Admin'));
            @rmdir(app_path('Http/Controllers/Api/Admin'));
            @rmdir(app_path('Models/Admin'));

            foreach (glob(database_path('/migrations/*_create_api_units_table.php')) ?: [] as $file) {
                @unlink($file);
            }

            file_put_contents($bootstrapPath, $bootstrapBackup);
            file_put_contents($composerPath, $composerBackup);

            if ($routesBackup === null) {
                @unlink($routesPath);
            } else {
                file_put_contents($routesPath, $routesBackup);
            }

            Schema::dropIfExists('api_units');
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

    /**
     * @return array<string, mixed>
     */
    private function orphanPayload(string $modelName): array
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
            'default_values' => [null],
        ];
    }

    #[Test]
    public function it_renders_a_default_value_as_a_single_fallback(): void
    {
        $name = 'DefaultForm'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['status'],
                'column_types' => ['string'],
                'input_types' => ['text'],
                'requireds' => ['no'],
                'select_options' => [''],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => ['draft'],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString("?? 'draft'", $contents);
            $this->assertStringNotContainsString('? {{ $', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_reads_the_model_value_through_old_and_the_nullsafe_operator(): void
    {
        $name = 'ValueForm'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $model = str($name)->snake()->toString();
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => $model,
                'fields' => ['title', 'released_at', 'status'],
                'column_types' => ['string', 'date', 'string'],
                'input_types' => ['text', 'date', 'text'],
                'requireds' => ['no', 'no', 'no'],
                'select_options' => [null, null, null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null, null, 'draft'],
            ]);

            $contents = $this->readFile($viewFile);
            $key = str($name)->camel()->toString();

            // A plain read leans on the coalesce, which is what silences the missing model
            // variable on the create view.
            $this->assertStringContainsString("old(key: 'title', default: \$".$key."?->title ?? '')", $contents);
            $this->assertStringContainsString("old(key: 'status', default: \$".$key."?->status ?? 'draft')", $contents);

            // A read that ends in a method call cannot use the coalesce for that, so it is
            // guarded by isset() instead.
            $this->assertStringContainsString("old(key: 'released_at', default: isset(\$".$key.') ? $'.$key."?->released_at?->format('Y-m-d') : '')", $contents);
            $this->assertStringNotContainsString("released_at?->format('Y-m-d') ??", $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_char_week_and_month_inputs_as_raw_values_in_the_form(): void
    {
        $name = 'WeekForm'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['week_char', 'month_char'],
                'column_types' => ['char', 'char'],
                'input_types' => ['week', 'month'],
                'requireds' => ['yes', 'yes'],
                'select_options' => [null, null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null, null],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString('$'.str($name)->camel()->toString().'?->week_char', $contents);
            $this->assertStringNotContainsString('week_char?->format', $contents);
            $this->assertStringNotContainsString('month_char?->format', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_marks_select_options_and_radios_with_the_blade_directives(): void
    {
        $name = 'SelectForm'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $key = str($name)->camel()->toString();
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['status_enum', 'year_end', 'flag_select', 'user_id', 'grade_radio', 'level_datalist'],
                'column_types' => ['enum', 'year', 'boolean', 'foreignId', 'enum', 'enum'],
                'input_types' => ['select', 'select', 'select', 'select', 'radio', 'datalist'],
                'requireds' => ['no', 'no', 'no', 'no', 'no', 'no'],
                'select_options' => ['draft|published', null, null, null, 'a|b', 'x|y'],
                'constrains' => [null, null, null, 'User', null, null],
                'min_lengths' => [null, null, null, null, null, null],
                'max_lengths' => [null, null, null, null, null, null],
                'default_values' => [null, null, null, null, null, null],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString("@selected(old(key: 'status_enum', default: \$".$key."?->status_enum?->value ?? '') == 'draft')", $contents);
            $this->assertStringContainsString("@selected(old(key: 'year_end', default: \$".$key."?->year_end ?? '') == \$year)", $contents);
            $this->assertStringContainsString("@selected(old(key: 'flag_select', default: \$".$key."?->flag_select ?? '') == 1)", $contents);
            $this->assertStringContainsString("@selected(old(key: 'user_id', default: \$".$key."?->user_id ?? '') == \$user?->id)", $contents);
            $this->assertStringContainsString("@checked(old(key: 'grade_radio', default: \$".$key."?->grade_radio?->value ?? '') == 'a')", $contents);
            $this->assertStringContainsString('$'.$key.'?->level_datalist?->value', $contents);
            $this->assertStringContainsString("@selected(old(key: 'level_datalist', default: \$".$key."?->level_datalist?->value ?? '') == 'x')", $contents);

            // The ternary form must be gone.
            $this->assertStringNotContainsString("? 'selected'", $contents);
            $this->assertStringNotContainsString("? 'checked'", $contents);
            $this->assertStringNotContainsString('isset(\$'.$key.')', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_radio_options_inline(): void
    {
        $name = 'RadioInline'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['status_radio', 'flag_radio'],
                'column_types' => ['enum', 'boolean'],
                'input_types' => ['radio', 'radio'],
                'requireds' => ['yes', 'no'],
                'select_options' => ['a|b|c', null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null, null],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString('form-check form-check-inline', $contents);
            $this->assertStringContainsString('<p class="mb-1">', $contents);
            $this->assertStringNotContainsString('form-check mb-2', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_includes_a_live_image_preview_script_when_the_form_has_an_image_input(): void
    {
        $name = 'ImgPrev'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $createFile = resource_path("views/$plural/create.blade.php");
        $editFile = resource_path("views/$plural/edit.blade.php");
        $formFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new CreateViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'input_types' => ['file', 'text'],
                'file_types' => ['image', null],
                'generate_variant' => 'full',
            ]);
            (new EditViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'input_types' => ['file', 'text'],
                'file_types' => ['image', null],
            ]);
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image'],
                'column_types' => ['string'],
                'input_types' => ['file'],
                'file_types' => ['image'],
                'requireds' => ['yes'],
                'select_options' => [null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null],
            ]);

            $create = $this->readFile($createFile);
            $edit = $this->readFile($editFile);
            $form = $this->readFile($formFile);

            $this->assertStringContainsString('data-preview-for', $form);
            $this->assertStringContainsString('FileReader', $create);
            $this->assertStringContainsString('data-preview-for', $create);
            $this->assertStringContainsString('FileReader', $edit);
        } finally {
            @unlink($createFile);
            @unlink($editFile);
            @unlink($formFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_a_download_link_for_non_image_files(): void
    {
        $name = 'DocFile'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $formFile = resource_path("views/$plural/include/form.blade.php");
        $showFile = resource_path("views/$plural/show.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image', 'document_file'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'mimes'],
                'mimes' => [null, 'pdf,docx'],
                'requireds' => ['yes', 'yes'],
                'select_options' => [null, null],
                'min_lengths' => [],
                'max_lengths' => [],
                'default_values' => [null, null],
            ]);

            (new ShowViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image', 'document_file'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'mimes'],
            ]);

            $form = $this->readFile($formFile);
            $show = $this->readFile($showFile);

            $this->assertStringContainsString('photo_image ??', $form);
            $this->assertStringContainsString('accept="image/*"', $form);
            $this->assertStringContainsString('document_file', $form);
            $this->assertStringContainsString('col-md-6 mb-3', $form);
            $this->assertStringContainsString('accept=".pdf,.docx"', $form);
            $this->assertStringContainsString("__(key: 'Current File')", $form);
            $this->assertStringNotContainsString('$'.str($name)->camel()->toString().'?->document_file ??', $form);
            $this->assertStringContainsString('bi-file-earmark-arrow-down', $show);
            $this->assertStringContainsString("__(key: 'View current file')", $show);
            $this->assertStringNotContainsString('basename($', $show);
            $this->assertStringContainsString('bi-arrow-left', $show);
            $this->assertStringContainsString(".edit', parameters: $".str($name)->camel()->toString(), $show);
            $this->assertStringContainsString('bi-pencil', $show);
        } finally {
            @unlink($formFile);
            @unlink($showFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_never_singularizes_a_field_name_in_a_controller(): void
    {
        $name = 'FieldKeep'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);

        try {
            (new ControllerGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['tiga_belas', 'kelas'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'image'],
                'files_sizes' => ['1024', '1024'],
                'requireds' => ['yes', 'yes'],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $controller = $this->readFile(app_path("Http/Controllers/{$name}Controller.php"));
            $this->assertStringContainsString('$tigaBelas', $controller);
            $this->assertStringContainsString('$kelas', $controller);
            $this->assertStringNotContainsString('$tigaBela;', $controller);
            $this->assertStringNotContainsString('$tigaBela,', $controller);
            $this->assertStringNotContainsString('$kela;', $controller);
            $this->assertStringNotContainsString('$kela,', $controller);
        } finally {
            @unlink(app_path("Http/Controllers/{$name}Controller.php"));
            @unlink(app_path("Http/Requests/{$plural}/Store{$name}Request.php"));
            @unlink(app_path("Http/Requests/{$plural}/Update{$name}Request.php"));
        }
    }

    #[Test]
    public function it_renders_a_bootstrap_breadcrumb_on_the_simple_views(): void
    {
        $name = 'SimpleCrumb'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $indexFile = resource_path("views/$plural/index.blade.php");
        $createFile = resource_path("views/$plural/create.blade.php");
        $editFile = resource_path("views/$plural/edit.blade.php");
        $request = [
            'model' => str($name)->snake()->toString(),
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'file_types' => [null],
            'requireds' => ['yes'],
            'select_options' => [null],
            'generate_variant' => 'default',
            'is_simple_generator' => 1,
        ];

        try {
            (new IndexViewGenerator)->generate($request);
            (new CreateViewGenerator)->generate($request);
            (new EditViewGenerator)->generate($request);

            $index = $this->readFile($indexFile);
            $create = $this->readFile($createFile);
            $edit = $this->readFile($editFile);

            $this->assertStringContainsString('<nav aria-label="breadcrumb">', $index);
            $this->assertStringContainsString('<ol class="breadcrumb">', $index);
            $this->assertStringContainsString('class="breadcrumb-item active" aria-current="page"', $index);
            $this->assertStringContainsString('<nav aria-label="breadcrumb">', $create);
            $this->assertStringContainsString("route(name: '{$plural}.index')", $create);
            $singularCamelCase = str($name)->camel()->toString();

            $this->assertStringContainsString("route(name: '{$plural}.show', parameters: \$".$singularCamelCase.'->id)', $edit);
            $this->assertStringContainsString('{{ $'.$singularCamelCase.'->id }}', $edit);
        } finally {
            @unlink($indexFile);
            @unlink($createFile);
            @unlink($editFile);
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_breadcrumbs_with_the_record_id_on_the_full_version_edit_and_show_views(): void
    {
        $name = 'FullCrumb'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $singularCamelCase = str($name)->camel()->toString();
        $editFile = resource_path("views/$plural/edit.blade.php");
        $showFile = resource_path("views/$plural/show.blade.php");
        $request = [
            'model' => str($name)->snake()->toString(),
            'fields' => ['name'],
            'column_types' => ['string'],
            'input_types' => ['text'],
            'file_types' => [null],
            'requireds' => ['yes'],
            'select_options' => [null],
            'generate_variant' => 'default',
        ];

        try {
            (new EditViewGenerator)->generate($request);
            (new ShowViewGenerator)->generate($request);

            $edit = $this->readFile($editFile);
            $show = $this->readFile($showFile);

            $this->assertStringContainsString("__(key: 'Home')", $edit);
            $this->assertStringContainsString('route(name: \''.$plural.'.show\', parameters: $'.$singularCamelCase.'->id)', $edit);
            $this->assertStringContainsString('{{ $'.$singularCamelCase.'->id }}', $edit);
            $this->assertStringContainsString('{{ $'.$singularCamelCase.'->id }}', $show);
            $this->assertStringNotContainsString("__(key: 'Detail')", $show);
            $this->assertStringNotContainsString("__(key: 'Dashboard')", $edit.$show);
        } finally {
            @unlink($editFile);
            @unlink($showFile);
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_renders_a_download_button_for_a_non_image_file_column_in_the_index_view(): void
    {
        $name = 'IndexFile'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $indexFile = resource_path("views/$plural/index.blade.php");

        try {
            (new IndexViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image', 'document_file'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'mimes'],
            ]);

            $index = $this->readFile($indexFile);

            $this->assertStringContainsString('bi-file-earmark-arrow-down', $index);
            $this->assertStringContainsString('btn btn-outline-primary btn-sm', $index);
            $this->assertStringContainsString('avatar', $index);
            $this->assertStringContainsString('if (!data)', $index);
        } finally {
            @unlink($indexFile);
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_returns_null_for_an_empty_non_image_file_column_in_the_controller(): void
    {
        $name = 'FileColumn'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);

        try {
            (new ControllerGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['photo_image', 'document_file'],
                'column_types' => ['string', 'string'],
                'input_types' => ['file', 'file'],
                'file_types' => ['image', 'mimes'],
                'files_sizes' => ['1024', '1024'],
                'requireds' => ['yes', 'yes'],
                'select_options' => [null, null],
                'constrains' => [null, null],
            ]);

            $controller = $this->readFile(app_path("Http/Controllers/{$name}Controller.php"));

            $this->assertStringContainsString("->editColumn(name: 'document_file', content: fn (\$row): ?string => filled(value: \$row->getRawOriginal(key: 'document_file')) ? \$row->document_file : null)", $controller);
            $this->assertStringNotContainsString("->editColumn(name: 'photo_image'", $controller);
        } finally {
            @unlink(app_path("Http/Controllers/{$name}Controller.php"));
            @unlink(app_path("Http/Requests/{$plural}/Store{$name}Request.php"));
            @unlink(app_path("Http/Requests/{$plural}/Update{$name}Request.php"));
        }
    }

    #[Test]
    public function it_keeps_a_field_name_ending_in_s_for_a_range_input(): void
    {
        $name = 'RangeKeep'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $viewFile = resource_path("views/$plural/include/form.blade.php");

        try {
            (new FormViewGenerator)->generate([
                'model' => str($name)->snake()->toString(),
                'fields' => ['tiga_belas'],
                'column_types' => ['integer'],
                'input_types' => ['range'],
                'requireds' => ['yes'],
                'select_options' => [null],
                'min_lengths' => ['1'],
                'max_lengths' => ['100'],
                'steps' => ['1'],
                'default_values' => [null],
            ]);

            $contents = $this->readFile($viewFile);

            $this->assertStringContainsString('name="tiga_belas"', $contents);
            $this->assertStringNotContainsString('name="tiga_bela"', $contents);
        } finally {
            @unlink($viewFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }

    #[Test]
    public function it_labels_a_foreign_key_column_after_the_column_not_the_related_model(): void
    {
        $name = 'Editor'.random_int(100000, 999999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $indexFile = resource_path("views/$plural/index.blade.php");
        $showFile = resource_path("views/$plural/show.blade.php");

        $request = [
            'model' => str($name)->snake()->toString(),
            'fields' => ['title', 'created_by_id', 'updated_by_id'],
            'column_types' => ['string', 'foreignId', 'foreignId'],
            'input_types' => ['text', 'select', 'select'],
            'constrains' => [null, 'User', 'User'],
            'foreign_ids' => [null, null, null],
            'requireds' => ['yes', 'yes', 'no'],
            'select_options' => [null, null, null],
            'min_lengths' => [],
            'max_lengths' => [],
            'default_values' => [null, null, null],
        ];

        try {
            (new IndexViewGenerator)->generate($request);
            (new ShowViewGenerator)->generate($request);

            $index = $this->readFile($indexFile);
            $show = $this->readFile($showFile);

            // Two foreign keys to the same table must not render two columns labelled "User".
            $this->assertSame(2, substr_count($index, "__(key: 'Created By')") + substr_count($index, "__(key: 'Updated By')"));
            $this->assertStringNotContainsString("__(key: 'User')", $index);
            $this->assertSame(1, substr_count($show, "key: 'Created By'"));
            $this->assertSame(1, substr_count($show, "key: 'Updated By'"));
            $this->assertStringNotContainsString("key: 'User'", $show);

            // A nullable relation must read through the nullsafe operator, not a ternary.
            $this->assertStringContainsString("->createdBy?->name ?? ''", $show);
            $this->assertStringContainsString("->updatedBy?->name ?? ''", $show);
            $this->assertStringNotContainsString('->createdBy ? ', $show);
        } finally {
            @unlink($indexFile);
            @unlink($showFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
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

    #[Test]
    public function it_generates_hidden_values_fixed_show_titles_and_a_single_select_class(): void
    {
        $name = 'HiddenSecret'.random_int(10000, 99999);
        $plural = GeneratorUtils::pluralKebabCase(string: $name);
        $formFile = resource_path("views/$plural/include/form.blade.php");
        $showFile = resource_path("views/$plural/show.blade.php");
        $modelCamel = GeneratorUtils::singularCamelCase(string: str($name)->snake()->toString());

        $request = [
            'model' => str($name)->snake()->toString(),
            'is_simple_generator' => true,
            'fields' => ['token', 'status', 'document'],
            'column_types' => ['string', 'enum', 'file'],
            'input_types' => ['hidden', 'select', 'file'],
            'requireds' => ['no', 'no', 'no'],
            'select_options' => [null, 'a|b', null],
            'constrains' => [null, null, null],
            'min_lengths' => [null, null, null],
            'max_lengths' => [null, null, null],
            'default_values' => [null, null, null],
        ];

        try {
            (new FormViewGenerator)->generate($request);
            (new ShowViewGenerator)->generate($request);

            $form = $this->readFile($formFile);
            $show = $this->readFile($showFile);

            $this->assertStringContainsString("value=\"{{ old(key: 'token', default: \${$modelCamel}?->token ?? '') }}\"", $form);
            $this->assertStringNotContainsString('id="status" class="form-control"', $form);
            $this->assertStringContainsString('class="form-select', $form);
            $this->assertStringContainsString("default: 'Laravel') }}</title>", $show);
            $this->assertStringNotContainsString('}}}</title>', $show);
            $this->assertStringContainsString("getRawOriginal('document')", $show);
            $this->assertStringNotContainsString('@isset(', $show);
        } finally {
            @unlink($formFile);
            @unlink($showFile);
            @rmdir(resource_path("views/$plural/include"));
            @rmdir(resource_path("views/$plural"));
        }
    }
}
