<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use Clesson\Silverstripe\DataRetention\Constants\PeriodStart;
use Clesson\Silverstripe\DataRetention\Constants\PeriodUnit;
use Clesson\Silverstripe\DataRetention\Constants\RunStatus;
use Clesson\Silverstripe\DataRetention\Models\RetentionLog;
use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Services\RetentionHealthCheck;
use Clesson\Silverstripe\DataRetention\Services\RetentionRunner;
use Clesson\Silverstripe\DataRetention\Services\RunLock;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Comment;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Note;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Part;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Project;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\SpecialNote;
use Monolog\Handler\TestHandler;
use Monolog\Logger;
use Psr\Log\LoggerInterface;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\FieldType\DBDatetime;

/** Checks what a run deletes and logs. */
class RetentionRunnerTest extends RetentionTestCase
{
    /** Runs all jobs and returns the only log entry. */
    private function runOnce(): RetentionLog
    {
        $logs = RetentionRunner::create()->run();
        $this->assertCount(1, $logs);

        return RetentionLog::get()->byID($logs[0]->ID);
    }

    private function assertNumbers(array $expected, RetentionLog $log): void
    {
        $this->assertSame($expected, [
            $log->Status, (int) $log->DueCount, (int) $log->DeletedCount, (int) $log->SkippedCount,
            (int) $log->FailedCount, (int) $log->RemainingCount,
        ]);
    }

    public function testDeletesOnlyDueRecords(): void
    {
        $this->createNote('2026-06-19 23:59:59', 'due');
        $this->createNote('2026-06-20 00:00:00', 'first day kept');
        $this->createNote(null, 'without date');
        $this->createRule();
        $this->assertNumbers([RunStatus::COMPLETED, 1, 1, 0, 0, 0], $this->runOnce());
        $this->assertEqualsCanonicalizing(['first day kept', 'without date'], Note::get()->column('Title'));
    }

    public function testDateFieldWithoutTime(): void
    {
        Note::create(['Title' => 'due', 'ClosedOn' => '2026-06-19'])->write();
        Note::create(['Title' => 'kept', 'ClosedOn' => '2026-06-20'])->write();
        $this->createRule(['DateField' => 'ClosedOn']);
        $this->runOnce();
        $this->assertSame(['kept'], Note::get()->column('Title'));
    }

    public function testYearEnd(): void
    {
        $this->createNote('2022-12-31 12:00:00', 'due');
        $this->createNote('2023-01-01 12:00:00', 'kept');
        $this->createRule(
            ['PeriodValue' => 3, 'PeriodUnit' => PeriodUnit::YEARS, 'PeriodStart' => PeriodStart::YEAR_END]
        );
        $this->runOnce();
        $this->assertSame(['kept'], Note::get()->column('Title'));
    }

    public function testDateOfRelatedRecord(): void
    {
        foreach (['2020-01-01' => 'due', '2026-12-01' => 'kept', '' => 'open'] as $date => $title) {
            $project = Project::create(['EndDate' => $date ?: null]);
            $project->write();
            Note::create(['Title' => $title, 'ProjectID' => $project->ID])->write();
        }
        Note::create(['Title' => 'without project'])->write();
        $this->createRule(['DateField' => 'Project.EndDate']);
        $this->runOnce();
        $this->assertEqualsCanonicalizing(['kept', 'open', 'without project'], Note::get()->column('Title'));
        $this->assertSame(3, Project::get()->count());
    }

    public function testFilterAndSubclasses(): void
    {
        $this->release(Note::class, ['filter' => ['Title' => 'done']]);
        $this->createNote('2020-01-01', 'done');
        $this->createNote('2020-01-01', 'open');
        $this->createNote('2020-01-01', 'done', SpecialNote::class);
        $rule = $this->createRule();
        $this->runOnce();
        $this->assertSame([1, 1], [Note::get()->filter('Title', 'open')->count(), SpecialNote::get()->count()]);

        $this->release(Note::class, ['include_subclasses' => true]);
        $rule = RetentionRule::get()->byID($rule->ID);
        $rule->test();
        $rule->Active = true;
        $rule->write();
        $this->runOnce();
        $this->assertSame(0, SpecialNote::get()->count());
    }

    public function testDependentRecords(): void
    {
        $note = $this->createNote('2020-01-01');
        Part::create(['NoteID' => $note->ID])->write();
        Comment::create(['NoteID' => $note->ID])->write();
        $this->createRule();
        $this->runOnce();
        $this->assertSame([0, 0, 1], [Note::get()->count(), Part::get()->count(), Comment::get()->count()]);
    }

    public function testBatches(): void
    {
        RetentionRunner::config()->set('batch_size', 2);
        foreach (range(1, 7) as $number) {
            $this->createNote('2020-01-01', $number === 2 ? Note::LOCKED : 'note');
        }
        $this->createRule();
        $this->assertNumbers([RunStatus::COMPLETED, 7, 6, 1, 0, 1], $this->runOnce());
    }

    public function testSkipsWhatMustNotBeDeleted(): void
    {
        foreach ([Note::LOCKED, Note::HELD, 'note'] as $title) {
            $this->createNote('2020-01-01', $title);
        }
        $this->createRule();
        $this->assertNumbers([RunStatus::COMPLETED, 3, 1, 2, 0, 2], $this->runOnce());
    }

