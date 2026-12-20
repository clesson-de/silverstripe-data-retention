<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests\Fixtures;

/** Note with translated dependent records. */
class TranslatedNote extends Note
{
    private static string $table_name = 'DataRetentionTest_NoteWithTranslations';

    private static array $db = ['Extra' => 'Varchar(50)'];

    private static array $has_many = [
        'TranslatedParts' => TranslatedPart::class,
        'TranslatedVersionedParts' => TranslatedVersionedPart::class,
    ];

    private static array $cascade_deletes = ['TranslatedParts', 'TranslatedVersionedParts'];
}
