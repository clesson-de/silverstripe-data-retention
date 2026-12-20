<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Constants;

/**
 * Moments at which a retention period begins.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Constants
 */
class PeriodStart
{
    /** The period begins on the date of the record. */
    public const string DATE = 'date';

    /** The period begins at the end of the calendar year of that date, as in German tax law. */
    public const string YEAR_END = 'year_end';

    /**
     * Returns all options with their translated labels.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::DATE => _t(__CLASS__ . '.DATE', 'On the date itself'),
            self::YEAR_END => _t(__CLASS__ . '.YEAR_END', 'At the end of the calendar year'),
        ];
    }

    /** Returns the translated label of an option. */
    public static function label(mixed $value): string
    {
        return self::options()[$value] ?? (string) $value;
    }
}
