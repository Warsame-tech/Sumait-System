# Existing HR Biometric Devices — ADMS connectivity audit

Date: 8 November 2026, Africa/Nairobi.

**LATEST RESULT — SUCCESS:** the official SDK's `ReadTimeGLogData` was physically verified on this PRO FACE 200. It returned **274 current-month records in about one second**; Laravel inserted all 274 and a second physical read inserted zero duplicates. The existing Read This Month action now uses this SDK method without a full-history fallback. Local SDK status is displayed separately from unverified ADMS. See [verified monthly SDK read](ZKTECO_MONTHLY_SDK_READ.md) for setup, exact evidence, tests and mapping blockers. Earlier custom-reader failures below are historical, not the current production read path.

## Latest performance and progress-display changes

The screenshot displaying an error title with a percentage message exposed a UI race: a pending progress response could update the SweetAlert after the main request failed. Polling now has a finished flag and AbortController, checks that the loading dialog is still active, and stops before success/error/pending dialogs. It cannot overwrite the final result. The success dialog is no longer closed by a delayed cleanup path.

Historical reads now work in short slices (approximately 35 seconds of transfer work; metadata/retries add overhead, with a 120-second process limit). A successful slice returns `pending=true`, not an error and not a completed import. The existing action offers continuation from saved progress rather than keeping a 10-minute HTTP request open. A local per-reader lock serializes these requests. Only after the complete snapshot validates are this month's records imported. Existing data is not deleted.

Private checkpoints retain verified-length attendance bytes, serial, source record count, total length, chunk size and a SHA-256 digest protecting local checkpoint integrity. Resuming requires exact serial/count/length and comparison of source head and saved-boundary bytes. A mismatched source restarts the download; an unreadable anchor fails safely and preserves the checkpoint. Anchor reads have bounded retries and stale-frame draining. These anchors are not a cryptographic device snapshot hash: the legacy firmware provides no such verified hash, so a change entirely within the cached region that preserves count/size/head/boundary is not provably detectable. Do not claim cryptographically verified snapshots. Cached raw attendance remains private and Git-ignored; passwords/templates are never part of this attendance dataset.

First live short slice saved **376,832 / 2,203,004 bytes**, returned pending and imported zero partial records. A follow-up did not validate its cached source and safely restarted. A later anchor request timed out. Thus resume behavior is software-tested but must not be presented as guaranteed faster physical synchronization on this unstable network. No verified device-side month-range command was added: only the database import is month-limited, and an initial full export remains necessary. The separately read **143 device users** are already staged; attendance reads do not reread that user directory.

Follow-up preserves the short-lived authenticated UDP session and local port privately between pending slices (maximum 180 seconds), attempts reuse without intervening metadata commands, and checks head/boundary before continuing. There are no session tokens in API responses. Session state is stored only in the private ignored checkpoint. A renewal additionally checks source anchors before combining bytes. Periodic unnecessary reinitialization was removed. A synthetic expiry test was added. **Live retained-session requests still returned head=false/boundary=false and restarted**, most recently saving 344,064 bytes. The exact reason for mismatching device responses is not established; do not claim successful physical checkpoint continuation. The UI now explicitly reports a safe restart rather than promising it resumed, and labels the next action Continue Read. If snapshot verification keeps failing, this feature does not solve the underlying hardware/network/protocol reliability problem.

Validation for this revision: **51 Laravel tests / 496 assertions**, **5 network-free Python tests**, PHP syntax and management JavaScript syntax passed. Tests cover pending-versus-completed API responses, no premature sync timestamp, checkpoint corruption/identity/count rejection, session expiry, saved-head/boundary verification and actual offset continuation in a simulated socket. Physical full attendance import remains UNVERIFIED until a complete download succeeds.

### Reliable-read follow-up: bounded attendance chunks

