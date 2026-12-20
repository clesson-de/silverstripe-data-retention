<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Forms;

use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Values\RetentionPreview;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\Form;
use SilverStripe\Forms\FormAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm_ItemRequest;
use SilverStripe\ORM\FieldType\DBField;

/**
 * Form of a rule with a button for the test run.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Forms
 */
class GridFieldItemRequest_RetentionRule extends GridFieldDetailForm_ItemRequest
{
    private static array $allowed_actions = ['edit', 'view', 'ItemEditForm'];

    /** Adds the test run to saved rules. */
    protected function getFormActions(): FieldList
    {
        $actions = parent::getFormActions();
        if ($this->record->isInDB() && $this->record->canEdit()) {
            $actions->fieldByName('MajorActions')?->push(
                FormAction::create('doTestRun', _t(__CLASS__ . '.TEST_RUN', 'Save and test'))
                    ->setUseButtonTag(true)
                    ->setIcon('search')
                    ->addExtraClass('btn-outline-secondary')
            );
        }

        return $actions;
    }

    /**
     * Saves the form, counts the due records and shows the result. Deletes nothing.
     *
     * @param array<string, mixed> $data
     */
    public function doTestRun(array $data, Form $form): mixed
    {
        if (!$this->record instanceof RetentionRule || !$this->record->canEdit()) {
            $this->httpError(403);
        }
        $this->saveFormIntoRecord($data, $form);
        $preview = $this->record->test();
        $preview
            ? $form->sessionMessage($this->describe($preview), 'good')
            : $form->sessionMessage(_t(__CLASS__ . '.INVALID', 'The rule cannot be tested with these settings.'), 'bad');

        return $this->redirectAfterSave(false);
    }

    /** Describes the result in full sentences. */
    private function describe(RetentionPreview $preview): string
    {
        $text = [_t(
            __CLASS__ . '.RESULT',
            'Nothing was deleted. {due} of {covered} records are due, all from before {date}.',
            ['due' => $preview->due, 'covered' => $preview->covered, 'date' => $this->formatDate($preview->cutoff)]
        )];
        if ($preview->due > 0) {
            $text[] = _t(
                __CLASS__ . '.RANGE',
                'Their dates range from {oldest} to {newest}.',
                ['oldest' => $this->formatDate($preview->oldest), 'newest' => $this->formatDate($preview->newest)]
            );
        }
        if ($preview->keptRelations) {
            $text[] = _t(
                __CLASS__ . '.KEPT',
                'These linked records would stay: {relations}.',
                ['relations' => implode(', ', $preview->keptRelations)]
            );
        }

        return implode(' ', $text);
    }

    /** Formats a day in the language of the user. */
    private function formatDate(?string $date): string
    {
        return (string) DBField::create_field('Date', $date)->Nice();
    }
}
