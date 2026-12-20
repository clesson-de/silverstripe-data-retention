<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests\Fixtures;

use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;
use SilverStripe\Versioned\Versioned;

/** Record with versions of its own, which the module refuses. */
class VersionedNote extends DataObject implements TestOnly
{
    private static string $table_name = 'DataRetentionTest_VersionedNote';

    private static array $db = ['ClosedAt' => 'Datetime'];

    private static array $extensions = [Versioned::class];
}
