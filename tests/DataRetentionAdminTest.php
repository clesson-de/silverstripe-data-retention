<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Tests;

use Clesson\Silverstripe\DataRetention\Forms\GridFieldConfig_LogsInRetentionConfig;
use Clesson\Silverstripe\DataRetention\Forms\GridFieldConfig_RulesInRetentionConfig;
use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use Clesson\Silverstripe\DataRetention\Services\RetentionRunner;
use Clesson\Silverstripe\DataRetention\Tests\Fixtures\Note;
use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use SilverStripe\Core\Config\Config;
use SilverStripe\Dev\FunctionalTest;
use SilverStripe\ORM\FieldType\DBDatetime;

/** Opens the admin as a user would. */
class DataRetentionAdminTest extends FunctionalTest
{
    private const string ADMIN = 'admin/data-retention';

    protected static $extra_dataobjects = [
        Fixtures\Comment::class, Note::class, Fixtures\Part::class, Fixtures\Project::class, Fixtures\SpecialNote::class,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        DBDatetime::set_mock_now('2026-12-20 03:30:00');
        Config::modify()->merge(
            RetentionRegistry::class,
            'classes',
            [Note::class => ['date_fields' => ['ClosedAt']]]
        );
        $this->logInWithPermission('ADMIN');
    }

    private function getRuleLink(int|string $id): string
    {
        return self::ADMIN . '/EditForm/field/Rules/item/' . $id;
    }

    public function testOpensOnANewWebsite(): void
    {
        $this->assertSame(200, $this->get(self::ADMIN)->getStatusCode());
    }

    public function testEditorsHaveNoAccess(): void
    {
        $this->logInWithPermission('CMS_ACCESS_CMSMain');
        $this->assertStringNotContainsString('Form_EditForm_Rules', (string) $this->get(self::ADMIN)->getBody());
    }

    public function testCreateTestAndSwitchOn(): void
    {
        Note::create(['ClosedAt' => '2020-01-01'])->write();
        $this->assertSame(200, $this->get($this->getRuleLink('new'))->getStatusCode());
        $values = ['Target' => Note::class . '|ClosedAt', 'PeriodValue' => 12, 'PeriodUnit' => 'months', 'PeriodStart' => 'date'];
        $this->submitForm('Form_ItemEditForm', 'action_doSave', $values);
        $rule = RetentionRule::get()->first();
        $this->assertSame([Note::class, 12, false], [$rule->RecordClass, (int) $rule->PeriodValue, (bool) $rule->Active]);

        $this->get($this->getRuleLink($rule->ID));
        $response = $this->submitForm('Form_ItemEditForm', 'action_doTestRun', ['PeriodValue' => 24]);
        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('1 of 1 records are due', (string) $response->getBody());
        $rule = RetentionRule::get()->byID($rule->ID);
        $this->assertSame([24, 1, true], [(int) $rule->PeriodValue, (int) $rule->ApprovedCount, $rule->isApproved()]);
        $this->assertSame(1, Note::get()->count());

        $this->get($this->getRuleLink($rule->ID));
        $this->submitForm('Form_ItemEditForm', 'action_doSave', ['Active' => 1]);
        $this->assertTrue((bool) RetentionRule::get()->byID($rule->ID)->Active);

        $logs = RetentionRunner::create()->run();
        $this->assertSame(1, (int) $logs[0]->DeletedCount);
        $entry = $this->get(self::ADMIN . '/EditForm/field/Logs/item/' . $logs[0]->ID . '/view');
        $this->assertSame(200, $entry->getStatusCode());
        $this->assertStringContainsString('Completed', (string) $entry->getBody());
        $this->assertSame(200, $this->get(self::ADMIN)->getStatusCode());
    }

    public function testOnlyTheHiddenListIsLoadedLater(): void
    {
        $this->assertNull(GridFieldConfig_RulesInRetentionConfig::create()->getComponentByType(GridFieldTabLoader::class));
        $this->assertNotNull(GridFieldConfig_LogsInRetentionConfig::create()->getComponentByType(GridFieldTabLoader::class));
    }
}
