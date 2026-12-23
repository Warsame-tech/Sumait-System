# Pharmacy Sales & Dispensing implementation

Verified 8 December 2026, Africa/Mogadishu.

## Actual project integration

The supplied prompt describes SupplyController, Medicine, StockMutation and PostingAccountSetting. Those do not exist in this checkout. The implementation uses its existing Item/Store procurement architecture instead; no replacement supply, prescription, inventory or accounting architecture was introduced.

| Requested implementation evidence | Result |
|---|---|
| 1. Doctor prescription source | ClinicalOrder / clinical_orders, kind=prescription. Existing five requests are loaded without hardcoded rows. |
| 2. Source relationships | ClinicalOrder.patient_id and consultation_id identify Patient and Consultation. Consultation.doctor_id identifies Doctor/Employee. selection_key and details.id identify Item. details.store_id retains the prescribing destination. |
| 3. Reused tables | items, item_categories, stores, inventory_batches, inventory_movements, patients, consultations, clinical_orders, accounting_settings, accounts, journal_entries, journal_entry_lines, accounting_audit_logs and menu/permission tables. |
| 4. New tables | pharmacy_sales, pharmacy_sale_items, pharmacy_sale_item_batches, pharmacy_fulfillments, pharmacy_payments, pharmacy_returns, pharmacy_return_items. These hold new sales, confirmed physical-unit targets, allocations, collections and returns, not duplicate ledgers. |
| 5. Requested Medicines | Separate menu entry; server filters for UHID, name, doctor, medicine, date range, fulfillment status, destination and search; Laravel pagination retains filters. Default shows outstanding requests. |
| 6. Requested quantity | Per the revised user requirement, new fulfillment totals use the saved doctor-requested quantity directly, including legacy requests labelled administrations. No separate confirmation fields or Use requested click. Original doctor instructions and quantity basis remain unchanged. Actual units now starts at the lesser of remaining and available stock. |
| 7. Partial dispensing | Remaining = recorded fulfillment total (or saved doctor-requested total before first save) minus all finalized issued units. Existing historical fulfillment totals are preserved. Draft quantities do not reserve stock. Returns do not automatically authorize another issue. |
| 8. Walk-in sales | Same draft/finalization engine. Optional existing-patient search or optional outside-customer name/phone. No new Patient required. Counter sales require full payment. |
| 9. Prescription requirement | Added requires_prescription to existing Item, default true. Authorized pricing/control page can explicitly classify counter-sale items. A counter sale cannot bypass this server-side control. A prescription medicine must use the existing doctor-request path. No medicines were automatically classified as OTC. |
| 10. FEFO | Valid, available batches ordered by expiry, then stable ID; null expiry follows dated batches. Expired, blocked, quarantined, depleted and required-expiry-without-date stock cannot be issued. |
| 11. Multi-batch allocation | A line can consume several existing InventoryBatch rows; each allocation has its own movement and permanent quantity/cost snapshots. Authorized preference requires a reason and records both suggested and preferred batch. |
| 12. Cost source | This checkout's batch identities have no purchase_cost or mutable available_qty. Its authoritative signed acquisition ledger aggregates receipts into batch quantity/value. Dispensing preserves the existing Store Transfer valuation method: actual remaining batch value divided by quantity, carrying exact remaining cents on depletion. No Item.purchase_cost or latest PO fallback. |
| 13. Price source | Existing Item.selling_price resolved server-side for same-day finalization; draft estimates are refreshed at posting and permanent line prices are saved. Missing/nonpositive price blocks sale. No historic effective-price table exists here. |
| 14. Discounts | Separate line amount, original price retained; can_approve and reason required. Existing debit contra-revenue pharmacy discount setting is used. |
| 15. Payments | Configured pharmacy receipt accounts; patient prescription sales can use existing patient AR. Separate idempotent collections post against the original AR account. Walk-in credit is blocked. |
| 16. Actual setting keys | pharmacy/revenue_account, pharmacy/inventory_account, pharmacy/cogs_account use general service area; pharmacy/discount_account uses pharmacy service area. receipts/receipt_account uses pharmacy service area. billing/receivable_account uses general. Selected Store's store-code inventory mapping must equal Pharmacy Inventory. No account IDs are hardcoded. |
| 17. Central accounting example | Qty 10, selling price 0.60, discount 1.00, cost 4.50: Dr Receipt 5.00; Dr Pharmacy Discount 1.00; Dr COGS 4.50; Cr Revenue 6.00; Cr Inventory 4.50. Both sides 10.50. Uses the existing JournalWorkflowService and journal sequence/period/account validation. |
| 18. Stock movement | Existing inventory_movements: pharmacy_dispensing_out, signed negative quantity/value. Sale allocation IDs give source traceability. Reusable returns use patient_return_in. No stock writes occur on queue view, prescription creation or draft save. |
| 19. Receipt | Hospital theme logo, source/patient, sale number, date, medicine, quantity, price, discount, payable, initial/collected payment, returned amount and outstanding. Only finalized sales print. Patient receipt excludes purchase costs, COGS and profit. |
| 20. Returns | Against original finalized allocations, with cumulative return limits. Damaged/expired returns do not restock. Reusable acceptance validates current batch eligibility. Original prices, discount and acquisition snapshots drive refund/AR credit and optional inventory/COGS reversal. Revenue reversal uses the original configured revenue account; no separate sales-return mapping exists here. |
| 21. Duplicate protection | Unique request keys, source journal identity, transaction locks, finalized status and movement uniqueness. Same finalization/collection/return retry does not repeat postings. |
| 22. Doctor request regression | Isolated tests complete a doctor-requested total of 32 as 25 then 7, without extra confirmation inputs; original clinical JSON remains unchanged. A forged client confirmation total cannot increase the saved doctor's quantity. Opening the page makes no stock/accounting changes. |
| 23. OTC regression | Explicitly configured OTC fixture: revenue 6.00, acquisition COGS 4.50, balanced journal, one stock deduction and printable receipt. |
| 24. Prescription-only block | Walk-in sale without doctor source rejected with no stock/journal; classification is checked again at finalization. |
| 25. Partial result | First issue leaves 20.000, second leaves 0.000 and status Fully Dispensed. Cancelled/changed prescriptions cannot be finalized from stale drafts. |
| 26. Multi-batch result | Five units at 0.40 plus five at 0.45 produces COGS 4.25. Earlier eligible expiry is consumed first; expired/quarantined alternatives are excluded. |
| 27. Stock reconciliation | Reports compare every allocation with its signed movement, batch, source, quantity, value and journal, and reject extra sale movements in the check. Discrepancies are displayed, never silently adjusted. |
| 28. Revenue reconciliation | Reports compare original gross/discount/receipt/AR snapshots to the sale's actual central journal lines. Original sales metrics and returns are explicitly separate. |
| 29. COGS reconciliation | Allocation costs, sale line/header cost, Inventory credit and COGS debit are checked together. |
| 30. Trial Balance | Test journals balance. Read-only local posted USD Trial Balance: debit 512.00, credit 512.00, balanced. No live pharmacy posting was made. Central totals are visible only with existing journal-view permission. |
| 31. Preservation | Seven existing clinical/stock/accounting tables passed before/after count + SHA-256 checks. Existing five prescriptions preserved. No duplicate stock or accounting ledger, no hardcoded account IDs, no expired/negative stock dispensing, no migrate:fresh. |

