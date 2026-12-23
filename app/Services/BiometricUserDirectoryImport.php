<?php

namespace App\Services;

use App\Models\{BiometricDevice, BiometricDeviceUser};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BiometricUserDirectoryImport
{
    public function import(BiometricDevice $device, array $document): int
    {
        Validator::make($document, [
            'device_identity.serial_number' => ['required','regex:/\A[A-Za-z0-9_-]{1,64}\z/'],
            'device_identity.model' => 'required|string|max:100',
            'device_identity.firmware' => 'required|string|max:100',
            'device_identity.status' => 'required|in:ZKTECO_SESSION_VERIFIED',
            'users' => 'present|array|max:20000',
            'users.*' => 'array:device_user_id,name',
            'users.*.device_user_id' => ['required','distinct:strict','regex:/\A[A-Za-z0-9_-]{1,32}\z/'],
            'users.*.name' => 'present|string|max:150',
        ])->validate();
        return DB::transaction(function () use ($device, $document) {
            $device = BiometricDevice::whereKey($device->id)->lockForUpdate()->firstOrFail();
            $identity = $document['device_identity'];
            abort_if($device->serial_number && $device->serial_number !== $identity['serial_number'], 422, 'Directory serial differs from registered device. Import refused.');
            $device->update(['serial_number'=>$identity['serial_number'],'model'=>$identity['model'],'firmware'=>$identity['firmware']]);
            foreach ($document['users'] as $user) {
                BiometricDeviceUser::updateOrCreate(['device_id'=>$device->id,'device_user_id'=>$user['device_user_id']], ['name'=>$user['name'],'last_read_at'=>now()]);
            }
            // No Employee Master or mapping writes. No last-seen/ADMS status changes.
            return count($document['users']);
        });
    }
}
