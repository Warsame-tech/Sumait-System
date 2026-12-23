# ZKTeco Task 1 — connection and attendance reception foundation

Assessment date: 8 November 2026 (Africa/Nairobi).

**Latest local-read outcome:** [Official SDK monthly read verified](ZKTECO_MONTHLY_SDK_READ.md): 274 physical-device November records persisted; replay added zero duplicates. Read This Month now uses the verified SDK date-range function (about one second). ADMS push and real employee mapping acceptance remain separate blockers; earlier full-export failures are superseded for manual monthly reading.

Scope correction: the user now confirms a **local-only ERP**, so public-domain/online-hosting requirements in earlier sections are superseded. Local deployment mode and the PC's current LAN origin are configured. See the local-installation section in [the audit](ZKTECO_ADMS_CONNECTIVITY_AUDIT.md) for routing, authentication and identity blockers. Public port forwarding remains unnecessary. Real physical connectivity is still UNVERIFIED.

Latest audit: [ZKTeco ADMS connectivity audit](ZKTECO_ADMS_CONNECTIVITY_AUDIT.md). Includes actual local listener results, pause/configuration evidence, remaining hardware/deployment blockers and 40 passing software tests (429 assertions). Physical-device connectivity remains BLOCKED / UNVERIFIED.

Latest administrative update: at the user's explicit request, **Hospital ZKTeco Attendance Machine is Active in the local registry**. Active is separate from verified reception and working connectivity. The directory shows Active · Setup pending and Never Connected. Model/serial/firmware remain unknown, protocol verification remains false and the receiver remains disabled. No real device connectivity is claimed. The management form now allows administrative enablement pending setup, while the receiver still rejects unverified devices independently. Latest targeted check: 16 biometric tests passed, 136 assertions. Earlier references to an inactive draft describe the initial import state.

**Overall status: BLOCKED for hardware completion.** The safe software foundation is implemented. No genuine device message or attendance punch was supplied or verified. No claim of a connected device or production-secure deployment is made.

## Inspection and compatibility

- Existing Laravel 12 application uses custom Users, Groups, PermissionService and `permission:<submenu>,<ability>` middleware. Permissions also require an active user/group/menu and view access. Those controls are reused.
- Existing `employees` master uses a unique `employee_no`; device PINs are separate strings (leading zeros preserved). Employee IDs reference that existing master. No employees, users or biometric templates are created by the receiver.
- HR is the dynamic parent of `employees.index`. The idempotent menu seeder uses that same parent. Following the user's request to make the submenu available, it initializes View/Create/Edit for the existing active **Super Administrator** group from that group's existing Employee Master permissions. Existing biometric permission overrides are preserved. Other groups receive no grants; use Group Permissions for explicit HR access.
- No attendance/device structures existed in the inspected application. New tables are additive. Existing modules and sidebar markup are unchanged.
- Local configuration inspected: `APP_ENV=local`, `APP_URL=http://localhost`, MySQL, stack logging, database queue. No production domain, TLS termination, router, certificates or hosting access were provided. Secrets were not printed or copied.
- Reception runs synchronously inside database transactions; no browser session, local agent, queue worker, paid service or scheduler is needed. Existing queue/logging configuration is unchanged.
- Actual model: **UNKNOWN**. Firmware and serial: **UNKNOWN**. ADMS mode: **CONFIRMED by the user's physical-machine settings**. HTTPS, client-certificate support and exact wire format: **UNKNOWN**. Hosting compatibility: **BLOCKED**.

### Physical-machine settings supplied by the user

