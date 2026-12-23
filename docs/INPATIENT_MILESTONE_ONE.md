# Inpatient milestone one — implementation and verification

Current navigation was subsequently reduced to **Dashboard, Rooms & Beds, Charging Policies and Current Inpatients**. Admission Requests and Admissions pages were removed at the user's request; Patient Details admission remains. See [page removal and verification](INPATIENT_PAGE_REMOVAL.md). Descriptions of the original six-page milestone below are historical.

Latest workflow: Admission opens directly from the Patient Directory; details appear in History. Authorized users may admit without a doctor referral, with a required primary and optional secondary doctor. See [direct admission update](DIRECT_INPATIENT_ADMISSION.md). Older mandatory-referral statements below are historical.

## Scope and actual project integration

Implemented in `D:\Lessons\projects\sumait`, the active workspace. The supplied attachment names a different project path and a MediCore `partials.index` layout. Those paths/assets do not exist in this checkout. The implementation therefore extends the existing authenticated `layouts.app`, retains its theme and sidebar, and serves the existing vendored UI assets plus pinned local jQuery/Select2. No replacement layout or authorization system was created.

The physical structure is **Room → Bed**. Clinical responsibility is the existing Department on an admission; rooms have no department foreign key. No Ward architecture was added.

The milestone includes configuration, finalized referral intake, admission, bed allocation, current inpatients, transfers, history, occupancy and accommodation estimates. It does not implement nursing/doctor rounds, vitals, medication administration, inpatient pharmacy/lab/imaging orders, deposits, invoices, settlement, discharge processing or journal posting.

## Required implementation report

