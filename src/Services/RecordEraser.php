<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Services;

use SilverStripe\Core\ClassInfo;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\Queries\SQLDelete;
use SilverStripe\Versioned\Versioned;
use TractorCow\Fluent\State\FluentState;

/**
 * Deletes a record together with everything its model names in cascade_deletes.
 *
 * A plain delete() leaves personal data behind: uploaded files that only exist as a draft or are published,
 * their old versions with the file name, and the rows of the other languages.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Services
 */
class RecordEraser
{
    use Injectable;

    /** Endings of the tables that keep rows of a deleted record: versions and, with Fluent, languages. */
    private const array REMAINING_TABLES = ['_Versions', '_Localised', '_Localised_Live', '_Localised_Versions'];

    /**
     * Runs a callback in draft mode and without a language, so that every record is found and deleted completely.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function withAllRecords(callable $callback): mixed
    {
        $inDraft = static fn (): mixed => Versioned::withVersionedMode(static function () use ($callback): mixed {
            Versioned::set_stage(Versioned::DRAFT);

            return $callback();
        });
        if (!class_exists(FluentState::class)) {
            return $inDraft();
        }

        return FluentState::singleton()->withState(static function (FluentState $state) use ($inDraft): mixed {
            $state->setLocale(null);

            return $inDraft();
        });
    }

    /** Whether the current user and the website allow the deletion. */
    public function canErase(DataObject $record): bool
    {
        $allowed = true;
        $record->extend('updateCanPurge', $allowed);

        return $allowed && $record->canDelete();
    }

    /** Deletes the record and its dependent records, or nothing at all. */
    public function erase(DataObject $record): void
    {
        DB::get_conn()->withTransaction(function () use ($record): void {
            $deleted = [];
            foreach ($record->findCascadeDeletes(true) as $dependent) {
                $deleted[] = [$dependent::class, (int) $dependent->ID];
                $this->archive($dependent);
            }
            $record->delete();
            foreach ($deleted as [$class, $id]) {
                $this->deleteRemainingRows($class, $id);
            }
        });
    }

    /** Removes a versioned record from draft and live, with its file. Other records go with the record they belong to. */
    private function archive(DataObject $record): void
    {
        if ($record->hasExtension(Versioned::class)) {
            $record->hasStages() ? $record->doArchive() : $record->delete();
        }
    }

    /** Deletes the versions and translations that stay behind when a record is deleted. */
    private function deleteRemainingRows(string $class, int $id): void
    {
        foreach (ClassInfo::ancestry($class, true) as $ancestor) {
            $table = DataObject::getSchema()->tableName($ancestor);
            foreach (self::REMAINING_TABLES as $suffix) {
                if (ClassInfo::hasTable($table . $suffix)) {
                    SQLDelete::create('"' . $table . $suffix . '"', ['"RecordID"' => $id])->execute();
                }
            }
        }
    }
}
