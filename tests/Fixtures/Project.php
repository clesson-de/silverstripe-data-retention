<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests\Fixtures;

use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;

/** Record whose date decides about its notes. */
class Project extends DataObject implements TestOnly
{
    private static string $table_name = 'DataRetentionTest_Project';

    private static array $db = ['EndDate' => 'Date'];
}