The full-burst export was replaced by an explicit read-mode buffered attendance transfer. Framing was cross-checked against `fananimi/pyzk`'s `read_with_buffer`/`__read_chunk` implementation and the `adrobinoga/zk-protocol` command table. Opcode 1503 is allowed **only** with the exact read-mode attendance selector `(1,13,0,0)`. Opcode 1504 is allowed only with bounded offsets/lengths. No arbitrary buffer writes, template selectors, operational commands or log deletion are exposed. This revises the earlier no-buffer-command implementation based on protocol-source inspection; no manufacturer firmware compatibility is assumed without device responses.

The physical device accepted buffered attendance initialization and served initial chunks. An 8 KB chunk attempt stalled after 131,072 of 2,203,004 bytes. Requests were reduced to 1 KB (a single data datagram) with bounded same-offset retries and stale-frame draining. Read-only metadata commands also receive bounded timeout retries; authentication is not brute-forced. Total process/read time and application lock durations were increased to accommodate the bounded transfer. Current-month filtering, complete-transfer validation, per-device database locking and immutable machine data remain enforced.

Further source comparison found the reader had replaced the CONNECT session ID with session fields from later replies. It now preserves the authenticated CONNECT session, matching the upstream implementation. A synthetic test deliberately varies buffer-reply session headers and asserts all outgoing follow-up commands retain the original session. The physical corrected-session 1 KB read advanced to 722,944 bytes but reached its 150-second transfer deadline. The production request size was then restored to 8 KB with corrected session handling to reduce round-trip overhead; the final physical outcome follows below.

The next corrected-session 8 KB physical run reached 851,968 bytes before repeated incomplete chunks. The reader now adapts the request size from 8 KB down to 1 KB at a failing offset rather than restarting all history. It permits at most three attempts per size and a 600-second transfer deadline / 660-second process timeout, with an application lock outlasting the process. No unbounded retry loop is used. A private byte-count-only progress file supports the existing Read This Month action's loading indicator. The permission-protected progress endpoint returns only received/expected byte counts; concurrent progress rendering depends on the local web server's worker availability. A single-worker development server may show the loading state until the read completes.

Latest software checks: **50 Laravel tests / 489 assertions**, **2 Python tests** and page JavaScript syntax passed. Includes additional Edit-permission tests on physical read/progress endpoints. A physical current-month import is not marked successful until the full export validates and database commit succeeds.

Validation: 49 Laravel tests / 487 assertions and 2 network-free Python tests pass, including a complete synthetic chunked read and an assertion that only read/session opcodes are sent. The synthetic test is not physical-download acceptance. Final physical outcome is recorded separately below.

### Windows socket error 10106

The latest screenshot establishes the outer OSError code as **10106 / WSAEPROVIDERFAILEDINIT**, not an HR permission or ordinary file-permission denial. Microsoft's Winsock documentation defines this as failure to load/initialize the socket service provider. The former generic storage-permissions message was misleading for this code and is now replaced with a specific explanation.

Laravel now explicitly supplies `SystemRoot` and `WINDIR` to the reader on Windows, choosing a directory verified to contain `System32/ws2_32.dll`. It does not modify Windows system settings, registry, firewall, VPN or Winsock catalog. Missing inherited Windows environment is a plausible web-worker-specific cause, not proven by the screenshot alone. The reader self-test now creates/closes a UDP socket without sending traffic as well as checking key presence/private-storage access.

Actual Laravel-launched self-test with explicit Windows environment: `reader_ready=true`, `key_configured=true`, `socket_provider_ready=true`, exit 0. PHP syntax passed. This validates local process/socket startup; the browser worker must be retried to establish whether its original 10106 is resolved. It does not establish complete historical attendance transfer. Current-month filtering and no-partial-import protections remain in place.

### Current-month import and repeating OSError mitigation

