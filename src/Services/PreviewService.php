<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Services;

use Clesson\Silverstripe\DataRetention\Values\RetentionJob;
use Clesson\Silverstripe\DataRetention\Values\RetentionPreview;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;

/**
 * Finds out what a job would delete, without deleting anything.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Services
 */
class PreviewService
{
    use Injectable;

    /** Relations every record has for links in its texts. They only hold references, no records of their own. */
    private const array TRACKING_RELATIONS = ['LinkTracking', 'FileTracking'];

    /** Examines a job that has no problem. */
    public function preview(RetentionJob $job): RetentionPreview
    {
        return RecordEraser::singleton()->withAllRecords(function () use ($job): RetentionPreview {
            $due = RetentionRecords::singleton()->getDue($job);

            return new RetentionPreview(
                $job->period->getCutoff(),
                RetentionRecords::singleton()->getCovered($job)->count(),
                $due->count(),
                $this->getEdgeDate($due, $job->dateField, 'ASC'),
                $this->getEdgeDate($due, $job->dateField, 'DESC'),
                $this->getKeptRelations($job->recordClass)
            );
        });
    }

    /** Returns the first or last date of the records. */
    private function getEdgeDate(DataList $records, string $field, string $direction): ?string
    {
        $value = $records->sort([$field => $direction])->first()?->relField($field);

        return $value === null ? null : substr((string) $value, 0, 10);
    }

    /**
     * Returns the relations whose records the model does not delete, e.g. comments or attachments.
     *
     * @return string[]
     */
    private function getKeptRelations(string $class): array
    {
        $record = DataObject::singleton($class);
        $relations = array_merge(array_keys($record->hasMany()), array_keys($record->manyMany()));
        $kept = array_diff($relations, (array) $record->config()->get('cascade_deletes'), self::TRACKING_RELATIONS);

        return array_values(array_map($record->fieldLabel(...), $kept));
    }
}
