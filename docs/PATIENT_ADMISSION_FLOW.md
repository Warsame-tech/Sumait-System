# Patient admission in the existing ERP theme

The Patient Directory's **Admission** action now opens a dedicated **Patient Admission** page. The reference application informed the page organization and visual bed selection; the local ERP's theme, clinical masters, Room → Bed architecture and existing admission service remain authoritative.

## Implemented

- Fixed patient name, UHID, age/gender and address from Patient Master; submitted identity fields cannot modify the patient.
- Mogadishu/EAT admission date/time, direct/referral/planned/emergency source, priority, optional existing finalized referral and admission reason. Authorized direct admission does not require a doctor referral.
- Medical/Surgical classification stored separately from the existing admission source, preserving historical meanings.
- Required department and primary doctor; optional distinct secondary and third doctors. All three must be active and belong to the selected department through Employee Master. Changing department clears unrelated choices. Optional RMO comes from active Doctor records; supervisor/nurse selections use active Employee Master records. These selections do not create employees or grant access permissions.
- Optional diagnoses from the existing active Diagnosis Master. IDs, names and codes are saved as admission snapshots, so later master edits do not rewrite the admission record.
- Available room/bed selectors plus a searchable visual bed map grouped by actual local room type. Counts represent eligible available beds. It excludes occupied/blocked/inactive beds, ineligible rooms, excess physical capacity and accommodation with ineffective charging policies. The chooser does not reserve a bed: availability is revalidated with locks at save time.
- Optional emergency contact, consent and MLC fields. Conditional fields are required when enabled and ignored when disabled. Unknown intake fields, invalid masters, inactive staff and duplicate doctor selections are rejected server-side.
- Saved details appear in Current Inpatient view/print and Patient History. Patient History does not contain a new admission form.
- Permission/active-patient checks on the page, context API and save; clear themed rejection with the existing admission number for duplicate active admissions.

Only one admission UI exists. It is launched from Patient Directory. No Admission Requests/Admissions pages or New Admission submenu were restored. The previous directory modal was removed. Existing atomic admission/transfer transactions, UUID replay protection, patient/bed uniqueness, capacity, exclusive/VIP rules, immutable assignment history, policy snapshots and audit rollback remain in force.

## Database/deployment

Applied only `2026_12_21_150000_add_inpatient_intake_details.php`, adding nullable JSON `inpatient_admissions.intake_details`. No reset or `migrate:fresh` was used. The installer compared fingerprints of all existing selected hospital/accounting record values before and after migration; they matched. Existing admissions without intake details remain supported.

## Validation

- 54 inpatient feature tests / 393 assertions passed against isolated SQLite, including real save/rollback/print/history scenarios using synthetic fixtures.
- 13 frontend tests passed, including dedicated-page initialization, bed tile selection, search, stale availability rejection, department dependencies, conditional fields and duplicate submission/retry behavior.
- Disposable MySQL concurrency probe passed for simultaneous bed allocation, exclusive room occupancy and physical capacity. The probe database was removed afterwards; it created no journals.
- Read-only installed-application smoke check passed: current inpatient pages, Patient Directory, admission page/context and History; removed routes still return 404. Monitored clinical, accounting, inventory and permission records were unchanged. Hospital DB retained zero admissions/assignments at this check.
- Native Chrome review confirmed the local themed page renders, the registered SH201-B1 bed appears in the visual chooser, and selecting the tile fills the room/bed controls. No real admission was submitted during the UI review. Responsive CSS uses four, two and one column layouts; desktop was inspected visually.

Evidence remains in private `storage/app/admission-themed-tests.xml`, `admission-themed-test-output.txt`, `themed-admission-install.json`, `inpatient-live-check-latest.json` and `inpatient-concurrency-result.json`.

## Admission completion update

The admission screen now includes all observed intake sections in the local theme, including the remaining billing/company/payment controls:

- Admission date and time have separate visible inputs. They submit one hospital-local timestamp without browser timezone conversion. The shared header displays a ticking, server-anchored Mogadishu/EAT clock.
- Billing Category supports Self-pay and Company sponsored. Company name/designation, member name/code and patient/company contribution percentages are validated and snapshotted. Percentages must sum exactly to 100.00; disabled coverage fields are excluded. This records sponsorship terms for billing review; it does not create a company ledger balance without a billed service.
- Billing Ward / Room Rate reuses existing Rooms; it does not introduce a Ward master. By default the allocated room's tariff applies. Selecting another billing room requires existing Current Inpatients approval permission plus a reason. The assignment snapshots the selected rate/policy separately from physical accommodation, and estimates use the approved tariff. Transfers keep their existing rule: new accommodation uses its own tariff snapshot.
- Referred By and Order Of are stored. A finalized referral remains the authoritative doctor referrer. Authorized By comes from the signed-in actor and cannot be impersonated through form values.
- Optional Deposit received uses USD and a configured receipt account. Existing explicit Inpatient receipt mappings take precedence; otherwise configured General receipt accounts are offered. Disabled explicit Inpatient mappings do not silently fall back. No receipt mapping or permission grant was changed.
- Deposit posting requires Accounting journal posting permission, an open period/current fiscal year, active USD, a postable debit asset receipt account and a mapped credit liability deposit account. The existing ledger `210105 Patient Advances and Deposits` is used by the additive seeder if valid and no prior deposit mapping exists. Existing mappings are preserved, including deliberate disabled choices.
- Saving with a deposit atomically debits the receipt asset and credits Patient Advances and Deposits. No revenue or patient receivable is invented. Any admission/allocation/accounting/audit failure rolls back the entire operation. The admission UUID prevents a repeated click/retry from posting twice.
- A branded deposit receipt displays the actual posted journal, patient/admission, amount, account, payment reference, receiver and received time. It can be printed from Current Inpatient details or Patient History and is scoped to the correct patient and existing viewing permissions.