    public function testErrorRollsBackAndRevealsNoContent(): void
    {
        $handler = new TestHandler();
        Injector::inst()->registerService(new Logger('test', [$handler]), LoggerInterface::class);
        $broken = $this->createNote('2020-01-01', Note::BROKEN);
        Part::create(['NoteID' => $broken->ID])->write();
        $this->createNote('2020-01-01', 'note');
        $this->createRule();
        $log = $this->runOnce();
        $this->assertNumbers([RunStatus::FAILED, 2, 1, 0, 1, 1], $log);
        $this->assertSame([Note::BROKEN], Note::get()->column('Title'));
        $this->assertSame(1, Part::get()->count());
        $this->assertCount(1, $handler->getRecords());
        $this->assertStringContainsString('#' . $broken->ID, $handler->getRecords()[0]->message);
        $this->assertStringNotContainsString('Secret', $handler->getRecords()[0]->message . $log->getSummary());
    }

    public function testGivesUpAfterTooManyErrors(): void
    {
        RetentionRunner::config()->set('max_errors', 2);
        foreach (range(1, 5) as $number) {
            $this->createNote('2020-01-01', Note::BROKEN);
        }
        $this->createRule();
        $this->assertNumbers([RunStatus::FAILED, 5, 0, 0, 2, 5], $this->runOnce());
    }

    public function testTimeLimit(): void
    {
        RetentionRunner::config()->set('max_seconds', 0);
        $this->createNote('2020-01-01');
        $this->createRule();
        $this->assertNumbers([RunStatus::PARTIAL, 1, 0, 0, 0, 1], $this->runOnce());
        RetentionRunner::config()->set('max_seconds', 240);
        $this->assertNumbers([RunStatus::COMPLETED, 1, 1, 0, 0, 0], $this->runOnce());
    }

    public function testPausesWhenMoreRecordsAreDueThanApproved(): void
    {
        RetentionRunner::config()->set('alert_threshold', 2);
        $this->createNote('2020-01-01');
        $rule = $this->createRule();
        foreach (range(1, 3) as $number) {
            $this->createNote('2020-01-01');
        }
        $this->assertNumbers([RunStatus::PAUSED, 4, 0, 0, 0, 4], $this->runOnce());
        $rule = RetentionRule::get()->byID($rule->ID);
        $this->assertFalse((bool) $rule->Active);
        $this->assertNotEmpty($rule->PausedAt);
        $this->assertCount(1, RetentionHealthCheck::singleton()->getHints());
        $this->assertSame([], RetentionRunner::create()->run());

        $rule->test();
        $rule->Active = true;
        $rule->write();
        $this->assertNumbers([RunStatus::COMPLETED, 4, 4, 0, 0, 0], $this->runOnce());
        $this->assertSame(0, (int) RetentionRule::get()->byID($rule->ID)->ApprovedCount);
        $this->assertSame([], RetentionHealthCheck::singleton()->getHints());
    }

    public function testPausesWhenTheReleaseIsWithdrawnOrChanged(): void
    {
        $this->createNote('2020-01-01', 'note');
        $rule = $this->createRule();
        $this->release(Note::class, ['filter' => ['Title' => 'note']]);
        $this->assertNumbers([RunStatus::INVALID, 0, 0, 0, 0, 0], $this->runOnce());
        $this->assertSame(1, Note::get()->count());
        $this->assertFalse((bool) RetentionRule::get()->byID($rule->ID)->Active);
    }

    public function testInactiveRuleDeletesNothing(): void
    {
        $this->createNote('2020-01-01');
        $this->createRule([], false);
        $this->assertSame([], RetentionRunner::create()->run());
        $this->assertSame(1, Note::get()->count());
    }

    public function testLogExpiresAndAbortedRunsAreClosed(): void
    {
        $this->createRule();
        $old = $this->runOnce();
        $old->StartedAt = '2023-12-19 03:30:00';
        $old->write();
        $stuck = $this->runOnce();
        $stuck->Status = RunStatus::RUNNING;
        $stuck->write();
        $this->runOnce();
        $this->assertNull(RetentionLog::get()->byID($old->ID));
        $this->assertSame(RunStatus::ABORTED, RetentionLog::get()->byID($stuck->ID)->Status);
        $this->assertFalse($stuck->canEdit() || $stuck->canDelete() || $stuck->canCreate());
    }

    public function testOnlyOneRunAtATime(): void
    {
        $lock = RunLock::acquire();
        $this->assertNull(RetentionRunner::create()->run());
        $lock->release();
        $this->assertSame([], RetentionRunner::create()->run());
    }

    public function testHintWhenNoRunTakesPlace(): void
    {
        $this->createRule();
        $this->assertFalse(RetentionHealthCheck::singleton()->isRunMissing());
        DBDatetime::set_mock_now('2026-12-23 03:30:00');
        $this->assertTrue(RetentionHealthCheck::singleton()->isRunMissing());
        $this->runOnce();
        $this->assertFalse(RetentionHealthCheck::singleton()->isRunMissing());
    }
}
