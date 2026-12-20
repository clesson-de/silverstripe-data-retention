# Developer documentation

## Releasing a class

Administrators can only choose classes that the project has released. Submissions of userforms are released by default.

```yaml
Clesson\Silverstripe\DataRetention\Services\RetentionRegistry:
  classes:
    App\Models\Enquiry:
      date_fields: [ClosedAt, 'Project.EndDate']
      minimum_months: 6
      require_year_end: false
      include_subclasses: false
      filter:
        Status: closed
```

| Setting | Meaning |
| --- | --- |
| `date_fields` | Date or datetime fields, also of a has_one relation. Records without a date are never deleted. |
| `minimum_months` | Shortest period that may be set, for statutory retention. |
| `require_year_end` | The period has to begin at the end of the calendar year. |
| `include_subclasses` | Also delete records of subclasses. By default only exactly this class is covered. |
| `filter` | Further conditions, as for `DataList::filter()`. |

Classes with drafts, versions or translations **of their own** (`Versioned`, `Fluent`) are refused. Dependent records may
have them: every record named in `cascade_deletes` is removed from draft, live, versions and translations.

The module deletes only what the model names in `cascade_deletes`. Add comments, attachments and the like there. The test
run lists the relations that would stay.

## Holding records back

`canDelete()` of the record is checked with the member of the task. An extension can also keep single records, for example
during a legal dispute:

```php
protected function updateCanPurge(bool &$allowed): void
{
    $allowed = $allowed && !$this->getOwner()->LegalHold;
}
```

Held records count as skipped in the log.

## Configuration

```yaml
Clesson\Silverstripe\DataRetention\Services\RetentionRunner:
  batch_size: 100
  max_seconds: 240            # then the next run continues; keep it below the timeout of the scheduler job
  max_errors: 10              # errors in a row after which a rule gives up
  alert_threshold: 500        # due records beyond the last known number before a rule pauses itself
  log_retention_months: 36    # 0 keeps the log forever

Clesson\Silverstripe\DataRetention\Services\RetentionHealthCheck:
  max_age_hours: 48           # then the CMS warns that no run takes place
```

## How a run works

1. A lock keeps two runs on the same server apart.
2. A rule is checked: is the class still released, is the period long enough, do the settings match the test run? If not,
   it is switched off and the log says so.
3. If more records are due than known plus `alert_threshold`, the rule is switched off too.
4. Each due record is read again and deleted in a transaction. An error rolls back this record only.
5. The log entry is completed. Error messages never contain contents of records, only class, ID and type of the error.

The task returns an error code for rules that failed or were paused, so the scheduler sends its notification.

Periods of forms have no test run and no limit, because the editor of the form is responsible for them. The published
version of the form counts; for an unpublished or deleted form it is the latest version. Such submissions are left out of
the general rule.

## Further sources of periods

A class that implements `Clesson\Silverstripe\DataRetention\Interfaces\RetentionSource` can supply jobs of its own, as
`UserFormRetention` does for forms:

```yaml
Clesson\Silverstripe\DataRetention\Services\RetentionRecords:
  sources:
    enquiries: App\Services\EnquiryRetention
```

## Tests

Run `composer install && vendor/bin/phpunit`. The tests use SQLite in memory. The tests with a form page are skipped
without a project, because they need its `Page` class.
