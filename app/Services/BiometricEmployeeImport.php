<?php

namespace App\Services;

use App\Models\{BiometricDevice, BiometricDeviceUser, BiometricEmployeeMapping, Employee};
use Illuminate\Support\Facades\DB;
use RuntimeException;

class BiometricEmployeeImport
{
    public function run(BiometricDevice $device): array
    {
        return DB::transaction(function () use ($device) {
            BiometricDevice::whereKey($device->id)->lockForUpdate()->firstOrFail();
            $result = ['created' => 0, 'reused' => 0, 'mapped' => 0, 'logs_reconciled' => 0];
            $normalize = fn ($name) => mb_strtolower(preg_replace('/\s+/u', ' ', trim($name)));
            foreach (BiometricDeviceUser::where('device_id', $device->id)->orderBy('id')->get() as $user) {
                $pin = (string) $user->device_user_id;
                if (!preg_match('/^[A-Za-z0-9_-]{1,30}$/D', $pin) || !trim($user->name)) {
                    throw new RuntimeException('Invalid device identity; import rolled back.');
                }
                $mapping = BiometricEmployeeMapping::where('device_id', $device->id)->exactUserId($pin)->where('active_slot', 1)->first();
                $employee = $mapping?->employee;
                if (!$employee) {
                    $candidates = Employee::all()->filter(fn ($employee) => $normalize($employee->full_name) === $normalize($user->name));
                    $numberMatch = Employee::where('employee_no', $pin)->first();
                    if ($candidates->count() > 1 || ($numberMatch && $normalize($numberMatch->full_name) !== $normalize($user->name))) {
                        throw new RuntimeException('Ambiguous employee identity for device ID '.$pin.'; import rolled back.');
                    }
                    $employee = $numberMatch ?? $candidates->first();
                    if (!$employee) {
                        $parts = preg_split('/\s+/u', trim($user->name));
                        $first = array_shift($parts);
                        $last = count($parts) ? array_pop($parts) : null;
                        $employee = Employee::create(['employee_no' => $pin, 'first_name' => $first, 'middle_name' => count($parts) ? implode(' ', $parts) : null, 'last_name' => $last, 'employment_status' => 'pending_hr']);
                        $result['created']++;
                    } else {
                        $result['reused']++;
                    }
                    if (BiometricEmployeeMapping::where('device_id', $device->id)->exactUserId($pin)->exists()) {
                        throw new RuntimeException('Historical mapping requires HR review for device ID '.$pin.'; import rolled back.');
                    }
                    $earliest = DB::table('biometric_attendance_logs')->where('device_id', $device->id)->where('device_user_id', $pin)->min('event_timestamp');
                    $mapping = BiometricEmployeeMapping::create(['device_id' => $device->id, 'device_user_id' => $pin, 'employee_id' => $employee->id, 'active_slot' => 1, 'effective_from' => $earliest ?? now('UTC')]);
                    $result['mapped']++;
                }
                $result['logs_reconciled'] += DB::table('biometric_attendance_logs')->where('device_id', $device->id)->where('device_user_id', $pin)->whereNull('employee_id')->where('import_status', 'unmatched')->where('event_timestamp', '>=', $mapping->effective_from)->update(['employee_id' => $employee->id, 'mapping_id' => $mapping->id, 'import_status' => 'mapped']);
            }
            return $result;
        });
    }
}
