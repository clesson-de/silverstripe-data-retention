<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Extensions;

use Clesson\Silverstripe\DataRetention\Services\RetentionRecords;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use Clesson\Silverstripe\DataRetention\Values\RetentionPeriod;
use SilverStripe\Core\Extension;
use SilverStripe\Core\Validation\ValidationResult;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\NumericField;
use SilverStripe\ORM\DataObject;
use SilverStripe\UserForms\Model\Submission\SubmittedForm;

/**
 * Lets editors decide on a form how long its submissions are kept.
 *
 * Everybody who may edit and publish the form may set the period. It takes effect when the form is published.
 *
 * @property int $DataRetentionMonths Months, 0 uses the general rule.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Extensions
 *
 * @extends Extension<DataObject>
 */
class UserFormRetentionExtension extends Extension
{
    private static array $db = [
        'DataRetentionMonths' => 'Int',
    ];

    /** Adds the translated label. */
    protected function updateFieldLabels(array &$labels): void
    {
        $labels['DataRetentionMonths'] = _t(__CLASS__ . '.MONTHS', 'Delete submissions after (months)');
    }

    /** Places the period next to the option that saves submissions on the server. */
    protected function updateCMSFields(FieldList $fields): void
    {
        $fields->removeByName('DataRetentionMonths');
        $label = $this->getOwner()->fieldLabel('DataRetentionMonths');
        /** @var NumericField $monthsField */
        $monthsField = NumericField::create('DataRetentionMonths', $label);
        $monthsField->setDescription($this->getDescription());
        if (!$fields->insertAfter('DisableSaveSubmissions', $monthsField)) {
            $fields->addFieldToTab('Root.FormOptions', $monthsField);
        }
    }

    /** Refuses periods below the minimum of the website. */
    protected function updateValidate(ValidationResult $result): void
    {
        $months = (int) $this->getOwner()->DataRetentionMonths;
        if ($months === 0) {
            return;
        }
        $problem = RetentionRegistry::singleton()->getPeriodProblem(SubmittedForm::class, new RetentionPeriod($months));
        if ($problem !== null) {
            $result->addFieldError('DataRetentionMonths', $problem);
        }
    }

    /** Explains the period and what happens without one. */
    private function getDescription(): string
    {
        $general = RetentionRecords::singleton()->getActivePeriod(SubmittedForm::class);
        $default = $general
            ? _t(__CLASS__ . '.GENERAL', 'With 0 the general rule applies: {period}.', ['period' => $general->getDescription()])
            : _t(__CLASS__ . '.NO_GENERAL', 'With 0 they are kept until somebody deletes them.');

        return _t(
            __CLASS__ . '.DESCRIPTION',
            'Submissions saved on the server, including uploaded files, are deleted for good after this time. '
                . 'This also applies to existing submissions as soon as the form is published.'
        ) . ' ' . $default;
    }
}
