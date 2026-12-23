# Inpatient page removal

Removed **Admission Requests** and **Admissions** as confirmed by the user. The remaining menu is Dashboard, Rooms & Beds, Charging Policies and Current Inpatients.

- Removed both list routes, the referral-preview endpoint, queue/history queries and filtering branches, navigation links, dashboard queue and page-specific JavaScript.
- Removed the two database menu entries and their dedicated permission rows. The existing intake create grant moved to Current Inpatients; view/edit permissions were not expanded. Patient Details admission still requires Patient view access and the Current Inpatients create permission.
- Current patient viewing, printing and transfers now use `/inpatient/current/{admission}` and its transfer endpoint. Retired `/inpatient/requests` and `/inpatient/admissions` routes return 404.
- Shared detail and print templates were renamed to `_current-patient-detail.blade.php` and `current-print.blade.php`. No standalone request/history controllers or assets existed: their dedicated branches were removed from the shared controller, service and views.
- Existing Patient admission, doctor referrals, active patient management, room/bed rules, charging policies and bed history remain. Shared models, services and clinical tables are required by those retained features and were preserved.

Applied only `2026_12_21_120000_remove_inpatient_intake_history_pages.php`. No clinical tables or records were deleted; no migrate:fresh was used. Removed source code is archived under ignored `storage/app/inpatient-pages-removal-source`, and original menu/permission metadata is archived in `storage/app/inpatient-pages-removal-metadata.json`.

Verification: **45 inpatient tests / 250 assertions** and **5 patient-admission frontend tests passed**. PHP formatting, JavaScript syntax and Blade compilation passed. Installed database verification confirmed the four-entry menu and unchanged patient, clinical, accounting, inventory, pharmacy and accommodation records. Live checks confirmed the remaining pages and Patient admission control render successfully. The current patient still has no eligible finalized referral, so its existing admission diagnostic correctly returns 422.

Evidence: `storage/app/inpatient-page-removal-tests.xml`, `storage/app/inpatient-page-removal-install.json`, and `storage/app/inpatient-live-check.json`.
