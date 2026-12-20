<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Services;

use Clesson\Silverstripe\DataRetention\Constants\RunStatus;
use Clesson\Silverstripe\DataRetention\Models\RetentionLog;
use Clesson\Silverstripe\DataRetention\Values\RetentionJob;
use Psr\Log\LoggerInterface;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use Throwable;

/**
 * Deletes the due records of all jobs and logs how many there were.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Services
 */
class RetentionRunner
{
    use Configurable;
    use Injectable;

    /**
     * Records loaded at once.
     *
     * @config
     */
    private static int $batch_size = 100;

    /**
     * Seconds after which a run stops and leaves the rest to the next one. Keep it below the timeout of the scheduler.
     *
     * @config
     */
    private static int $max_seconds = 240;

    /**
     * Errors in a row after which a job gives up.
     *
     * @config
     */
    private static int $max_errors = 10;

    /**
     * Due records a rule may have in addition to the approved number before it pauses itself.
     *
     * @config
     */
    private static int $alert_threshold = 500;

    /**
     * Months after which log entries are deleted, 0 keeps them.
     *
     * @config
     */
    private static int $log_retention_months = 36;

    /** Moment (microtime) at which the run has to stop. */
    private float $deadline = 0.0;

    /**
     * Handles all jobs and returns one log entry each, or null when another run is active.
     *
     * @return RetentionLog[]|null
     */
    public function run(): ?array
    {
        $lock = RunLock::acquire();
        if ($lock === null) {
            return null;
        }
        $this->deadline = microtime(true) + (int) static::config()->get('max_seconds');
        try {
            RetentionLog::closeAborted();
            $logs = RecordEraser::singleton()->withAllRecords(
                fn (): array => array_map($this->runJob(...), RetentionRecords::singleton()->getJobs())
            );
            RetentionLog::deleteExpired((int) static::config()->get('log_retention_months'));

            return $logs;
        } finally {
            $lock->release();
        }
    }

    /** Checks and deletes the records of one job. */
    private function runJob(RetentionJob $job): RetentionLog
    {
        $log = RetentionLog::start($job);
        try {
            $this->processJob($job, $log);
        } catch (Throwable $error) {
            // One broken job must not keep the others from running.
            $this->logError($job, $error);
            $log->FailedCount++;
            $log->Status = RunStatus::FAILED;
        }
        $log->FinishedAt = DBDatetime::now()->getValue();
        $log->write();

        return $log;
    }

    /** Decides whether the job may run, and deletes its due records. */
    private function processJob(RetentionJob $job, RetentionLog $log): void
    {
        $problem = RetentionRecords::singleton()->getProblem($job);
        if ($problem !== null || ($job->rule && !$job->rule->isApproved())) {
            $log->Status = RunStatus::INVALID;
            $job->rule?->pause();

            return;
        }
        $due = RetentionRecords::singleton()->getDue($job);
        $log->DueCount = $due->count();
        $threshold = (int) static::config()->get('alert_threshold');
        if ($job->rule && $log->DueCount > $job->rule->ApprovedCount + $threshold) {
            $log->Status = RunStatus::PAUSED;
            $log->RemainingCount = $log->DueCount;
            $job->rule->pause();

            return;
        }
        $this->deleteRecords($job, $due, $log);
        $log->RemainingCount = $due->count();
        $job->rule?->continueWith($log->RemainingCount);
    }

    /** Goes through the due records in batches until none is left, the time is up or too many errors occur. */
    private function deleteRecords(RetentionJob $job, DataList $due, RetentionLog $log): void
    {
        $errors = 0;
        $lastID = 0;
        while ($ids = $this->getNextIDs($due, $lastID)) {
            foreach ($ids as $lastID) {
                if (microtime(true) >= $this->deadline) {
                    $log->Status = $log->FailedCount ? RunStatus::FAILED : RunStatus::PARTIAL;

                    return;
                }
                $errors = $this->deleteRecord($job, $due, (int) $lastID, $log) ? 0 : $errors + 1;
                if ($errors >= (int) static::config()->get('max_errors')) {
                    break 2;
                }
            }
        }
        $log->Status = $log->FailedCount ? RunStatus::FAILED : RunStatus::COMPLETED;
    }

    /**
     * Returns the next IDs. Skipped records are passed only once, because the ID only goes up.
     *
     * @return int[]
     */
    private function getNextIDs(DataList $due, int $lastID): array
    {
        return $due->filter('ID:GreaterThan', $lastID)
            ->sort('ID')
            ->limit(max(1, (int) static::config()->get('batch_size')))
            ->column('ID');
    }

    /** Deletes one record if it is still due and may be deleted. Returns false after an error. */
    private function deleteRecord(RetentionJob $job, DataList $due, int $id, RetentionLog $log): bool
    {
        try {
            // Read again: the record may have changed since the batch was loaded.
            /** @var DataObject|null $record */
            $record = $due->byID($id);
            if ($record === null) {
                return true;
            }
            if (!RecordEraser::singleton()->canErase($record)) {
                $log->SkippedCount++;

                return true;
            }
            RecordEraser::singleton()->erase($record);
            $log->DeletedCount++;
        } catch (Throwable $error) {
            $this->logError($job, $error, $id);
            $log->FailedCount++;

            return false;
        }

        return true;
    }

    /** Writes the place of an error to the server log. The message may contain contents of the record. */
    private function logError(RetentionJob $job, Throwable $error, ?int $id = null): void
    {
        Injector::inst()->get(LoggerInterface::class)->error(sprintf(
            'Data retention: %s %s could not be deleted (%s in %s:%d).',
            $job->recordClass,
            $id === null ? 'records' : '#' . $id,
            $error::class,
            basename($error->getFile()),
            $error->getLine()
        ));
    }
}
