<?php

namespace Tests;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\PermissionGenerator;
use EvdigiIna\Generator\Generators\ViewComposerGenerator;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\GeneratorCoverageTestHelpers;

class PermissionAndViewComposerTest extends TestCase
{
    use GeneratorCoverageTestHelpers;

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
}
