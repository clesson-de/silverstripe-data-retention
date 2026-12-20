<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Forms;

use Clesson\Silverstripe\DataRetention\Models\RetentionRule;
use Clesson\Silverstripe\DataRetention\Services\RetentionRegistry;
use SilverStripe\Forms\GridField\GridFieldAddNewButton;
use SilverStripe\Forms\GridField\GridFieldButtonRow;
use SilverStripe\Forms\GridField\GridFieldConfig;
use SilverStripe\Forms\GridField\GridFieldDataColumns;
use SilverStripe\Forms\GridField\GridFieldDeleteAction;
use SilverStripe\Forms\GridField\GridFieldDetailForm;
use SilverStripe\Forms\GridField\GridFieldEditButton;
use SilverStripe\Forms\GridField\GridFieldPaginator;
use SilverStripe\Forms\GridField\GridFieldSortableHeader;
use SilverStripe\Forms\GridField\GridFieldToolbarHeader;
use SilverStripe\ORM\FieldType\DBField;

/**
 * List of the retention rules. It is in the first tab and therefore loaded with the form.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Forms
 */
class GridFieldConfig_RulesInRetentionConfig extends GridFieldConfig
{
    /** Adds the components. */
    public function __construct()
    {
        parent::__construct();
        $this->addComponent(GridFieldButtonRow::create('before'));
        $this->addComponent(GridFieldToolbarHeader::create());
        $this->addComponent(GridFieldAddNewButton::create('buttons-before-left'));
        $this->addComponent(GridFieldSortableHeader::create());
        $this->addComponent($dataColumns = GridFieldDataColumns::create());
        $this->addComponent(GridFieldEditButton::create());
        $this->addComponent(GridFieldDeleteAction::create());
        $this->addComponent(GridFieldPaginator::create(20));
        $this->addComponent(
            GridFieldDetailForm::create()->setItemRequestClass(GridFieldItemRequest_RetentionRule::class)
        );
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
        $labels = RetentionRule::singleton()->fieldLabels();

        return [
            'Target' => ['title' => $labels['Target'], 'callback' => static fn (RetentionRule $rule): DBField =>
                DBField::create_field('Varchar', RetentionRegistry::singleton()
                    ->getTargetLabel((string) $rule->RecordClass, (string) $rule->DateField))],
            'Period' => ['title' => $labels['PeriodValue'], 'callback' => static fn (RetentionRule $rule): DBField =>
                DBField::create_field('Varchar', $rule->getPeriod()->getDescription())],
            'Active' => ['title' => $labels['Active'], 'callback' => static fn (RetentionRule $rule): string =>
                $rule->dbObject('Active')->Nice()],
            'PausedAt' => ['title' => $labels['PausedAt'], 'callback' => static fn (RetentionRule $rule): DBField =>
                $rule->dbObject('PausedAt')],
            'ApprovedAt' => ['title' => $labels['ApprovedAt'], 'callback' => static fn (RetentionRule $rule): DBField =>
                $rule->dbObject('ApprovedAt')],
        ];
    }
}