| Setting | Observed value | Assessment |
| --- | --- | --- |
| Brand / Server Mode | ZKTeco / ADMS | Confirmed by user; exact firmware protocol still unverified |
| Enable Domain Name | OFF | Current setting, not the final hostname-based deployment setting |
| Server Address | `0.0.0.0` | No usable ERP destination configured |
| Server Port | `8081` | Current setting only; TLS capability unknown |
| Ethernet IP | Appears to be `192.168.88.110` | Needs final verification; private LAN address, not the online server address |
| Subnet / Gateway | `255.255.255.0` / `192.168.88.1` | User-reported Ethernet values |
| DNS | `0.0.0.0` | Working DNS resolver must be supplied for hostname-based reception |
| DHCP / Wi-Fi | OFF / ON | Confirm which interface carries ADMS traffic; Ethernet settings may not describe active Wi-Fi |
| Model / Firmware / Serial | Not confirmed | Required before secure activation |
| HTTPS / client certificates | Unknown | Required compatibility/security verification |
| Online ERP domain | Not supplied | Exact online destination cannot yet be provided |

After the user supplied the photographs and requested registration, **Hospital ZKTeco Attendance Machine** was added to the local registry as an inactive draft. Model, firmware and serial remain NULL because none is visible. Its apparent Ethernet IP is recorded as `192.168.88.110` with an explicit glare/verification note. TCP communication port is **4370**, distinct from observed ADMS destination port **8081**. Screenshot observations (subnet, gateway, DNS, DHCP, Wi-Fi, domain/proxy toggles and PC Device ID) are retained as metadata. The communication key is deliberately not copied or retained. PC Device ID **8** is not used as a serial or authentication credential. Wi-Fi being ON does not establish association or internet connectivity.

The registration form now permits missing identity only for inactive, unreviewed drafts; activation/review still requires real model, serial, firmware and security evidence. A new migration `2026_11_08_110000_allow_pending_biometric_identity.php` permits nullable model/serial and adds screenshot metadata. `HospitalBiometricDeviceSeeder` imports this user-authorized record idempotently without overwriting subsequent identity edits. It is an explicit import, not automatic device enrollment. View/Instructions display the observed values, while the directory labels unknown identity as pending confirmation. No existing employees, templates, historical attendance or physical machine settings were changed.

Validation after screenshot registration: **16 biometric tests passed, 135 assertions**, including missing-identity activation rejection, separation of TCP/ADMS ports, no saved communication key, idempotent import and preservation of later serial edits. The new migration and screenshot seeder were applied to local MySQL. The receiver remains disabled and the device remains Never Connected. Genuine synchronization remains BLOCKED pending real identity, deployment/security verification and a witnessed real punch.

### Settings to enter after deployment

These are conditional instructions, not instructions to expose the current machine publicly. Once the real receiver hostname, TLS listener and firmware support have been verified:

| Device menu field | Value to enter |
| --- | --- |
| Server Mode | `ADMS` |
| Enable Domain Name | `ON` when using the deployed hostname |
| Server Address | The **actual deployed receiver hostname only**, without `https://`, a port or `/iclock` path; currently **TO BE PROVIDED** |
| Server Port | The **verified HTTPS listener port**; `443` only if that is the deployed listener and the firmware supports it. Keep `8081` only if that specific port is deployed and verified for TLS; currently **TO BE VERIFIED** |
| HTTPS / SSL | Enable using the exact firmware-supported option, after validating its server certificate trust and device client-certificate support. If unsupported, direct public-internet activation stays blocked |
| DNS | A working resolver supplied by the hospital network administrator for the active interface; not `0.0.0.0` |
| IP / Subnet / Gateway | Retain the hospital-approved values for the verified active interface; do not replace the machine's LAN IP with the ERP server address |

The firmware constructs `/iclock/cdata` and `/iclock/getrequest`; do not put those paths into the Server Address field. Do not enter a guessed serial, hostname, DNS address or certificate. Do not configure router port forwarding. Because the hostname and TLS capabilities are still unknown, a fully concrete server address/port pair is **BLOCKED**, not guessed.

After deployment, configure `BIOMETRIC_SERVER_URL=https://<actual-receiver-host>[:verified-port]` as an origin (no path, credentials or query). This supports a receiver origin separate from `APP_URL`; `/iclock/*` must route to this Laravel application. The Connection Instructions modal supplies the corresponding Server Mode, domain-name toggle, hostname and port, explicitly labeled as proposed and unverified. It withholds unusable HTTP, localhost, private-IP, credential-bearing and subdirectory URLs. A configured HTTPS URL does not prove a working TLS listener or compatible firmware. The observed port `8081` is never automatically used or interpreted as HTTPS.

