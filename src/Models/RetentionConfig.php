<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Models;

use Clesson\Silverstripe\DataRetention\Forms\GridFieldConfig_LogsInRetentionConfig;
use Clesson\Silverstripe\DataRetention\Forms\GridFieldConfig_RulesInRetentionConfig;
use Clesson\Silverstripe\DataRetention\Helpers\CommonLabels;
use Clesson\Silverstripe\DataRetention\Services\RetentionHealthCheck;
use SilverStripe\Forms\FieldList;
use SilverStripe\Forms\GridField\GridField;
use SilverStripe\ORM\DataObject;
use SilverStripe\Security\Permission;

/**
 * Single record behind the admin with the rules and the log.
 *
 * @property-read string $Title
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Models
 */
class RetentionConfig extends DataObject
{
    private static string $table_name = 'DataRetention_Config';

    private static string $default_sort = 'ID ASC';

    private static string $general_search_field = 'ID';

    /** Returns the single record and creates it on a new website. */
    public static function currentRecord(): static
    {
        $record = static::get()->setUseCache(true)->first();
        if (!$record) {
            $record = static::create();
            $record->write();
        }

        return $record;
    }

    /** Returns the translated labels of the tabs. */
    public function fieldLabels($includerelations = true): array
    {
        return array_merge(parent::fieldLabels($includerelations), CommonLabels::all(), [
            'Rules' => _t(__CLASS__ . '.RULES', 'Rules'),
            'Logs' => _t(__CLASS__ . '.LOGS', 'Log'),
        ]);
    }

    /** Shows hints, the rules and the log. */
    public function getCMSFields(): FieldList
    {
        $fields = parent::getCMSFields();
        $fields->addFieldsToTab('Root.Main', RetentionHealthCheck::singleton()->getHints());
        $fields->fieldByName('Root.Main')->setTitle($this->fieldLabel('Rules'));

        /** @var GridField $rulesField */
        $rulesField = GridField::create(
            'Rules',
            $this->fieldLabel('Rules'),
            RetentionRule::get(),
            GridFieldConfig_RulesInRetentionConfig::create()
        );
        $fields->addFieldToTab('Root.Main', $rulesField);

        /** @var GridField $logsField */
        $logsField = GridField::create(
            'Logs',
            $this->fieldLabel('Logs'),
            RetentionLog::get(),
            GridFieldConfig_LogsInRetentionConfig::create()
        );
        $fields->findOrMakeTab('Root.Logs', $this->fieldLabel('Logs'));
        $fields->addFieldToTab('Root.Logs', $logsField);

        return $fields;
    }

    /** Returns the name of the admin. */
    public function getTitle(): string
    {
        return _t(__CLASS__ . '.TITLE', 'Retention periods');
    }

    /** Only administrators may open the settings. */
    public function canView($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /** Only administrators may change the settings. */
    public function canEdit($member = null): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /** Only administrators may create the single record by opening the admin. */
    public function canCreate($member = null, $context = []): bool
    {
        return Permission::check('ADMIN', 'any', $member);
    }

    /** The single record must not be deleted. */
    public function canDelete($member = null): bool
    {
        return false;
    }
}
