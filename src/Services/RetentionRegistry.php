<?php

declare(strict_types=1);

namespace Clesson\Silverstripe\DataRetention\Services;

use Clesson\Silverstripe\DataRetention\Constants\PeriodStart;
use Clesson\Silverstripe\DataRetention\Helpers\CommonLabels;
use Clesson\Silverstripe\DataRetention\Values\RetentionPeriod;
use SilverStripe\Core\ClassInfo;
use SilverStripe\Core\Config\Configurable;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\FieldType\DBDate;
use SilverStripe\Versioned\Versioned;

/**
 * Knows which classes and date fields developers have released for automatic deletion.
 *
 * Nothing can be deleted that is not released here, whatever is entered in the CMS.
 *
 * @package Clesson\Silverstripe\DataRetention
 * @subpackage Services
 */
class RetentionRegistry
{
    use Configurable;
    use Injectable;

    /** Optional module. Its translated records need to be deleted once per language. */
    private const string FLUENT_EXTENSION = 'TractorCow\\Fluent\\Extension\\FluentExtension';

    /**
     * Released classes with their settings, see the README. Set a class to false to withdraw it.
     *
     * @config
     * @var array<string, array<string, mixed>|false>
     */
    private static array $classes = [];

    /**
     * Returns the settings of a released class with all keys, or null.
     *
     * @return array{date_fields: string[], minimum_months: int, require_year_end: bool, include_subclasses: bool,
     *     filter: array<string, mixed>}|null
     */
    public function getSettings(string $class): ?array
    {
        $settings = static::config()->get('classes')[$class] ?? null;
        if (!is_array($settings)) {
            return null;
        }

        return [
            'date_fields' => array_values((array) ($settings['date_fields'] ?? [])),
            'minimum_months' => max(0, (int) ($settings['minimum_months'] ?? 0)),
            'require_year_end' => (bool) ($settings['require_year_end'] ?? false),
            'include_subclasses' => (bool) ($settings['include_subclasses'] ?? false),
            'filter' => (array) ($settings['filter'] ?? []),
        ];
    }

    /**
     * Returns the released pairs that can be used, as "class|field" with a readable label.
     *
     * @return array<string, string>
     */
    public function getTargets(): array
    {
        $targets = [];
        foreach (array_keys(static::config()->get('classes')) as $class) {
            foreach ($this->getSettings((string) $class)['date_fields'] ?? [] as $field) {
                if ($this->getTargetProblem((string) $class, $field) === null) {
                    $targets[$class . '|' . $field] = $this->getTargetLabel((string) $class, $field);
                }
            }
        }
        asort($targets, SORT_NATURAL | SORT_FLAG_CASE);

        return $targets;
    }

    /** Returns a readable name such as "Submitted forms: Created". */
    public function getTargetLabel(string $class, string $field): string
    {
        if (!is_subclass_of($class, DataObject::class)) {
            return $class . ': ' . $field;
        }
        $record = DataObject::singleton($class);
        $label = CommonLabels::all()[$field] ?? $record->fieldLabel($field);

        return $record->i18n_plural_name() . ': ' . $label;
    }

    /** Returns why a class and date field cannot be used, or null. */
    public function getTargetProblem(string $class, string $field): ?string
    {
        $settings = $this->getSettings($class);
        if ($settings === null || !is_subclass_of($class, DataObject::class)) {
            return _t(__CLASS__ . '.NOT_RELEASED', 'This kind of record is not released for automatic deletion.');
        }
        if (!in_array($field, $settings['date_fields'], true) || !$this->isDateField($class, $field)) {
            return _t(__CLASS__ . '.NO_DATE_FIELD', 'This date field is not released or is not a date.');
        }

        return $this->isDeletable($class) ? null : _t(
            __CLASS__ . '.NOT_SUPPORTED',
            'Records with drafts, versions or translations of their own cannot be deleted automatically.'
        );
    }

    /** Returns why a period is too short for a class, or null. */
    public function getPeriodProblem(string $class, RetentionPeriod $period): ?string
    {
        if (!$period->isValid()) {
            return _t(__CLASS__ . '.INVALID_PERIOD', 'Please enter a retention period of at least 1.');
        }
        $settings = $this->getSettings($class);
        if ($settings && !$period->lastsAtLeast($settings['minimum_months'])) {
            return _t(
                __CLASS__ . '.TOO_SHORT',
                'These records have to be kept for at least {months} month(s).',
                ['months' => $settings['minimum_months']]
            );
        }
        if ($settings && $settings['require_year_end'] && $period->start !== PeriodStart::YEAR_END) {
            return _t(__CLASS__ . '.YEAR_END_REQUIRED', 'The period of these records has to begin at the end of the calendar year.');
        }

        return null;
    }

    /**
     * Returns the classes a job for the given class covers.
     *
     * @return string[]
     */
    public function getCoveredClasses(string $class): array
    {
        return $this->getSettings($class)['include_subclasses'] ?? false
            ? array_values(ClassInfo::subclassesFor($class))
            : [$class];
    }

    /** Whether the field, also at the end of has_one relations, is a date. */
    private function isDateField(string $class, string $path): bool
    {
        $schema = DataObject::getSchema();
        $relations = explode('.', $path);
        $field = (string) array_pop($relations);
        foreach ($relations as $relation) {
            $class = (string) $schema->hasOneComponent($class, $relation);
            if ($class === '' || $class === DataObject::class) {
                return false;
            }
        }

        return $schema->fieldSpec($class, $field) !== null
            && DataObject::singleton($class)->dbObject($field) instanceof DBDate;
    }

    /** Whether a plain delete of the records removes them completely. */
    private function isDeletable(string $class): bool
    {
        foreach ($this->getCoveredClasses($class) as $covered) {
            $translated = class_exists(self::FLUENT_EXTENSION)
                && DataObject::has_extension($covered, self::FLUENT_EXTENSION);
            if ($translated || DataObject::has_extension($covered, Versioned::class)) {
                return false;
            }
        }

        return true;
    }
}
