<?php

namespace App\Console\Commands;

use App\Models\BiometricDevice;
use App\Services\BiometricEmployeeImport;
use Illuminate\Console\Command;

class ImportBiometricEmployees extends Command
{
    protected $signature = 'biometric:import-employees {device}';
    protected $description = 'Import staged device identities into Employee Master with pending HR details and map saved punches';

    public function handle(BiometricEmployeeImport $importer): int
    {
        $result = $importer->run(BiometricDevice::findOrFail($this->argument('device')));
        $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        return self::SUCCESS;
    }
}
