<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BiometricDevice extends Model
{
    protected $guarded = ['id'];
    protected $hidden = ['client_certificate_sha256', 'allowed_source_ip'];
    protected $casts = ['observed_settings' => 'array', 'is_active' => 'boolean', 'protocol_verified' => 'boolean', 'last_seen_at' => 'datetime', 'last_heartbeat_at' => 'datetime', 'initialized_at' => 'datetime', 'last_sync_at' => 'datetime'];
    protected $appends = ['connection_status'];

    public function branch() { return $this->belongsTo(Branch::class); }

    public function getConnectionStatusAttribute(): string
    {
        if (!$this->last_seen_at) return 'Never Connected';
        return $this->is_active && $this->protocol_verified && $this->initialized_at && config('biometric.enabled') && $this->last_seen_at->gte(now()->subSeconds($this->heartbeatTimeout())) ? 'Online' : 'Offline';
    }

    public function heartbeatTimeout(): int
    {
        return max(30, (int) config('biometric.heartbeat_timeout'), 3 * (int) $this->heartbeat_interval_seconds);
    }
}
