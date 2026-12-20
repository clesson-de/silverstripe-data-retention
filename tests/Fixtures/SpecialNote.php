<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests\Fixtures;

/** Subclass that is not covered unless it is released as well. */
class SpecialNote extends Note
{
    private static string $table_name = 'DataRetentionTest_SpecialNote';

    private static array $db = ['Extra' => 'Varchar(50)'];
}
