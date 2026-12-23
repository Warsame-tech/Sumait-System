<?php

namespace App\Services;

use App\Models\BiometricDevice;
use Carbon\CarbonImmutable;

class BiometricReadWindow
{
    public function start(BiometricDevice $device, CarbonImmutable $end): CarbonImmutable
    {
        $month = $end->startOfMonth();
        $last = $device->observed_settings['last_monthly_sdk_read'] ?? [];
        $cursor = $last['range_end'] ?? null;
        if (!$cursor) return $month;
        // Small overlap handles inclusive SDK timestamps and delayed punches.
        // Fingerprint uniqueness prevents overlap records being inserted twice.
        $start = CarbonImmutable::parse($cursor, $device->timezone)->subMinutes(5);
        return $start->max($month)->min($end);
    }
}
