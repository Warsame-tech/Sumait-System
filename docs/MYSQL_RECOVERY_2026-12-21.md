# XAMPP MariaDB recovery — 21 December 2026

The local XAMPP MariaDB instance is restored and running normally on **port 3306**, using `C:\xampp\mysql\bin\my.ini` and `C:\xampp\mysql\data`. Emergency recovery mode is **0**, and normal writes are enabled. No Laravel migrations or application data resets were used.

## Diagnosis

The original server log showed inconsistent InnoDB redo/tablespace sequence numbers, missing historical tablespaces and an InnoDB assertion/startup crash. Several server privilege tables also had Aria checksum/index corruption. This was a database-engine/file consistency problem, rather than an application admission error or a port conflict.

Recovery used MariaDB's documented approach: preserve the files, read recoverable data on an isolated copy, export it, and restore into a clean instance. Recovery mode is a salvage mechanism, not a permanent repair setting. [MariaDB recovery guidance](https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-troubleshooting/innodb-recovery-modes).

## Preservation and recovery

- Copied both original data folders and verified **5,828 files / 738,904,660 bytes** by SHA-256 before starting recovery. Their snapshots were not used as live working folders.
- Confirmed all **213 hospital table files** in the earlier snapshot matched the latest folder. Checked them again before switching XAMPP.
- Ran the earlier snapshot's separate working copy on localhost port 3307 with `innodb_force_recovery=1` and `read_only=1`. The production data folder was not used for recovery experiments.
- Exported all **71 readable user databases / 1,360 tables and views**, including routines, events and triggers. The logical export is 36,210,495 bytes. A separate hospital export was also saved.
- Restored into a new MariaDB instance on localhost port 3308, with recovery mode disabled. Rebuilt the damaged server-system metadata and restored the four original accounts' effective grants. The extra installer-created administrator was removed. The locked, zero-access vendor account `mariadb.sys` remains as the definer of the vendor's system view.
- Every user-table row count and row fingerprint matches the recoverable source. All hospital definitions match. Three non-hospital tables (`schools.attendances`, `schools.expenses`, `schools.fee_receipts`) gained the foreign-key supporting indexes automatically created by MariaDB; these were the only definition differences, and no rows differed.
- Cleanly stopped the temporary instances, copied the validated restore beside XAMPP, and hash-verified **2,888 files / 421,444,266 bytes**. Renamed the old production folder aside rather than deleting or overwriting it. The original main XAMPP configuration was retained.
- The incomplete disposable database `sumait_ipd_probe_b12ff0cd2a` was excluded from the new installation. Its original files remain in the preserved folders. Missing historical tablespace files were already absent from the source; this recovery does not claim to recreate those unavailable files.

## Verification

| Check | Result |
|---|---|
| Normal XAMPP port / data directory | 3306 / `C:\xampp\mysql\data` |
| Recovery / read-only flags | 0 / 0 |
| User databases / objects restored | 71 / 1,360 |
| User table rows versus recovery source | All readable rows match |
| Live database versus validated staging | Exact table-definition and row fingerprints match |
| Hospital tables | All 106 preserved |
| Original effective account grants | All four match |
| Full live table/view integrity checks | 1,388 OK; zero problem messages |
| InnoDB write, commit and rollback | Passed using a temporary table; no hospital records created |
| ERP smoke check | All six Inpatient pages and existing Patient Details return HTTP 200 |
| Admission eligibility diagnostic | Expected 422: no finalized pending referral, not a database failure |
| Hospital data during ERP smoke check | All monitored table fingerprints unchanged |
| Subsequent XAMPP restart | Observed new XAMPP-launched process 28460, normal configuration; healthy at 86 seconds uptime and verified again afterwards |

An attempted additional restart stopped at its process-identity guard because XAMPP had already replaced the recorded process. No shutdown was executed by that attempt. The new XAMPP process was identified through the actual 3306 listener, then checked for normal engine mode, read/write operation and ERP page access. No recovery or grant-initializer options are present on that live command.

Hospital counts remain: 2 patients, 139 employees, 1 doctor, 6 consultations, 4 clinical notes, 15 clinical orders, 28 journal entries, 62 journal lines, 14 inventory movements, 1 pharmacy sale, 1 room, 0 beds and 0 inpatient admissions. Admission setup still needs actual beds and a finalized doctor referral; those operational records were not invented during database repair.

## Backups and evidence

Keep these folders until an independent backup has also been verified:

- `C:\xampp\mysql\data-preserved-20261221-1040` — original active data folder, retained intact.
- `C:\xampp\mysql\data - Copy` — pre-existing earlier copy, untouched.
- `D:\Lessons\projects\sumait\storage\app\mysql-recovery-20261221-1015` — verified original snapshots, SQL exports, stopped recovery/staging copies and verification artifacts. This directory is outside Laravel's public storage and ignored by Git.

Key evidence in that recovery directory: `snapshot-manifest.csv`, `original-hospital-unchanged.json`, `production-copy-verification.json`, `validated-restore-comparison.json`, `production-data-comparison.json`, `table-check-3306.log`, `production-switch.json`, `production-restart.json`, and `recovery-result.json`. The final ERP read-only check is `storage/app/inpatient-live-check.json`.

Use XAMPP's normal controls for future starts/stops. Do not copy the old `ibdata1`, redo logs or damaged server tables back into the healthy data folder; retain the preserved copies as backup/recovery evidence.
