<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use Clesson\Silverstripe\DataRetention\Constants\PeriodStart;
use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Comment;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Note;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\VersionedNote;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Security\Member;

/** Checks which rules can be saved and switched on. */
class RetentionRuleTest extends RetentionTestCase
{
    public function testOnlyReleasedTargetsAreOffered(): void
    {
        $this->release(VersionedNote::class, ['date_fields' => ['ClosedAt']]);
        $this->release(Comment::class, ['date_fields' => ['Title', 'Missing', 'Note.Missing', 'Missing.Created']]);
        $targets = array_filter(
            array_keys(RetentionRegistry::singleton()->getTargets()),
            static fn (string $target): bool => str_contains($target, 'Fixtures')
        );
        sort($targets);
        $this->assertSame([Note::class . '|ClosedAt', Note::class . '|ClosedOn', Note::class . '|Project.EndDate'], $targets);
    }

    public function testRefusesClassThatIsNotReleased(): void
    {
        $this->expectException(ValidationException::class);
        $this->createRule(['RecordClass' => Member::class, 'DateField' => 'Created'], false);
    }

    public function testRefusesVersionedClass(): void
    {
        $this->release(VersionedNote::class, ['date_fields' => ['ClosedAt']]);
        $this->expectException(ValidationException::class);
        $this->createRule(['RecordClass' => VersionedNote::class], false);
    }

    public function testRefusesPeriodBelowTheMinimum(): void
    {
        $this->release(Note::class, ['date_fields' => ['ClosedAt'], 'minimum_months' => 12]);
        $this->expectException(ValidationException::class);
        $this->createRule(['PeriodValue' => 11], false);
    }

    public function testRequiresYearEndWhenReleasedThatWay(): void
    {
        $this->release(Note::class, ['require_year_end' => true]);
        $this->assertNotNull($this->createRule(['PeriodStart' => PeriodStart::YEAR_END], false)->ID);
        $this->expectException(ValidationException::class);
        $this->createRule(['DateField' => 'ClosedOn'], false);
    }

    public function testRefusesSecondRuleForTheSameTarget(): void
    {
        $this->createRule([], false);
        $this->expectException(ValidationException::class);
        $this->createRule([], false);
    }

    public function testRefusesToSwitchOnWithoutTestRun(): void
    {
        $rule = $this->createRule([], false);
        $rule->Active = true;
        $this->expectException(ValidationException::class);
        $rule->write();
    }

    public function testRefusesNewRuleThatIsActive(): void
    {
        $this->expectException(ValidationException::class);
        $this->createRule(['Active' => true], false);
    }

    public function testChangedPeriodSwitchesTheRuleOff(): void
    {
        $rule = $this->createRule();
        $rule->PeriodValue = 1;
        $rule->write();
        $this->assertFalse((bool) RetentionRule::get()->byID($rule->ID)->Active);
        $this->assertFalse($rule->isApproved());
    }

    public function testChangedNoteKeepsTheRuleOn(): void
    {
        $rule = $this->createRule();
        $rule->Note = 'Privacy policy';
        $rule->write();
        $this->assertTrue((bool) RetentionRule::get()->byID($rule->ID)->Active);
    }

    public function testRuleCanBeSavedAfterTheDeveloperChangedTheFilter(): void
    {
        $rule = $this->createRule();
        $this->release(Note::class, ['filter' => ['Title' => 'x']]);
        $rule = RetentionRule::get()->byID($rule->ID);
        $rule->Note = 'Privacy policy';
        $rule->write();
        $this->assertFalse((bool) $rule->Active);
    }

    public function testTestRunCountsAndDeletesNothing(): void
    {
        $note = $this->createNote('2026-01-10 10:00:00');
        $this->createNote('2025-03-04 10:00:00');
        $this->createNote('2026-12-01 10:00:00');
        $this->createNote(null);
        Comment::create(['NoteID' => $note->ID])->write();
        $preview = $this->createRule([], false)->test();
        $this->assertSame([2, 4], [$preview->due, $preview->covered]);
        $this->assertSame(['2026-06-20', '2025-03-04', '2026-01-10'], [$preview->cutoff, $preview->oldest, $preview->newest]);
        $this->assertContains('Comments', $preview->keptRelations);
        $this->assertNotContains('Parts', $preview->keptRelations);
        $this->assertSame(4, Note::get()->count());
    }

    public function testOnlyAdministratorsHaveAccess(): void
    {
        $rule = $this->createRule([], false);
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertFalse($rule->canView() || $rule->canEdit() || $rule->canCreate() || $rule->canDelete());
    }
}