The reader's optional socket-buffer tuning previously ran outside its handled network block. A Windows `setsockopt` allocation error could therefore escape as a generic OSError/reader_runtime failure. The tuning now tries 8 MB, 1 MB and 256 KB and continues with the default if all are rejected. A network-free Python regression explicitly simulates allocation failures and confirms the reader still returns a handled handshake result and closes its socket. This addresses that known exception path; the screenshot did not include the OS error code, so its exact original OSError cannot be proved. Future outer OS errors include a safe numeric code.

The existing action is now **Read This Month**. Laravel supplies current device-local month boundaries (Africa/Nairobi; November 2026 during this audit). The reader retains only punches within `[month start, next month start)` in private export, and Laravel independently enforces the same bounds before database persistence. Existing older database/device logs are preserved. The month advances automatically; it is not hardcoded. Month filtering is not a verified device-side date-range request: the implemented opcode 13 full-export method must still receive and validate the entire transport before persisting filtered records. No guessed date-range command was sent.

Live result after the fallback/month changes: device ended the transfer at **2,165,036 of 2,202,924 bytes**; no partial attendance was imported. Thus the startup exception path is improved and current-month filtering is implemented, but **complete physical attendance transfer remains FAILED/BLOCKED**. Repeating requests alone will not establish reliability. A verified firmware-supported reliable transfer/date-range method or correction of the UDP path is still required. No machine reset, log deletion, template read or partial import was attempted.

Validation: **49 Laravel tests passed, 487 assertions**, plus **1 network-free Python regression passed**. Includes exact month-start/end exclusion, deduplication, transaction rollback and existing HR behavior.

### Reader exit / large historical UDP export follow-up

The subsequent screenshot reports subprocess exit 1 with no JSON, distinct from UDP unreachability. Python now runs in isolated mode (`-I -X utf8`) to exclude inherited Python path/home overrides; script paths resolve relative to the script rather than worker CWD. Unhandled runtime exceptions return a safe structured error without traceback/secret values. A `--self-test` checks startup, configured-key presence and private-storage writes without contacting the machine; it passed locally. The screenshot's exact web-worker stderr cause has not been independently reproduced, so an inherited environment error is a mitigation, not a proven root cause.

A later real authenticated attendance request returned a count of **55,073** and declared **2,202,924 bytes**. The device streamed data, but an attempt ended at **2,128,172 bytes**, so partial import was correctly rejected. This proves the read command can start a real export; it does not prove a complete download. UDP burst loss is a likely cause, not established conclusively. The reader now requests an 8 MB UDP receive buffer instead of the operating-system default. No machine logs were cleared, settings changed or templates read. Latest isolated biometric regression: 29 tests passed, 225 assertions. A post-buffer-change device result is recorded below when available.

Post-buffer-change live result: export still incomplete, **2,154,796 of 2,202,924 bytes** received before an unexpected control frame. **Zero attendance imported.** Enlarging the receive buffer alone did not resolve the physical transfer. The remaining issue needs examination of the UDP network path/firmware transfer behavior or a supported reliable SDK transfer method. No automatic undocumented buffer commands, device disable/reset or partial imports were introduced.

### Follow-up: TCP success versus historical read failures

The user's screenshots show a successful TCP socket test alongside `No verified response` from Read Logs. These are distinct paths: the actual PRO FACE reader uses authenticated UDP. Follow-up live tests reproduced a UDP `request_transfer` timeout after successful identity/count reads, and a separate UDP `session_handshake` timeout. No attendance was imported. The exact environmental/firmware cause of the intermittent UDP responses is not established; TCP acceptance alone cannot resolve it.

The command now reports transport and failing phase, distinguishes an invalid/no JSON process result from a physical-device timeout, classifies common startup/file-access errors without echoing arbitrary stderr, forces UTF-8 process output and handles process timeout/start errors. Historical-export preparation permits a bounded 20 seconds for older firmware. No firewall/VPN, device reset or state-changing command was used. The current failure is reported honestly rather than converting TCP reachability into synchronization success.

## Historical attendance reader added after successful user-directory read

