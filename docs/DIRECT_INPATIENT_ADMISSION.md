# Permission-based direct admission

Users with existing Patient view access and **Current Inpatients → Create** permission can open Admission from the Patient Directory without a doctor Admission Referral. No permissions were newly granted by this update.

The referral selector is optional. Without a referral, staff enter the admission reason and priority, select an active primary doctor, optionally select a distinct active secondary doctor, and choose the responsible department, admission time/type and an available room/bed. Existing referrals remain selectable and their saved clinical details remain authoritative when submitted.

Direct admission uses the same atomic allocation service and patient/room/bed locks. Duplicate active admissions, duplicate bed assignments, capacity violations, unavailable beds and occupied exclusive/VIP rooms remain blocked. Request UUID retries are idempotent and bound to the same patient and actor. Direct admission does not fabricate ClinicalNote, Consultation or referring-doctor records. Direct records display and print their admission reason without expecting a referral snapshot.

Applied migration `2026_12_21_140000_allow_direct_inpatient_admission.php` makes only the source referral, consultation, referring doctor and referral snapshot nullable. Existing foreign keys, uniqueness and hospital record values are preserved. The required primary doctor continues to use `attending_doctor_id`; optional secondary doctor uses `secondary_doctor_id`.

Verification: **49 inpatient tests / 300 assertions passed**, including direct admission, optional secondary doctor, source referral validation, permissions, retry safety, duplicate prevention, bed restrictions and printing. **8 frontend tests passed**, including opening and submitting the direct form without referrals. Blade compilation and PHP/JavaScript checks passed. Installed Patient Directory and Patient History return 200; the live patient admission context changed from the old missing-referral 422 to **200 with zero pending referrals**. All monitored hospital records remained unchanged. No real admission or financial posting was created for testing.

Operational setup requires an available configured bed. The user subsequently confirmed physical Bed 1 in SH201 as unoccupied. It was registered through the capacity-checked service as **SH201-B1**, status available, and verified in admission room/bed choices. Admission Requests and Admissions pages remain removed.

Patient UHID, patient name and referring doctor now render as fixed output text, rather than editable-looking inputs. Direct-admission reason, priority and the other admission choices remain editable. A Refresh room / bed availability button reloads the available choices without reopening the form. Server tests confirm forged submitted patient values cannot modify the Patient Master. **50 inpatient tests / 309 assertions** and **8 frontend tests** passed after this change. Bed registration preserved clinical and financial records; no real admission was created. Evidence: `storage/app/sh201-bed-registration.json`, `storage/app/admission-availability-inspection.json`, `storage/app/admission-readonly-bed-tests.xml`.

Evidence: `storage/app/direct-admission-tests.xml`, `storage/app/direct-admission-install.json`, `storage/app/inpatient-live-check.json`.

## Department-dependent doctors

Primary and optional secondary doctor choices now depend on the selected department, using the doctor's existing Employee Master `department_id`. Only active doctors with active employees appear. Changing department clears choices from the previous department; the chosen primary is excluded from secondary choices. A referral's suggested doctor is preselected only when assigned to that department. A department without eligible doctors shows a diagnostic and blocks submission.

The allocation service independently rechecks both doctors' department membership during save, including reassignment since opening the form. No master assignments, permissions or historical admissions were rewritten. Verification: **51 inpatient tests / 322 assertions** and **10 frontend tests passed**; the installed read-only smoke check verified doctor department metadata against Employee Master and confirmed hospital records unchanged. Evidence: `storage/app/admission-department-doctor-tests.xml` and `storage/app/inpatient-live-check.json`.
