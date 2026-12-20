<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Forms;

use Clesson\Silverstripe\DataRetention\Constants\RunStatus;
use Clesson\Silverstripe\DataRetention\Models\RetentionLog;
use Clesson\Silverstripe\Forms\GridField\GridFieldTabLoader;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldViewButton;
use SilverStripe\ORM\FieldType\DBField;

/**
 * Read-only list of the results. The rows are loaded when the tab is opened.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Forms
 */
class GridFieldConfig_LogsInRetentionConfig extends GridFieldConfig
{
    /** Adds the components. */
    public function __construct()
    {
        parent::__construct();
        $this->addComponent(GridFieldTabLoader::create());
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($dataColumns = GridFieldDataColumns::create());
        $this->addComponent(GridFieldViewButton::create());
        $this->addComponent(GridFieldPaginator::create(20));
        $this->addComponent(GridFieldDetailForm::create());
        $dataColumns->setDisplayFields($this->getColumns());
        $this->extend('updateConfig');
    }

    /**
     * Returns the columns of the list.
     *
     * @return array<string, array{title: string, callback: callable}>
     */
    private function getColumns(): array
    {
        $labels = RetentionLog::singleton()->fieldLabels();
        $columns = [
            'StartedAt' => ['title' => $labels['StartedAt'], 'callback' => static fn (RetentionLog $log): DBField =>
                $log->dbObject('StartedAt')],
            'Title' => ['title' => $labels['Title'], 'callback' => static fn (RetentionLog $log): DBField =>
                DBField::create_field('Varchar', $log->getTitle())],
            'Status' => ['title' => $labels['Status'], 'callback' => static fn (RetentionLog $log): DBField =>
                DBField::create_field('Varchar', RunStatus::label($log->Status))],
        ];
        foreach (['DeletedCount', 'SkippedCount', 'FailedCount'] as $name) {
            $columns[$name] = ['title' => $labels[$name], 'callback' => static fn (RetentionLog $log): DBField =>
                $log->dbObject($name)];
        }

        return $columns;
    }
}
