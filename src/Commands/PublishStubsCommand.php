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
        $stubFiles = [];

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
                $stubFiles[] = [
                    'source' => $file->getPathname(),
                    'destination' => $destination,
                    'relative' => $relative,
                ];
            }
        }

        $messages = [];

        if ($stubFiles !== []) {
            $bar = $this->output->createProgressBar(max: count($stubFiles));
            $bar->setFormat(format: ' %current%/%max% [%bar%] %percent:3s%% %message%');
            $bar->setMessage(message: 'Publishing stubs...');
            $bar->start();

            foreach ($stubFiles as $stubFile) {
                $bar->setMessage(message: 'Publishing '.$stubFile['relative']);

                if (File::exists($stubFile['destination']) && ! $this->option('force')) {
                    $skipped++;
                    $messages[] = "SKIPPED {$stubFile['destination']}";
                    $bar->advance();

                    continue;
                }

                File::ensureDirectoryExists(dirname($stubFile['destination']));
                File::copy($stubFile['source'], $stubFile['destination']);
                $copied++;
                $messages[] = "COPIED {$stubFile['destination']}";
                $bar->advance();
            }

            $bar->setMessage(message: 'Complete!');
            $bar->finish();
            $this->newLine();

            foreach ($messages as $message) {
                $this->line($message);
            }
        }

        $this->info("Published {$copied} stub file(s), skipped {$skipped} (use --force to overwrite).");

        return Command::SUCCESS;
    }
}
