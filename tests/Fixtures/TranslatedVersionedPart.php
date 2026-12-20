<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests\Fixtures;

use SilverStripe\Dev\TestOnly;
use SilverStripe\ORM\DataObject;
use SilverStripe\Versioned\Versioned;
use TractorCow\Fluent\Extension\FluentVersionedExtension;

/** Translated record that belongs to a note and has versions. */
class TranslatedVersionedPart extends DataObject implements TestOnly
{
    private static string $table_name = 'DataRetentionTest_TranslatedVersionedPart';

    private static array $db = ['Title' => 'Varchar(50)'];

    private static array $has_one = ['Note' => TranslatedNote::class];

    private static array $translate = ['Title'];

    private static array $extensions = [Versioned::class, FluentVersionedExtension::class];
}
