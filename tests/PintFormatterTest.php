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
        $this->requirePint();

        $file = tempnam(sys_get_temp_dir(), 'pint').'.php';
        file_put_contents($file, "<?php\n\$a=1;\n");

        $this->assertSame([], (new PintFormatter)->format([$file]));
        $this->assertSame("<?php\n\n\$a = 1;\n", file_get_contents($file));

        unlink($file);
    }

    #[Test]
    public function it_reports_only_the_file_pint_could_not_format(): void
    {
        $this->requirePint();

        $broken = tempnam(sys_get_temp_dir(), 'pint').'.php';
        $messy = tempnam(sys_get_temp_dir(), 'pint').'.php';

        file_put_contents($broken, "<?php\nif (\n");
        file_put_contents($messy, "<?php\n\$a=1;\n");

        $unformatted = (new PintFormatter)->format([$messy, $broken]);

        // A parse error must not blame every file in the chunk.
        $this->assertSame([$broken], $unformatted);

        // Pint still formatted the healthy file.
        $this->assertSame("<?php\n\n\$a = 1;\n", file_get_contents($messy));

        unlink($broken);
        unlink($messy);
    }

    #[Test]
    public function it_blames_no_file_when_pint_itself_crashes(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pint').'.php';
        file_put_contents($file, "<?php\n\$a=1;\n");

        $fakePint = tempnam(sys_get_temp_dir(), 'pint').'.php';
        file_put_contents($fakePint, "<?php\nfwrite(STDERR, 'phar error: Cannot open temporary file');\nexit(1);\n");

        $formatter = new class($fakePint) extends PintFormatter
        {
            public function __construct(private string $binary) {}

            public function pintBinary(): string
            {
                return $this->binary;
            }
        };

        // A broken binary says nothing about the files, so none are reported.
        $this->assertSame([], $formatter->format([$file]));
        $this->assertSame("<?php\n\$a=1;\n", file_get_contents($file));

        unlink($file);
        unlink($fakePint);
    }

    #[Test]
    public function it_resolves_a_pint_binary(): void
    {
        $this->requirePint();

        $binary = (new PintFormatter)->pintBinary();

        // The package repo itself ships Pint in vendor/bin.
        $this->assertIsString($binary);
        $this->assertFileExists($binary);
    }

    private function requirePint(): void
    {
        if ((new PintFormatter)->pintBinary() === null) {
            $this->markTestSkipped('Pint binary not available; install laravel/pint to run this test.');
        }
    }

    /**
     * Pint is a phar; PHP decompresses entries into sys_temp_dir. An unwritable
     * temp directory makes the phar fail before Pint runs at all, so the child
     * process is always pointed at a directory we know is writable.
     */
    #[Test]
    public function it_points_the_pint_process_at_a_writable_temp_directory(): void
    {
        $formatter = new class extends PintFormatter
        {
            /**
             * @param  array<int, string>  $chunk
             * @return array<int, string>
             */
            public function commandFor(string $pint, array $chunk): array
            {
                $method = new \ReflectionMethod(PintFormatter::class, 'command');
                $method->setAccessible(true);

                /** @var array<int, string> $command */
                $command = $method->invoke($this, $pint, $chunk);

                return $command;
            }

            /** @return array<int, string> */
            public function tempDirFor(): array
            {
                $method = new \ReflectionMethod(PintFormatter::class, 'temporaryDirectory');
                $method->setAccessible(true);

                /** @var array<int, string> $dirs */
                $dirs = [$method->invoke($this)];

                return $dirs;
            }
        };

        $command = $formatter->commandFor('/path/to/pint', ['/tmp/a.php']);

        $this->assertContains('-d', $command);

        $tempDir = $formatter->tempDirFor()[0];
        $this->assertDirectoryExists($tempDir);
        $this->assertDirectoryIsWritable($tempDir);
        $this->assertContains('sys_temp_dir='.$tempDir, $command);
    }
}
