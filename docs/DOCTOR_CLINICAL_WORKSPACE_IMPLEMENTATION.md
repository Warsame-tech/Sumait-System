# Doctor Clinical Consultation Workspace

Implemented and installed on 4 November 2026.

## Follow-up corrections

- Replaced global auto-opening with the per-menu database flag `menus.is_auto_open` (Always open). The additive migration enables Doctor only; other/new menus default to false. Doctor stays open independently while other menus retain normal accordion behavior. The separate browser-local Keep sidebar expanded preference remains available. Targeted menu/render tests passed **2 tests, 36 assertions**, and the rendered Alpine test verifies an always-open Doctor alongside independently toggled other groups. No permissions are changed.

- Added and installed the dynamic **Doctor** menu with **Visit Total, Visit Pending, Visit Finalized and Doctor Visit** submenus. The matching inline dashboard buttons/handlers are removed. Each submenu reuses the existing Doctor Dashboard and server-side queue with its own category, retains the selected date and shows the proper active menu. Menu registration copies existing clinical View grants only, preserves customized permissions, and retains active doctor/dashboard assignment checks. Targeted menu/render tests: **2 passed, 31 assertions**; rendered JavaScript and sidebar preference checks passed. Installer: `database/seeders/DoctorVisitsMenuSeeder.php`.

- Doctor Dashboard now has **one application sidebar**. Doctor identity, date and visit filters are a responsive horizontal toolbar above full-width working content. The shared header adds **Sidebar options → Keep sidebar expanded** with safe browser-local persistence; normal collapse remains available when unpinned, and mobile drawer behavior is unchanged.
- Verified shared sidebar preferences by executing the rendered Alpine state: pin/unpin, persistence across reinitialization, desktop collapse and mobile open/close all passed. Doctor/clinical regression: **40 tests, 439 assertions passed**; rendered JavaScript checks passed.
- Finished the pending service-removal change: within the authorized edit window, removing pending drugs/lab tests cancels their orders with an audit trail and removes them from active selections. Readding restores the same order/reference without duplicates. Processing/completed services cannot be removed; cancelled orders cannot be processed from service queues. The regression suite includes removal, cancellation history, readdition and processing protection.

- Finalized visits now open read-only with an **Edit** action and SweetAlert confirmation while inside the original 24-hour window, including eligible history entries. The treating doctor's existing Edit permission is sufficient; a separate Approve grant is no longer required for their own visit. Supervisor access remains explicitly permission-controlled. Pending prescription details can be amended with audit records; completed service results remain unchanged. Saving does not reset finalization time. **20 clinical tests, 167 assertions passed**, including history/Edit visibility, expiry enforcement, pending prescription correction and retention of original snapshots.

- Dosage is now a searchable schedule dropdown (OD, OD morning, BD, TID, QID, SOS/PRN, weekly/custom). Fixed daily schedules calculate Total immediately from NOD: QID × 2 days = 8. The server repeats this calculation rather than trusting the client total. These calculated totals are recorded as scheduled administrations, with matching print/Pharmacy Queue labels; they do not infer tablets, mL or bottles per administration. Nonfixed schedules retain manual totals. Previous detailed/free-text instructions remain preserved. **17 clinical tests, 140 assertions passed**.

- Fixed fresh-consultation save serialization: an empty PHP document was emitted as `[]`; JavaScript previously kept it as an Array, whose named clinical fields were discarded by JSON.stringify. Client state now always starts as an object. A frontend test executes the real Save Draft handler with an initially empty array and verifies the outgoing complaint and all six selection arrays. Finalization also identifies the specific medicine missing Dosage, NOD or Total before sending the request; drafts still allow incomplete rows.

### Current save/finalize behavior (supersedes the earlier separate-submit design)

- No separate laboratory, radiology, procedure or prescription submit buttons remain in the workspace.
- Save Draft persists editable clinical selections. Finalize submits all selected services and prescriptions and finalizes the note in one database transaction. Invalid prescription instructions/days/quantity roll back the whole finalization, including all newly created service orders. Existing independent service histories remain intact and repeat finalization does not duplicate orders.
- Normal amendment is allowed strictly before 24 hours from the original `finalized_at`; at exactly 24 hours both saving and finalizing are blocked server-side. Later saves never restart the window. Existing ownership, permissions, amendment reason and audit controls remain enforced.
- Updated clinical suite: **16 tests, 134 assertions passed**, including combined finalization, retry idempotency, transaction rollback and the exact 24-hour boundary.

- Medicine UI simplified further at the user's request to **Item Name / Dosage / NOD / Total**, with inline remove, medicine search and store selector. Dosage is one full clinician-entered instruction field; extra dose/unit/route/strength/formulation panels and the calculate button were removed. Submission validates dosage instructions, days and explicit total without requiring removed fields. Previously stored detailed prescriptions remain preserved. No dose or quantity is inferred from free text.
- Compact prescription regression: **14 clinical tests, 116 assertions passed**. The actual JavaScript row renderer is also executed in a DOM stub to verify four columns and exactly three visible inputs.

