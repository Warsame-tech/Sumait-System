# Patient Outstanding Payments Report

Implemented locally at `/reports/patient-outstanding`, under Reports → Patient Outstanding Payments.

## Sources and calculations

The SQL report combines consultation charges and laboratory/imaging OPD bills with posted USD journal entries. It matches receipts and subsequent OPD collections to their original document and receivable account. Linked posted reversals are applied only when effective by the selected cutoff. Gross charge less adjustments less payments equals outstanding. Discounts already included in the net AR charge are not deducted twice. Only documents with positive remaining debt are listed; fully settled documents and free visits are excluded.

Current mode uses the application date. Historical mode reconstructs posted events through the cutoff, including that whole date. Charge-date filters select charges rather than payment dates. Directory totals cover the outstanding documents in the selected scope, not all lifetime patient activity. Laboratory and imaging detail expands the saved bill-line snapshots; an existing collection link is offered where permitted.

The report includes one patient row, SQL search/sorting/pagination, service/doctor/department/branch/date/amount/status/age filters, summary cards, aging, a scrollable details modal, and full filtered Print/Excel/PDF exports with shared branding. Exports are limited to 25,000 patients and require narrower filters beyond that limit.

## Permissions and audit

All page, JSON, export and details requests require the existing submenu `can_view` permission. The idempotent menu seeder grants only this new View permission to the existing active Super Administrator group, preserving existing explicit grants. Other groups can be configured through Group Permissions. No authorization bypass was added. Other users require a linked employee branch and are restricted to the service doctor's branch. Report access/export/detail activity uses existing accounting audit logs (report sentinel record ID 0). Responses disable caching.

## Reconciliation and limits

Full authorized USD patient debt is compared with posted balances in the configured patient receivable accounts at the same cutoff, independently of directory filters. Missing mappings or unavailable branch GL allocation show an unavailable reconciliation state. Unallocated manual postings, patient credits, and unsupported billing sources can produce a visible difference; the report never invents patient allocations.

There is no stored patient due-date policy, so aging is explicitly **Age Since Charge**, not overdue. The report does not invent overdue amounts, pharmacy/procedure billing, credit-note allocations, or consultation collections. Branch/department ownership is derived from current doctor employee records because immutable historical branch attribution is absent. These limits require source-data enhancements before those additional analyses can be reliable.

## Files

- `app/Services/Reports/PatientOutstandingService.php`
- `app/Http/Controllers/Reports/PatientOutstandingController.php`
- `resources/views/reports/patient-outstanding/index.blade.php`
- `database/seeders/PatientOutstandingMenuSeeder.php`
- `routes/web.php`
- `tests/Feature/DoctorClinicalWorkspaceTest.php`
- `tests/Frontend/patient-outstanding.test.cjs`

## Validation

The clinical regression suite passed 27 tests / 446 assertions, including report permissions, historical cutoffs, $20 charge/$5 receipt/$15 debt, search/age/date filters, payment and charge reversals, lab/imaging discounts and multiple collections, grouped patient totals, reconciliation, and Excel generation. These use an isolated SQLite database; production transactions are not changed. The local MySQL read-only check returned one patient with USD 2.00 outstanding and USD 2.00 GL AR, difference USD 0.00. The local menu seeder ran successfully, both routes registered, and Blade compilation succeeded.

Browser appearance and the physical print dialog have not been visually verified. PDF uses the existing tested shared pdfMake export builder; Excel uses the existing shared branded workbook exporter.
