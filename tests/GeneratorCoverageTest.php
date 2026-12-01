<?php

namespace Tests;

use EvdigiIna\Generator\Generators\ExportExcelGenerator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\PermissionGenerator;
use EvdigiIna\Generator\Generators\ResourceApiGenerator;
use EvdigiIna\Generator\Generators\ViewComposerGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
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

            $contents = file_get_contents($this->permissionPath);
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

            $contents = file_get_contents($this->permissionPath);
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

            $contents = file_get_contents($this->composerPath);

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

            $contents = file_get_contents($path);

            $this->assertStringContainsString('class CoverageItemsExport', $contents);
            $this->assertStringContainsString("'Name'", $contents);
            $this->assertStringContainsString("format('Y-m-d H:i:s')", $contents);
            $this->assertStringContainsString('App\Models\CoverageItem', $contents);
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
    public function it_generates_api_resources(): void
    {
        request()->merge(['generate_variant' => 'api']);

        $resourcePath = app_path('Http/Resources/CoverageApis/CoverageApiResource.php');
        $collectionPath = app_path('Http/Resources/CoverageApis/CoverageApiCollection.php');

        try {
            (new ResourceApiGenerator)->generate(['model' => 'coverage-api', 'column_types' => []]);

            $this->assertFileExists($resourcePath);
            $this->assertFileExists($collectionPath);
            $this->assertStringContainsString('namespace App\Http\Resources\CoverageApis;', file_get_contents($resourcePath));
            $this->assertStringContainsString("'coverage-apis'", file_get_contents($collectionPath));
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
        return file_exists($path) ? file_get_contents($path) : null;
    }

    private function restoreFile(string $path, ?string $original): void
    {
        if ($original === null) {
            @unlink($path);

            return;
        }

        file_put_contents($path, $original);
    }
}
