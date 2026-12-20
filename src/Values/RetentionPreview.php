<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Values;

/**
 * Result of a test run, which deletes nothing.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Values
 */
final readonly class RetentionPreview
{
    /**
     * @param string $cutoff Records before this day are due (Y-m-d).
     * @param int $covered Number of records the job covers.
     * @param int $due Number of records a run would delete.
     * @param string|null $oldest Earliest date of the due records.
     * @param string|null $newest Latest date of the due records.
     * @param string[] $keptRelations Labels of linked records that would stay.
     */
    public function __construct(
        public string $cutoff,
        public int $covered,
        public int $due,
        public ?string $oldest,
        public ?string $newest,
        public array $keptRelations,
    ) {
    }
}