| # | Requirement | Implementation / result |
|---|---|---|
| 1 | Existing referral model/table | `App\Models\ClinicalNote`, table `clinical_notes`, one existing note per `consultation_id`. Referral fields are in `document`: `refer_admission`, `admission_reason`, `department_id`, `referral_doctor_id`, `priority`. `finalized_at` identifies submitted clinical notes. |
| 2 | Reuse of referral | Admission Requests queries this existing source directly: finalized, flagged notes belonging to non-cancelled consultations and active patients. Pending/admitted is derived through the new admission relationship. No copy of a request row and no change to clinical-note JSON, version or consultation status. |
| 3 | Patient relationship | Existing `Consultation.patient_id → Patient`; admission uses the same `patient_id` and UHID. No new Patient is created by admission. |
| 4 | Doctor relationship | Existing `Consultation.doctor_id → Doctor.employee` supplies the referring doctor. Existing active doctors with active employees supply the attending-doctor selector. They may differ. |
| 5 | Department relationship | Existing `Department` and `has_admission/is_active` control eligible clinical departments. Original requested department is retained in the referral snapshot; admission retains the selected responsible department. |
| 6 | Navigation/security architecture | Existing `Group`, `Menu`, `Submenu`, `Permission`, dashboard-menu relationships and `PermissionService`. All routes authenticate; services enforce the relevant submenu/action permission. |
| 7 | Main menu | Database-driven **Inpatient**, using the existing local Lucide `bed-double` icon and existing Administration/Clinical dashboard associations. |
| 8 | Submenus | Dashboard; Rooms & Beds; Charging Policies; Admission Requests; Admissions; Current Inpatients, in that order. Transfer is an action on Current Inpatients. |
| 9 | Permission records | Idempotent `InpatientMenuSeeder` initializes only the existing active Super Administrator group, preserving existing grants/denials. Actual schema has view/create/edit/delete/approve/verify/post/reverse, not `can_print`; read-only print requires the corresponding view access. No permission columns or hardcoded user IDs were added. |
| 10 | Tables | Six additive tables: `rooms`, `beds`, `room_charging_policies`, `room_charging_policy_rules`, `inpatient_admissions`, `inpatient_bed_assignments`. |
| 11 | Models | `Room`, `Bed`, `RoomChargingPolicy`, `RoomChargingPolicyRule`, `InpatientAdmission`, `InpatientBedAssignment`, plus shared abstract `InpatientRecord`. Existing ClinicalNote received only additive consultation/admission relationships. |
| 12 | Room types | Configurable Shared, Double and VIP. New-room UI suggests exclusive/per-room for VIP; both settings remain editable and are not permanently determined by room type. |
| 13 | Maximum beds | Positive integer `rooms.maximum_beds`, independent of current configured-bed count. |
| 14 | Capacity enforcement | Room row locked before creating a bed or changing capacity. Server rejects a new bed at capacity and rejects a maximum below existing physical beds. |
| 15 | Remaining slots | Maximum minus configured beds. Displayed on the room list/detail; Add Bed is unavailable when full, with a capacity message. Admission selects only actual bed records, never unused capacity slots. |
| 16 | Shared behavior | Multiple different patients can occupy different configured available beds when exclusivity is disabled. |
| 17 | Double behavior | Same configurable rules; maximum and exclusivity are explicit settings. Two-bed capacity is not inferred from the type label. |
| 18 | VIP behavior | Exclusive/per-room configuration supported. An occupied exclusive room prevents another patient's allocation, even if its second physical bed remains available. |
| 19 | Billing basis | `per_bed` / `per_room` on the room and each assignment snapshot. Calculator applies one assignment rate, without multiplying a per-room rate by bed count. No accommodation invoices are created. |
| 20 | Exclusivity | Serialized room locks, latest locking reads and a nullable unique exclusive-room assignment key. Occupied rooms cannot have exclusivity changed through ordinary configuration. |
| 21 | Base rate | Room-level exact decimal USD rate; no separate bed-price master. Zero/free rates allowed. |
| 22 | Charging policies | Existing-style Add/Edit/View modals; code, name, description, cycle hours, repeat-rules handling, effective dates, status and rule rows. |
| 23 | Dynamic hourly rules | One to 100 rules; hours and percentages support three decimal places. Add/remove controls are dynamic. No configurable minute fields or hardcoded tariff tiers. |
| 24 | Rule validation | Complete coverage from 0 through the cycle end, sorted by start hour; gaps, overlaps, duplicated/reversed/negative ranges, excessive percentages and ranges beyond the cycle are rejected. Effective dates are validated. |
| 25 | Calculator | Reusable `RoomChargeCalculator`: actual elapsed seconds determine rule boundaries; displayed hours are rounded only for presentation. Completed cycles apply the final configured tier, followed by the remainder tier. Exact decimal amount calculation; output includes elapsed hours, cycles, remainder, applied rule, percentage and amount. |
| 26 | Admission Requests | Live source-backed queue with patient/UHID, referring doctor, clinical department, reason, date, priority, derived status and View/Open Patient. Open Patient leads to the existing Patient History/details page. Server filters and Laravel pagination at 10/25/50/100. Draft clinical notes are intentionally excluded. |
| 27 | Number generation | Server generates `ADM-year-five-digit-ID` after insert inside the transaction, using the same ID-based numbering approach used by this checkout's Pharmacy. Database uniqueness; no JavaScript numbering, no changes to other modules' numbering. Sequence gaps after rolled-back work are acceptable. |
| 28 | Duplicate admissions | Patient row locked; latest active-admission check; nullable unique `active_patient_id` DB key. A referral's `clinical_note_id` is also unique. Admission request UUID supports safe retries. |
| 29 | Bed concurrency | Room/bed/assignment locking reads plus unique active-bed and active-admission assignment keys. Transfer locks rooms and beds in a stable order. Real isolated MySQL races passed. |
| 30 | Current Inpatients | Active admissions with patient, UHID, age/sex, clinical department, attending doctor, current room/type/bed, admission time, computed length of stay and priority. View/Transfer actions respect permissions. |
| 31 | Transfers | Same admission and number; reason and timestamp required; close old assignment, free old bed, create a new snapshotted assignment, occupy new bed in one transaction. Idempotent request UUID. Same-room exclusive transfer supported. |
| 32 | Assignment history | Append-only allocation history, including assigned/released times, assignment type, transfer reason, staff IDs and recorded accommodation labels. Closed history and financial snapshots cannot be edited through models. |
| 33 | Financial snapshot | Each assignment stores base rate, billing basis, policy FK, complete policy/rule snapshot and version timestamp, room/type/capacity/exclusivity and bed labels. Editing policies or rooms affects future assignments only. |
| 34 | Occupancy | Dashboard distinguishes maximum capacity, configured beds, physical operational beds, assignable beds and occupied beds. Percentage = occupied / physical operational beds; unavailable states excluded and zero denominator safe. Exclusive rooms have zero assignable beds while occupied. |
| 35 | Capacity regression | Passed: maximum limit, refusal to lower capacity, remaining slots, inactive physical beds retained, and real concurrent attempts for the last slot. |
| 36 | VIP regression | Passed: two physical beds, one occupied, other bed remains physically available but cannot receive another admission. At USD 50 per room, 24-hour estimate is USD 50, not USD 100. |
| 37 | Referral regression | Passed using isolated fixtures in the actual existing ClinicalNote structure. Source identity/JSON preserved; draft excluded; queue changes to admitted through the relationship. The live database currently has no eligible finalized pending referral. |
| 38 | Duplicate-admission regression | Passed: second active admission for the same existing patient is rejected without extra admission/assignment rows. |
| 39 | Concurrent allocation regression | Passed with two separate PHP processes against a disposable MySQL/MariaDB database: same bed, different beds of an exclusive room, last configured-bed slot. Exactly one success and one meaningful 422 rejection per scenario. |
| 40 | Transfer regression | Passed: same number, old release/availability, new occupation, preserved history, same-room transfer, invalid-date rollback and audit-failure rollback. |
| 41 | Rate-history regression | Passed: an assignment made at USD 10 retains that rate and its rules after the room changes to USD 15/99 or the policy changes. New transferred assignment receives its new room terms. |
| 42 | No Ward architecture | Confirmed in new migration/models/routes. |
| 43 | No duplicate Patient | Confirmed; existing Patient and UHID are reused. |
| 44 | No duplicate Doctor | Confirmed; existing Doctor/Employee reused. |
| 45 | No duplicate referral | Confirmed; no `inpatient_admission_requests` or duplicate referral model/table. |
| 46 | No inpatient journal | Confirmed: admission, assignment, transfer and estimates create no JournalEntry. Existing audit log is reused with `module=inpatient`; an audit record is not a journal posting. |
| 47 | No hardcoded sidebar | Confirmed: existing sidebar/composer unchanged; new navigation comes from the menu seeder and permission records. |
| 48 | Migration safety | Only `2026_12_08_180000_create_inpatient_foundation.php` applied to the hospital DB. No `migrate:fresh`, truncation or legacy-data rewrite. |