Applied additive migration `2026_12_21_160000_add_inpatient_admission_deposit.php` and `InpatientDepositAccountingSeeder`. Fingerprints confirmed existing hospital values remained unchanged. The local database had stopped; normal XAMPP MariaDB startup completed crash recovery and became ready without changing configuration or replacing any files. Existing real admission/assignment records were preserved.

Validation: **59 admission feature tests / 457 assertions**, **80 shared pharmacy/accounting/consultation tests / 718 assertions**, and **18 frontend/time tests** passed. Deposit tests verify exact balanced lines, once-only posting, printed receipts, permission/mapping/closed-period rejection and rollback after a constructed journal. The installed-application check is read-only; no real admission or deposit was posted by this implementation check.

Admission intake is separate from the later inpatient service billing, deposit application/refunds and discharge settlement workflow. Company charge allocation and final accommodation invoices are not generated merely by saving admission.

## Patient Directory service restrictions during an active stay

The Patient Directory displays **Admitted** and the active admission number. Update, Consultation, OPD Services and another Admission are disabled while the patient has an active inpatient admission. Card and History retain their existing behavior. The Patient Master's `is_active` value is not changed. When no active stay exists, the ordinary outpatient and Update actions become available again on reload.

Consultation form/quote/save and new OPD billing are also guarded server-side, including patients admitted after an outpatient form was opened. Mutations recheck the stay under the existing patient transaction lock. Direct browser navigation displays a themed explanation with History and Current Inpatients links where permitted. Existing clinical records and old bill/payment history are retained; collection of an existing balance is not reclassified or deleted. These restrictions use the existing admission status, with no duplicate flag column or migration.

Patient Update also rejects direct PUT requests during an active stay. It checks before validation/photo processing and rechecks under a patient row lock before saving, so an edit form opened before admission cannot bypass the restriction. Ordinary editing resumes after the stay ends.

## Stay duration and bed charge in Patient History

Patient History shows a readable **Length of stay** in days/hours/minutes, and a total **Bed Charge (USD, estimate)** for each admission. Expanded admission details include every bed assignment's dates, duration, recorded rate/billing basis, policy and charge. Totals use the existing hourly-policy calculator against immutable assignment snapshots, so transfers and later room-price changes do not rewrite earlier charges. Per-room rates are not multiplied by bed capacity.

Active stays calculate through the page's single EAT as-of time; ended stays stop at the recorded discharge/cancellation time, with released assignments ending earlier as applicable. Missing policies or invalid/incomplete records display “Not configured / needs review” instead of a false zero total. These are read-only estimates, separate from deposits and posted invoices; viewing History creates no journal or bill.

### Admission-only service amounts and preserved outpatient history

Fractional days have been removed from the display. Stay lengths read “23 hours 55 minutes” or “1 day 3 hours 15 minutes”. The duplicate all-visits financial summary has been removed. **Admission Services & Amount Due** appears only inside each admission's expanded details, using that admission's explicitly linked service orders. The original outpatient receipts and clinical history layout remains in place.

New doctor service submissions capture the active admission server-side under a patient row lock. The additive service-context migration leaves all existing orders assigned to their original outpatient context; dates are never used to guess or move historical records. An immutable admission link and encounter-specific unique selection key prevent retries from duplicating requests within an encounter, while allowing a service to be requested in a later stay. Draft edits and submissions in a stay do not amend earlier outpatient orders. Existing clinical access, correction windows and version checks still apply.

Admission-linked services are excluded from new OPD bills and the outpatient history service list. Prescription sales cannot mix outpatient requests or different admissions. The admission statement follows explicit order-to-bill or order-to-sale links; unlinked walk-in sales and previous outpatient consultation fees are excluded. Shared legacy bills or sales require reconciliation instead of allocating another encounter's full balance to the admission.

Saved billed items display net posted charges, receipts and balances. Finalized pharmacy items include collections, returns and refunds; inventory/cost legs are not patient charges. Billed requests and sold prescriptions are not repeated as payable requests. Unbilled services show “Not billed · amount pending” and are excluded from totals; catalogue prices are never invented as historical charges.

Service balance and accommodation estimates remain separate, with an estimated combined amount **before admission deposits**. Viewing history posts no bill or journal. This change does not implement final inpatient invoicing, deposit application, company allocation or discharge settlement, and does not create a new clinical entry workflow.

Validation for the admission-only correction: **126 feature tests / 1,362 assertions** and **2 Patient Directory frontend tests** passed. The disposable MariaDB probe passed same-bed, exclusive-room and room-capacity races with the new schema. The additive migration was installed; fingerprints of existing hospital, OPD billing and accounting values were unchanged. The installed application's read-only History check returned HTTP 200, found the admission-scoped section, rejected the duplicate all-visits summary and confirmed no hospital records changed. Evidence: private `storage/app/admission-scoped-services-tests.xml`, `admission-scoped-services-mysql.txt`, `admission-service-context-install.json` and `inpatient-live-check-latest.json`.
