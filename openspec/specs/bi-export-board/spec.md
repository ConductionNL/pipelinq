# bi-export-board Specification

## Purpose
The BI export pages: the shared tab strip over jobs, runs and destinations, and how a job shows its format, mode, schedule, last run and next run.

## Requirements

### Requirement: The BI export lists share one tab strip

The jobs, destinations and runs lists SHALL each show one tab strip linking all three, each tab with the count of its
list, the open list's tab marked.

#### Scenario: Board PqBiExport tab strip
@e2e exclude covered by tests/vitest/biExportBoard.spec.js 'share one tab strip: jobs, destinations, runs, each counted' (vitest) and tests/vitest/exportListPages.spec.js 'starts with no busy row and no refresh, and draws the export tab strip' (vitest): the three list pages share one tab strip whose tabs count the exportJob, exportDestination and exportRun schemas, and the mounted page draws it

- **WHEN** an admin opens BI-export
- **THEN** the tabs read "Taken", "Bestemmingen" and "Uitvoeringen" with their counts, and "Taken" is open

### Requirement: A job reads its format and mode in words

A job's row SHALL show its format and mode in words under its name, for every value the schema allows.

#### Scenario: An incremental Parquet job
@e2e exclude covered by tests/vitest/biExportBoard.spec.js "writes a job's format and mode in words, for every value the schema allows" (vitest): every format and mode the exportJob schema allows has its words, and the jobs list reads them; the same file checks the Dutch words (incrementeel) under 'has its words in English and Dutch'

- **GIVEN** a job with format `parquet` and mode `incremental`
- **THEN** its row reads "Parquet · incrementeel" in Dutch

### Requirement: A job shows its last run and its next run

A job SHALL keep the summary of its last finished run (status, when it ended, rows, files, error) and when it runs next
(empty while disabled), set when a run finishes and when the job is enabled. The jobs list SHALL show the last run's
status with a line beneath it (when, then the rows, the files of a partial run, or the error), the next run or "Niet
ingepland", and SHALL offer a lens on a failed last run. Enabled SHALL be a switch per job, named for screen readers.

#### Scenario: A nightly job
@e2e exclude covered by tests/vitest/exportRunText.spec.js 'say what the last run did: rows, files, or why it failed' (vitest), tests/vitest/biExportBoard.spec.js "shows each job's last run and next run from fields the job keeps, and filters on a failed last run" (vitest) and ExportJobRunSummaryTest::testNextRunAt (phpunit): the last run cell reads '7 okt, 02:04 · 12.480 rows', the job keeps lastRun and nextRunAt fields, and a nightly 0 2 * * * job runs next at 02:00

- **GIVEN** an enabled job on `0 2 * * *` whose last run succeeded on 7 October at 02:04 with 12,480 rows
- **THEN** its row reads "Geslaagd", "7 okt, 02:04 · 12.480 rijen" and next run "8 okt, 02:00"

#### Scenario: A disabled job
@e2e exclude covered by ExportJobRunSummaryTest::testNextRunAt (phpunit), tests/vitest/exportRunText.spec.js 'write a moment as day, month and time, the year only outside this year' (vitest) and tests/vitest/biExportBoard.spec.js 'draws Enabled as a switch named per job, and drops the Enable/Disable button' (vitest): a disabled job has no next run, which the moment formatter writes as Not scheduled, and Enabled is the row's switch

- **GIVEN** a disabled job
- **THEN** its next run reads "Niet ingepland" and its switch is off

### Requirement: A job reads its schedule in words

The jobs list SHALL show a job's schedule in words ("Elk uur", "Elke nacht om 02:00", "Maandag om 03:00", "Op dag 1
van elke maand om 04:00") with the expression beneath it, and an expression it cannot put in words as written. A job's
datasets SHALL show as chips, and its destination with the destination's type beneath the name. A partial last run
SHALL say how many of its expected files it wrote ("2 van 3 bestanden"): a run records one expected file per dataset.

#### Scenario: Board PqBiExport schedule in words
@e2e exclude covered by tests/vitest/biExportBoard.spec.js 'reads the schedule in words, the datasets as chips and the destination with its type' (vitest), tests/vitest/exportRunText.spec.js 'say a schedule in words, and keep anything else as written' and 'say what the last run did: rows, files, or why it failed' (vitest), and CronExpressionHelperTest::testAWeeklyScheduleNamesItsDay (phpunit): the row reads the schedule in words over its expression, the datasets as chips, the destination over its type, and a partial run as '2 of 3 files'

- **GIVEN** a weekly job on `0 3 * * 1` with datasets `appointmentBooking`, writing to "Regionaal datameer" (Azure Data Lake), whose last run wrote 2 of 3 files
- **THEN** its row reads "Maandag om 03:00" over `0 3 * * 1`, the chip "appointmentBooking", "Regionaal datameer" over "Azure Data Lake", and "Gedeeltelijk" over "5 okt, 03:12 · 2 van 3 bestanden"
