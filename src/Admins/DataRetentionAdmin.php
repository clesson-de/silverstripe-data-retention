<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Admins;

use Clesson\Silverstripe\DataRetention\Models\RetentionConfig;
use SilverStripe\Admin\SingleRecordAdmin;
use SilverStripe\ORM\DataObject;

/**
 * Admin for the retention rules and the log.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Admins
 */
class DataRetentionAdmin extends SingleRecordAdmin
{
    private static string $url_segment = 'data-retention';

    private static string $menu_title = 'Retention periods';

    private static float $menu_priority = -1.2;

    private static string $menu_icon_class = 'font-icon-trash-bin';

    private static string $model_class = RetentionConfig::class;

    private static string|array $required_permission_codes = 'ADMIN';

    /** Returns the single record and creates it on a new website. */
    protected function getSingleRecord(): ?DataObject
    {
        return RetentionConfig::currentRecord();
    }
}
