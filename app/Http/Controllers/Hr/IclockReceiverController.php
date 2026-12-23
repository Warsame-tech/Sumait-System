<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\BiometricDevice;
use App\Services\BiometricAttendanceImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IclockReceiverController extends Controller
{
    public function receive(Request $request, BiometricAttendanceImporter $importer)
    {
        if (!config('biometric.enabled')) return $this->reply('Receiver disabled', 503);
        return DB::transaction(fn () => $this->handle($request, $importer));
    }

    private function handle(Request $request, BiometricAttendanceImporter $importer)
    {
        $sn = $request->query('SN');
        if (!is_string($sn) || !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $sn)) return $this->reply('Invalid request', 400);
        $device = BiometricDevice::where('serial_number', $sn)->lockForUpdate()->first();
        // These are web-server variables, NEVER HTTP headers. Ingress must validate the certificate
        // and overwrite both variables; direct access to PHP/upstream must be blocked.
        $verified = $request->server('BIOMETRIC_MTLS_VERIFIED');
        $fingerprint = strtolower((string) $request->server('BIOMETRIC_MTLS_SHA256', ''));
        if (!$request->isSecure() || !$device || $device->serial_number !== $sn || !$device->is_active || !$device->protocol_verified ||
            $device->protocol !== 'iclock_attlog_v1' || !$device->client_certificate_sha256 ||
            $verified !== 'SUCCESS' || !hash_equals($device->client_certificate_sha256, $fingerprint) ||
            !$device->allowed_source_ip || $request->ip() !== $device->allowed_source_ip) {
            Log::warning('Biometric communication rejected', ['reason' => 'authentication_or_enrollment']);
            return $this->reply('Unauthorized', 403);
        }
        $reject = function (string $code, int $status = 400) use ($device) {
            $device->update(['last_error' => $code]);
            Log::warning('Biometric protocol rejected', ['device_id' => $device->id, 'reason' => $code]);
            return $this->reply('Invalid request', $status);
        };
        if (strlen($request->getContent()) > config('biometric.max_bytes')) return $reject('payload_too_large', 413);
        if ($request->isMethod('get') && $request->path() === 'iclock/getrequest') {
            if (!$device->initialized_at) return $reject('initialization_required', 409);
            $interval = $device->last_heartbeat_at ? (int) $device->last_heartbeat_at->diffInSeconds(now(), true) : 0;
            $updates = ['last_seen_at' => now(), 'last_heartbeat_at' => now(), 'last_error' => null];
            // Ignore reconnect gaps; learn the normal cadence rather than outages.
            if ($interval > 0 && $interval <= max(30, config('biometric.heartbeat_timeout'))) {
                $updates['heartbeat_interval_seconds'] = $device->heartbeat_interval_seconds ? (int) round(($device->heartbeat_interval_seconds * 3 + $interval) / 4) : $interval;
            }
            $device->update($updates);
            return $this->reply('OK'); // No command queue, no device writes.
        }
        if ($request->isMethod('get')) {
            if ($request->query('options') !== 'all') return $reject('unsupported_initialization');
            $device->update(['initialized_at' => now(), 'last_seen_at' => now(), 'last_error' => null]);
            return $this->reply("GET OPTION FROM: {$device->serial_number}\nATTLOGStamp=0\nErrorDelay=60\nDelay=30\nTransTimes=00:00\nTransInterval=1\nTransFlag=1000000000\nRealtime=1\nEncrypt=0\n");
        }
        if ($request->query('table') !== 'ATTLOG') return $reject('unsupported_table');
        if (!$device->initialized_at) return $reject('initialization_required', 409);
        try {
            $records = $importer->parse($request->getContent(), $device->timezone);
        } catch (ValidationException) { return $reject('malformed_attlog', 422); }
        $importer->import($device, $records);
        // ACK received count (including retries), only after transaction commits.
        return $this->reply('OK: '.count($records));
    }

    private function reply(string $body, int $status = 200)
    {
        return response($body, $status)->header('Content-Type', 'text/plain; charset=UTF-8')->header('Cache-Control', 'no-store');
    }
}