## Operational and security policies

- All physical Bed records count toward room capacity, including inactive/maintenance/blocked beds. Inactive means physically configured but not assignable; it does not remove a physical bed. There is no bed-removal workflow in this milestone.
- Ordinary CRUD cannot manually assign/release `occupied`. Occupied beds/rooms must be resolved through controlled transfer; discharge is a later milestone.
- Room-only viewers can see occupancy but not patient identities. Current-only viewers cannot inspect closed admission history; transfer availability for an existing admission requires transfer permission. Dashboard patient lists honor their underlying page permissions.
- Admission is possible only from an existing finalized flagged referral; patient/doctor/department must still be eligible. Admission cannot precede referral creation or occur in the future. Transfer cannot precede its current assignment or occur in the future.
- Referral completion is derived; the existing consultation/clinical-note status is not repurposed. Each source note can be admitted once. A future readmission uses the same patient/UHID and a new eligible source note.
- Room/bed state and charging terms are revalidated inside the transaction, with unique constraints as a final protection. Transactions retry supported deadlocks. The real concurrency check identified a MariaDB repeatable-read stale-read issue; the final code uses locking reads for active assignments, referrals and active admissions, and policy rules.
- A charging policy is optional at initial room setup. Without one, the calculator explicitly reports **Not configured**, rather than inventing an accommodation amount. An assigned policy must be active and effective at assignment time.
- Estimates are per assignment segment and are not posted charges. Future billing must define shared per-room allocation and how transfer segments/cycles settle; do not sum estimates into invoices automatically. Future discharge must release active assignment/patient/exclusive-room keys atomically.

## Validation and preservation evidence

