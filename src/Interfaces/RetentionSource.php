<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Interfaces;

use Clesson\Silverstripe\DataRetention\Values\RetentionJob;
use SilverStripe\ORM\DataList;

/**
 * Supplies retention periods that are kept elsewhere than in the rules of the CMS, e.g. on a form.
 *
 * Sources are registered in RetentionRecords.sources.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Interfaces
 */
interface RetentionSource
{
    /**
     * Returns the jobs of this source.
     *
     * @return RetentionJob[]
     */
    public function getJobs(): array;

    /** Removes the records that have their own period in this source from the list of a general rule. */
    public function excludeOwnRecords(DataList $records): DataList;
}
