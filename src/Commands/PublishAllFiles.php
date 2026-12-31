<?php

namespace EvdigiIna\Generator\Commands;

use EvdigiIna\Generator\Generators\GeneratorUtils;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;

class PublishAllFiles extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'generator:install {type}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Publish all required files for the generator package';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $type = $this->argument(key: 'type');

        if (! in_array(needle: $type, haystack: ['full', 'simple'])) {
            $this->error(string: "Invalid type. Use 'full' for the complete version or 'simple' for basic functionality.");

            return Command::FAILURE;
        }

        if ($type === 'full') {
            return $this->handleFullInstallation();
        }

        return $this->handleSimpleInstallation();
    }

    /**
     * Handle full version installation.
     */
    protected function handleFullInstallation(): int
    {
        if (! $this->verifyPackageRequirements()) {
            return Command::FAILURE;
        }

        $runCount = $this->getRunCount(type: 'full_version_publish_count');

        if ($runCount >= 1) {
            if (! $this->confirm(question: 'The full version is already installed. Continue anyway?')) {
                return Command::SUCCESS;
            }

            if (
                ! $this->confirm(question: sprintf(
                    'You have run this command %d time(s). Reinstall anyway?',
                    $runCount
                ))
            ) {
                return Command::SUCCESS;
            }
        }

        if (! $this->confirm(question: 'This will publish all files and may overwrite existing ones. Continue?')) {
            return Command::SUCCESS;
        }

        if ($this->executeFullInstallation() === Command::FAILURE) {
            return Command::FAILURE;
        }

        $this->incrementRunCount(type: 'full_version_publish_count');

        return Command::SUCCESS;
    }

    /**
     * Handle simple version installation.
     */
    protected function handleSimpleInstallation(): int
    {
        $runCount = $this->getRunCount(type: 'simple_version_publish_count');
        $fullRunCount = $this->getRunCount(type: 'full_version_publish_count');

        if ($fullRunCount >= 1) {
            $this->info(string: 'The full version includes every simple version feature. No additional installation needed.');

            return Command::SUCCESS;
        }

        if ($runCount >= 1) {
            $this->info(string: sprintf(
                'The simple version was already installed %d time(s). No changes made.',
                $runCount
            ));

            return Command::SUCCESS;
        }

        $this->info(string: 'Installing simple version files...');

        $failed = $this->executeWithProgress(commands: [
            'vendor:publish --tag=generator-simple-config',
            'vendor:publish --tag=generator-simple-provider',
            'vendor:publish --provider="Intervention\Image\Laravel\ServiceProvider"',
            'vendor:publish --tag=datatables',
            'vendor:publish --tag=generator-utils',
            'vendor:publish --tag=generator-bootstrap-app-simple',
        ]);

        if ($failed === Command::FAILURE) {
            return Command::FAILURE;
        }

        $this->incrementRunCount(type: 'simple_version_publish_count');

        $this->info(string: 'Simple version installed.');

        return Command::SUCCESS;
    }

    /**
     * Verify required packages are installed.
     */
    protected function verifyPackageRequirements(): bool
    {
        $composerPath = base_path(path: 'composer.json');
        $composer = [];

        if (is_file($composerPath)) {
            $contents = file_get_contents(filename: $composerPath);
            $decoded = is_string($contents) ? json_decode(json: $contents, associative: true) : null;
            $composer = is_array($decoded) ? $decoded : [];
        }

        $declared = array_merge(
            is_array($composer['require'] ?? null) ? $composer['require'] : [],
            is_array($composer['require-dev'] ?? null) ? $composer['require-dev'] : [],
        );

        $missing = [];

        foreach (['laravel/fortify', 'spatie/laravel-permission'] as $package) {
            if (! array_key_exists($package, $declared)) {
                $missing[] = $package;
            }
        }

        if (! empty($missing)) {
            $this->error(string: 'Required packages missing:');
            $this->error(string: implode(', ', $missing));
            $this->line(string: 'Install them with:');
            $this->line(string: 'composer require '.implode(' ', $missing));

            return false;
        }

        return true;
    }

    /**
     * Execute commands with progress feedback.
     *
     * @param  array<int, string>  $commands
     */
    protected function executeWithProgress(array $commands): int
    {
        $bar = $this->output->createProgressBar(max: count(value: $commands));
        $bar->setFormat(format: ' %current%/%max% [%bar%] %percent:3s%% %message%');
        $bar->setMessage(message: 'Starting...');
        $bar->start();

        $failures = [];

        foreach ($commands as $command) {
            $bar->setMessage(message: "Running: {$command}");
            $exitCode = Artisan::call(command: $command);

            if ($exitCode !== Command::SUCCESS) {
                $failures[$command] = $exitCode;
            }

            $bar->advance();
            usleep(microseconds: 200000); // 0.2s delay for smoother progress
        }

        $bar->setMessage(message: 'Done');
        $bar->finish();
        $this->newLine();

        foreach ($failures as $command => $exitCode) {
            $this->error(string: "Publishing failed: {$command} (exit code {$exitCode})");
        }

        return $failures === [] ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * Get the run count for a specific type.
     */
    protected function getRunCount(string $type): int
    {
        $counts = $this->getRunCounts();

        return $counts[$type] ?? 0;
    }

    /**
     * Increment the run count for a specific type.
     */
    protected function incrementRunCount(string $type): void
    {
        $counts = $this->getRunCounts();
        $counts[$type] = ($counts[$type] ?? 0) + 1;
        $this->saveRunCounts(counts: $counts);
    }

    /**
     * Get all run counts from storage.
     *
     * @return array<string, int>
     */
    protected function getRunCounts(): array
    {
        $file = storage_path(path: 'generator.cache');

        if (! file_exists(filename: $file)) {
            return [
                'simple_version_publish_count' => 0,
                'full_version_publish_count' => 0,
            ];
        }

        $contents = file_get_contents(filename: $file);

        return json_decode(json: $contents === false ? '' : $contents, associative: true) ?? [];
    }

    /**
     * Save run counts to storage.
     *
     * @param  array<string, int>  $counts
     */
    protected function saveRunCounts(array $counts): void
    {
        file_put_contents(
            filename: storage_path(path: 'generator.cache'),
            data: json_encode(value: $counts)
        );
    }

    /**
     * Execute full version installation.
     */
    protected function executeFullInstallation(): int
    {
        $this->info(string: 'Installing full version files...');

        $commands = [
            'vendor:publish --tag=generator-views --force',
            'vendor:publish --tag=generator-full-config --force',
            'vendor:publish --tag=generator-controller --force',
            'vendor:publish --tag=generator-request-user --force',
            'vendor:publish --tag=generator-request-role --force',
            'vendor:publish --tag=generator-request-auth --force',
            'vendor:publish --tag=generator-action --force',
            'vendor:publish --tag=generator-full-provider --force',
            'vendor:publish --tag=generator-migration --force',
            'vendor:publish --tag=generator-seeder --force',
            'vendor:publish --tag=generator-model --force',
            'vendor:publish --tag=generator-assets --force',
            'vendor:publish --tag=generator-utils --force',
            'vendor:publish --tag=datatables --force',
            'vendor:publish --tag=generator-bootstrap-app-full --force',
            'vendor:publish --provider="Intervention\Image\Laravel\ServiceProvider" --force',
        ];

        if ($this->executeWithProgress(commands: $commands) === Command::FAILURE) {
            return Command::FAILURE;
        }

        // Re-running the command must not register the same routes twice.
        $routeFile = base_path(path: 'routes/web.php');
        $template = GeneratorUtils::getStub(path: 'route');

        if (! str_contains((string) file_get_contents($routeFile), "Route::resource('users'")) {
            File::append(path: $routeFile, data: $template);
        }

        $this->info(string: 'Full version installed.');

        return Command::SUCCESS;
    }
}