- **144 PHP tests passed, 1,910 assertions**: Inpatient (38), Doctor Clinical Workspace, Pharmacy Sales, Accounting Reports, Inventory Management, Store Transfers and Goods Receipts.
- **3 real MySQL concurrency scenarios passed** with independent worker processes. Fixtures were placed in a fresh disposable database, which was removed afterwards; no hospital patients were admitted for testing. The probe and result are `tests/Support/inpatient-concurrency.php` and `storage/app/inpatient-concurrency-result.json`.
- Live installation verification: `storage/app/inpatient-install-verification.json`. Before/after hashes confirmed unchanged patients, doctors, departments, employees, consultations, clinical notes/orders, accounting settings, journal headers/lines, inventory movements, pharmacy sales and users. Existing menu/submenu/permission rows also remained identical.
- Existing hospital counts at installation: 2 patients, 1 doctor, 4 departments, 139 employees, 6 consultations, 4 clinical notes, 15 clinical orders, 30 accounting mappings, 28 journals, 62 journal lines, 14 inventory movements, 1 Pharmacy sale, 3 users. New rooms and inpatient admissions: **0**. No fabricated operational setup was inserted.
- Browser verification: local ERP login; actual six-entry sidebar; Dashboard, Rooms & Beds, Charging Policies and Admission Requests. Add Room and policy dialogs opened; VIP defaults and dynamic hourly rows checked without saving real setup records. Select2 loaded locally and browser error logs were empty. Centered desktop modal and approximately 374 × 811 CSS-pixel mobile modal checked; mobile form body scrolls and footer stays visible. Browser viewport restored afterwards.
- PHP formatting, JavaScript syntax and Blade compilation checks passed. Real-patient admission/discharge and financial settlement are not claimed as tested production activity.
- A later additional live database/page recheck was not executed because automatic approval review reached a usage limit. The installation hashes, isolated tests and browser observations listed above were completed before that limit.

## System timezone alignment

The ERP application and PHP runtime use `Africa/Mogadishu` (East Africa Time, UTC+3). A shared local `hospital-time.js` helper now pins browser-side calendar defaults to this same timezone, including RFQs, quotations, purchase requests/orders, goods receipts, doctor date labels and patient-age calculations. The header shows EAT. Native calendar values remain ISO dates internally; the configuration and view caches were refreshed.

Runtime verification confirmed the application/PHP timezone, +03:00 offset and the calendar rollover at 21:00 UTC. Six frontend tests passed, including computers set to UTC, Los Angeles and Kiritimati. A further full PHP regression attempt could not start because PHP's sandbox readability check rejected the Composer bootstrap; it is not counted as a passing rerun. The 144 PHP tests above passed before this timezone-display follow-up. Existing explicitly UTC-labelled biometric transport/audit values retain their original meaning and stored timestamps were not rewritten.

## Files and installation

- Migration: `database/migrations/2026_12_08_180000_create_inpatient_foundation.php`
- Menu/permissions: `database/seeders/InpatientMenuSeeder.php`
- Routes: `routes/inpatient.php`, required once from existing `routes/web.php`
- Thin controller: `app/Http/Controllers/Inpatient/InpatientController.php`
- Services: `app/Services/Inpatient/`
- Views: `resources/views/inpatient/`
- UI assets: `public/css/inpatient.css`, `public/js/inpatient.js`, local `public/vendor/inpatient-ui/` (pinned jQuery 3.7.1 and Select2 4.0.13, source URLs and licenses included)
- Tests: `tests/Feature/InpatientTest.php`, `tests/Support/inpatient-concurrency.php`

Explicit installation commands on a compatible checkout:

```powershell
php artisan migrate --path=database/migrations/2026_12_08_180000_create_inpatient_foundation.php --force
php artisan db:seed --class=InpatientMenuSeeder --force
```

Start operational setup in **Inpatient → Charging Policies**, then **Rooms & Beds**. Ensure the appropriate existing clinical departments have admission enabled. A doctor finalizes an existing Admission Referral; it appears automatically in **Admission Requests**. Staff select **Open Patient**, then **Admit as Inpatient** on the existing Patient details page, choose the referral/attending doctor/room/available bed, and create the admission. The patient appears in **Current Inpatients**. Admissions and transfers retain their own history without posting accounting.

## Patient-page admission initiation follow-up

Completed code changes:

