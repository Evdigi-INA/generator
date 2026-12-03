<?php

namespace Tests;

use EvdigiIna\Generator\Generator;
use EvdigiIna\Generator\Generators\GeneratorUtils;
use EvdigiIna\Generator\Generators\ModelGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class UnitHelpersTest extends TestCase
{
    /**
     * The comment map enables exactly the branch matching the configured disk.
     */
    #[Test]
    #[DataProvider('diskCommentProvider')]
    public function it_comments_out_only_the_matching_disk_branch(string $disk, string $enabledKey): void
    {
        $comments = (new ModelGenerator)->setReturnComment($disk);

        foreach (['public_path', 'storage_public_s3', 'storage_local'] as $key) {
            $this->assertSame($key === $enabledKey ? '' : '//', $comments[$key]);
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function diskCommentProvider(): array
    {
        return [
            'public disk' => ['storage.public', 'storage_public_s3'],
            'storage alias' => ['storage', 'storage_public_s3'],
            's3' => ['s3', 'storage_public_s3'],
            'local disk' => ['storage.local', 'storage_local'],
            'unknown disk falls back to public path' => ['local', 'public_path'],
        ];
    }

    /**
     * An explicit default wins over config and placeholder.
     */
    #[Test]
    public function it_prefers_the_explicit_default_image(): void
    {
        $result = Generator::setDefaultImage('https://example.com/logo.svg', 'cover', 'Book');

        $this->assertSame('https://example.com/logo.svg', $result['image']);
        $this->assertStringContainsString('$book->cover', $result['index_code']);
        $this->assertStringContainsString('https://example.com/logo.svg', $result['index_code']);
        $this->assertStringContainsString('$book->cover', $result['form_code']);
    }

    /**
     * Without an explicit default the configured image is used.
     */
    #[Test]
    public function it_falls_back_to_the_configured_default_image(): void
    {
        config()->set('generator.image.default', 'https://example.com/default.png');

        $result = Generator::setDefaultImage(null, 'photo', 'Book');

        $this->assertSame('https://example.com/default.png', $result['image']);
        $this->assertStringContainsString('https://example.com/default.png', $result['index_code']);
    }

    /**
     * Without explicit or configured defaults the placeholder is used.
     */
    #[Test]
    public function it_falls_back_to_the_placeholder_image(): void
    {
        config()->set('generator.image.default', null);

        $result = Generator::setDefaultImage(null, 'photo', 'Book');

        $this->assertSame('https://placehold.co/300?text=No+Image+Available', $result['image']);
    }

    /**
     * The helper returns a clean quoted list with no trailing separator.
     */
    #[Test]
    public function it_joins_sidebar_permissions_without_a_trailing_separator(): void
    {
        $this->assertSame(
            "'generators.view', 'generators.create'",
            GeneratorUtils::convertArraySidebarToString(['generators.view', 'generators.create'])
        );
        $this->assertSame("'only.one'", GeneratorUtils::convertArraySidebarToString(['only.one']));
        $this->assertSame('', GeneratorUtils::convertArraySidebarToString([]));
    }

    /**
     * The active menu highlights the current route and stays silent elsewhere.
     */
    #[Test]
    public function it_marks_the_current_menu_active(): void
    {
        $this->get('/generators');

        $this->assertSame(' active', is_active_menu('/generators'));
        $this->assertSame('', is_active_menu('/simple-generators'));
    }
}