## Deployment and access

- Applied only `2026_12_08_150000_create_pharmacy_sales.php` and idempotent `PharmacyMenuSeeder`.
- One database-driven **Pharmacy** menu: Requested Medicines, Sales & Dispensing, Medicines & Pricing, Returns, Reports. Requested Medicines is first. Existing inventory/purchase-request routes are linked, not reimplemented.
- Initial permissions granted only to the existing active Super Administrator group. Grant Pharmacy staff the required sales actions and existing Inventory view/store scope through Group Permissions. No user IDs or new permission architecture.
- `can_post` finalizes/collects, `can_approve` controls discounts/pricing/batch preference, `can_reverse` controls returns. Posted sales cannot be edited. Draft cancellation has no stock/accounting effect.
- Pharmacy serves vendored UI dependencies locally, with no DataTables or runtime CDN scripts. Other modules retain their existing asset URLs.
- There is no configured pharmacy tax calculation in this checkout; no tax rate or tax ledger was invented.

## Validation evidence

- Final related suite: **71 passed, 1,209 assertions** (PharmacySalesTest, DoctorClinicalWorkspaceTest, InventoryManagementTest, StoreTransferManagementTest, AccountingReportsTest).
- Pharmacy-specific suite: **12 passed, 94 assertions**. Includes duplicate finalize, FEFO, partial fills, stale prescriptions, missing mappings, closed periods, final audit rollback, collections, returns, role checks and local assets.
- Blade compilation passed. Real MySQL read-only rendering passed for Requests, Sales, Counter Sale, Medicines, Returns and Reports; Requests total = 5.
- Browser visual/mobile/print-dialog acceptance is not claimed: browser inventory reported `Local browser access is unavailable for this chat`.
- Local pharmacy_sales count = 0. No real dispensing, collection or return was used as a test.