The physical UDP device previously authenticated and returned model **PRO FACE 200**, serial **AEXH223360082**, firmware **Ver 6.60 May 14 2018**, and 143 user IDs/names. Those users were staged separately; Employee Master was unchanged. This verifies the local SDK identity/user-directory path, not ADMS push.

At the user's request, a bounded historical attendance reader now uses the same authentication and direct UDP port 4370. Only the attendance read opcode 13 was added to the allowlist; there is no clear/delete/write/disable/reset/template opcode. The reader checks serial, counts, transfer size, supported record size, PINs and dates, then saves sanitized parsed punches privately. Count after transfer must not decrease. A timeout or incomplete/unsupported transfer is not imported. Both 16-byte and 40-byte attendance layouts are explicitly supported; unexpected layouts are rejected. Packed device-local timestamps are decoded using the upstream pyzk reference and converted with the registered timezone by Laravel.

Existing page action **Read Logs** invokes `php artisan biometric:read-attendance 1` through an authenticated Edit-permission/CSRF-protected, throttled endpoint. The command is restricted to this verified local device and uses an application lock. Its configured existing Python executable runs on the ERP PC, not an additional synchronization computer. Deployment must allow the bounded PHP/process duration; no scheduler or automatic background import was enabled. This is a local pull action, independent of the paused ADMS receiver.

Laravel imports a complete serial-matched document transactionally through `BiometricHistoricalImport`, reusing stable attendance fingerprints, database uniqueness and historical employee mappings. Repeating the same import skips duplicates. It updates Last Sync after a valid import without fabricating a push heartbeat/Last Seen. Records identical in every available identity field within the same second still share the documented fingerprint limitation. Raw full transfers, passwords and templates are not persisted. Parsed temporary exports are stored only under ignored `storage/app/private`.

**Actual device attempts in this turn FAILED with timeouts. Zero historical attendance records were imported.** The earlier successful user read must not be mistaken for successful attendance reception. The final attempt used UDP directly; it also timed out. No records were deleted or machine settings changed. Check device availability, its active IP/Wi-Fi/Ethernet connection, other software holding the SDK session and UDP routing/firewall before retrying Read Logs. No device reset was attempted.

Latest targeted validation: **48 tests passed, 485 assertions**, including repeat-import deduplication, historical mapping reuse, rejection of incomplete/wrong-serial downloads and unchanged ADMS heartbeat. These are software tests; the historical attendance wire layout remains NOT VERIFIED against an actual downloaded attendance batch. Existing ADMS acceptance remains UNVERIFIED. Added files: `app/Services/BiometricHistoricalImport.php`, `app/Console/Commands/ReadBiometricAttendance.php`; updated script/importer/controller/routes/Blade/config/tests. Local ignored environment config identifies the existing Python executable; the communication key remains private.

## Latest fix: mapping validation and actual Laravel network probe

The latest screenshot's error was an empty **employee mapping save**, not a device network failure. The form now prefills its UTC effective time and validates User ID/employee selection before submitting. Missing fields or backend validation errors remain inline in the mapping modal. The backend requires an employee for a new mapping; a blank employee is permitted only with explicit replace/end intent. No employee IDs or mappings are invented.

The existing directory now has **Test Network**, distinct from Heartbeat and Mapping. `POST /hr/biometric-devices/{device}/network-test` requires authentication, existing Edit permission, CSRF and a six-per-minute throttle. The Laravel service opens/closes TCP for at most two seconds, writes no bytes and sends no ZKTeco commands. Targets are restricted to the registered RFC1918 IPv4 address and TCP 4370 in local deployment mode; arbitrary public/loopback/hostname/other-port targets are blocked. Results are not saved as authenticated device activity, initialization, online status or attendance synchronization.

