<?php

namespace App\Services;

use App\Models\BiometricDevice;
use App\Models\BiometricEmployeeMapping;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BiometricAttendanceImporter
{
    /** Candidate legacy ATTLOG profile: PIN, local datetime, state, verification, work code, reserved. */
    public function parse(string $body, string $timezone): array
    {
        $invalid = fn () => ValidationException::withMessages(['payload' => 'Unsupported or malformed ATTLOG payload.']);
        if ($body === '' || strlen($body) > config('biometric.max_bytes') || !preg_match('//u', $body)) throw $invalid();
        $lines = explode("\n", rtrim($body, "\r\n"));
        if (count($lines) > config('biometric.max_records')) throw $invalid();
        $records = [];
        foreach ($lines as $line) {
            $fields = explode("\t", rtrim($line, "\r"));
            if (count($fields) < 4 || count($fields) > 6 || !preg_match('/\A[A-Za-z0-9_-]{1,32}\z/', $fields[0]) ||
                !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $fields[1])) throw $invalid();
            foreach (array_slice($fields, 2) as $field) {
                if (!preg_match('/\A[0-9]{0,10}\z/', $field)) throw $invalid();
            }
            if ($fields[2] === '' || $fields[3] === '') throw $invalid();
            try {
                $time = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $fields[1], $timezone);
                if (!$time || $time->format('Y-m-d H:i:s') !== $fields[1]) throw $invalid();
            } catch (\Throwable) { throw $invalid(); }
            $records[] = ['fields' => $fields, 'time' => $time->utc()->format('Y-m-d H:i:s')];
        }
        return $records;
    }

    public function import(BiometricDevice $device, array $records, bool $updatePushHeartbeat = true): int
    {
        return DB::transaction(function () use ($device, $records, $updatePushHeartbeat) {
            // Serialize uploads and mapping changes per device.
            $device = BiometricDevice::whereKey($device->id)->lockForUpdate()->firstOrFail();
            $inserted = 0;
            foreach ($records as $record) {
                $f = $record['fields'];
                // A reused PIN must not assign a delayed historical punch to its new owner.
                $mapping = BiometricEmployeeMapping::where('device_id', $device->id)->exactUserId($f[0])
                    ->where('effective_from', '<=', $record['time'])
                    ->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>', $record['time']))->first();
                $fingerprint = hash('sha256', json_encode([$device->id, $f[0], $f[1], $f[2], $f[3], $f[4] ?? '', $f[5] ?? ''], JSON_THROW_ON_ERROR));
                // The device row lock serializes retries; unrelated database errors propagate.
                if (!DB::table('biometric_attendance_logs')->where('event_fingerprint', $fingerprint)->exists()) {
                    DB::table('biometric_attendance_logs')->insert([
                        'device_id' => $device->id, 'device_serial_number' => $device->serial_number,
                        'device_user_id' => $f[0], 'event_timestamp' => $record['time'],
                        'device_local_timestamp' => $f[1], 'event_timezone' => $device->timezone,
                        'state_code' => $f[2], 'verification_method' => $f[3], 'work_code' => $f[4] ?? null,
                        'event_fingerprint' => $fingerprint, 'employee_id' => $mapping?->employee_id,
                        'mapping_id' => $mapping?->id, 'import_status' => $mapping ? 'mapped' : 'unmatched', 'received_at' => now(),
                    ]);
                    $inserted++;
                }
            }
            $updates = ['last_sync_at' => now(), 'last_error' => null];
            if ($updatePushHeartbeat) $updates['last_seen_at'] = now();
            $device->update($updates);
            return $inserted;
        });
    }
}
