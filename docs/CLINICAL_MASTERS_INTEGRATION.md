# Clinical Masters Integration

Implemented locally on 6 November 2026.

## Existing data and storage

The existing clinical_terms table is the single catalog for symptoms, examinations and diagnoses. clinical_notes.document remains the saved consultation snapshot and clinical_revisions retains audited originals and amendments. Existing consultations, patients, orders, pharmacy selections and vital signs are reused.

Inspection found no separate symptom, physical examination or diagnosis catalog tables. The local clinical_terms table contained zero records. No clinical master examples or external diagnosis lists were inserted.

The additive migration 2026_11_06_160000_extend_clinical_masters.php adds sort order, category, description, classification, version and nullable unique code identity to clinical_terms. It adds clinical_selections with foreign keys to the consultation and central master, snapshots, patient findings, notes and primary flags. Valid existing saved master IDs are backfilled without rewriting clinical documents. Old master codes and descriptions are retained.

## Management

Management → Clinical Masters uses one page at resources/views/management/clinical-masters/index.blade.php. Three icon sections use dynamic theme variables. Add, View and Edit use the same modal. The server-side DataTable supports text/code search, sorting, status filtering and pagination. Status changes retain records.

Symptom/examination normalized names are unique per kind. New or edited diagnoses require a code and support an optional named classification and version. Codes are unique within their normalized classification/version. No ICD classification is inferred. Legacy uncoded diagnoses retain their saved values until explicitly edited.

ClinicalMastersMenuSeeder inherits only existing departments.index management grants and uses firstOrCreate to preserve subsequent group restrictions. The visible submenu has View, Create, Edit and Delete/deactivate permissions through the existing PermissionService. Doctors searching masters only need access to their assigned consultation, not management CRUD permission.

## Consultation integration

Symptom, diagnosis and physical examination selectors search active central records through the consultation catalog endpoint. Searches are case-insensitive and debounced. Pagination returns 30 results and a pagination.more indicator. Examination categories come from active master records.

Doctors can record symptom severity and existing duration/complaint notes, individual examination findings and notes, diagnosis remarks, and primary/secondary/provisional/working designation. Duplicate master selections are discarded and only one primary diagnosis is accepted. Notes never create symptom, examination or diagnosis master records. Existing procedure free-text behavior is retained.

Draft saves persist selections and findings. Reopening reads the consultation snapshot. Changes or deactivation of a selected master do not silently rewrite an existing saved name, code, classification or finding. Selection changes synchronize the FK-backed detail rows. Removing selections retains previous versions in the clinical audit.

The original 24-hour finalization deadline and authorized historical-view workflow remain enforced server-side. No new approval step was added. Existing general examination/vital-sign fields remain in place. Physical examination occupies a responsive grid area and the selector category filter is optional.

## Files

- app/Models/ClinicalTerm.php
- app/Http/Controllers/ClinicalMasterController.php
- app/Http/Controllers/Clinical/DoctorConsultationController.php
- app/Services/Clinical/ClinicalCatalog.php
- app/Services/Clinical/ClinicalWorkspace.php
- database/migrations/2026_11_06_160000_extend_clinical_masters.php
- database/seeders/ClinicalMastersMenuSeeder.php
- routes/web.php
- resources/views/management/clinical-masters/index.blade.php
- resources/views/clinical/doctor-consultations/show.blade.php
- public/js/clinical-workspace.js
- public/css/clinical-workspace.css
- tests/Feature/DoctorClinicalWorkspaceTest.php
- tests/Frontend/clinical-workspace-syntax.test.cjs

## Verification

- Isolated SQLite clinical suite passed 26 tests, 374 assertions.
- After hardening status-change authorization, the three focused master tests passed 69 assertions, including rejection of status changes through Edit without Deactivate permission.
- Tested all three masters, CRUD, normalized duplicate names, code/version uniqueness, unauthorized management changes, active search, pagination, incorrect-kind/inactive selection rejection, free-text master prevention, finding persistence, duplicate selection prevention, preserved name/code snapshots, inactive historical selections, 24-hour amendments and deadline enforcement.
- Existing clinical suite covers cross-patient isolation, prior visit view-only behavior, primary diagnosis validation, draft/finalize/version conflicts, laboratory/radiology search, pharmacy prescription selection and calculations, pending-order removal, and absence of unintended journals/stock movements.
- Node checks passed for the actual workspace script, rendered workspace/queue/dashboard inline scripts, compact medicine rendering and Save Draft serialization.
- All three rendered management inline scripts parsed successfully.
- Local additive migration and menu seeder completed. Authenticated internal rendering of the local management route returned HTTP 200. Existing administrator View permission resolved true.

## Remaining limits

The catalogs require hospital-approved entries because the local master table was empty. No diagnosis code validity certification is implied. Responsive CSS and modal/search structure were inspected and rendered, but interactive browser checks at desktop, tablet and mobile widths were not performed. Clinical records used for persistence verification were isolated test fixtures.
