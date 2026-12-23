<?php

use Carbon\CarbonImmutable;

test('application defaults to Mogadishu and rolls dates at East Africa midnight', function () {
    expect(config('app.timezone'))->toBe('Africa/Mogadishu');
    expect(date_default_timezone_get())->toBe('Africa/Mogadishu');
    $this->travelTo(CarbonImmutable::parse('2026-11-27 21:30:00', 'UTC'));
    expect(now()->format('Y-m-d H:i P'))->toBe('2026-11-28 00:30 +03:00');
    expect(today()->toDateString())->toBe('2026-11-28');
    expect(now('UTC')->format('Y-m-d H:i P'))->toBe('2026-11-27 21:30 +00:00');
});
