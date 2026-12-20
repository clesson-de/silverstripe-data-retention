<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Services;

use Clesson\Silverstripe\DataRetention\Extensions\UserFormRetentionExtension;
use Clesson\Silverstripe\DataRetention\Interfaces\RetentionSource;
use Clesson\Silverstripe\DataRetention\Values\RetentionJob;
use Clesson\Silverstripe\DataRetention\Values\RetentionPeriod;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataList;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\Queries\SQLSelect;
use SilverStripe\UserForms\Model\Submission\SubmittedForm;
use SilverStripe\Versioned\Versioned;

/**
 * Periods that editors have set on their forms (silverstripe/userforms).
 *
 * The published form counts. Without one its latest version counts, so that submissions of an unpublished or
 * deleted form still expire.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Services
 */
class UserFormRetention implements RetentionSource
{
    use Injectable;

    /** Date of a submission that the period refers to. */
    public const string DATE_FIELD = 'Created';

    /**
     * Returns a job for every form with a period of its own.
     *
     * @return RetentionJob[]
     */
    public function getJobs(): array
    {
        return array_map(static fn (DataObject $form): RetentionJob => new RetentionJob(
            SubmittedForm::class,
            self::DATE_FIELD,
            new RetentionPeriod((int) $form->DataRetentionMonths),
            $form->Title . ' #' . $form->ID,
            ['ParentClass' => $form->SubmissionParentClass, 'ParentID' => (int) $form->ID]
        ), $this->getForms());
    }

    /** Leaves submissions out whose form has a period of its own. */
    public function excludeOwnRecords(DataList $records): DataList
    {
        if ($records->dataClass() !== SubmittedForm::class) {
            return $records;
        }
        foreach ($this->getForms() as $form) {
            $records = $records->exclude(
                ['ParentClass' => $form->SubmissionParentClass, 'ParentID' => (int) $form->ID]
            );
        }

        return $records;
    }

    /**
     * Returns the forms that have submissions and a period of their own.
     *
     * @return DataObject[]
     */
    private function getForms(): array
    {
        $forms = [];
        $table = '"' . DataObject::getSchema()->tableName(SubmittedForm::class) . '"';
        $rows = SQLSelect::create(['"ParentClass"', '"ParentID"'], $table)
            ->setDistinct(true)
            ->addWhere('"ParentID" > 0')
            ->execute();
        foreach ($rows as $row) {
            $form = $this->findForm((string) $row['ParentClass'], (int) $row['ParentID']);
            if ($form && (int) $form->DataRetentionMonths > 0) {
                // The form may have changed its type since the submission was saved.
                $form->SubmissionParentClass = $row['ParentClass'];
                $forms[] = $form;
            }
        }

        return $forms;
    }

    /** Returns the published form or its latest version. */
    private function findForm(string $class, int $id): ?DataObject
    {
        if (!is_subclass_of($class, DataObject::class)
            || !DataObject::has_extension($class, UserFormRetentionExtension::class)
        ) {
            return null;
        }
        if (!DataObject::has_extension($class, Versioned::class)) {
            return DataObject::get($class)->byID($id);
        }

        return Versioned::get_by_stage($class, Versioned::LIVE)->byID($id)
            ?? Versioned::get_latest_version($class, $id);
    }
}
