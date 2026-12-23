<?php

namespace App\Console\Commands;

use App\Models\BiometricDevice;
use App\Services\BiometricHistoricalImport;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\Process\Process;

class ReadBiometricAttendance extends Command
{
    protected $signature = 'biometric:read-attendance {device}';
    protected $description = 'Read this month using the verified official SDK date-range function';

    public function handle(BiometricHistoricalImport $importer): int
    {
        $device = BiometricDevice::findOrFail($this->argument('device'));
        if (config('biometric.deployment_mode') !== 'local' || $device->serial_number !== 'AEXH223360082' || $device->ip_address !== '192.168.88.110' || (int) $device->port !== 4370) {
            $this->error('This reader is restricted to the verified local PRO FACE 200.');
            return self::FAILURE;
        }
        $reader = config('biometric.sdk_reader');
        $directory = config('biometric.sdk_directory');
        if (PHP_OS_FAMILY !== 'Windows' || !$reader || !is_file($reader) || !$directory || !is_file($directory.'/zkemkeeper.dll')) {
            $this->error('Configure BIOMETRIC_SDK_READER and BIOMETRIC_SDK_DIRECTORY. No full-history fallback will run.');
            return self::FAILURE;
        }
        $lock = Cache::lock('biometric-historical-reader', 120);
        if (!$lock->get()) {
            $this->error('A device read is already running.');
            return self::FAILURE;
        }
        try {
            $device->refresh();
            $end = CarbonImmutable::now($device->timezone);
            $start = app(\App\Services\BiometricReadWindow::class)->start($device, $end);
            $environment = null;
            foreach ([getenv('SystemRoot'), getenv('WINDIR'), 'C:\\Windows'] as $candidate) {
                if (is_string($candidate) && is_file(rtrim($candidate, '\\/').'/System32/ws2_32.dll')) {
                    $environment = ['SystemRoot'=>$candidate, 'WINDIR'=>$candidate];
                    break;
                }
            }
            $process = new Process([$reader, $directory, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s')], base_path(), $environment, null, 90);
            try {
                $process->run();
            } catch (\Symfony\Component\Process\Exception\ExceptionInterface $error) {
                $this->error('Official SDK process could not complete. No attendance imported; no full-history fallback attempted.');
                return self::FAILURE;
            }
            $result = json_decode(trim($process->getOutput()), true);
            if (!$process->isSuccessful() || ($result['success'] ?? false) !== true) {
                $this->error('SDK monthly read failed at '.($result['phase'] ?? 'startup').'; code '.($result['sdk_error'] ?? $result['hresult'] ?? $process->getExitCode()).'. No attendance imported; no full-history fallback attempted.');
                return self::FAILURE;
            }
            $document = json_decode(file_get_contents(storage_path('app/private/biometric-sdk-monthly-download.json')), true, 512, JSON_THROW_ON_ERROR);
            abort_unless(($result['serial'] ?? null) === $device->serial_number && ($document['read_method'] ?? '') === 'official_sdk_ReadTimeGLogData' && ($document['month_start'] ?? '') === $start->format('Y-m-d H:i:s') && ($document['range_end'] ?? '') === $end->format('Y-m-d H:i:s') && count($document['records'] ?? []) === ($result['records'] ?? -1), 422, 'SDK export does not match this request.');
            foreach ($document['records'] as $record) {
                abort_unless($record['local_timestamp'] >= $start->format('Y-m-d H:i:s') && $record['local_timestamp'] <= $end->format('Y-m-d H:i:s'), 422, 'SDK returned an out-of-range attendance event.');
            }
            $summary = $importer->import($device, $document);
            $summary += ['method'=>'ReadTimeGLogData', 'from'=>$start->format('Y-m-d H:i:s'), 'to'=>$end->format('Y-m-d H:i:s'), 'read_seconds'=>$result['elapsed_seconds'] ?? null];
            $device->refresh();
            $observed = $device->observed_settings ?? [];
            $observed['last_monthly_sdk_read'] = ['at'=>now()->toISOString(), 'received'=>$summary['received'], 'method'=>'ReadTimeGLogData', 'range_end'=>$end->format('Y-m-d H:i:s')];
            $device->update(['observed_settings'=>$observed, 'last_sync_at'=>now()]);
            $this->info(json_encode($summary));
            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
