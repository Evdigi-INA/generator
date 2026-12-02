<?php

namespace Tests;

use EvdigiIna\Generator\Commands\PublishAllFiles;
use EvdigiIna\Generator\Commands\PublishApiCommand;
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
}
