# Nursing workspace

Installed at **Nursing → Nursing Dashboard**, reusing the ERP theme, authentication, existing Rooms/Beds and active Inpatient Admissions. Patient Charts and Service Requests list the same scoped current patients and open one admission chart. No new patient or admission workflow was created.

## Implemented

- Actual bed occupancy cards grouped by configured room type, with Available, Occupied, Discharge Intimation and Locked/Unavailable counters. Room, room-type, patient/UHID/admission and status filters; patient list and bed board. Unavailable rooms, occupied exclusive rooms, over-capacity configurations and ineffective charging policies do not advertise assignable beds. Only registered room types are displayed; the reference screenshots' ICU/neonatal wards and bed counts are not fabricated.
- Fixed patient identity, admission number/date/time, readable stay duration, allocated room/bed, department, primary and secondary doctors. Timestamps use **Africa/Mogadishu / EAT**.
- Vitals, nursing assessment, general notes, nursing/doctor messages and discharge-summary drafts. Entries retain observation time, server save time and signed-in author. Corrections append an attributed record with an original-entry link and reason. Signed entries cannot be edited or deleted. Blank, future and pre-admission records are rejected; UUID replay does not create a second entry.
- Service basket backed by existing Pathology, Diagnostic, Procedure and Medicine masters. Requests remain unsent until an authorized reviewer approves them. Approval revalidates active masters, current admission, assigned doctor and room access, then creates an admission-linked **ClinicalOrder** in the existing service queue. Existing outstanding duplicate services require review; repeated approval does not send twice. Medication approval additionally requires the assigned prescribing doctor's signed-in employee account. Nursing permission alone cannot sign a prescription as another doctor.
- Direct admissions do not need a manufactured OPD consultation. The additive migration permits a null consultation FK when the order has its actual admission. Clinical service processing, pharmacy group/details/dispensing and patient-debt reporting support that encounter. Existing outpatient values remain unchanged. Prescription groups include admission identity so separate stays do not combine in a sale.
- Bed transfer calls the existing atomic AdmissionService, preserving row locks, maximum capacity, status checks, exclusive occupancy and assignment/rate history. Requires both Nursing Chart Edit and existing Current Inpatients Edit; source and destination must be accessible rooms.
- Doctor transfer validates department-dependent active doctors, snapshots previous/new primary and secondary assignments, effective time, actor and reason. It does not rewrite earlier orders' doctors, referral snapshots or bed assignments. Replayed transfer requests are idempotent and conflicting reuse is rejected.
- Discharge intimation records or withdraws a notice with reason, optional expected time, version checks and audit history. It **does not discharge the patient, release a bed, finalize a bill, or post accounting**. A discharge summary remains explicitly a draft for medical review.
- Responsive layouts, labelled controls, escaped text, a service-request dialog and print styling. “Print Displayed Chart” prints the visible/filter-selected record page; it is not represented as an export of unshown pages.

## Permissions and setup

The idempotent NursingMenuSeeder adds Dashboard, Patient Charts, Service Requests and Room Access. It initializes only the existing active Super Administrator group; no other existing group grants are changed.

Use existing **Group Permissions** to grant Nursing pages and actions. Use **Nursing → Room Access** to assign specific existing rooms to each nursing/doctor user. Ordinary users start with no room access. A user with Room Access Edit administers all rooms. Viewing a menu does not bypass room scope; direct chart/catalog URLs, chart saves, service requests/reviews and transfers enforce it on the server. Mutations recheck the active admission under patient/admission locks. Ended stays remain read only.

The approving prescriber needs Service Requests View/Approve and access to the admission's room. Pharmacy dispensing retains its existing inventory/store scope, configured receipt accounts, stock checks and posting permissions. Nursing requests do not grant lab result approval, pharmacy stock access or journal posting rights.

## Deliberate boundaries

The reference's dedicated OT, packages, other-charge tariffs and doctor-visit charging are not existing selectable service masters and were not invented. Existing clinical Procedures are supported. No automatic medicine administration, medical recommendations, live chat notifications, doctor-verified discharge summary, final discharge or inpatient invoice/deposit settlement was introduced. Nursing/doctor messages are admission-scoped saved chart entries, not an external messaging integration.

Clinical service orders reach existing processing queues. Approval alone records no revenue, stock issue or payment. Pharmacy finalization continues to use its existing stock and accounting engine; separate lab/imaging inpatient invoicing remains a later workflow.

## Validation and installation

Additive migration: `2026_12_22_160000_create_nursing_workspace.php`. No migrate:fresh, historical record reassignment, or patient/bed fixture was used in the installed hospital database.

On another deployment that already has the admission/service-context migrations, install with:

```text
php artisan migrate --path=database/migrations/2026_12_22_160000_create_nursing_workspace.php --force
php artisan db:seed --class=NursingMenuSeeder
```

**140 feature tests / 1,491 assertions passed** across Nursing, Inpatient, Doctor Clinical Workspace and Pharmacy. Coverage includes room isolation, denied direct requests, immutable records/corrections, admission timestamps, discharge-notice concurrency, approval permissions, assigned-prescriber signature, original OPD preservation, exact-once sending, existing pathology/imaging queues and actual pharmacy stock/GL/receipt/debt processing for an admission without an outpatient consultation. All transactions in these tests use isolated fixtures.

The migration also passed the disposable MariaDB probe, including same-bed, exclusive-room and capacity races. Installation fingerprints confirmed original patient, employee, clinical, OPD billing, pharmacy, inventory, admission and accounting values were unchanged. Read-only installed checks returned HTTP 200 for dashboard, bed board, charts, service requests, access administration, the existing admission chart, its catalogue and original Patient History. Existing counts remained 2 patients, 6 consultations, 15 clinical orders, 30 journals, 14 inventory movements and 1 occupied admission/assignment; new nursing clinical tables remained empty.

The Chrome UI was checked against the installed local ERP: new Nursing menu, themed dashboard, actual occupancy, admission chart, service dialog and real Pathology catalogue search. No request, chart entry, transfer or clinical action was saved in that browser check.

After the dashboard name/bed-search polish, the focused Nursing suite passed again: **13 tests / 115 assertions**. The installed read-only check was repeated successfully; all monitored hospital values and empty nursing clinical tables remained unchanged.

Private verification artifacts: `storage/app/nursing-regression.xml`, `nursing-regression.txt`, `nursing-mysql-probe.txt`, `nursing-workspace-install.json`, `nursing-live-check.json`.