ZKTeco's [official PUSH overview](https://www.zkteco.com.br/produto/protocolo-push/) describes HTTP GET/POST integration and directs integrators to obtain documentation. That overview does not establish compatibility with this hospital's machine. Legacy reference: manufacturer-authored *PUSH SDK Communication Protocol v2.0.1*, distributed as [HTTP PUSH SDK 2.0.1_en.doc (PDF)](https://f02.s.alicdn.com/kf/HTB1PANmFVXXXXaCXVXX.PRXFXXXk.pdf). The PDF could not be retrieved during this session. The adapter below is a **candidate profile tested with synthetic fixtures**, not a verified implementation for the unknown firmware. Obtain the device-specific manufacturer manual and sanitized traffic before enabling it. Different field order, keyed PIN formats, `.aspx` endpoints, encryption, flags or authentication require a separately reviewed adapter; they are not guessed or auto-detected.

## Implemented management screen

Route `hr.biometric-devices.index`, URL `/hr/biometric-devices`, single Blade `resources/views/hr/biometric-devices/index.blade.php` extends `layouts.app`, uses shared sidebar and theme variables.

Device Directory and Received Attendance Logs use server-side paginated DataTables (maximum 100 rows/request), escaped output and responsive tables. Native responsive dialogs provide Add/Edit, View, Connection Instructions, Synchronization Status, Received Logs and Employee Mapping. Heartbeat verification reads inbound observations; it does not ping private device addresses or issue commands. Errors use the existing SweetAlert2 library. Unknown/empty/disconnected states are explicit. Fields include device model, firmware, serial, protocol, IP/port (informational), location, branch, timezone, verification evidence, activation, author and update audit IDs.

Online requires an active device and a recent authenticated communication. The timeout is the greater of 30 seconds, `BIOMETRIC_HEARTBEAT_TIMEOUT` (default 180) and three times the observed normal heartbeat interval. An exponentially smoothed interval is learned from `/getrequest`; reconnection gaps beyond the configured baseline are excluded. Invalid/rejected requests never advance last seen. Authentication/firmware/enrollment changes reset initialization and heartbeat observations. Last successful import is separate from last seen. These observations do not independently prove that traffic originated from physical hardware.

## Candidate receiver profile: `iclock_attlog_v1`

Dedicated stateless routes in `routes/biometric.php`, loaded through `bootstrap/app.php` independently of the web middleware:

| Endpoint | Candidate behavior |
| --- | --- |
| `GET /iclock/cdata?SN=…&options=all` | Authenticated initialization; plain-text `GET OPTION FROM: <SN>` options |
| `GET /iclock/getrequest?SN=…` | Authenticated heartbeat after initialization; returns only `OK` |
| `POST /iclock/cdata?SN=…&table=ATTLOG` | Authenticated attendance batch; returns `OK: <received count>` after commit |

No `/devicecmd` is registered because no commands are issued. No device user enrollment, template transfer, remote pull, reboot, clock correction, log deletion or attendance modification is implemented. Initialization requests attendance-only transfer with the candidate legacy `TransFlag=1000000000`. That flag and the options must be verified against the actual firmware before enrollment. `Encrypt=0` denotes the candidate legacy application encoding; transport TLS remains mandatory. If firmware interprets any option differently, keep disabled and adapt only from documented evidence.

ATTLOG candidate layout, UTF-8 plain text, one event per line:

```text
PIN<TAB>YYYY-MM-DD HH:MM:SS<TAB>state<TAB>verification[<TAB>workcode[<TAB>reserved]]
```

Exactly 4–6 fields; PIN is 1–32 ASCII letters/digits/underscore/hyphen; state and verification are nonempty decimal codes, optional numeric fields at most 10 digits. Local timestamps must round-trip through the registered timezone. Maximum 64 KiB, 500 records; validate the entire batch before writing. Invalid calendar dates, extra fields, template tables and malformed input are rejected. Codes remain raw; no shift, daily attendance, payroll or in/out rule interpretation is performed.

Unknown/disabled/unverified devices and missing initialization are rejected. Unknown serials never self-register. Safe reason codes and device IDs are logged; request bodies, PINs, certificate fingerprints and credentials are not logged by this module. Per-device last protocol error is visible to authorized HR. Routes are throttled at 120 requests/minute per source using Laravel's cache. Configure a shared production cache and ingress limits for multiple application nodes.

## Security gate and hosting requirements

`BIOMETRIC_RECEIVER_ENABLED=false` by default. Enabling the global setting alone is insufficient. Every request also requires:

1. HTTPS as seen by Laravel under a correctly configured trusted TLS termination path.
2. An explicitly registered, active serial with `protocol_verified=true`, actual firmware and review evidence.
3. An exact registered source IP (defense in depth, not device authentication).
4. A validated **device-specific TLS client certificate**, bound to the registry using its SHA-256 DER fingerprint (64 lowercase hex characters).
5. Web-server variables `BIOMETRIC_MTLS_VERIFIED=SUCCESS` and `BIOMETRIC_MTLS_SHA256=<validated SHA256>`. These are **server environment/FastCGI parameters**, never user-supplied HTTP headers. Header spoofing is tested and rejected.

Ingress must validate the client certificate chain, validity/revocation and intended identity, compute a SHA-256 fingerprint and overwrite these parameters only after successful validation. Block direct access to PHP/upstream. Strip incoming headers with similar names. Do not map arbitrary HTTP headers to these parameters. Nginx's common `$ssl_client_fingerprint` is SHA-1, not the required SHA-256; do not substitute it. Configure and independently test the equivalent validated SHA-256 value for the chosen ingress. No ingress configuration is fabricated for unknown hosting.

The server must also enforce TLS policy, request body limits, rate limits, clock synchronization, secure database/session configuration, `APP_DEBUG=false`, backups and restricted operational access. Disable request/body tracing at ingress/APM and redact certificates/authorization/query credentials. Do not log rejected biometric payloads. This module cannot prevent a device from transmitting unwanted template data to ingress; rejected bodies are not retained by the application.

**Compatibility limitation:** Many firmware variants may lack mTLS or adequate HTTPS support. A shared communication key or serial number is not a replacement for these controls. This foundation deliberately cannot accept such devices directly over the public internet. A reviewed router-level authenticated encrypted network could satisfy the no-local-computer constraint, but no such network or alternative adapter is implemented here. No public port forwarding, HTTP fallback, paid cloud or external API is used. This receiver must not be labeled production-secure until real firmware authentication and ingress have been verified.

## Storage, identity and mappings

`biometric_devices` stores enrollment, security-review evidence, operational timestamps, branch and author IDs. Serial is unique. There is no device delete API. Serial/timezone are locked once mappings or logs exist.

`biometric_attendance_logs` stores device ID/serial, PIN, UTC event timestamp, original local timestamp/timezone, raw state/verification/work code, received timestamp, SHA-256 event fingerprint, mapping snapshot and mapped/unmatched status. Full raw bodies, employee names, photos and templates are not stored. This profile has no event ID; no synthetic device event ID is invented.

Fingerprint identity is the JSON-encoded ordered tuple `(device database ID, exact PIN, local timestamp, state, verification, work code or empty, reserved or empty)`, hashed with SHA-256. A unique database constraint plus per-device row locking and transactions prevents duplicate retry imports. ACK counts all valid received rows, including duplicates. Overlapping batches are safe. Distinct seconds or state/verification/work/reserved values remain distinct. **Two real punches identical in every available field within the same second cannot be distinguished from a replay.** They collapse to one event. If actual firmware supplies a unique event ID or finer resolution, add a verified profile that uses it before claiming full repeated-punch fidelity.

`biometric_employee_mappings` links one device PIN to an existing employee. A nullable unique active slot permits only one active owner while preserving ended rows. Changes require explicit replacement. UTC `effective_from` is required, cannot be in the future and must follow the prior interval. Old intervals end at the replacement time. Reception resolves the mapping at the **event time**, including historical intervals, so a delayed punch is not assigned to a new PIN owner. Existing log associations remain immutable. Unmatched logs remain visible for HR review; creating a mapping does not retroactively reassign already-received events. Register the correct mapping/effective time before the acceptance punch. A future explicit historical reconciliation workflow is outside this foundation.

All device uploads, registry edits and mapping edits serialize on the same device row. No automatic employee registration or biometric synchronization occurs.

## Local installation and validation results

Applied successfully to the configured local MySQL ERP:

```powershell
php artisan migrate --path=database/migrations/2026_11_08_100000_create_biometric_foundation.php --pretend
php artisan migrate --path=database/migrations/2026_11_08_100000_create_biometric_foundation.php
php artisan db:seed --class=BiometricDeviceMenuSeeder
```

Only this task's migrations were applied; unrelated pending migrations were not run. The photographed device was subsequently imported as an inactive draft as described above. The submenu visibility update was applied locally and verified: Human Resources → Biometric Devices is active with View/Create/Edit for Super Administrator only. Production installation remains NOT TESTED. `.env` was not changed and the receiver remains disabled by default. New configuration defaults are in `.env.example`.

Validation command:

```powershell
php artisan test --compact tests/Feature/BiometricDeviceTest.php tests/Feature/DoctorManagementTest.php
```

Latest result after incorporating the confirmed ADMS settings: **32 tests passed, 372 assertions** (13 biometric tests plus 19 existing HR tests). Tests use an isolated in-memory SQLite database and synthetic fixture employees/devices, never hospital records. This includes checks that HTTP on port 8081 is rejected as a public receiver configuration, that HTTPS on 8081 remains explicitly unverified, and that invalid public origins withhold device server settings. Initial fixture failures were corrected; no outstanding failures in this targeted run. Sandbox PHP readability checks and localhost socket permissions required running validation outside the sandbox. Live MySQL concurrent delivery/load tests remain NOT TESTED; successful local migration is not a concurrency test.

PHP syntax checks passed for all added application, route, configuration, seeder and migration files. The management page's JavaScript passed Node's parser with Blade JSON expressions replaced by placeholders. This is syntax validation, not browser visual QA.

## Requirement and acceptance status

| Requirement / test | Status | Evidence or blocker |
| --- | --- | --- |
| Inspect existing ERP and reuse authentication/master/navigation | PASSED | Existing HR, Employee and permission structures reused |
| Registry and additive schema | PASSED | SQLite tests and local MySQL migration |
| Restrictive dynamic HR menu | PASSED | Idempotent menu seeding; existing Super Administrator HR access initialized, no other groups granted |
| Single Blade management/dialogs and server-side tables | PASSED | Authorized page render and pagination tests; browser visual QA NOT TESTED |
| Protocol receiver foundation | PASSED | Candidate initialization/heartbeat/ATTLOG synthetic tests |
| Physical ADMS mode | PASSED | User inspected the machine: Server Mode ADMS |
| Actual firmware/protocol compatibility | BLOCKED | Model/manual/firmware/serial/traffic absent; ADMS mode alone is insufficient |
| Test A: public network and TLS readiness | BLOCKED | Online hostname and ingress not supplied; local routes load only |
| Test B: real initialization | BLOCKED | No genuine authenticated hardware initialization |
| Test C: real heartbeat | BLOCKED | No genuine authenticated hardware heartbeat |
| Test D: genuine punch | BLOCKED | No physical machine-generated event |
| Test E: duplicate delivery | PASSED | Synthetic retries deduplicate; physical replay NOT TESTED |
| Test F: Employee Master association | PASSED | Synthetic existing-master association, historical PIN mapping; real employee punch BLOCKED |
| Test G: security behavior | PASSED | Serial-only/spoofed-header/wrong certificate/IP/plain HTTP/disabled/unverified rejected, malformed/template/oversized batches rejected, permissions enforced, safe log contexts |
| Live ingress certificate validation/revocation | NOT TESTED | Must validate deployment independently |
| Automatic ingestion without browser/agent | PASSED | Stateless endpoint tests, synchronous committed persistence |
| Heartbeat aging | PASSED | Observed cadence and timeout tests |
| Existing HR regression | PASSED | 19 existing tests |
| No templates/device writes/paid services/future HR rules | PASSED | Attendance-only parser, no command endpoints/queue, scoped changes |
| Full ERP regression / real browser responsive inspection | NOT TESTED | Targeted HR checks only |
| Final end-to-end completion criterion | BLOCKED | Real punch stored once and tied to verified hospital employee has not happened |

## Exact hardware and deployment evidence needed

1. Record a photo/transcription of device System Information: exact model, serial, firmware/build and PUSH version. Obtain its manufacturer-specific ADMS protocol/security manual. Do not export face/fingerprint templates.
2. Inspect Communication → ADMS/Cloud Server: domain support, server address/port, proxy, HTTPS switch, trusted server CA/certificate management, client-certificate provisioning and authentication options. Record available options without publishing keys. Verify real TLS handshake behavior rather than assuming port 443 works.
3. Supply the intended online ERP hostname, hosting web server/reverse proxy, PHP routing, shared cache and ability to validate client certificates and pass protected server parameters. Current `http://localhost` is not a device-reachable online ERP domain.
4. Verify hospital outbound DNS/TLS routing and stable permitted source IP. No inbound connection or public machine port is required. If firmware cannot satisfy the security gate, keep disabled and obtain a reviewed secure router-level design; do not silently weaken authentication.
5. Register the actual serial/model/firmware/branch/timezone inactive. Provision the device-specific TLS certificate using its supported secure mechanism and enroll its fingerprint/source IP through authorized HR administration. Complete review evidence only after real firmware/protocol tests.
6. Before enabling transfer, compare genuine sanitized initialization/ATTLOG field order, heartbeat/options, attendance-only flags, acknowledgement and retransmission semantics to this candidate adapter. Confirm no option deletes records or enables template uploads. Implement a new reviewed profile if different.
7. Configure the device's supported domain/server address and TLS port from the verified deployment (commonly 443 only if supported), enable the verified attendance push mode, and set the correct local clock/timezone. No ERP credentials are displayed or sent to the device by the page.
8. Grant only intended HR/System Administration groups; create the existing employee-to-PIN mapping with the correct UTC effective start. Enable the receiver after ingress tests pass.
9. From a controlled external client, verify routing/TLS and test rejects for invalid identity, HTTP, spoofed headers and disabled devices. This is readiness evidence only, not proof of machine connectivity.
10. Observe a real initialized device, heartbeat and a witnessed physical punch. Compare serial/PIN/time to device display and authorized employee record. Record the resulting log ID/mapping ID and employee number in a restricted acceptance record. Replay that captured attendance event through the validated device path and verify count remains one. Confirm original machine records/templates remain unchanged. Update the acceptance table only with actual evidence.

## Files changed for this task

- `bootstrap/app.php` — load isolated route file (three added lines).
- `.env.example`, `config/biometric.php` — disabled-by-default configuration.
- `routes/biometric.php` — stateless receiver and permission-scoped management routes.
- `database/migrations/2026_11_08_100000_create_biometric_foundation.php` — three additive tables.
- `database/seeders/BiometricDeviceMenuSeeder.php` — existing HR parent, restricted system administrator access.
- `app/Models/BiometricDevice.php`, `BiometricAttendanceLog.php`, `BiometricEmployeeMapping.php`.
- `app/Services/BiometricAttendanceImporter.php`.
- `app/Services/BiometricConnectionSettings.php` — conditional deployment settings, with no inferred TLS capability.
- `app/Http/Controllers/Hr/BiometricDeviceController.php`, `IclockReceiverController.php`.
- `resources/views/hr/biometric-devices/index.blade.php` — one management Blade.
- `tests/Feature/BiometricDeviceTest.php` — isolated automated checks.
- `docs/ZKTECO_TASK1_CONNECTION.md` — this record.

Pre-existing staged/unstaged ERP work was preserved. No shift scheduling, attendance calculations, lateness, absence, overtime, leave, payroll or deductions were added.
