<?php

namespace Tests;

use EvdigiIna\Generator\Generators\Services\PintFormatter;
use Orchestra\Testbench\TestCase as OrchestraTestCase;
use PHPUnit\Framework\Attributes\Test;

class PintFormatterTest extends OrchestraTestCase
{
    #[Test]
    public function it_skips_non_php_and_missing_files(): void
    {
        $formatter = new PintFormatter;

        $this->assertSame([], $formatter->format([]));
        $this->assertSame([], $formatter->format(['/nope/missing.php', 'readme.md']));
    }

    #[Test]
    public function it_respects_the_skip_env_flag(): void
    {
        putenv('GENERATOR_SKIP_PINT=true');

        try {
            $file = tempnam(sys_get_temp_dir(), 'pint').'.php';
            file_put_contents($file, "<?php\n\$a=1;\n");

            $this->assertSame([], (new PintFormatter)->format([$file]));
            // File untouched because formatting was skipped.
            $this->assertSame("<?php\n\$a=1;\n", file_get_contents($file));

            unlink($file);
        } finally {
            putenv('GENERATOR_SKIP_PINT');
        }
    }

    #[Test]
    public function it_formats_a_messy_php_file(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pint').'.php';
        file_put_contents($file, "<?php\n\$a=1;\n");

        $this->assertSame([], (new PintFormatter)->format([$file]));
        $this->assertSame("<?php\n\n\$a = 1;\n", file_get_contents($file));

        unlink($file);
    }

    #[Test]
    public function it_resolves_a_pint_binary(): void
    {
        $binary = (new PintFormatter)->pintBinary();

        // The package repo itself ships Pint in vendor/bin.
        $this->assertIsString($binary);
        $this->assertFileExists($binary);
    }
}
