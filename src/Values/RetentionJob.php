<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Values;

use Clesson\Silverstripe\DataRetention\Models\RetentionRule;

/**
 * One set of records that a run deletes after the same period.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Values
 */
final readonly class RetentionJob
{
    /**
     * @param string $recordClass Released class of the records.
     * @param string $dateField Released date field, may be on a has_one relation ("Project.EndDate").
     * @param RetentionPeriod $period How long records are kept.
     * @param string $scope Readable name of what the job covers when it is less than the whole class, e.g. a form.
     * @param array<string, mixed> $filter Further conditions of the job.
     * @param RetentionRule|null $rule The rule of the CMS, null for settings that are kept elsewhere.
     */
    public function __construct(
        public string $recordClass,
        public string $dateField,
        public RetentionPeriod $period,
        public string $scope = '',
        public array $filter = [],
        public ?RetentionRule $rule = null,
    ) {
    }
}
