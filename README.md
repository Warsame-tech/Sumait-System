# Sumait System

Hospital ERP built on Laravel 12: patients and OPD, the doctor's clinical workspace, laboratory and pathology, pharmacy, inpatient and nursing, procurement and inventory, accounting, HR and biometric attendance.

## Requirements

- PHP 8.2+ with the `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `curl`, `gd`, `zip` and `intl` extensions
- Composer 2
- MySQL or MariaDB (XAMPP works; the database is `erp_hospital`)
- Git

No Node/npm build is needed: the application pages don't use Vite.

## Local setup on Windows with XAMPP

1. **Enable the PHP extensions.** In `C:\xampp\php\php.ini`, uncomment `extension=zip` and `extension=intl`. Composer can't download packages without `zip`.
2. **Install the packages:**
   ```
   composer install
   ```
3. **Create the environment file and app key:**
   ```
   copy .env.example .env
   php artisan key:generate
   ```
   The defaults (`DB_DATABASE=erp_hospital`, user `root`, empty password) match a stock XAMPP install.
4. **Create the database.** Start MySQL from the XAMPP Control Panel, then run:
   ```
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE erp_hospital CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   ```
5. **Load the base data, then migrate.** `erp_hospital.sql` holds the original users, groups, menus, employees and locations, plus the first 26 migrations. Import it first, then let Laravel run the rest:
   ```
   cmd /c "C:\xampp\mysql\bin\mysql.exe -u root erp_hospital < erp_hospital.sql"
   php artisan migrate
   ```
6. **Run the module seeders in this order.** They add menus, permissions, the chart of accounts and accounting mappings. Each one is safe to run again.
   ```
   AccountTypeSeeder, CurrencySeeder, FiscalYearSeeder, HospitalChartOfAccountsSeeder,
   HospitalCostCenterSeeder, AccountingSetupMenuSeeder, AccountingReportsMenuSeeder, ConsultationPolicyMenuSeeder,
   DoctorMenuSeeder, ConsultationBillingAccountSeeder, ProcurementMasterSeeder,
   SupplierMenuSeeder, PurchaseRequestApprovalMenuSeeder, RfqMenuSeeder, QuotationMenuSeeder,
   PurchaseOrderMenuSeeder, StoreManagementSeeder, GoodsReceiptMenuSeeder, InventoryMenuSeeder,
   StockMovementMenuSeeder, StoreTransferMenuSeeder, SupplierInvoiceMenuSeeder,
   SupplierPaymentMenuSeeder, ProcurementReportsMenuSeeder, DiagnosticMenuSeeder,
   ClinicalMastersMenuSeeder, PathologyMasterMenuSeeder, ClinicalWorkspaceMenuSeeder,
   DoctorVisitsMenuSeeder, PatientOutstandingMenuSeeder, PharmacyMenuSeeder,
   BiometricDeviceMenuSeeder, HospitalBiometricDeviceSeeder, AttendanceReportMenuSeeder,
   InpatientMenuSeeder, InpatientDepositAccountingSeeder, NursingMenuSeeder, MenuOrderSeeder (last: sets the sidebar order)
   ```
   Run each one with:
   ```
   php artisan db:seed --class=AccountTypeSeeder --force
   ```
   Skip `DatabaseSeeder`, which only creates a test user. Skip `SuperAdminSeeder` too when you imported `erp_hospital.sql`, which already contains the `admin` user.
   Optional, for learning and testing only: `ClinicalSampleDataSeeder` adds sample symptoms, examinations, ICD-10 diagnoses, laboratory tests and imaging tests. Its prices are samples, so review them before real use.
7. **Link storage and start the server:**
   ```
   php artisan storage:link
   php artisan serve
   ```
   Open http://127.0.0.1:8000 and sign in.

## Receipt account setup (after the first sign-in)

Two seeders depend on hospital-specific receipt accounts. They stop with an error until those accounts are set:

- `SharedMerchantReceiptSeeder` expects account **110104** to be named **Merchant 301090**. The chart of accounts creates it as "EVC Plus Clearing".
- `PharmacyAccountingSeeder` needs at least one active **general Receipt Account** in Accounting Settings, with at most one marked as default.

Configure them under **Accounting → Chart of Accounts** and **Accounting → Settings**, then run those two seeders.

## Biometric attendance

The ZKTeco receiver is off by default (`BIOMETRIC_RECEIVER_ENABLED=false`). See the documents in `docs/` before enabling it.

## Tests

```
composer test
```
