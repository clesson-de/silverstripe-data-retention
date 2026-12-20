<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use SilverStripe\Core\Manifest\ClassLoader;
use SilverStripe\UserForms\Model\UserDefinedForm;

/** Repeats the checks with a form page. Its parent class Page only exists in a project. */
class UserFormPageRetentionTest extends UserFormRetentionTest
{
    protected function getFormClass(): string
    {
        return UserDefinedForm::class;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (ClassLoader::inst()->getManifest()->getItemPath('Page') === null) {
            $this->markTestSkipped('Needs a project with a Page class.');
        }
    }
}
