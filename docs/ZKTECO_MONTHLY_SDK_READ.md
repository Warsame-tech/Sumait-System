# Verified current-month read — PRO FACE 200

Date: 8 November 2026 (Africa/Nairobi).

**PASSED: physical local SDK date-range read, MySQL persistence and replay deduplication.** This supersedes the earlier failed custom UDP full-export reader for the existing **Read This Month** action. It does not establish ADMS push connectivity or automatic scheduling.

## Verified device and result

- Device: ZKTeco **PRO FACE 200**, serial **AEXH223360082**, firmware **Ver 6.60 May 14 2018**.
- Address: `192.168.88.110:4370`.
- Actual SDK call: `ReadTimeGLogData(1, monthStart, currentDeviceLocalTime)` followed by `SSR_GetGeneralLogData` to enumerate the returned in-memory records.
- Range on first Laravel run: **2026-11-01 00:00:00 through 2026-11-08 15:41:09**, Africa/Nairobi device-local time.
- First physical SDK probe: **274 records**, date-range SDK phase **1.413 seconds**.
- Production Laravel command: **274 received, 274 inserted, 0 duplicates**, SDK phase **0.893 seconds**.
- Second production command, through 15:41:29: **274 received, 0 inserted, 274 duplicates skipped**, SDK phase **1.033 seconds**.
- Persisted database: **274 attendance logs**, earliest local **2026-11-01 03:52:40**, latest local **2026-11-08 03:30:10**, **zero outside November**.
- All **274 unmatched**: no actual employee mappings have been configured. No employees or mappings were invented or modified.
- Last Sync is updated from successful local SDK reads. ADMS Last Seen/initialization remain unchanged; the SDK evidence is separately recorded in device `observed_settings.last_monthly_sdk_read`.

These are actual physical-device/Laravel/MySQL results, not simulated requests. SDK phase timings exclude application startup and database insertion. A repeated read may include newly punched records after the prior read.

## Manufacturer SDK and local setup

Downloaded from the manufacturer's regional server: [Standalone SDK package](https://zkteco.co.za/downloads/sdk/standalone_sdk.zip). Package inspected: **SDK 6.3.1.37**, official demo **1.1.15**, SDK manual **2.1 A.2**. ZIP SHA-256:

```text
EA28338DA07864533A7BCC2142333B8398850DC62A5871FC8D6D5F6BC77D4EC6
```

The included SDK demo implements `ReadTimeGLogData`. Unlike its general demo wrapper, this application **does not call EnableDevice(false/true)**. The SDK DLL is not Authenticode-signed in this package; it was obtained from the manufacturer URL above, not an arbitrary DLL mirror. No global COM registration, DLL copy into Windows directories, OS security change or SDK installer was used. The x86 helper loads `zkemkeeper.dll` through its class factory, using the supplied interop types and private dependencies.

Rebuild on this Windows ERP PC after extracting that package:

```powershell
./scripts/build-zkteco-sdk-reader.ps1 -SdkRoot ./tmp/zkteco-standalone-sdk
```

Private runtime: `storage/app/private/zkteco-sdk-reader/`. Configure local ignored `.env`:

```dotenv
BIOMETRIC_DEPLOYMENT_MODE=local
BIOMETRIC_SDK_READER="D:/Lessons/projects/sumait/storage/app/private/zkteco-sdk-reader/monthly-reader.exe"
BIOMETRIC_SDK_DIRECTORY="D:/Lessons/projects/sumait/storage/app/private/zkteco-sdk-reader/sdk32"
# BIOMETRIC_DEVICE_COMM_KEY is retained privately; do not publish it.
```

The helper is built with the existing .NET Framework x86 compiler. This is a short-lived executable on the ERP computer, not a second computer, synchronization agent service or paid cloud dependency. Runtime DLLs, parsed export and communication key remain outside public/Git-visible application content. The manufacturer SDK needs to be provisioned again if deploying onto another machine; sample source/installer packages are not required at runtime after building.

## Application behavior

Existing action: **HR → Biometric Devices → Read This Month**. Existing CLI:

```powershell
php artisan biometric:read-attendance 1
```

The reader calculates the month start/current time using the registered device timezone; it is not fixed to November. It authenticates using the private configured key, verifies the exact device serial, and calls only the date-range function. There is **no Python/raw UDP full-history fallback** in the production command. On unsupported/failed SDK calls, it returns an error without importing an old private export.

The helper verifies every returned timestamp is within the requested range, writes parsed attendance fields privately and returns counts/elapsed time. Laravel verifies success, serial, requested start/end and returned count before importing. The shared importer enforces current-month bounds again and uses existing transactional duplicate protection and event-time employee mappings. Full-history checkpoints/progress polling are no longer part of this page action.

SDK methods allowed by this helper are `SetCommPassword` (client connection authentication), `Connect_Net`, `GetSerialNumber`, `ReadTimeGLogData`, `SSR_GetGeneralLogData`, `GetLastError` and `Disconnect`. No reset/disable, user change, log deletion, biometric template, clock-change or firmware-change APIs are called. Protocol traffic inside the manufacturer's SDK was not separately packet-captured; the verified evidence is the documented date-range call, strictly in-range returned records and physical timing/count results.

The page displays **Local monthly attendance read verified / SDK read verified**, separate from ADMS push. **Logs** shows the 274 saved events. A plain green Online heartbeat is not fabricated. **Device Users** still shows the separately staged 143 users. **Mapping** links an exact device User ID to an existing Employee Master; existing unmatched logs are not retroactively reassigned by the current mapping workflow.

## Tests and remaining limitations

- **52 Laravel tests passed, 503 assertions**: current-month boundaries, transactions, deduplication, mismatched serial/incomplete input refusal, permissions, SDK-result API reporting, local SDK versus ADMS status, existing HR regression.
- Management JavaScript and PHP syntax passed. Manufacturer helper compiled successfully and executed against the real device multiple times.
- **Local monthly SDK reception: PASSED.** **Database persistence and real repeat-delivery deduplication: PASSED.**
- **Employee mapping acceptance: BLOCKED** until authorized HR supplies correct device PIN → Employee Master associations/effective dates. All current events remain unmatched, preserved for review.
- **ADMS push / automatic real-time reception: UNVERIFIED**, separate from this manually initiated SDK read. Receiver enablement and TLS/enrollment were not weakened.
- Browser rendering is covered by page-render tests; current physical SDK calls were verified through the real Laravel command, not by automated desktop clicking.
- The protocol lacks a verified unique punch ID in this application. Identical events at the same second with identical PIN/state/verification/work fields retain the documented fingerprint ambiguity.

Files changed: `scripts/ZktecoMonthlySdkReader.cs`, `scripts/build-zkteco-sdk-reader.ps1`, `app/Console/Commands/ReadBiometricAttendance.php`, biometric config/example environment, existing biometric controller/Blade/diagnostics/tests and this report. No migration, employee registration or physical-device write was needed for this change.
