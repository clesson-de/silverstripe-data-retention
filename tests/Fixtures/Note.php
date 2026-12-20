<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests\Fixtures;

use RuntimeException;
use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Member;

/** Record to delete, which can refuse or break its own deletion. */
class Note extends DataObject implements TestOnly
{
    public const string LOCKED = 'locked';
    public const string BROKEN = 'broken';
    public const string HELD = 'held';

    private static string $table_name = 'DataRetentionTest_Note';

    private static array $db = ['Title' => 'Varchar(50)', 'ClosedAt' => 'Datetime', 'ClosedOn' => 'Date'];

    private static array $has_one = ['Project' => Project::class];

    private static array $has_many = ['Parts' => Part::class, 'Comments' => Comment::class];

    private static array $cascade_deletes = ['Parts'];

    private static array $extensions = [HoldExtension::class];

    public function canDelete($member = null): bool
    {
        return $this->Title !== self::LOCKED;
    }

    protected function onAfterDelete(): void
    {
        parent::onAfterDelete();
        if ($this->Title === self::BROKEN) {
            throw new RuntimeException('Secret content of the record');
        }
    }
}
