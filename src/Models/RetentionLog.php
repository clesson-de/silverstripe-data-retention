<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Models;

use Clesson\Silverstripe\DataRetention\Constants\RunStatus;
use Clesson\Silverstripe\DataRetention\Helpers\CommonLabels;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use Clesson\Silverstripe\DataRetention\Values\RetentionJob;
use Clesson\Silverstripe\DataRetention\Values\RetentionPeriod;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Permission;

/**
 * Result of a run for one rule or form. Contains numbers only, no contents of the deleted records.
 *
 * @property string $RecordClass
 * @property string $DateField
 * @property string $Scope
 * @property int $PeriodValue
 * @property string $PeriodUnit
 * @property string $PeriodStart
 * @property string $CutoffDate
 * @property string $Status
 * @property string $StartedAt
 * @property string $FinishedAt
 * @property int $DueCount
 * @property int $DeletedCount
 * @property int $SkippedCount
 * @property int $FailedCount
 * @property int $RemainingCount
 * @property-read string $Title
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Models
 */
class RetentionLog extends DataObject
{
    private static string $table_name = 'DataRetention_Log';

    private static string $default_sort = 'ID DESC';

    private static string $general_search_field = 'Scope';

    private static array $db = [
        'RecordClass' => 'Varchar(190)',
        'DateField' => 'Varchar(100)',
        'Scope' => 'Varchar(255)',
        'PeriodValue' => 'Int',
        'PeriodUnit' => 'Varchar(10)',
        'PeriodStart' => 'Varchar(10)',
        'CutoffDate' => 'Date',
        'Status' => 'Varchar(20)',
        'StartedAt' => 'Datetime',
        'FinishedAt' => 'Datetime',
        'DueCount' => 'Int',
        'DeletedCount' => 'Int',
        'SkippedCount' => 'Int',
        'FailedCount' => 'Int',
        'RemainingCount' => 'Int',
    ];

    private static array $indexes = [
        'StartedAt' => true,
        'Status' => true,
    ];

    /** Returns the translated labels of all fields. */
    public function fieldLabels($includerelations = true): array
    {
        return array_merge(parent::fieldLabels($includerelations), CommonLabels::all(), [
            'Title' => _t(__CLASS__ . '.TITLE', 'Records'),
            'RecordClass' => _t(__CLASS__ . '.RECORD_CLASS', 'Class'),
            'DateField' => _t(__CLASS__ . '.DATE_FIELD', 'Date field'),
            'Scope' => _t(__CLASS__ . '.SCOPE', 'Form'),
            'PeriodValue' => _t(__CLASS__ . '.PERIOD_VALUE', 'Retention period'),
            'PeriodUnit' => _t(__CLASS__ . '.PERIOD_UNIT', 'Unit'),
            'PeriodStart' => _t(__CLASS__ . '.PERIOD_START', 'Beginning of the period'),
            'CutoffDate' => _t(__CLASS__ . '.CUTOFF_DATE', 'Due before'),
            'Status' => _t(__CLASS__ . '.STATUS', 'Result'),
            'StartedAt' => _t(__CLASS__ . '.STARTED_AT', 'Started'),
            'FinishedAt' => _t(__CLASS__ . '.FINISHED_AT', 'Finished'),
            'DueCount' => _t(__CLASS__ . '.DUE_COUNT', 'Due'),
            'DeletedCount' => _t(__CLASS__ . '.DELETED_COUNT', 'Deleted'),
            'SkippedCount' => _t(__CLASS__ . '.SKIPPED_COUNT', 'Skipped'),
            'FailedCount' => _t(__CLASS__ . '.FAILED_COUNT', 'Failed'),
            'RemainingCount' => _t(__CLASS__ . '.REMAINING_COUNT', 'Remaining'),
        ]);
    }

    /** Creates the entry of a job that begins now. */
    public static function start(RetentionJob $job): static
    {
        $log = static::create();
        $log->update([
            'RecordClass' => $job->recordClass,
            'DateField' => $job->dateField,
            'Scope' => mb_substr($job->scope, 0, 255),
            'PeriodValue' => $job->period->value,
            'PeriodUnit' => $job->period->unit,
            'PeriodStart' => $job->period->start,
            'CutoffDate' => $job->period->isValid() ? $job->period->getCutoff() : null,
            'Status' => RunStatus::RUNNING,
            'StartedAt' => DBDatetime::now()->getValue(),
        ]);
        $log->write();

        return $log;
    }

    /** Marks entries of runs that ended without a result. Call it only while holding the lock. */
    public static function closeAborted(): void
    {
        foreach (static::get()->filter('Status', RunStatus::RUNNING) as $log) {
            $log->Status = RunStatus::ABORTED;
            $log->write();
        }
    }

    /** Deletes entries that are older than the given number of months. 0 keeps them. */
    public static function deleteExpired(int $months): void
    {
        if ($months > 0) {
            static::get()->filter('StartedAt:LessThan', (new RetentionPeriod($months))->getCutoff())->removeAll();
        }
    }

    /** Shows all values read-only. */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->removeByName(array_keys(static::config()->get('db')));
        $values = [
            'Title' => $this->getTitle(),
            'PeriodValue' => $this->getPeriod()->getDescription(),
            'Status' => RunStatus::label($this->Status),
        ];
        foreach (['StartedAt', 'FinishedAt', 'CutoffDate'] as $name) {
            $values[$name] = $this->dbObject($name)->Nice();
        }
        foreach (['DueCount', 'DeletedCount', 'SkippedCount', 'FailedCount', 'RemainingCount'] as $name) {
            $values[$name] = (int) $this->getField($name);
        }
        foreach ($values as $name => $value) {
            $fields->addFieldToTab('Root.Main', ReadonlyField::create('Log' . $name, $this->fieldLabel($name), $value));
        }

        return $fields;
    }

    /** Returns the period that was used. */
    public function getPeriod(): RetentionPeriod
    {
        return new RetentionPeriod((int) $this->PeriodValue, (string) $this->PeriodUnit, (string) $this->PeriodStart);
    }

    /** Returns the records and, if there is one, the form. */
    public function getTitle(): string
    {
        $label = RetentionRegistry::singleton()->getTargetLabel((string) $this->RecordClass, (string) $this->DateField);

        return $this->Scope ? $label . ' (' . $this->Scope . ')' : $label;
    }

    /** Returns the numbers in one line for the output of the task. */
    public function getSummary(): string
    {
        return _t(
            __CLASS__ . '.SUMMARY',
            '{title}: {status}. {due} due, {deleted} deleted, {skipped} skipped, {failed} failed, {remaining} remaining.',
            [
                'title' => $this->getTitle(),
                'status' => RunStatus::label($this->Status),
                'due' => (int) $this->DueCount,
                'deleted' => (int) $this->DeletedCount,
                'skipped' => (int) $this->SkippedCount,
                'failed' => (int) $this->FailedCount,
                'remaining' => (int) $this->RemainingCount,
            ]
        );
    }

    /** Only administrators may see the log. */
    public function canView($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /** Nobody may change the log. */
    public function canEdit($member = null): bool
    {
        return false;
    }

    /** Only runs create entries. */
    public function canCreate($member = null, $context = []): bool
    {
        return false;
    }

    /** Nobody may delete entries by hand. They expire after the configured time. */
    public function canDelete($member = null): bool
    {
        return false;
    }
}
