<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests\Fixtures;

use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;

/** Record that belongs to a note. */
class Comment extends DataObject implements TestOnly
{
    private static string $table_name = 'DataRetentionTest_Comment';

    private static array $db = ['Title' => 'Varchar(50)'];

    private static array $has_one = ['Note' => Note::class];
}