## Remaining operational setup

The screens are installed, but live dispensing is not ready until setup is completed:

1. Receive or transfer real verified stock through the existing workflows. Pharmacy Store now has recorded balances; dispensing still checks each selected medicine's available, unexpired batches.
2. Local Pharmacy posting and receipt mappings were completed on 2026-12-08 using existing chart accounts and configured general receipt accounts, as described below. On another installation, configure these in Accounting Settings or run the explicit setup seeder against the same existing chart. Inventory must match the selected Store inventory account. Existing patient AR is required when using credit.
3. Review actual medicine selling prices and prescription requirements. Existing medicines default to prescription required; approval must explicitly enable an eligible counter-sale medicine.
4. Review requested quantities and actual issue quantities. The user-approved Pharmacy workflow uses the recorded doctor's quantity as the dispensing total, including legacy administration counts; existing historical fulfillment totals remain authoritative. Correct invalid doctor quantities in the source request.
5. Complete pharmacist-led browser/mobile/receipt acceptance and the first authorized real transaction after setup. Synthetic accounting tests are not proof of an operational live sale.

## Patient-sale calculation and compact screen follow-up (confirmation behavior superseded below)

- Requested quantity is explicitly displayed and proposed in the issue-now field. For records labelled scheduled administrations, `Use requested` explicitly confirms that recorded number as physical units; the original doctor record is not rewritten. True physical-unit requests use remaining prescribed units directly.
- Removed the visible Confirmed units and Confirmation reason columns. The explicit confirmation action carries its audit information without requiring repeated manual field entry. Renamed Available to **In stock**, meaning valid sellable quantity in the selected Pharmacy Store, excluding expired/blocked stock.
- Finalization now validates stock quantity/value again immediately before writing each signed movement and runs sale/allocation/stock/journal reconciliation inside the transaction before commit.
- Pharmacy patient AR is now included in the existing central Patient Outstanding service, filters and detail view. It reads the sale's original receivable account from its posting snapshot, rather than assuming the first line of a combined journal is AR. Posted collections and return credits are cutoff-aware. Existing OPD and consultation queries remain unchanged.
- Added an isolated two-medicine patient-sale test: 8 × 0.0498 rounds to 0.40; 2 × 1.5000 = 3.00; gross 3.40, discount 0.10, net 3.30, payment 2.00, AR 1.30, actual acquisition cost 5.20. Journal debit/credit both 8.60. Pharmacy quantities decrease by 8 and 2. Central GL and patient AR reconcile; collecting 1.30 clears the debt. Client-supplied fake prices/totals are ignored.
- Read-only local MySQL verification after the change: no pharmacy sales, 2 existing stock movements and 22 existing journals; all counts unchanged. Central Patient AR 35.00 agrees with GL 35.00. The empty live Pharmacy Store and missing posting mappings remain operational blockers, not bypassed by these tests.

## Configured receipt accounts and Pharmacy accounting setup — 2026-12-08

