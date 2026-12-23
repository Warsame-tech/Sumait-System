<?php

namespace App\Services;

use App\Models\{BiometricDevice, BiometricAttendanceLog, BiometricEmployeeMapping};

class BiometricDiagnostics
{
    public function describe(BiometricDevice $device): array
    {
        $settings = app(BiometricConnectionSettings::class)->describe();
        $local = $settings['deployment_mode'] === 'local';
        $checks = [];
        $add = function (string $code, string $status, string $message) use (&$checks) {
            $checks[] = compact('code', 'status', 'message');
        };
        $add('receiver', config('biometric.enabled') ? 'CONFIGURED' : 'BLOCKED', config('biometric.enabled')
            ? 'Receiver enabled. Enrollment and transport authentication are still enforced.'
            : 'Receiver paused: BIOMETRIC_RECEIVER_ENABLED is false or unset. Do not enable until secure deployment is reviewed.');
        $add('origin', $settings['settings_available'] ? 'CONFIGURED' : 'BLOCKED', $local
            ? ($settings['settings_available'] ? 'Local ERP LAN address configured. No public domain is required. Verify the device can route to this PC and listener.' : 'Set the ERP computer’s private LAN address in BIOMETRIC_SERVER_URL; localhost points to the device itself when entered on the machine.')
            : ($settings['settings_available'] ? 'A public HTTPS origin is configured; this does not verify DNS, routing, certificate validity or its listener.' : 'Public HTTPS receiver origin missing. Configure BIOMETRIC_SERVER_URL after deployment; localhost cannot receive online device traffic.'));
        $add('hosting', 'NOT TESTED', $local ? 'Local setup: check listener binding, firewall, device-to-PC routing and protected transport. Public hosting and router port forwarding are not required. The current receiver still enforces HTTPS and client identity.' : 'Public DNS, TLS listener/port, client-certificate validation and protected FastCGI parameters require deployment verification. Port 8081 alone proves none of these.');
        $add('active', $device->is_active ? 'CONFIGURED' : 'BLOCKED', $device->is_active ? 'Registry entry Active; this is not proof of device connectivity.' : 'Registry entry Inactive; uploads will be rejected.');
        foreach (['serial_number' => 'Exact serial number', 'model' => 'Actual model', 'firmware' => 'Firmware version'] as $field => $label) {
            $add($field, $device->$field ? 'CONFIGURED' : 'BLOCKED', $device->$field ? $label.' recorded; verify against System Information.' : $label.' is missing. PC Device ID is not the serial.');
        }
        $add('protocol', $device->protocol_verified ? 'CONFIGURED' : 'BLOCKED', $device->protocol_verified
            ? 'Protocol review recorded. Only the enrolled ATTLOG profile is accepted.'
            : 'ADMS mode is observed, but exact firmware wire format, attendance-only flags, HTTPS and authentication remain unverified.');
        $enrolled = $device->client_certificate_sha256 && $device->allowed_source_ip;
        $add('authentication', $enrolled ? 'CONFIGURED' : 'BLOCKED', $enrolled
            ? 'Certificate fingerprint/source enrollment present. Ingress must independently validate the device certificate; HTTP headers are not trusted.'
            : 'Device certificate fingerprint and/or permitted source IP are missing. Serial-only authentication is rejected.');
        $add('initialization', $device->initialized_at ? 'OBSERVED' : 'BLOCKED', $device->initialized_at
            ? 'Authenticated initialization recorded. Independently confirm physical-machine origin before acceptance.' : 'No authenticated initialization received.');
        $add('heartbeat', $device->last_heartbeat_at ? 'OBSERVED' : 'BLOCKED', $device->last_heartbeat_at
            ? 'Authenticated heartbeat recorded; online/offline uses its observed cadence and timeout.' : 'No authenticated heartbeat received.');
        $logs = BiometricAttendanceLog::where('device_id', $device->id)->count();
        $mapped = BiometricAttendanceLog::where('device_id', $device->id)->whereNotNull('employee_id')->count();
        $mappings = BiometricEmployeeMapping::where('device_id', $device->id)->where('active_slot', 1)->count();
        $add('attendance', $logs ? 'OBSERVED' : 'BLOCKED', $logs ? "$logs stored events; $mapped mapped. A witnessed physical punch is still required for real-device acceptance." : 'No attendance events stored. Last Sync remains Never until a valid ATTLOG batch commits.');
        $add('mapping', $mappings ? 'CONFIGURED' : 'BLOCKED', $mappings ? "$mappings active device User ID mappings to existing Employee Master records." : 'No active employee mapping. Map the exact device User ID to an existing employee before the acceptance punch.');
        $monthly=$device->observed_settings['last_monthly_sdk_read']??null;
        if($monthly){
            $add('monthly_sdk','OBSERVED','Official ReadTimeGLogData succeeded at '.($monthly['at']??'recorded time').' and returned '.($monthly['received']??0).' records. This is a verified manual local read, independent of ADMS push.');
        }
        return ['real_connectivity' => $monthly ? 'LOCAL SDK VERIFIED; ADMS PUSH UNVERIFIED' : 'UNVERIFIED', 'checks' => $checks, 'logs' => $logs, 'mapped_logs' => $mapped, 'active_mappings' => $mappings];
    }
}
