<?php

namespace Tests;

use EvdigiIna\Generator\Commands\PublishAllFiles;
use EvdigiIna\Generator\Commands\PublishApiCommand;
use EvdigiIna\Generator\Commands\PublishImageServiceV2Command;
use EvdigiIna\Generator\Commands\PublishUtilsCommand;
use Illuminate\Console\Command;
use Illuminate\Console\OutputStyle;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

class PublishCommandTest extends TestCase
{
    #[Test]
    public function it_reports_a_failed_vendor_publish(): void
    {
        Artisan::command('test:publish-ok', fn () => Command::SUCCESS);
        Artisan::command('test:publish-fail', fn () => Command::FAILURE);

        $this->assertSame(
            Command::SUCCESS,
            $this->runPublish(new PublishAllFiles, ['test:publish-ok'])
        );

        $this->assertSame(
            Command::FAILURE,
            $this->runPublish(new PublishAllFiles, ['test:publish-ok', 'test:publish-fail'])
        );

        $this->assertSame(
            Command::FAILURE,
            $this->runPublish(new PublishApiCommand, ['test:publish-fail'])
        );
    }

    #[Test]
    public function it_reports_a_failed_vendor_publish_from_the_single_tag_commands(): void
    {
        Artisan::command('test:publish-ok', fn () => Command::SUCCESS);
        Artisan::command('test:publish-fail', fn () => Command::FAILURE);

        foreach ([new PublishImageServiceV2Command, new PublishUtilsCommand] as $command) {
            $this->assertSame(Command::SUCCESS, $this->runSinglePublish($command, 'test:publish-ok'));
            $this->assertSame(Command::FAILURE, $this->runSinglePublish($command, 'test:publish-fail'));
        }
    }

    /**
     * @param  array<int, string>  $commands
     */
    private function runPublish(Command $command, array $commands): int
    {
        $command->setOutput(new OutputStyle(new ArrayInput([]), new NullOutput));

        $reflection = new \ReflectionMethod($command, 'executeWithProgress');
        $reflection->setAccessible(true);

        return $reflection->invoke($command, $commands);
    }

    private function runSinglePublish(Command $command, string $vendorCommand): int
    {
        $command->setOutput(new OutputStyle(new ArrayInput([]), new NullOutput));

        $reflection = new \ReflectionMethod($command, 'executeWithProgress');
        $reflection->setAccessible(true);

        return $reflection->invoke($command, $vendorCommand, 'Publishing');
    }
}