- `PharmacyAccountingSeeder` fills missing Pharmacy Revenue, Inventory and COGS mappings using the hospital's existing, active, postable chart accounts. It creates no ledger accounts, sales, stock movements or journals. It preserves existing mappings and rejects conflicting store inventory, inactive accounts and ambiguous posting mappings. Newly created mappings are recorded in Accounting Audit Log.
- When there are no Pharmacy receipt assignments, setup links the existing active **General receipt mappings** to service area Pharmacy. Original defaults and account IDs are retained; existing service mappings are unchanged. It does not copy payment-only accounts or accounts limited to another service. Existing Pharmacy assignments, including inactive assignments, are preserved on rerun.
- Explicit setup command: `php artisan db:seed --class=PharmacyAccountingSeeder --force`. It is idempotent and is not run automatically when opening a sales page.
- Local configured receipts: `110104 — Merchant 301090` (existing configured default) and `110101 — Pharmacy Merchant 3010991`. The cashier can select either. Pharmacy Revenue is `430101`, Inventory is `110301`, COGS is `510104`; the existing dedicated discount and patient AR mappings are retained.
- Sales pages list only active Pharmacy receipt assignments whose account is an active postable leaf, debit-balance non-contra asset with an active asset account type. The configured default is selected for a new draft; saved selections are preserved. Paid drafts validate the receipt before saving, and finalization, collections and refunds recheck it on the server. Arbitrary account IDs and payment-only accounts are rejected.
- Editor and draft review show specific missing/invalid posting and receipt setup messages, with a link to Accounting Settings for users allowed to view it. Server posting guards remain authoritative.
- Five additional isolated tests cover idempotent setup and preservation, patient sale through a configured merchant with stock deduction, collection and refund, invalid receipt rejection, revalidation after a saved draft, and setup rollback/preservation of disabled assignments. Pharmacy suite: **21 passed, 219 assertions**.
- Local application of setup preserved all original settings and operational counts: **0 sales, 27 journals, 12 inventory movements** before and after. Both receipt accounts are available, required posting diagnostics are clear and the accounting period covering 2026-12-08 is open. These checks do not claim that a real patient sale was executed.
- Regression validation: **92 additional PHP tests passed (1,382 assertions)** across consultation management, doctor clinical workspace, accounting reports, inventory and store transfers; **3 frontend quantity tests passed**. Pint and Blade compilation passed. The actual local Laravel editor rendered HTTP 200 with both configured merchant accounts; setup rerun added nothing. Sellable Pharmacy batches were confirmed for Amoxicillin 30, Ceftriaxone 30, Metformin 30 and Sodium Chloride 50, all with future expiry dates. Browser visual acceptance and a real sale remain unclaimed.

## One-click completion

- The editor now shows **Complete Sale & Dispense** for users with posting permission. Submitting saves the selected medicines, posts the existing journal and signed stock movements, then opens the completed sale/receipt. No separate draft review is needed. The form carries an explicit completion intent, including keyboard submission. Existing draft endpoints remain available for draft-only users.
- `Dispensing::complete()` wraps the existing save and finalize operations in one outer transaction. A shortage, closed accounting period, missing mapping or other posting failure rolls back the sale, prescription confirmation and all stock/accounting writes. Editing an existing draft is restored on failure. Create/edit plus posting permissions are required.
- Request-key and finalized-state checks make retries idempotent for both new sales and existing drafts. The submit button is disabled while submitting and restored when returning through browser history. Existing price, payment, credit, FEFO, partial dispensing and return rules are unchanged. Amount paid 0 on a prescription remains patient credit; it is not treated as cash received. Counter sales still require full payment.
- Verification: **28 Pharmacy PHP tests passed (289 assertions)** and **4 frontend tests passed**. New coverage includes one-click cash posting and retry, 30-unit partial issue against a 32-unit prescription with 2 remaining, stock/period/mapping failure rollback, posting permissions, and existing-draft completion/retry. Pint and Blade compilation passed. No real patient sale was executed during validation.

## Remove the extra requested-quantity confirmation

- At the user's explicit request, new Pharmacy fulfillments now take their total from the saved doctor request. The server ignores submitted `physical_quantity` and `confirmation_reason` fields; editing browser inputs cannot raise the authorized requested total. A separate **Use requested** click and hidden confirmation fields are removed. Existing saved fulfillment totals remain intact, including previously confirmed pack conversions.
- Valid requested lines show their remaining total immediately and are selected by default; the proposed issue quantity is capped to available stock. The pharmacist can enter a smaller partial quantity directly. Missing/invalid doctor quantities still block dispensing. Only saving/completing creates the fulfillment record, including the automatic source rule and original quantity-basis label; viewing the page writes no fulfillment, stock or journal records.
- A request for 32 completed as 25 leaves 7; a subsequent 7-unit issue finishes the request. Original doctor JSON, prices, permissions, stock limits, receipt accounts, patient credit, journal posting, rollback and duplicate guards remain intact.
- Latest validation: **31 Pharmacy PHP tests passed (317 assertions)** and **4 frontend tests passed**. Added coverage for completion without confirmation fields, an available-stock cap, partial completion and final remainder, client-total tampering and preservation of historical fulfillment totals. No live dispensing was used as a test.
