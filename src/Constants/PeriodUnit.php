<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Constants;

/**
 * Units in which a retention period is entered.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Constants
 */
class PeriodUnit
{
    /** Calendar days. */
    public const string DAYS = 'days';

    /** Calendar months. */
    public const string MONTHS = 'months';

    /** Calendar years. */
    public const string YEARS = 'years';

    /**
     * Returns all units with their translated labels.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::DAYS => _t(__CLASS__ . '.DAYS', 'Days'),
            self::MONTHS => _t(__CLASS__ . '.MONTHS', 'Months'),
            self::YEARS => _t(__CLASS__ . '.YEARS', 'Years'),
        ];
    }

    /** Returns the translated label of a unit. */
    public static function label(mixed $value): string
    {
        return self::options()[$value] ?? (string) $value;
    }
}
