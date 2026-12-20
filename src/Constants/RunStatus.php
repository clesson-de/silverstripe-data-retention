<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Constants;

/**
 * Results of a run for one rule or form.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Constants
 */
class RunStatus
{
    /** Started and not finished yet. */
    public const string RUNNING = 'running';

    /** Every due record was handled. */
    public const string COMPLETED = 'completed';

    /** The time ran out, the next run continues. */
    public const string PARTIAL = 'partial';

    /** Nothing was deleted, because more records were due than approved. */
    public const string PAUSED = 'paused';

    /** Nothing was deleted, because the settings do not match the released classes or the test run. */
    public const string INVALID = 'invalid';

    /** At least one record could not be deleted because of an error. */
    public const string FAILED = 'failed';

    /** The process ended without reporting a result. */
    public const string ABORTED = 'aborted';

    /** Results that need attention and let the task fail. */
    public const array PROBLEMS = [self::PAUSED, self::INVALID, self::FAILED];

    /**
     * Returns all results with their translated labels.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        return [
            self::RUNNING => _t(__CLASS__ . '.RUNNING', 'Running'),
            self::COMPLETED => _t(__CLASS__ . '.COMPLETED', 'Completed'),
            self::PARTIAL => _t(__CLASS__ . '.PARTIAL', 'To be continued'),
            self::PAUSED => _t(__CLASS__ . '.PAUSED', 'Paused: too many records due'),
            self::INVALID => _t(__CLASS__ . '.INVALID', 'Not run: invalid settings'),
            self::FAILED => _t(__CLASS__ . '.FAILED', 'Finished with errors'),
            self::ABORTED => _t(__CLASS__ . '.ABORTED', 'Aborted'),
        ];
    }

    /** Returns the translated label of a result. */
    public static function label(mixed $value): string
    {
        return self::options()[$value] ?? (string) $value;
    }
}
