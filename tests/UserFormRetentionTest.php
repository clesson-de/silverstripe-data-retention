<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Services\RetentionRunner;
use DNADesign\ElementalUserForms\Model\ElementForm;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SilverStripe\Assets\Dev\TestAssetStore;
use SilverStripe\Assets\File;
use SilverStripe\Core\Validation\ValidationException;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;
use SilverStripe\ORM\FieldType\DBDatetime;
use SilverStripe\UserForms\Model\Submission\SubmittedFileField;
use SilverStripe\UserForms\Model\Submission\SubmittedForm;
use SilverStripe\UserForms\Model\Submission\SubmittedFormField;
use SilverStripe\Versioned\Versioned;
use SplFileInfo;

/** Checks the periods that editors set on their forms, and that uploads disappear completely. */
class UserFormRetentionTest extends SapphireTest
{
    protected $usesDatabase = true;

    /** Class of the tested form. */
    protected function getFormClass(): string
    {
        return ElementForm::class;
    }

    protected function setUp(): void
    {
        parent::setUp();
        TestAssetStore::activate('DataRetention');
        DBDatetime::set_mock_now('2026-12-20 03:30:00');
        $this->logInWithPermission('ADMIN');
        Versioned::set_stage(Versioned::DRAFT);
    }

    protected function tearDown(): void
    {
        TestAssetStore::reset();
        parent::tearDown();
    }

    private function createForm(int $months, bool $publish = true): DataObject
    {
        $form = $this->getFormClass()::create(['Title' => 'Contact', 'DataRetentionMonths' => $months]);
        $form->write();
        if ($publish) {
            $form->publishRecursive();
        }

        return $form;
    }

    private function submit(DataObject $form, string $created): SubmittedForm
    {
        $submission = SubmittedForm::create(['ParentID' => $form->ID, 'ParentClass' => $form->ClassName]);
        $submission->write();
        SubmittedFormField::create(['Name' => 'Name', 'Value' => 'Jane', 'ParentID' => $submission->ID])->write();
        DB::prepared_query('UPDATE "SubmittedForm" SET "Created" = ? WHERE "ID" = ?', [$created, $submission->ID]);

        return $submission;
    }

    private function createGeneralRule(int $months): void
    {
        $rule = RetentionRule::create(
            ['RecordClass' => SubmittedForm::class, 'DateField' => 'Created', 'PeriodValue' => $months]
        );
        $rule->write();
        $rule->test();
        $rule->Active = true;
        $rule->write();
    }

    /** Runs all jobs the way the command line does, which reads the published records. */
    private function runJobs(): array
    {
        return Versioned::withVersionedMode(static function (): array {
            Versioned::set_stage(Versioned::LIVE);

            return RetentionRunner::create()->run();
        });
    }

    private function exists(SubmittedForm $submission): bool
    {
        return SubmittedForm::get()->byID($submission->ID) !== null;
    }

    public function testEachFormHasItsOwnPeriod(): void
    {
        $short = $this->createForm(2);
        $long = $this->createForm(12);
        $open = $this->createForm(0);
        $deleted = $this->submit($short, '2026-09-01 10:00:00');
        $kept = [
            $this->submit($short, '2026-12-01 10:00:00'),
            $this->submit($long, '2026-09-01 10:00:00'),
            $this->submit($open, '2020-01-01 10:00:00'),
        ];
        $logs = $this->runJobs();
        $this->assertCount(2, $logs);
        $this->assertSame('Contact #' . $short->ID, $logs[0]->Scope);
        $this->assertFalse($this->exists($deleted));
        foreach ($kept as $submission) {
            $this->assertTrue($this->exists($submission));
        }
        $this->assertSame(3, SubmittedFormField::get()->count());
    }

    public function testGeneralRuleLeavesFormsWithTheirOwnPeriodAlone(): void
    {
        $own = $this->submit($this->createForm(24), '2026-01-01 10:00:00');
        $general = $this->submit($this->createForm(0), '2026-01-01 10:00:00');
        $this->createGeneralRule(6);
        $this->runJobs();
        $this->assertTrue($this->exists($own));
        $this->assertFalse($this->exists($general));
    }

    public function testDraftPeriodDoesNotCount(): void
    {
        $form = $this->createForm(24);
        $submission = $this->submit($form, '2026-01-01 10:00:00');
        $form->DataRetentionMonths = 1;
        $form->write();
        $this->runJobs();
        $this->assertTrue($this->exists($submission));
        $form->publishRecursive();
        $this->runJobs();
        $this->assertFalse($this->exists($submission));
    }

    public function testDeletedFormStillExpires(): void
    {
        $form = $this->createForm(3);
        $due = $this->submit($form, '2026-01-01 10:00:00');
        $kept = $this->submit($form, '2026-12-01 10:00:00');
        $form->doArchive();
        $this->runJobs();
        $this->assertFalse($this->exists($due));
        $this->assertTrue($this->exists($kept));
    }

    public function testUploadsDisappearCompletely(): void
    {
        $form = $this->createForm(3);
        foreach ([false, true] as $publish) {
            $submission = $this->submit($form, '2026-01-01 10:00:00');
            $file = File::create();
            $file->setFromString('secret', 'application.txt');
            $file->write();
            if ($publish) {
                $file->publishSingle();
            }
            SubmittedFileField::create(['ParentID' => $submission->ID, 'UploadedFileID' => $file->ID])->write();
        }
        $this->assertNotEmpty($this->findStoredFiles());
        $this->assertSame(2, (int) $this->runJobs()[0]->DeletedCount);
        foreach (['File', 'File_Live', 'File_Versions', 'SubmittedForm', 'SubmittedFormField', 'SubmittedFileField'] as $table) {
            $this->assertSame(0, (int) DB::query('SELECT COUNT(*) FROM "' . $table . '"')->value(), $table);
        }
        $this->assertSame([], $this->findStoredFiles());
    }

    public function testEditorMaySetThePeriod(): void
    {
        $form = $this->createForm(0);
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $field = $form->getCMSFields()->dataFieldByName('DataRetentionMonths');
        $this->assertNotNull($field);
        $this->assertStringContainsString('until somebody deletes', (string) $field->getDescription());
    }

    public function testRefusesNegativePeriod(): void
    {
        $this->expectException(ValidationException::class);
        $this->createForm(-1);
    }

    /** @return string[] */
    private function findStoredFiles(): array
    {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(TestAssetStore::base_path()));

        return array_values(array_filter(
            array_map(static fn (SplFileInfo $file): string => $file->getFilename(), iterator_to_array($files, false)),
            static fn (string $name): bool => str_ends_with($name, 'application.txt')
        ));
    }
}
