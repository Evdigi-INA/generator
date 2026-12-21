<?php

namespace Tests;

use EvdigiIna\Generator\Enums\RequestGeneratorEnum;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;

class GeneratorUtilsTest extends TestCase
{
    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function pluralCaseProvider(): array
    {
        return [
            'regular noun' => ['user', 'Users'],
            'already plural' => ['users', 'Users'],
            'y suffix' => ['category', 'Categories'],
            'snake case' => ['user_profile', 'UserProfiles'],
            'camel case' => ['userProfile', 'UserProfiles'],
            'ia suffix' => ['media', 'Medias'],
            'ium suffix' => ['medium', 'Mediums'],
        ];
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function singularCaseProvider(): array
    {
        return [
            'regular noun' => ['users', 'User'],
            'already singular' => ['user', 'User'],
            'ies suffix' => ['categories', 'Category'],
            'snake case' => ['user_profiles', 'UserProfile'],
            'camel case' => ['userProfiles', 'UserProfile'],
        ];
    }

    #[Test]
    #[DataProvider('pluralCaseProvider')]
    public function it_converts_a_name_to_plural_pascal_case(string $input, string $expected): void
    {
        $this->assertSame($expected, GeneratorUtils::pluralPascalCase($input));
    }

    #[Test]
    #[DataProvider('singularCaseProvider')]
    public function it_converts_a_name_to_singular_pascal_case(string $input, string $expected): void
    {
        $this->assertSame($expected, GeneratorUtils::singularPascalCase($input));
    }

    #[Test]
    public function it_keeps_words_that_end_with_ia_or_ium_as_they_are(): void
    {
        $this->assertSame('Media', GeneratorUtils::singularPascalCase('media'));
        $this->assertSame('Medium', GeneratorUtils::singularPascalCase('medium'));
        $this->assertSame('media', GeneratorUtils::singularSnakeCase('media'));
        $this->assertSame('medias', GeneratorUtils::pluralSnakeCase('media'));
        $this->assertSame('media', GeneratorUtils::singularCamelCase('media'));
        $this->assertSame('medias', GeneratorUtils::pluralCamelCase('media'));
    }

    #[Test]
    public function it_pluralizes_words_that_end_with_art(): void
    {
        $this->assertSame('Arts', GeneratorUtils::pluralPascalCase('Art'));
        $this->assertSame('arts', GeneratorUtils::pluralCamelCase('Art'));
        $this->assertSame('arts', GeneratorUtils::pluralSnakeCase('Art'));
        $this->assertSame('arts', GeneratorUtils::pluralKebabCase('Art'));
        $this->assertSame('Arts', GeneratorUtils::cleanPluralUcWords('Art'));
        $this->assertSame('arts', GeneratorUtils::cleanPluralLowerCase('Art'));
        $this->assertSame('user-profiles', GeneratorUtils::pluralKebabCase('UserProfile'));
    }

    #[Test]
    public function it_converts_a_name_to_snake_kebab_and_camel_case(): void
    {
        $this->assertSame('user_profiles', GeneratorUtils::pluralSnakeCase('UserProfile'));
        $this->assertSame('user_profile', GeneratorUtils::singularSnakeCase('UserProfiles'));
        $this->assertSame('user-profile', GeneratorUtils::kebabCase('UserProfile'));
        $this->assertSame('user-profiles', GeneratorUtils::pluralKebabCase('UserProfile'));
        $this->assertSame('user-profile', GeneratorUtils::singularKebabCase('UserProfiles'));
        $this->assertSame('userProfiles', GeneratorUtils::pluralCamelCase('UserProfile'));
    }

    #[Test]
    public function it_detects_words_that_end_with_ia_or_ium(): void
    {
        $this->assertTrue(GeneratorUtils::checkStringEndWith('media'));
        $this->assertTrue(GeneratorUtils::checkStringEndWith('medium'));
        $this->assertFalse(GeneratorUtils::checkStringEndWith('user'));
        $this->assertFalse(GeneratorUtils::checkStringEndWith('data'));
    }

    #[Test]
    public function it_splits_pascal_case_into_words(): void
    {
        $this->assertSame('User Profile', GeneratorUtils::fromCamelCase('UserProfile'));
        $this->assertSame('hello World', GeneratorUtils::fromCamelCase('helloWorld'));
        $this->assertSame('user_profile', GeneratorUtils::fromCamelCase('user_profile'));
    }

    #[Test]
    public function it_resolves_the_model_name_from_a_form_input(): void
    {
        $this->assertSame('User', GeneratorUtils::setModelName('users', 'pascal case'));
        $this->assertSame('UserProfile', GeneratorUtils::setModelName('user_profile', 'pascal case'));
        $this->assertSame('Post', GeneratorUtils::setModelName('Admin/Post', 'pascal case'));
        $this->assertSame('users', GeneratorUtils::setModelName('users', 'default'));
        $this->assertSame('Media', GeneratorUtils::setModelName('media', 'pascal case'));
    }

    #[Test]
    public function it_strips_special_characters(): void
    {
        $this->assertSame('user profile ', GeneratorUtils::cleanLowerCase('user profile!'));
        $this->assertSame('user profiles', GeneratorUtils::cleanPluralLowerCase('user_profile'));
        $this->assertSame('user profile', GeneratorUtils::cleanSingularLowerCase('user_profiles'));
        $this->assertSame('User Profile ', GeneratorUtils::cleanUcWords('user profile!'));
        $this->assertSame('User Profiles', GeneratorUtils::cleanPluralUcWords('user_profile'));
        $this->assertSame('User Profile', GeneratorUtils::cleanSingularUcWords('user_profiles'));
    }

    #[Test]
    public function it_lists_the_supported_column_types(): void
    {
        $columnTypes = GeneratorUtils::columnTypes();

        $this->assertContains('string', $columnTypes);
        $this->assertContains('foreignId', $columnTypes);
        $this->assertContains('uuid', $columnTypes);
        $this->assertContains('json', $columnTypes);
        $this->assertContains('unsignedInteger', $columnTypes);
        $this->assertContains('unsignedBigInteger', $columnTypes);
        $this->assertCount(count(array_unique($columnTypes)), $columnTypes);
        $this->assertGreaterThanOrEqual(24, count($columnTypes));
    }

    #[Test]
    public function it_marks_uuid_json_and_unsigned_integer_as_server_generated_column_types(): void
    {
        $types = GeneratorUtils::serverGeneratedColumnTypes();

        $this->assertContains('uuid', $types);
        $this->assertContains('json', $types);
        $this->assertContains('unsignedInteger', $types);
        $this->assertContains('unsignedBigInteger', $types);
    }

    #[Test]
    public function it_lists_the_publishable_stub_roots(): void
    {
        $roots = GeneratorUtils::publishableStubRoots();

        $this->assertCount(2, $roots);
        $this->assertContains('generate', $roots);
        $this->assertContains('shared', $roots);
    }

    #[Test]
    public function it_prefers_an_overlay_stub_over_the_packaged_one(): void
    {
        $overlay = resource_path('stubs/generator/model.stub');

        if (! is_dir(dirname($overlay))) {
            mkdir(dirname($overlay), 0o755, true);
        }

        file_put_contents($overlay, 'OVERLAY {{modelName}}');

        try {
            $this->assertSame('OVERLAY {{modelName}}', GeneratorUtils::getStub('model'));
        } finally {
            unlink($overlay);
            rmdir(dirname($overlay));
            rmdir(dirname(dirname($overlay)));
        }

        $this->assertStringContainsString('class {{modelName}} extends Model', GeneratorUtils::getStub('model'));
    }

    #[Test]
    public function it_returns_the_published_file_path(): void
    {
        $path = GeneratorUtils::getPublishedFiles('config/full-version/generator.stub');

        $this->assertStringEndsWith('stubs/publish/config/full-version/generator.stub', str_replace('\\', '/', $path));
        $this->assertFileExists($path);
    }

    #[Test]
    public function it_reads_a_stub_from_the_shared_folder(): void
    {
        $stub = GeneratorUtils::getStub('model');

        $this->assertStringContainsString('{{namespace}}', $stub);
        $this->assertStringContainsString('class {{modelName}} extends Model', $stub);
    }

    #[Test]
    public function it_throws_when_the_stub_does_not_exist(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Stub not found: missing/stub');

        GeneratorUtils::getStub('missing/stub');
    }

    #[Test]
    public function it_replaces_plain_and_wrapped_tokens(): void
    {
        $plain = GeneratorUtils::replaceStub(['namespace' => 'namespace App\\Models;', 'modelName' => 'Post'], 'model');
        $wrapped = GeneratorUtils::replaceStub(['{{namespace}}' => 'namespace App\\Models;', '{{modelName}}' => 'Post'], 'model');

        $this->assertStringContainsString('namespace App\Models;', $plain);
        $this->assertStringContainsString('class Post extends Model', $plain);
        $this->assertSame($plain, $wrapped);
        $this->assertStringContainsString('{{pluralSnakeCase}}', $plain);
    }

    #[Test]
    public function it_throws_when_a_token_is_only_half_wrapped(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Invalid token open or close');

        GeneratorUtils::replaceStub(['{{modelName' => 'Post'], 'model');
    }

    #[Test]
    public function it_creates_a_missing_folder(): void
    {
        $path = sys_get_temp_dir().'/generator-utils-test/nested';

        GeneratorUtils::checkFolder($path);

        $this->assertDirectoryExists($path);

        GeneratorUtils::checkFolder($path);

        rmdir($path);
        rmdir(dirname($path));
    }

    #[Test]
    public function it_detects_the_api_variant_from_the_request(): void
    {
        $this->assertFalse(GeneratorUtils::isGenerateApi());

        request()->merge(['generate_variant' => 'api']);

        $this->assertTrue(GeneratorUtils::isGenerateApi());
    }

    public function test_it_keeps_the_model_folder_inside_the_namespace(): void
    {
        $this->assertSame('', GeneratorUtils::getModelLocation('category'));
        $this->assertSame('Admin', GeneratorUtils::getModelLocation('Admin/Category'));
        $this->assertSame('Admin\Sub', GeneratorUtils::getModelLocation('Admin/Sub/Category'));
        $this->assertSame('Admin', GeneratorUtils::getModelLocation('Admin\Category'));
    }

    #[Test]
    public function it_reports_an_absent_package_as_missing(): void
    {
        $this->assertFalse(GeneratorUtils::checkPackage(name: 'some/package-that-does-not-exist'));
        $this->assertSame('{', GeneratorUtils::getComposerPackage(name: 'some/package-that-does-not-exist'));
    }

    #[Test]
    public function it_reports_an_installed_package_as_installed(): void
    {
        // InstalledVersions knows about the vendor folder, even when the application
        // composer.json does not declare the package itself.
        $this->assertTrue(GeneratorUtils::checkPackage(name: 'laravel/framework'));
    }

    #[Test]
    public function it_labels_a_foreign_key_from_the_column_name(): void
    {
        $this->assertSame('Created By', GeneratorUtils::foreignKeyLabel('created_by_id'));
        $this->assertSame('User', GeneratorUtils::foreignKeyLabel('user_id'));
        $this->assertSame('User Select', GeneratorUtils::foreignKeyLabel('user_select'));
        $this->assertSame('Master Product', GeneratorUtils::foreignKeyLabel('master_product_id'));
    }

    #[Test]
    public function it_keeps_an_already_resolved_table_name_as_it_is(): void
    {
        // A model with a custom $table already knows its table, so the rule must not
        // pluralize it again ("kategori" would otherwise become "kategoris").
        $this->assertSame("Rule::exists(table: 'kategori', column: 'id'), ", RequestGeneratorEnum::exists('kategori', resolved: true));
        $this->assertSame("Rule::exists(table: 'categories', column: 'id'), ", RequestGeneratorEnum::exists('Category'));
    }

    #[Test]
    public function it_cannot_read_a_table_name_when_the_model_is_not_loadable(): void
    {
        // The testbench skeleton does not autoload App\, so the resolver falls back to
        // deriving the table from the model name instead of guessing.
        $this->assertNull(GeneratorUtils::relatedTableName(constrain: 'Master/Product'));
        $this->assertNull(GeneratorUtils::relatedTableName(constrain: null));
    }
}
