<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Models;

use Clesson\Silverstripe\DataRetention\Constants\PeriodStart;
use Clesson\Silverstripe\DataRetention\Constants\PeriodUnit;
use Clesson\Silverstripe\DataRetention\Forms\RetentionRuleFields;
use Clesson\Silverstripe\DataRetention\Helpers\CommonLabels;
use Clesson\Silverstripe\DataRetention\Services\PreviewService;
use Clesson\Silverstripe\DataRetention\Services\RetentionRecords;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use Clesson\Silverstripe\DataRetention\Values\RetentionJob;
use Clesson\Silverstripe\DataRetention\Values\RetentionPeriod;
use Clesson\Silverstripe\DataRetention\Values\RetentionPreview;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\Security\Permission;

/**
 * Retention period for all records of a released class.
 *
 * A rule can only be switched on after a test run with exactly the same settings.
 *
 * @property string $RecordClass
 * @property string $DateField
 * @property int $PeriodValue
 * @property string $PeriodUnit
 * @property string $PeriodStart
 * @property bool $Active
 * @property string $Note
 * @property int $ApprovedCount Due records at the last test run, later those left over by the last run.
 * @property string $ApprovedAt
 * @property string $ApprovedHash Fingerprint of the tested settings.
 * @property string $PausedAt
 * @property string $Target
 * @property-read string $Title
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Models
 */
class RetentionRule extends DataObject
{
    /** Separates class and date field in the selection. */
    private const string TARGET_SEPARATOR = '|';

    private static string $table_name = 'DataRetention_Rule';

    private static string $default_sort = 'ID ASC';

    private static string $general_search_field = 'Note';

    private static array $db = [
        'RecordClass' => 'Varchar(190)',
        'DateField' => 'Varchar(100)',
        'PeriodValue' => 'Int',
        'PeriodUnit' => 'Varchar(10)',
        'PeriodStart' => 'Varchar(10)',
        'Active' => 'Boolean',
        'Note' => 'Text',
        'ApprovedCount' => 'Int',
        'ApprovedAt' => 'Datetime',
        'ApprovedHash' => 'Varchar(64)',
        'PausedAt' => 'Datetime',
    ];

    private static array $indexes = [
        'RecordClass' => true,
    ];

    /** Returns the translated labels of all fields. */
    public function fieldLabels($includerelations = true): array
    {
        return array_merge(parent::fieldLabels($includerelations), CommonLabels::all(), [
            'Target' => _t(__CLASS__ . '.TARGET', 'Records and date'),
            'RecordClass' => _t(__CLASS__ . '.RECORD_CLASS', 'Records'),
            'DateField' => _t(__CLASS__ . '.DATE_FIELD', 'Date'),
            'PeriodValue' => _t(__CLASS__ . '.PERIOD_VALUE', 'Retention period'),
            'PeriodUnit' => _t(__CLASS__ . '.PERIOD_UNIT', 'Unit'),
            'PeriodStart' => _t(__CLASS__ . '.PERIOD_START', 'The period begins'),
            'Active' => _t(__CLASS__ . '.ACTIVE', 'Active'),
            'Note' => _t(__CLASS__ . '.NOTE', 'Reason'),
            'ApprovedCount' => _t(__CLASS__ . '.APPROVED_COUNT', 'Due records'),
            'ApprovedAt' => _t(__CLASS__ . '.APPROVED_AT', 'Last test run'),
            'ApprovedHash' => _t(__CLASS__ . '.APPROVED_HASH', 'Tested settings'),
            'PausedAt' => _t(__CLASS__ . '.PAUSED_AT', 'Paused'),
        ]);
    }

    /** Suggests six months from the date itself. New rules are switched off. */
    public function populateDefaults(): void
    {
        parent::populateDefaults();
        $this->PeriodValue = 6;
        $this->PeriodUnit = PeriodUnit::MONTHS;
        $this->PeriodStart = PeriodStart::DATE;
    }

    /** Returns the form with the result of the last test run. */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        RetentionRuleFields::create()->replace($fields, $this);

