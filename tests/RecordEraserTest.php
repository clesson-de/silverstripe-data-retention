<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use Clesson\Silverstripe\DataRetention\Services\RecordEraser;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Note;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\TranslatedNote;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\TranslatedPart;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\TranslatedVersionedPart;
use SilverStripe\ORM\DB;
use TractorCow\Fluent\Model\Locale;
use TractorCow\Fluent\State\FluentState;

/** Checks that versions and translations of dependent records do not stay behind. */
class RecordEraserTest extends RetentionTestCase
{
    protected static $extra_dataobjects = [
        TranslatedNote::class, TranslatedPart::class, TranslatedVersionedPart::class,
    ];

    public static function getExtraDataObjects(): array
    {
        return array_merge(parent::$extra_dataobjects, self::$extra_dataobjects);
    }

    public function testDeletesAllLanguagesAndVersions(): void
    {
        foreach (['en_US', 'de_DE'] as $code) {
            Locale::create(['Locale' => $code, 'Title' => $code, 'IsGlobalDefault' => $code === 'en_US'])->write();
        }
        Locale::clearCached();
        $note = $this->createNote('2020-01-01', '', TranslatedNote::class);
        $kept = $this->createNote('2026-12-01', '', TranslatedNote::class);
        $this->createParts($note);
        $this->createParts($kept);
        $before = $this->countRows();
        $this->assertCount(8, array_filter($before));

        $eraser = RecordEraser::singleton();
        $eraser->withAllRecords(static fn () => $eraser->erase(Note::get()->byID($note->ID)));
        $this->assertSame(array_map(static fn (int $count): int => intdiv($count, 2), $before), $this->countRows());
    }

    private function createParts(Note $note): void
    {
        foreach ([TranslatedPart::class, TranslatedVersionedPart::class] as $class) {
            $id = 0;
            foreach (['en_US', 'de_DE'] as $code) {
                FluentState::singleton()->withState(static function (FluentState $state) use ($class, $code, $note, &$id): void {
                    $state->setLocale($code);
                    $part = $id ? $class::get()->byID($id) : $class::create(['NoteID' => $note->ID]);
                    $part->Title = 'Secret ' . $code;
                    $id = $part->write();
                    if ($part->hasMethod('publishSingle')) {
                        $part->publishSingle();
                    }
                });
            }
        }
    }

    /** @return array<string, int> Number of rows in all tables of the translated records. */
    private function countRows(): array
    {
        $counts = [];
        foreach (DB::table_list() as $table) {
            if (str_starts_with($table, 'DataRetentionTest_Translated')) {
                $counts[$table] = (int) DB::query('SELECT COUNT(*) FROM "' . $table . '"')->value();
            }
        }

        return $counts;
    }
}
