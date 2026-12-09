<?php

declare(strict_types=1);

namespace EvdigiIna\Generator\Commands;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class PublishStubsCommand extends Command
{
    protected $signature = 'generator:publish-stubs {--force : Overwrite existing published stubs}';

    protected $description = 'Publish generator stubs to resources/stubs/generator for customization';

    public function handle(): int
    {
        $copied = 0;
        $skipped = 0;

        foreach (GeneratorUtils::publishableStubRoots() as $root) {
            $sourceBase = __DIR__.'/../../stubs/'.$root;
            $destinationBase = resource_path('stubs/generator/'.$root);

            if (! File::exists($sourceBase)) {
                continue;
            }

            foreach (File::allFiles($sourceBase) as $file) {
                if ($file->getExtension() !== 'stub') {
                    continue;
                }

                $relative = Str::after(str_replace('\\', '/', $file->getPathname()), str_replace('\\', '/', $sourceBase).'/');
                $destination = $destinationBase.'/'.str_replace('\\', '/', $relative);

                if (File::exists($destination) && ! $this->option('force')) {
                    $skipped++;
                    $this->line("SKIPPED {$destination}");

                    continue;
                }

                File::ensureDirectoryExists(dirname($destination));
                File::copy($file->getPathname(), $destination);
                $copied++;
                $this->line("COPIED {$destination}");
            }
        }

        $this->info("Published {$copied} stub file(s), skipped {$skipped} (use --force to overwrite).");

        return Command::SUCCESS;
    }
}