| Required confirmation | Result |
|---|---|
| Admit as Inpatient on Patient page | Added to existing Patient Details dialog and Patient History/details page. The dialog action opens that same patient page and form. |
| No Add Admission in Inpatient pages | Removed direct Admit action, old inpatient admission POST route and inpatient creation dialog. Admissions is history/list only; Current Inpatients retains View/Transfer. |
| Admission Requests uses Open Patient | View remains read-only; Open Patient links to the existing patient page with the source referral selected where eligible. |
| Existing referral reused | Existing finalized ClinicalNote/Consultation source; multiple eligible referrals can be selected. No copied request data. Missing valid referral produces an explicit diagnostic before the form opens. |
| Duplicate active admission blocked | Before opening the form, returns the existing Admission Number. Rechecks inside the original transaction with patient/admission locks and unique constraints. |
| Bed availability revalidated | Available room choices exclude inactive/unavailable/over-capacity rooms and ineffective assigned policies. Bed choices exclude unavailable/assigned beds. Original service revalidates under row locks during save. |
| VIP/exclusive occupancy retained | Original serialized room locks and unique exclusive-room allocation key retained. Existing same-room transfer behavior retained. |
| No duplicate workflow | One Patient-scoped POST delegates to the existing AdmissionService. Both Patient view controls use the same form, permission and allocation service. |
| No migrate:fresh | No migration, schema reset, production fixture or clinical data rewrite used for this follow-up. |

Form includes read-only UHID/name, referral selection, original read-only reason/referring doctor/priority, responsible department, attending doctor, EAT date/time, room, bed, admission type and notes. Clinical source fields remain authoritative server-side. A referral from another patient is rejected even if its ID is submitted manually. Existing Patient view access and Admission Requests create permission are both required. Request UUID survives a failed submit so retries cannot duplicate admission/bed history. Only eligible finalized referrals are admitted, preserving the previous clinical eligibility rule.

Verification of the final implementation:

- **151 PHP tests passed, 1,995 assertions**, including 44 inpatient tests, timezone, doctor clinical workflow, pharmacy, accounting reports, inventory, store transfers and goods receipts. Artifact: `storage/app/inpatient-regression-junit.xml`.
- **11 frontend tests passed**, including patient/referral selection, active-admission blocking before form display, out-of-order availability replies, no-bed submission blocking, safe submit retries, Mogadishu date boundaries on computers in other timezones, and existing Pharmacy calculations.
- PHP formatting, JavaScript syntax and Blade compilation passed. These tests resolve the earlier Composer-bootstrap verification blocker; the installed test tools were run with permission to read their dependencies.
- Installed application read-only check returned HTTP 200 for all six Inpatient pages and the existing Patient details page. Patient admission context correctly returned 422 because no eligible pending referral existed. Fingerprints confirmed all monitored hospital, financial, stock, menu, permission and inpatient tables were unchanged. Artifact: `storage/app/inpatient-live-check.json`, checked at `2026-12-21T10:08:44+03:00`.
- At that successful check: 1 room, 0 beds, 1 charging policy/3 rules, 0 pending finalized referrals, 0 admissions/assignments. Configure the actual beds and finalize a real doctor referral before operational admission. No real patient was admitted for verification.
- Browser inspection could not be repeated in this chat because local browser access was unavailable. Patient form rendering and client interactions were verified by server-rendered feature tests and the frontend event tests; the earlier milestone's browser observations above are historical, not a new visual verification.

Subsequent infrastructure blocker: an optional rerun of the MySQL concurrency probe failed when local MariaDB stopped responding on port 3306. MariaDB's log reports missing tablespaces, future InnoDB log sequence numbers and an assertion/startup crash. A later read-only recheck also could not connect. This run does **not** count as a successful concurrency rerun; the earlier three passing races above remain historical evidence. The new disposable probe database `sumait_ipd_probe_b12ff0cd2a` could not be cleaned up while the server was unavailable. No database recovery, file replacement or reset was attempted. Restore a healthy MySQL service with appropriate backups before operational use or another live/concurrent verification. Preserve `erp_hospital`; never use migrate:fresh as a recovery step.

This infrastructure blocker was subsequently resolved in the separately authorized MySQL recovery task on 21 December 2026. See [XAMPP MariaDB recovery](MYSQL_RECOVERY_2026-12-21.md). Normal port 3306, recovery mode 0, writable transactions, all 106 hospital tables and ERP page access were verified after restoration and an observed XAMPP restart. The failed concurrency rerun above remains historical; it was not relabelled as a pass. Beds and finalized referrals still require operational setup.