**Actual live test**, executed through the bootstrapped Laravel service on 8 November 2026 at 12:00:31 Africa/Nairobi (09:00:31 UTC): registered destination `192.168.88.110:4370` returned **REACHABLE**, TCP connect duration **116 ms**. This is actual PHP/Laravel transport evidence, not a mocked test result. It does not prove a ZKTeco protocol response, physical serial identity or ADMS device-to-server delivery. Last Seen and Last Sync remained NULL. The local LAN listener failure and receiver authentication/identity blockers documented below are not resolved by this outbound TCP success.

Latest isolated tests: **44 passed, 463 assertions** (25 biometric tests and 19 existing HR regression tests). Added checks cover diagnostic permissions, restricted probe targets, unchanged activity timestamps and empty mapping rejection. PHP/management JavaScript syntax checks passed. Files added/changed: `app/Services/BiometricNetworkProbe.php`, existing biometric controller/routes/Blade/tests, and this report. No physical users, settings, logs or templates were modified or retrieved.

## Scope correction: local installation

The user has clarified that this ERP is **local only**. Earlier public-hosting requirements below describe the original online scope and are superseded for this installation. A public domain, internet hosting and router port forwarding are **not required**. `BIOMETRIC_DEPLOYMENT_MODE=local` and `BIOMETRIC_SERVER_URL=http://192.168.10.199:8000` are now set locally. That is the PC's currently observed Wi-Fi address; update it if DHCP changes it. `APP_URL` and global receiver enablement were not changed. The page and diagnostics now distinguish local network deployment from internet deployment.

The current PC address `192.168.10.199` and photographed device address `192.168.88.110/24` are on different subnets. They need a valid route/firewall policy or a hospital-approved address on the same LAN; do not guess a free IP or alter the machine's network settings during this audit. Wi-Fi being ON does not prove the device is associated with this PC's network.

Actual local-origin probe: `http://192.168.10.199:8000/iclock/cdata` failed to connect, while loopback `127.0.0.1:8000` previously returned 503. The Laravel listener's LAN binding and firewall/routing must be corrected before giving this address to the machine. The proposed LAN origin is not claimed reachable. No listener, firewall, device or operating-system security settings were changed.

Local address guidance, **not yet verified settings to apply**: ADMS mode, Domain Name OFF, Server Address = the reachable ERP PC LAN IP, Server Port = the actual listener port (currently 8000 for Laravel). These are different from the machine's own IP/TCP port 4370 and its old destination port 8081. No public domain is needed, and `localhost` must not be entered on the machine as the ERP address.

This scope correction does **not** bypass existing receiver authentication. The current implemented receiver still requires HTTPS and enrolled client identity; an HTTP local origin can be proposed for network planning but cannot receive events through that gate. For firmware without compatible TLS/client authentication, a reviewed isolated/authenticated network path and an explicitly implemented corresponding receiver security adapter are still needed. Neither serial-only authentication nor an automatic plaintext fallback was introduced. The physical model/serial/firmware, secure transport compatibility, real employee PIN mapping and witnessed punch are still missing. Keep real connectivity UNVERIFIED.

Local-scope regression checks: **41 tests passed, 447 assertions**, including private-IP origin handling, no public-domain requirement, rejection of localhost/link-local/public addresses in local mode, and rejection of unauthenticated/plain-HTTP receiver requests. These remain software tests only.

**Real physical-device connectivity: BLOCKED / UNVERIFIED.** No verified physical-device initialization, heartbeat or punch has been received. Automated tests below are software evidence only. No machine commands, enrollment changes, log deletion, reset or template collection were performed. The existing page was retained.

## Runtime evidence and reason for pause

The running local application reports `biometric.enabled=false`. `.env` has no `BIOMETRIC_RECEIVER_ENABLED`, so `config/biometric.php` uses its safe false default. Configuration is **not cached**; this is not an obsolete cache entry. `APP_URL` and the effective receiver origin are both `http://localhost`. Setting the registry entry Active does not enable the global receiver or verify connectivity.