        return $fields;
    }

    /** Checks the released fields, the period and that an active rule was tested. */
    public function validate(): ValidationResult
    {
        $result = parent::validate();
        if (!$this->RecordClass || !$this->DateField) {
            return $result->addError(_t(
                Form::class . '.FIELDISREQUIRED',
                '{name} is required',
                ['name' => $this->fieldLabel('Target')]
            ));
        }
        $same = ['RecordClass' => $this->RecordClass, 'DateField' => $this->DateField];
        if (static::get()->filter($same)->exclude('ID', (int) $this->ID)->exists()) {
            $result->addError(_t(__CLASS__ . '.DUPLICATE', 'There is already a rule for these records and this date.'));
        }
        // A rule that is switched off may be outdated, so that a run can still pause it.
        $problem = $this->Active || $this->hasChangedSettings() ? RetentionRecords::singleton()->getProblem($this->toJob()) : null;
        if ($problem !== null) {
            $result->addError($problem);
        } elseif ($this->Active && !$this->isApproved()) {
            $result->addError(_t(__CLASS__ . '.NOT_TESTED', 'Please start a test run before you switch the rule on.'));
        }

        return $result;
    }

    /** Forgets an earlier pause as soon as the rule is switched on again. */
    protected function onBeforeWrite(): void
    {
        parent::onBeforeWrite();
        if ($this->Active) {
            $this->PausedAt = null;
        }
    }

    /**
     * Switches a rule off before it is validated when its test run no longer applies, so that it can be saved and
     * tested again.
     *
     * @inheritdoc
     */
    public function write($showDebug = false, $forceInsert = false, $forceWrite = false, $writeComponents = false, bool $skipValidation = false): int
    {
        $isOutdated = $this->hasChangedSettings() || !$this->isChanged('Active', self::CHANGE_VALUE);
        if ($this->isInDB() && $isOutdated && !$this->isApproved()) {
            $this->Active = false;
        }

        return (int) parent::write($showDebug, $forceInsert, $forceWrite, $writeComponents, $skipValidation);
    }

    /** Returns the period of the rule. */
    public function getPeriod(): RetentionPeriod
    {
        return new RetentionPeriod((int) $this->PeriodValue, (string) $this->PeriodUnit, (string) $this->PeriodStart);
    }

    /** Returns the rule as a job for a run. */
    public function toJob(): RetentionJob
    {
        return new RetentionJob((string) $this->RecordClass, (string) $this->DateField, $this->getPeriod(), rule: $this);
    }

    /** Whether the last test run used the present settings, including those of the developer. */
    public function isApproved(): bool
    {
        return (string) $this->ApprovedHash !== '' && hash_equals((string) $this->ApprovedHash, $this->getFingerprint());
    }

    /** Counts the due records and remembers the result. Returns null when the settings are invalid. */
    public function test(): ?RetentionPreview
    {
        if (RetentionRecords::singleton()->getProblem($this->toJob()) !== null) {
            return null;
        }
        $preview = PreviewService::singleton()->preview($this->toJob());
        $this->ApprovedCount = $preview->due;
        $this->ApprovedAt = DBDatetime::now()->getValue();
        $this->ApprovedHash = $this->getFingerprint();
        $this->write();

        return $preview;
    }

    /** Switches the rule off until somebody has tested it again. */
    public function pause(): void
    {
        $this->Active = false;
        $this->ApprovedHash = '';
        $this->PausedAt = DBDatetime::now()->getValue();
        $this->write();
    }

    /** Remembers how many records a run has left, so that only new ones count towards the limit. */
    public function continueWith(int $remaining): void
    {
        $this->ApprovedCount = $remaining;
        $this->write();
    }

    /** Returns class and date field as one value for the selection in the CMS. */
    public function getTarget(): string
    {
        return $this->RecordClass ? $this->RecordClass . self::TARGET_SEPARATOR . $this->DateField : '';
    }

    /** Sets class and date field from the selection in the CMS. */
    public function setTarget(?string $value): static
    {
        [$class, $field] = array_pad(explode(self::TARGET_SEPARATOR, (string) $value, 2), 2, '');
        $this->setField('RecordClass', $class);
        $this->setField('DateField', $field);

        return $this;
    }

    /** Returns the records, the date and the period in one line. */
    public function getTitle(): string
    {
        if (!$this->RecordClass) {
            return _t(__CLASS__ . '.NEW_RULE', 'New rule');
        }

        return RetentionRegistry::singleton()->getTargetLabel($this->RecordClass, (string) $this->DateField)
            . ', ' . $this->getPeriod()->getDescription();
    }

    /** Only administrators may see the rules. */
    public function canView($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /** Only administrators may change rules, because they delete data for good. */
    public function canEdit($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /** Only administrators may create rules, because they delete data for good. */
    public function canCreate($member = null, $context = []): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /** Only administrators may delete rules. The log stays. */
    public function canDelete($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /** Whether a field that decides about the deleted records was changed. */
    private function hasChangedSettings(): bool
    {
        $settings = ['RecordClass', 'DateField', 'PeriodValue', 'PeriodUnit', 'PeriodStart'];

        return $this->getChangedFields($settings, self::CHANGE_VALUE) !== [];
    }

    /** Returns a fingerprint of everything that decides about the deleted records. */
    private function getFingerprint(): string
    {
        $settings = RetentionRegistry::singleton()->getSettings((string) $this->RecordClass);

        return hash('sha256', (string) json_encode([
            $this->getTarget(),
            $this->getPeriod(),
            $settings['filter'] ?? [],
            $settings['include_subclasses'] ?? false,
        ]));
    }
}
