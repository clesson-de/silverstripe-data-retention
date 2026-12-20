<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use Clesson\Silverstripe\DataRetention\Tasks\DataRetentionRunTask;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Note;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Core\Kernel;
use SilverStripe\PolyExecution\PolyOutput;
use SilverStripe\Security\Security;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputDefinition;
use Symfony\Component\Console\Output\BufferedOutput;

/** Checks the task as the command line and the scheduler call it. */
class DataRetentionRunTaskTest extends RetentionTestCase
{
    /** @return array{int, string} */
    private function runTask(array $arguments = [], bool $knowsOptions = true): array
    {
        $task = DataRetentionRunTask::create();
        $buffer = new BufferedOutput();
        $input = new ArrayInput($arguments, new InputDefinition($knowsOptions ? $task->getOptions() : []));
        $exit = $task->run($input, new PolyOutput(PolyOutput::FORMAT_ANSI, wrappedOutput: $buffer));

        return [$exit, $buffer->fetch()];
    }

    protected function setUp(): void
    {
        parent::setUp();
        DataRetentionRunTask::config()->set('cli_user_email', Security::getCurrentUser()->Email);
        $this->createNote('2020-01-01', 'Secret title');
    }

    public function testDryRunDeletesNothing(): void
    {
        $this->createRule([], false);
        [$exit, $output] = $this->runTask(['--dry-run' => true]);
        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('1 of 1 records are due', $output);
        $this->assertSame(1, Note::get()->count());
    }

    public function testRunsWithTheInputOfTheScheduler(): void
    {
        $this->createRule();
        [$exit, $output] = $this->runTask([], false);
        $this->assertSame(Command::SUCCESS, $exit);
        $this->assertStringContainsString('1 deleted', $output);
        $this->assertStringNotContainsString('Secret', $output);
        $this->assertSame(0, Note::get()->count());
    }

    public function testFailsWithoutMember(): void
    {
        $this->createRule();
        foreach (['', 'nobody@example.com'] as $email) {
            DataRetentionRunTask::config()->set('cli_user_email', $email);
            $this->assertSame(Command::FAILURE, $this->runTask()[0]);
        }
        $this->assertSame(1, Note::get()->count());
    }

    public function testFailsWhenARecordCannotBeDeleted(): void
    {
        $this->createNote('2020-01-01', Note::BROKEN);
        $this->createRule();
        $this->assertSame(Command::FAILURE, $this->runTask()[0]);
    }

    public function testCannotBeStartedInTheBrowserOfALiveWebsite(): void
    {
        $kernel = Injector::inst()->get(Kernel::class);
        $kernel->setEnvironment(Kernel::LIVE);
        $this->assertFalse(DataRetentionRunTask::canRunInBrowser());
    }
}