The hospital device is Active, but its exact serial, model and firmware are absent. Protocol/security review is false. No certificate fingerprint or source IP is enrolled. Initialization, Last Seen and Last Sync are NULL. There are **0 attendance logs and 0 active Employee Master mappings** for this device. No fake serial or employee association was added during this audit.

## Actual accessibility checks (not simulated Laravel requests)

These were bounded HTTP/TLS checks from this workstation, not from the hospital machine or an external hosting probe:

| Destination | Observed result | Interpretation |
| --- | --- | --- |
| `http://127.0.0.1:8000/iclock/cdata` | HTTP **503** | Local running Laravel receiver reached, correctly paused |
| `http://127.0.0.1:80/iclock/cdata` | HTTP **404** | Local default HTTP root does not route this receiver |
| `http://127.0.0.1:8081/iclock/cdata` | Connection failed | No local listener accepted this request; not evidence about an unknown remote host |
| `https://localhost/iclock/cdata` | TLS handshake failed: Schannel `CRYPT_E_NO_REVOCATION_CHECK` | Certificate validation could not complete; HTTPS readiness is not established. Validation was not bypassed |
| `192.168.88.110:4370` | TCP connection established, zero device commands sent | Transport-only observation; no device identity or ADMS/attendance proof |

Local XAMPP configuration declares `Listen 80` and `Listen 443`; its default document root is `C:/xampp/htdocs`, and the SSL vhost uses `www.example.com:443`. Those declarations do not establish a trusted public receiver deployment. No public ERP domain, production ingress configuration, live hosting control panel, public DNS record or independently verified TLS listener was provided. **Public server accessibility and actual hosting port support remain BLOCKED.** The machine's ADMS destination port 8081 is not the machine's TCP communication port 4370, and neither proves HTTPS support.

## Routes and read-only machine behavior

`bootstrap/app.php` loads `routes/biometric.php`. `route:list --path=iclock -vv` verifies:

- `GET /iclock/cdata` — candidate initialization with `SN` and `options=all`.
- `POST /iclock/cdata` — candidate attendance-only `table=ATTLOG` upload.
- `GET /iclock/getrequest` — heartbeat after initialization, response `OK`.

All three have `throttle:120,1` and no browser session/authentication/CSRF middleware. Management and log APIs retain `web`, `auth` and existing group permissions. No `/devicecmd`, template upload, device user write, log clearing or pull service is implemented. The throttle is per source address, so devices sharing hospital NAT share its allowance; tune a reviewed ingress/rate policy if scaling beyond this device.