- Matched the supplied compact layouts: doctor profile beside chart/queue; patient history beside the clinical card grid. Family/Past History are separate cards, prescriptions use compact rows, and additional details remain expandable without removing fields.
- Removed the duplicate My Patients shortcut and the workspace submenu that redirected to the same Doctor Dashboard. Workspace permission records remain intact; the single existing application sidebar supplies navigation.
- Disabled split-header DataTables scrolling on the doctor queue; its enclosing table container handles horizontal overflow.
- Fixed missing page dependencies: the consultation now loads jQuery and Select2 before its search script, and the service queue loads jQuery/DataTables. Asset versions invalidate cached workspace CSS/JavaScript. Tests check asset presence and load order, not only script syntax.
- Read-only verification against the local MySQL database returned **12 lab tests, 27 radiology tests and 5 medicines**, with the configured Pharmacy Store selected by the catalog service. No catalog records were recreated or altered.
- Follow-up isolated clinical/doctor regression: **32 tests, 368 assertions passed**. The local in-app browser reached `http://127.0.0.1:8000/login`; authenticated interactive verification was not possible without signing in. No cPanel/hosting access was used.

## Existing components reused

- Existing consultation IDs/numbers, patient UHID, registered doctor/employee/department relationships, visit types and statuses.
- Existing Doctor Dashboard assignment checks and server-side patient queue, date/category filters and chart.
- `layouts.app`, dynamic theme variables, Branding Settings logo, Select2, SweetAlert2, DataTables and existing custom group permissions.
- Active Pathology Test/Group/Sample masters for laboratory search, and Diagnostic Test/Group/Template masters for radiology.
- Existing Item Master, Pharmacy Store records, Inventory Access restrictions and signed inventory movement/batch records. Availability includes outgoing movements and is scoped to each store; expired stock is excluded.
- Existing consultation registration, free follow-up policy, payment options and accounting remain unchanged.

Live inspection found no clinical note, prescription, diagnostic order/result, symptom/diagnosis/procedure master or dispensing tables. Pathology Group Series currently stores master configuration only; no existing operational service-order numbering implementation was available.

## New implementation

The dashboard's patient View/name/row opens `/clinical/consultations/{consultationId}`. The full-width queue precedes the chart; compact profile/date/status controls replace the additional navigation column and inactive activity placeholders. Mobile cards use the same server-paginated response, search and controls as the desktop table.

One primary consultation Blade provides patient identity/photo/contact, history grouped by actual visit date, visit-specific symptoms/history, vitals, examination, laboratory/radiology/procedure selections, prescriptions, primary/secondary diagnoses, assessment/plan/follow-up/remarks and admission referral fields. Historical links require the selected visit to belong to the active patient's record and always open read-only. A previous visit's own saved document and orders are loaded, never the current document.

Clinical terms can be searched and entered by authorized treating clinicians when absent. No fabricated symptom, ICD, procedure, drug dose, strength, formulation or price master was seeded. Strength/formulation may be documented explicitly because Item Master has no separate structured fields for these values. Recorded vitals identify the recorder and measurement/save times; a unique per-consultation document avoids duplicate vital rows.

Draft saving sets the existing consultation status to `in_progress`; finalization sets `completed` and submits selected services atomically. Neither action creates journals, changes fees/payment allocations nor issues stock. Assessment and diagnosis are optional: doctors complete the relevant clinical sections. Required prescription details apply only to selected medicines, and referral details only to a selected admission referral. The current clinical suite passes **18 tests, 146 assertions**, including finalization without an assessment or diagnosis.

Service submission is explicit, transactional and protected by a unique consultation/kind/service key and visit lock. Each genuine order preserves patient, consultation, doctor, service identifier and snapshot, submitter/time, unique reference and independent status. Reference format uses service prefix, year and globally unique database identity, without changing existing configured master series. Repeated submissions do not duplicate orders. Submitted selections cannot be silently removed or rewritten, including after master deactivation.

Authorized service users have server-paginated Laboratory Orders, Radiology Orders and Procedure Orders queues with pending/processing/completed lifecycle, actual result/completion notes, optimistic version checks and audit records. Completed results cannot be overwritten. Pharmacy Queue displays signed prescription instructions and remains pending; no false dispensing/completion operation is offered.

Prescriptions capture dose/unit, route, configurable frequency, days, explicit dispensing quantity, instructions, strength/formulation and selected store. Pharmacy stores are available by default; other stores require existing inventory permission and store scope. Current store availability and batch/expiry details are shown; out-of-stock prescribing is permitted. Automatic quantity calculation only applies when tablet/capsule inventory and dose units match, the schedule is fixed daily, and the course yields an exact whole dispensing quantity. Liquids, PRN, weekly/custom schedules and fractional course quantities require explicit entry. Prescriptions are never bound to a batch and never deduct inventory.

Admission referrals retain reason, active admission department, dependent active doctor, priority and notes. They do not create admissions or assign beds.

## Clinical records, amendment and concurrency

Additive migration: `database/migrations/2026_11_04_140000_create_clinical_workspace.php` creates only:

| Table | Purpose |
|---|---|
| clinical_notes | Unique visit document, version and actual finalized timestamp/user |
| clinical_revisions | Append-only original/updated snapshots, actor, action, time and reason |
| clinical_terms | Minimal clinician-entered symptom/diagnosis/procedure terms |
| clinical_orders | Service/Rx snapshots, source IDs, references, results and independent statuses |

Only the treating, actively linked doctor with the assigned Doctor Dashboard and workspace permission may access an active visit, unless the user has an explicit clinical supervisor `can_verify` grant. Administrator group names do not bypass this rule. Amendments require edit + approve permission, ownership/supervisor access, a reason and server time within 24 hours of `finalized_at`. The timestamp and original finalized revision are preserved. After 24 hours, normal updates and new order submissions are blocked. A separate `can_reverse` permission permits append-only corrections without changing original notes. All saves use optimistic versions and database locks. Rollback refuses to drop nonempty clinical tables.

## Menus and permissions

`ClinicalWorkspaceMenuSeeder` adds the workspace and four service queue submenus to the existing dynamic Clinical menu. It initializes the existing active Doctor group's view/create/edit/own-amend permissions only when no permission record exists. Custom existing grants are preserved. No users/groups or parallel permission system were created.

Service operators must receive the appropriate new queue's **View** and **Edit** permissions through existing User Management → Group Permissions. Supervisor **Verify**, controlled amendment **Approve**, and append-only correction **Reverse** are explicit workspace permissions; supervisor/correction access was not broadly granted. A doctor can see their own consultation's submitted orders/results without access to everyone else's service queue.

## Files

- Controllers: `app/Http/Controllers/Clinical/DoctorConsultationController.php`, `ClinicalOrderController.php`.
- Services: `app/Services/Clinical/ClinicalAccess.php`, `ClinicalCatalog.php`, `ClinicalWorkspace.php`.
- Models: `app/Models/ClinicalNote.php`, `ClinicalOrder.php`.
- Routes: additions in `routes/web.php`.
- Configuration: `config/clinical.php` (frequency labels/calculation multipliers).
- Database: migration above and `database/seeders/ClinicalWorkspaceMenuSeeder.php`.
- Views: `resources/views/clinical/doctor-consultations/show.blade.php`, shared service queue `resources/views/clinical/orders/index.blade.php`, existing `resources/views/dashboards/doctor.blade.php`.
- Assets: `public/css/clinical-workspace.css`, `public/js/clinical-workspace.js`.
- Verification: `tests/Feature/DoctorClinicalWorkspaceTest.php`, `tests/Frontend/clinical-workspace-syntax.test.cjs`, `scripts/verify-clinical-installation.php`.

## Print and responsive implementation

The primary consultation page contains a saved-record A4 portrait report using the dynamic hospital logo, bilingual hospital names, patient/visit/doctor identity, clinical sections, vitals, selections and actual order statuses/results, prescription instructions, referral, amendment/correction labels and signature area. Drafts and unsubmitted selections are explicitly labelled. Unsaved form changes are excluded from the saved clinical print summary. Shared print CSS removes navigation and supplies A4 margins.

Desktop uses a history/clinical grid; tablet reduces prescription/vitals columns; mobile stacks sections and provides expandable history and prescription rows without fixed page widths. Automated rendering and script parsing passed. Interactive browser, mobile viewport and physical/A4 print-preview visual inspection were **not performed**; they are not claimed as verified.

## Actual verification

- Initial combined clinical/doctor/consultation run: **62 tests, 612 assertions passed**.
- Expanded regression across clinical, Doctor Management, Consultation Management, Diagnostic Management, Pathology Master, Stock Movement, Store Transfers and Theme Settings: **153 tests, 2,103 assertions passed**.
- Final focused clinical run: **13 tests, 102 assertions passed**, including incomplete prescriptions, preserved custom grants, rollback protection and vitals recorder handling.
- Rendered workspace, queue and dashboard: **9 inline scripts parsed**, plus the shared workspace JavaScript parsed by Node.
- Actual MySQL installation: the single targeted additive migration and menu seeder completed successfully.
- Before/after full-row SHA-256 comparisons across **24 existing hospital tables** found **no changes**. New clinical tables remained empty; all write tests used SQLite `:memory:` and synthetic records.
- Audit evidence: `storage/app/audits/clinical-workspace-2026-11-04/before.json` and `after.json` (hashes/counts only).

Failures found during development—Blade JSON expression compilation, order route argument ordering and the existing User name accessor—were fixed and covered by subsequent passing runs.

## Integration boundaries

- The inspected system has no Pharmacy Dispensing transaction workflow, quarantine-state field, inpatient/bed module, procedure billing workflow or structured clinical coding master. This change does not manufacture any of them. Prescriptions stay pending for future authorized dispensing; procedure charges await billing review; admission referrals remain requests. Expired batches are excluded; there is no existing quarantine status to query.
- Laboratory/radiology results use minimal actual text-result capture in the shared order queue; analyzer interfaces and structured result interpretation are outside this workspace change.
- Missing master strengths/formulations/codes require actual clinician/master data rather than inferred clinical values.
- No real patient visit was opened and changed merely to demonstrate functionality. Interactive visual checks remain outstanding as stated above.
