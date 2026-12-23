# Hospilogix admission workflow review

Reviewed the user-authorized reference application in their signed-in Chrome window. Scope was admission only. No Save button was pressed, no bed was selected, no patient fields were entered, and no application records were intentionally created or changed. Returned to Patient Search afterwards. Patient names, identifiers and session tokens are deliberately omitted from this report.

## Observed workflow

1. Open Patient Search and find the existing patient.
2. Click **Admission** in that patient's action row. Update, Consultation, OPD Services and History are separate actions.
3. A separate **Patient Admission** page opens. Its patient summary is fixed text: name, UHID, age/gender and address.
4. Enter admission date/time and select the applicable admission details.
5. Open **Allocated Bed**. A modal displays accommodation categories and status counters on the left, with rooms and individual bed tiles on the right. Closing this modal without selecting a bed leaves the admission unchanged.
6. Select primary/secondary consultants and the other relevant admission fields.
7. The form exposes a **Save** button. Saving was deliberately not tested on the live reference system; resulting persistence, billing, numbering, permissions, concurrent allocation behavior and post-save navigation are not verified.

## Fields directly observed

| Section | Visible controls |
|---|---|
| Patient summary | Fixed name, UHID, age/gender, address |
| Timing | Admission date and time |
| Accommodation | Allocated Bed chooser and a separate Billing Ward selector |
| Billing classification | Billing Category |
| Assigned staff | RMO, Supervisor, Nurse |
| Clinical | Diagnosis selector; Primary Consultant, Secondary Consultant, Consulting Doctor 3 |
| Admission type | **Surgical** and **Medical**, verified by opening the selector |
| Company coverage | Yes/No; company name; designation; patient/company contribution percentages; employee name/code |
| Emergency contact | Yes/No; name, phone and address |
| Medico-legal | MLC Yes/No, number and type |
| Consent/referral | Consent Taken Yes/No; Referred By selector |
| Notes/payment | Notes, Payment Details, Deposit Amount labelled Rs., Order Of, Authorized By |

Company, emergency and MLC dependent text fields initially appeared disabled. Their activation rules and submission validation were not tested. Primary consultant options could be opened before choosing a bed or other staff details. There was no separate clinical department selector visible on this form, so the reference does not establish the department dependency requested for our ERP. No mandatory doctor Admission Referral gate was observed when opening the page.

## Comparison with our current ERP

| Area | Current implementation |
|---|---|
| Entry from patient row | Already implemented: Admission action in Patient Directory |
| Fixed patient identity | UHID/name and referring doctor are fixed outputs; age/gender/address are already on History but not currently all shown in admission |
| Admission permission | Existing Patient view + Current Inpatients create permissions; reference backend permissions not verified |
| Main screen | Our form is a dialog; reference uses a dedicated admission page |
| Bed selection | Our room/bed selectors use actual available records; reference presents a visual room/bed modal |
| Primary/secondary doctors | Already supported; our department dependency is an explicit user requirement and must remain |
| Referrals | Optional in our ERP; submitted referrals are still checked against the correct patient |
| Admission type meaning | Our Direct/Referral/Planned/Emergency describes intake source/urgency. Reference Medical/Surgical describes clinical classification. These should not overwrite each other or reinterpret historical records |
| Additional staffing/clinical/admin fields | Third consultant, RMO, supervisor/nurse, diagnosis selections, emergency contact, company coverage, MLC and consent are not currently implemented as admission fields |
| Billing | Our admission currently does not collect deposits or post inpatient accounting. Reference exposes billing/deposit fields, but its posting behavior was not tested |
| Save behavior | Our existing service has tested transactions, row locks, identity checks, UUID retry protection, capacity and exclusive-room constraints; those must be retained regardless of screen design |

## Constraints for adapting the reference

Use the reference's admission organization and interaction as the specification, while retaining our established Patient, Employee/Doctor, Department, Room, Bed, policy, permission and allocation architecture. Do not introduce a duplicate Patient, Admission Request or Ward master. A reference Billing Ward field is not evidence that our required Room → Bed model should be replaced.

Keep Primary Doctor required, Secondary Doctor optional and distinct, and both relevant to the selected department as requested. Keep direct admission available to authorized users, fixed patient identity, server-side availability rechecks and duplicate protections. Display only actual local room/bed records; do not copy reference names, counts or patients into local configuration.

Deposit collection, company receivables, billing category and receipt-account selection require explicit mapping to our existing accounting model and real transaction tests. A label such as EVC Plus does not prove a ledger-account mapping. Do not copy a rupee label into the USD ERP or present an unposted deposit as a completed receipt. Save/post behavior in the reference remains unverified because it was inspected read-only.

The comparison above records the state at the time of review. The subsequent implementation is documented in [Patient Admission Flow](PATIENT_ADMISSION_FLOW.md), including its tested scope and remaining financial functionality.
