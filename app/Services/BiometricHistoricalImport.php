<?php

namespace App\Services;

use App\Models\BiometricDevice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class BiometricHistoricalImport
{
    public function import(BiometricDevice $device, array $document): array
    {
        Validator::make($document, [
            'device_identity.serial_number'=>'required|string',
            'device_identity.status'=>'required|in:ZKTECO_SESSION_VERIFIED',
            'device_count'=>'required|integer|min:0|max:500000',
            'records'=>'present|array|max:500000',
            'records.*'=>'array:device_user_id,local_timestamp,state_code,verification_method,work_code',
            'records.*.device_user_id'=>['required','regex:/\A[A-Za-z0-9_-]{1,32}\z/'],
            'records.*.local_timestamp'=>'required|date_format:Y-m-d H:i:s',
            'records.*.state_code'=>['required','regex:/\A\d{1,10}\z/'],
            'records.*.verification_method'=>['required','regex:/\A\d{1,10}\z/'],
            'records.*.work_code'=>['present','nullable','regex:/\A\d{0,10}\z/'],
        ])->validate();
        abort_unless($device->serial_number === $document['device_identity']['serial_number'],422,'Device serial mismatch.');
        abort_unless(count($document['records']) === $document['device_count'],422,'Incomplete attendance download.');
        // Enforce the current device-local calendar month independently of the reader.
        $start=\Carbon\CarbonImmutable::now($device->timezone)->startOfMonth();
        $end=$start->addMonth();
        $startText=$start->format('Y-m-d H:i:s');$endText=$end->format('Y-m-d H:i:s');
        $allCount=count($document['records']);
        $document['records']=array_values(array_filter($document['records'],fn($r)=>$r['local_timestamp'] >= $startText && $r['local_timestamp'] < $endText));
        $skipped=$allCount-count($document['records']);
        return DB::transaction(function () use ($device,$document,$skipped) {
            BiometricDevice::whereKey($device->id)->lockForUpdate()->firstOrFail();
            $importer=app(BiometricAttendanceImporter::class);
            $inserted=0;
            foreach(array_chunk($document['records'],100) as $batch){
                $body=implode("\n",array_map(fn($r)=>implode("\t",[$r['device_user_id'],$r['local_timestamp'],$r['state_code'],$r['verification_method'],$r['work_code']??'']),$batch));
                $inserted += $importer->import($device,$importer->parse($body,$device->timezone),false);
            }
            $summary=['received'=>count($document['records']),'inserted'=>$inserted,'duplicates'=>count($document['records'])-$inserted];
            if($skipped)$summary['outside_month_skipped']=$skipped;
            return $summary;
        });
    }
}
