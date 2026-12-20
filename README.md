# Silverstripe Data Retention

Deletes Silverstripe CMS records for good once their retention period has expired.

Privacy policies promise that personal data is deleted after a certain time. This module keeps that promise: an
administrator sets a period per kind of record, editors set it on single forms, and a daily task does the rest.

- **Rules in the CMS:** records, date field and period (days, months or years, from the date itself or from the end of
  the calendar year). Only classes that a developer has released can be chosen.
- **Period per form:** editors of [userforms](https://github.com/silverstripe/silverstripe-userforms) decide on the form
  itself how long its submissions are kept. They need no administrator rights.
- **Test run first:** a rule can only be switched on after a test run, which shows how many records are due.
- **Emergency stop:** a rule pauses itself when far more records are due than in the test run.
- **Nothing is left behind:** uploaded files are removed from draft, live, all versions and the disk.
- **Log without personal data:** numbers of deleted, skipped and failed records per run.

## Requirements

- PHP ^8.5
- Silverstripe Framework ^6.1 and Admin ^3

Optional: `silverstripe/userforms`, `dnadesign/silverstripe-elemental-userforms`, `clesson-de/silverstripe-scheduler`.

## Installation

```bash
composer require clesson-de/silverstripe-data-retention
```

Then run `sake db:build --flush`.

Name the member whose permissions apply during a run. Records this member may not delete are skipped:

```yaml
Clesson\Silverstripe\DataRetention\Tasks\DataRetentionRunTask:
  cli_user_email: 'admin@example.com'
```

Run the task once a day, as a job of [silverstripe-scheduler](https://github.com/clesson-de/silverstripe-scheduler)
(which sets the member itself) or by cron:

```
30 3 * * * /path/to/project/vendor/bin/sake tasks:data-retention-run
```

With `--dry-run` the task only counts the due records. Without userforms, release at least one class as described below.

**Backups are not touched.** Deleted records stay in them until the backups expire.

## User Guide

[English](docs/en/userguide.md) · [Deutsch](docs/de/userguide.md) · [Français](docs/fr/userguide.md) · [Italiano](docs/it/userguide.md) · [Nederlands](docs/nl/userguide.md) · [Español](docs/es/userguide.md)

## Developer Documentation

See [docs/en/developer.md](docs/en/developer.md) for releasing classes, configuration and extension points.