The current adapter is a candidate legacy iClock ATTLOG profile, not firmware-specific compatibility proof. It sends initialization transfer options, requests attendance-only data and returns no operational device commands. Its exact field order, flags, stamps and acknowledgement must be compared to the actual firmware manual and sanitized real traffic. The [manufacturer's PUSH overview](https://www.zkteco.com.br/produto/protocolo-push/) describes HTTP GET/POST and directs integrators to request documentation; it does not establish this unknown machine's firmware or TLS capabilities.

## Authentication and exact serial registration

Serial-only requests are rejected. In addition to the global enable switch, reception requires HTTPS, an active reviewed registry entry, exact serial equality, matching enrolled source IP and a validated device certificate bound by SHA-256 fingerprint. The ingress must validate certificate chain/identity/revocation and supply protected **server parameters** `BIOMETRIC_MTLS_VERIFIED=SUCCESS` and `BIOMETRIC_MTLS_SHA256`. Arbitrary HTTP headers are not trusted. Direct access to PHP/upstream must be blocked.

No protected ingress mapping or client-certificate provisioning was found in the project; these must be implemented and verified on the chosen server. Existing Laravel configuration does not declare a trusted reverse-proxy deployment. TLS termination, secure request detection and source-address handling must be verified together for that deployment; do not trust all proxies to bypass these checks. Firmware HTTPS, CA trust and client-certificate support remain unknown. **This mTLS-gated foundation is not presently demonstrated compatible with the physical device.** If the firmware cannot meet the authentication requirement, a reviewed router-level authenticated encrypted network design is required before any alternative receiver authentication is implemented. No insecure public HTTP or port forwarding fallback was enabled.

The existing registration form accepts a real serial of 1–64 ASCII letters, numbers, underscore or hyphen, preserves its characters/leading zeros and enforces database uniqueness. PC Device ID 8 is not the serial. Unknown identities remain NULL. Administrative Active can coexist with pending setup, but protocol review requires model, serial, firmware, review evidence, permitted source IP and certificate enrollment. Read-only checks must obtain the real serial from the physical System Information screen/label; no value can be inferred safely from the supplied photos.

Audit fix: MySQL's usual case-insensitive text comparison could select a differently cased serial. The receiver now requires exact PHP string equality in addition to the registry lookup and cryptographic enrollment. Unknown/mismatched identity never registers itself.

## Initialization, heartbeat and attendance

Initialization is only recorded after authentication and supported `options=all`. Heartbeat before initialization returns 409. Supported heartbeats update their separate timestamp and observed normal interval. Invalid, disabled or unauthenticated requests do not advance Last Seen. Online requires enabled reception, an active/reviewed/initialized device and recent authenticated communication; paused reception no longer leaves a recently seen device displayed Online. Never Connected still means no authenticated communication was recorded.

ATTLOG parsing validates the whole batch (UTF-8, 64 KiB/500 rows, 4–6 candidate fields, PIN length/characters, numeric codes and valid local timestamps). Unsupported template tables and malformed batches are rejected. UTC time and original local time/timezone are stored; full raw payloads and templates are not retained.

Storage uses a transaction, per-device row lock and a database-unique SHA-256 fingerprint of device ID/PIN/local time/state/verification/work/reserved fields. ACK is returned only after commit. Replays do not add rows; partial storage failure rolls back the entire batch and does not return a success ACK. Distinct timestamps or state/verification/work/reserved fields remain distinct. Identical same-second punches cannot be distinguished from retries without a genuine event ID/finer timestamp; this profile has no such ID. **That fidelity limit remains unresolved until actual firmware fields are verified.** SQLite tests do not prove concurrent MySQL behavior under production load; that test remains NOT TESTED.

## Employee mapping

No existing employee was changed. Mappings reference Employee Master primary keys; exact device User ID strings retain leading zeros. Only one active mapping per device/PIN is permitted by a unique active slot. Effective UTC intervals preserve historical ownership; delayed punches resolve the interval at event time. Existing log associations are not reassigned when mappings change. Unmatched logs remain available to authorized HR; no employees are auto-created.

Audit fix: mapping reads now compare User IDs case-sensitively, including on MySQL, so a differently cased alphanumeric PIN cannot borrow another employee's mapping. The database's case-insensitive unique index may conservatively reject active PINs differing only in case; it will not silently allow conflicting ownership. Real device mapping acceptance is BLOCKED because no actual device PIN-to-hospital-employee mapping was supplied. Create the mapping before the witnessed acceptance punch. No retroactive reconciliation of existing logs was performed.

## Existing-page diagnostic changes

The existing banner now states the exact pause setting and whether a public HTTPS origin is configured. Existing Status, Heartbeat and Instructions modals show structured checks for receiver, origin, public hosting verification, registry activation, exact serial/model/firmware, protocol compatibility, certificate/source enrollment, initialization, heartbeat, attendance and mapping.

Labels distinguish CONFIGURED, OBSERVED, BLOCKED and NOT TESTED. They do not equate a configured field, synthetic request or transport-only connection with physical-device acceptance. Hardware acceptance remains explicitly UNVERIFIED. No extra page or navigation was built. Existing modal layout was preserved. Visual desktop QA remains unverified after the previous computer-use URL-policy failure; this audit validated page rendering and JavaScript syntax without bypassing that restriction.

## Test results

```powershell
php artisan test --compact tests/Feature/BiometricDeviceTest.php tests/Feature/DoctorManagementTest.php
```

**PASSED: 40 tests, 429 assertions** — 21 biometric tests and 19 existing HR regression tests. All are isolated SQLite/synthetic software tests; none establishes real connectivity. Coverage includes restrictive permissions, protected credentials, unknown/disabled/unreviewed devices, HTTPS/source/certificate/header checks, initialization/heartbeat ordering and expiry, parser limits, template refusal, timestamp conversion, persistence, retry identity, historical mappings, exact identity registration, diagnostic blockers and all-or-nothing storage failure. PHP and management JavaScript syntax checks passed.

| Acceptance area | Result |
| --- | --- |
| Pause cause, runtime configuration and stateless route registration | PASSED — inspected local runtime/routes |
| Local HTTP receiver accessibility | PASSED — actual localhost port 8000 returned 503 |
| Public DNS / HTTPS / hosting port / ingress authentication | BLOCKED — production domain/access absent; local TLS probe failed validation |
| Secure exact-serial registration mechanism | PASSED — software checks; actual serial absent |
| Physical firmware/profile/authentication compatibility | BLOCKED — model/firmware/serial/manual and TLS capabilities absent |
| Software initialization/heartbeat handling | PASSED — synthetic only |
| Verified physical initialization/heartbeat | BLOCKED — no verified physical message |
| Software persistence, rollback and retry deduplication | PASSED — isolated software tests |
| Real punch received/stored once | BLOCKED — zero physical events |
| Software Employee Master mapping/history | PASSED — synthetic existing-master tests |
| Actual device User ID mapped to correct hospital employee | BLOCKED — no real mapping/acceptance punch |
| Production MySQL concurrency, public load, TLS client-certificate end-to-end | NOT TESTED |
| Real device connectivity acceptance | BLOCKED / UNVERIFIED — never marked PASSED |

## Physical Cloud Server settings

**No exact destination settings are issued by this audit.** The receiver domain, actual trusted TLS listener, firmware protocol and device authentication have not been verified. Do not enter localhost, 0.0.0.0, a guessed public IP, 443 by assumption or 8081 by assumption. Keep physical settings unchanged during this audit.

To unblock: provide the System Information model/firmware/serial and its manufacturer protocol/security documentation; identify the active Ethernet/Wi-Fi connection and working DNS; deploy `/iclock/*` at a real receiver origin with verified certificate authentication; verify DNS/TLS/listener from a controlled external client; enroll the exact serial/certificate/source; add the authorized real PIN-to-existing-employee mapping. Only then issue the exact Server Mode, Enable Domain Name, Server Address, Server Port and firmware-specific TLS settings. Finally witness a physical initialization, heartbeat and attendance punch, confirm the expected employee and one stored event under replay, and record restricted acceptance evidence. Until that happens, actual connectivity cannot be PASSED.

## Audit changes

- `app/Services/BiometricDiagnostics.php` — safe structured diagnostics, no network scans or secrets in page output.
- `app/Http/Controllers/Hr/BiometricDeviceController.php` — attach diagnostics to existing show API and expose origin readiness to existing page.
- `app/Http/Controllers/Hr/IclockReceiverController.php` — exact serial comparison.
- `app/Models/BiometricEmployeeMapping.php`, `app/Services/BiometricAttendanceImporter.php` — exact User ID matching.
- `app/Models/BiometricDevice.php` — prevent paused/unreviewed reception from displaying Online.
- `resources/views/hr/biometric-devices/index.blade.php` — existing banner/modal diagnostic content only.
- `tests/Feature/BiometricDeviceTest.php` — additional audit and failure tests.
- This report and the link in `docs/ZKTECO_TASK1_CONNECTION.md`.

No migration, physical-device command, employee update, attendance-log deletion, production enablement or credentials change was made by this audit.
