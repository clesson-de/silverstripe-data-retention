<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Services;

use Clesson\Silverstripe\DataRetention\Interfaces\RetentionSource;
use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Values\RetentionJob;
use Clesson\Silverstripe\DataRetention\Values\RetentionPeriod;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;

/**
 * Finds the jobs of a run and the records that are due for them.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Services
 */
class RetentionRecords
{
    use Configurable;
    use Injectable;

    /**
     * Services with further periods. Each implements RetentionSource.
     *
     * @config
     * @var array<string, string>
     */
    private static array $sources = [];

    /**
     * Returns all jobs: the rules of the CMS and the periods of the sources.
     *
     * @param bool $onlyActive Leave out rules that are switched off.
     * @return RetentionJob[]
     */
    public function getJobs(bool $onlyActive = true): array
    {
        $rules = $onlyActive ? RetentionRule::get()->filter('Active', true) : RetentionRule::get();
        $jobs = [];
        foreach ($rules->sort('ID') as $rule) {
            $jobs[] = $rule->toJob();
        }
        foreach ($this->getSources() as $source) {
            array_push($jobs, ...$source->getJobs());
        }

        return $jobs;
    }

    /** Returns why a job may not run, or null. */
    public function getProblem(RetentionJob $job): ?string
    {
        $registry = RetentionRegistry::singleton();

        return $registry->getTargetProblem($job->recordClass, $job->dateField)
            ?? $registry->getPeriodProblem($job->recordClass, $job->period);
    }

    /** Returns all records the job covers, whether due or not. Call it only for a job without a problem. */
    public function getCovered(RetentionJob $job): DataList
    {
        $registry = RetentionRegistry::singleton();
        $records = DataObject::get($job->recordClass)
            ->filter('ClassName', $registry->getCoveredClasses($job->recordClass));
        $filter = $registry->getSettings($job->recordClass)['filter'] ?? [];
        foreach (array_filter([$filter, $job->filter]) as $conditions) {
            $records = $records->filter($conditions);
        }
        if ($job->rule !== null) {
            foreach ($this->getSources() as $source) {
                $records = $source->excludeOwnRecords($records);
            }
        }

        return $records;
    }

    /** Returns the records whose period has expired. Records without a date are never due. */
    public function getDue(RetentionJob $job): DataList
    {
        // Only the day is compared: it means midnight for MySQL and sorts before any time of that day in SQLite.
        return $this->getCovered($job)->filter($job->dateField . ':LessThan', $job->period->getCutoff());
    }

    /** Returns the period of the active general rule for a class, or null. */
    public function getActivePeriod(string $class): ?RetentionPeriod
    {
        return RetentionRule::get()->filter(['Active' => true, 'RecordClass' => $class])->first()?->getPeriod();
    }

    /**
     * @return RetentionSource[]
     */
    private function getSources(): array
    {
        return array_map(
            static fn (string $service): RetentionSource => Injector::inst()->get($service),
            array_values(array_filter(static::config()->get('sources')))
        );
    }
}
