# Present / Absent report

Rules confirmed by the user: **every calendar day**, **all currently active Employee Master records**.

## Responsive layout and Employee Master mapping

The standalone report no longer uses split DataTables scroll headers. Native table header/body groups stay within a full-width table and a horizontally scrollable container on small screens. Spacing, filter controls, summary cards and table text have responsive styles; one shared application layout/sidebar is retained. PHP/JavaScript and page-render checks passed; desktop/mobile visual inspection was not performed for this revision.

Biometric mapping is now available on the **existing Employees module**: Add Employee using its normal required HR fields, then click **Biometric Mapping** on that employee's row. Select the device and an existing User ID/name already read from the physical machine. Specify an effective UTC timestamp. The mapping save creates no employees and does not guess identity from names. It requires the existing `employees.index` View/Edit permission; biometric-management Edit alone is insufficient. The prior Mapping button is removed from the device directory so the normal staff workflow starts in Employees.

An explicit unchecked-by-default **link previously unmatched punches** option resolves only that exact device/PIN, only punches at/after the mapping's effective start, and only logs with no employee association. Existing mapped logs and employee records remain unchanged. A conflicting active PIN owner is rejected, and ended mapping intervals cannot be overlapped. Repeated reconciliation is idempotent. Actor/employee/device IDs and the number resolved are recorded through existing application logging; no credentials/templates are stored. This explicit reconciliation is authorized by the user's request to map staff through Employee Master and supersedes earlier documentation saying reconciliation is unavailable.

Current real identities were not automatically assigned: the administrator must select the correct employee/User ID pair. Existing staff and the 143 staged device users remain distinct until those associations are approved. This avoids creating 143 duplicate/incomplete employees or misassigning attendance.

New files: `app/Http/Controllers/Hr/EmployeeBiometricMappingController.php`, `resources/views/management/employees/biometric-mapping.blade.php`. Existing Employees row action, report styles, protected routes and tests were updated. **58 tests passed / 550 assertions**, including explicit reconciliation bounds, idempotency, no duplicate employees, conflict refusal and Employee-module authorization. No device commands or schema migration were required.

Standalone page added: **Human Resources → Attendance Report**, route `hr.attendance-reports.index`, URL `/hr/attendance-reports`, separate Blade `resources/views/hr/attendance-reports/index.blade.php` and controller `AttendanceReportController`. Select device, From date and To date (inclusive), then Generate Report. The existing device action remains available. This page enforces the confirmed all-active/every-calendar-day rules and reuses `BiometricPresenceReport`.

`AttendanceReportMenuSeeder` was applied successfully to local MySQL. It registers the report below the existing Employee Master HR parent and initializes View only from existing explicitly authorized biometric-view groups, preserving report-specific permission overrides. Verified local grant: Super Administrator View. Other groups are controlled by existing Group Permissions. No employee, mapping, attendance or machine changes were made.

Latest validation: **56 tests passed, 538 assertions**, including separate submenu idempotency, parent/group access, standalone page rendering and two-date inclusive expected-day counts. Route and PHP syntax checks passed. The earlier MySQL connection refusal below was resolved externally before this submenu task; local menu seeding/verification succeeded.

Open HR → Biometric Devices → **Present / Absent**, choose From/To dates, and Generate Report. The report shows daily headcounts and per-employee totals. Date ranges are inclusive, use the device timezone and cannot include future dates or exceed 367 calendar days. It reads saved Laravel attendance; it does not query the device or change any records.

- Present: at least one mapped punch on an expected date; multiple punches count once per employee/day.
- Expected: selected calendar dates on/after the employee's recorded hire date.
- Provisional absent: no mapped punch on a completed prior date, with the selected data explicitly confirmed complete and no unresolved attendance identities in the range.
- Pending: no punch yet today, data not confirmed complete, or unmatched events in the period that could belong to an apparently absent employee.
- Excluded: before hire date (or nonworking dates if an alternate calendar rule is explicitly submitted).
- Summary counts are **employee-days**. The daily table shows headcounts for each date. The employee count is the number of currently active employees, not an absence total.

No shift/leave/holiday/overnight-shift/payroll rules are implemented. Historical active status cannot be reconstructed from the current Employee Master. All absence labels are provisional. All currently active employees are included per the user's instruction, but punches at other devices are not included in this device-specific report; confirm the device is the appropriate complete attendance source before interpreting missing punches.

If imported logs remain unmatched, complete approved PIN → existing employee mappings first. This module does not guess matches from names or create employees. Existing unmatched historical records are not silently remapped. Missing identities will therefore remain pending in this report until a separate reviewed reconciliation is completed.

The existing Logs dialog also has inclusive date filters, mapping-status filter, device names and event/user/mapped/unmatched totals. These are raw punches, not daily headcounts. Codes remain raw because the actual device code configuration has not been independently verified. The Mapping modal now focuses on mapping and no longer shows unrelated connection diagnostics.

Tests: **55 tests passed, 527 assertions**, including duplicate-punch day counting, both active employees, today's pending state, unmatched-data blocking, data-completeness confirmation, future-date refusal, permissions, hire-date exclusions and calendar rules. PHP and page JavaScript syntax passed. The live MySQL aggregate verification was **BLOCKED**: localhost:3306 actively refused connections at verification time; no local services were started or database content changed. Browser visual QA was not performed in this revision.

Files: `app/Services/BiometricPresenceReport.php`, `app/Services/BiometricAttendanceReport.php`, existing biometric controller/routes/Blade and feature tests. No schema migration or device command is needed.
