<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Forms;

use Clesson\Silverstripe\DataRetention\Constants\PeriodStart;
use Clesson\Silverstripe\DataRetention\Constants\PeriodUnit;
use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Forms\CheckboxField;
use SilverStripe\Forms\DropdownField;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\FormField;
use SilverStripe\Forms\NumericField;
use SilverStripe\Forms\ReadonlyField;
use SilverStripe\Forms\TextareaField;

/**
 * Fields of a retention rule.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Forms
 */
class RetentionRuleFields
{
    use Injectable;

    /** Replaces the scaffolded fields of a rule. */
    public function replace(FieldList $fields, RetentionRule $rule): void
    {
        $fields->removeByName(array_keys(RetentionRule::config()->get('db')));
        $fields->addFieldsToTab('Root.Main', [
            $this->createTargetField($rule),
            ...$this->createPeriodFields($rule),
            $this->createActiveField($rule),
            TextareaField::create('Note', $rule->fieldLabel('Note'))->setRows(3)->setDescription(_t(
                __CLASS__ . '.NOTE_DESC',
                'For example the section of the privacy policy that names this period.'
            )),
        ]);
        if ($rule->ApprovedAt) {
            $fields->addFieldsToTab('Root.Main', $this->createResultFields($rule), 'Note');
        }
    }

    /** Lets the user choose one of the released dates. */
    private function createTargetField(RetentionRule $rule): DropdownField
    {
        $targets = RetentionRegistry::singleton()->getTargets();
        $current = $rule->getTarget();
        if ($current !== '' && !isset($targets[$current])) {
            $targets[$current] = $rule->RecordClass . ': ' . $rule->DateField;
        }

        /** @var DropdownField $targetField */
        $targetField = DropdownField::create('Target', $rule->fieldLabel('Target'), $targets);

        return $targetField->setHasEmptyDefault(true)->setDescription(_t(
            __CLASS__ . '.TARGET_DESC',
            'Only records that developers have released for automatic deletion are listed. Records without this date are kept.'
        ));
    }

    /**
     * Creates the fields for length and beginning of the period.
     *
     * @return FormField[]
     */
    private function createPeriodFields(RetentionRule $rule): array
    {
        /** @var NumericField $valueField */
        $valueField = NumericField::create('PeriodValue', $rule->fieldLabel('PeriodValue'));
        /** @var DropdownField $unitField */
        $unitField = DropdownField::create('PeriodUnit', $rule->fieldLabel('PeriodUnit'), PeriodUnit::options());
        /** @var DropdownField $startField */
        $startField = DropdownField::create('PeriodStart', $rule->fieldLabel('PeriodStart'), PeriodStart::options());

        return [$valueField, $unitField, $startField];
    }

    /** The rule can only be switched on after a test run. */
    private function createActiveField(RetentionRule $rule): FormField
    {
        /** @var CheckboxField $activeField */
        $activeField = CheckboxField::create('Active', $rule->fieldLabel('Active'));
        if ($rule->isApproved()) {
            return $activeField->setDescription(_t(
                __CLASS__ . '.ACTIVE_DESC',
                'Due records are deleted for good every day. Changing the records or the period switches the rule off.'
            ));
        }

        return $activeField->performReadonlyTransformation()->setDescription(_t(
            __CLASS__ . '.TEST_FIRST',
            'Please save the rule and start a test run first. It deletes nothing.'
        ));
    }

    /**
     * Shows when the rule was tested and how many records were due.
     *
     * @return FormField[]
     */
    private function createResultFields(RetentionRule $rule): array
    {
        $testedField = ReadonlyField::create('TestedAt', $rule->fieldLabel('ApprovedAt'), $rule->dbObject('ApprovedAt')->Nice());
        $countField = ReadonlyField::create('TestedCount', $rule->fieldLabel('ApprovedCount'), (int) $rule->ApprovedCount);

        return [$testedField, $countField];
    }
}
