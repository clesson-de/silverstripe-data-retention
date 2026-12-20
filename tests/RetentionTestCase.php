<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Comment;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Note;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Part;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Project;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\SpecialNote;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\VersionedNote;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\FieldType\DBDatetime;

/**
 * Shared fixtures. Today is always 2026-12-20.
 */
abstract class RetentionTestCase extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [
        Comment::class, Note::class, Part::class, Project::class, SpecialNote::class, VersionedNote::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        DBDatetime::set_mock_now('2026-12-20 03:30:00');
        $this->logInWithPermission('ADMIN');
        $this->release(Note::class, ['date_fields' => ['ClosedAt', 'ClosedOn', 'Project.EndDate']]);
    }

    protected function release(string $class, array $settings): void
    {
        Config::modify()->merge(RetentionRegistry::class, 'classes', [$class => $settings]);
    }

    protected function createNote(?string $closedAt, string $title = '', string $class = Note::class): Note
    {
        $note = $class::create(['Title' => $title, 'ClosedAt' => $closedAt]);
        $note->write();

        return $note;
    }

    protected function createRule(array $values = [], bool $active = true): RetentionRule
    {
        $rule = RetentionRule::create(['RecordClass' => Note::class, 'DateField' => 'ClosedAt'] + $values);
        $rule->update($values);
        $rule->write();
        if ($active) {
            $this->assertNotNull($rule->test());
            $rule->Active = true;
            $rule->write();
        }

        return $rule;
    }
}
