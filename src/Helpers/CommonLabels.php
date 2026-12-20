<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Helpers;

/**
 * Translated labels of the fields every record has, for fieldLabels() of the models.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Helpers
 */
class CommonLabels
{
    /**
     * Returns the labels of ID, Created and LastEdited.
     *
     * @return array<string, string>
     */
    public static function all(): array
    {
        return [
            'ID' => _t('Clesson\Silverstripe\DataRetention\Common.ID', 'ID'),
            'Created' => _t('Clesson\Silverstripe\DataRetention\Common.CREATED', 'Created'),
            'LastEdited' => _t('Clesson\Silverstripe\DataRetention\Common.LAST_EDITED', 'Last edited'),
        ];
    }
}
