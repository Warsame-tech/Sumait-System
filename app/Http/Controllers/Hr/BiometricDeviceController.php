<?php

namespace App\Http\Controllers\Hr;

use App\Http\Controllers\Controller;
use App\Models\{BiometricDevice, BiometricAttendanceLog, BiometricEmployeeMapping, Branch, Employee};
use App\Services\PermissionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BiometricDeviceController extends Controller
{
    public function index(Request $r, PermissionService $permissions)
    {
        if ($r->has('draw')) return $this->table($r, BiometricDevice::with('branch'), ['name', 'serial_number', 'model', 'location']);
        return view('hr.biometric-devices.index', [
            'controlDevices' => BiometricDevice::orderBy('name')->get(['id','name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'canCreate' => $permissions->can($r->user(), 'hr.biometric-devices.index', 'can_create'),
            'canEdit' => $permissions->can($r->user(), 'hr.biometric-devices.index', 'can_edit'),
            'receiverEnabled' => (bool) config('biometric.enabled'),
            'receiverOriginReady' => app(\App\Services\BiometricConnectionSettings::class)->describe()['settings_available'],
            'localReceiver' => config('biometric.deployment_mode') === 'local',
            'hasVerifiedMonthlyRead' => BiometricDevice::all()->contains(fn($d)=>!empty($d->observed_settings['last_monthly_sdk_read'])),
        ]);
    }

    public function store(Request $r) { return $this->save($r, new BiometricDevice); }
    public function update(Request $r, BiometricDevice $device) { return $this->save($r, $device); }

    private function save(Request $r, BiometricDevice $device)
    {
        $data = $r->validate([
            'name' => 'required|string|max:150', 'brand' => 'required|in:ZKTeco',
            'model' => 'nullable|string|max:100', 'firmware' => 'nullable|string|max:100',
            'serial_number' => ['nullable', 'regex:/\A[A-Za-z0-9_-]{1,64}\z/', Rule::unique('biometric_devices')->ignore($device->id)],
            'protocol' => 'required|in:iclock_attlog_v1', 'ip_address' => 'nullable|ip',
            'port' => 'nullable|integer|min:1|max:65535', 'location' => 'nullable|string|max:200',
            'branch_id' => 'nullable|exists:branches,id', 'timezone' => 'required|timezone',
            'is_active' => 'required|boolean', 'protocol_verified' => 'required|boolean',
            'verification_evidence' => 'nullable|string|max:4000',
            'allowed_source_ip' => 'nullable|ip',
            'client_certificate_sha256' => ['nullable', 'regex:/\A[a-fA-F0-9]{64}\z/'],
        ]);
        // Administrative enablement is separate from verified permission to receive events.
        if ($data['protocol_verified']) {
            $r->validate(['model' => 'required', 'serial_number' => 'required', 'firmware' => 'required', 'verification_evidence' => 'required', 'allowed_source_ip' => 'required']);
            if (!$device->client_certificate_sha256) $r->validate(['client_certificate_sha256' => 'required']);
        }
        $data['model'] = $data['model'] ?? null;
        $data['serial_number'] = $data['serial_number'] ?? null;
        $created = !$device->exists;
        DB::transaction(function () use ($device, $data, $r, $created) {
            if (!$created) $device = BiometricDevice::whereKey($device->id)->lockForUpdate()->firstOrFail();
            // Serial/timezone changes would reinterpret history; register a new device instead.
            if (!$created && ($device->serial_number !== $data['serial_number'] || $device->timezone !== $data['timezone'])) {
                abort_if(BiometricAttendanceLog::where('device_id', $device->id)->exists() || BiometricEmployeeMapping::where('device_id', $device->id)->exists(), 422, 'Serial and timezone are locked after logs or mappings exist.');
            }
            $data['client_certificate_sha256'] = isset($data['client_certificate_sha256']) ? strtolower($data['client_certificate_sha256']) : $device->client_certificate_sha256;
            if ($created) $data['created_by'] = $r->user()->id;
            $data['updated_by'] = $r->user()->id;
            $device->fill($data);
            if ($device->isDirty(['serial_number', 'client_certificate_sha256', 'allowed_source_ip', 'firmware', 'protocol_verified', 'is_active'])) {
                $device->initialized_at = null;
                $device->last_seen_at = null;
                $device->last_heartbeat_at = null;
                $device->heartbeat_interval_seconds = null;
            }
            $device->save();
        });
        return response()->json(['message' => 'Device saved.'], $created ? 201 : 200);
    }

    public function show(BiometricDevice $device, \App\Services\BiometricConnectionSettings $connectionSettings)
    {
        $url = parse_url(config('app.url'));
        return response()->json(['device' => $device->load('branch'), 'monitoring' => [
            'receiver_enabled' => (bool) config('biometric.enabled'), 'host' => $url['host'] ?? 'Not configured',
            'port' => $url['port'] ?? (($url['scheme'] ?? '') === 'https' ? 443 : null),
            'https_configured' => ($url['scheme'] ?? '') === 'https', 'heartbeat_timeout_seconds' => $device->heartbeatTimeout(),
            'total_logs' => BiometricAttendanceLog::where('device_id', $device->id)->count(),
            'unmatched_logs' => BiometricAttendanceLog::where('device_id', $device->id)->whereNull('employee_id')->count(),
            'hardware_verification' => 'Requires independently verified real device messages; synthetic requests are not proof.',
        ], 'diagnostics' => app(\App\Services\BiometricDiagnostics::class)->describe($device), 'connection_instructions' => $connectionSettings->describe(), 'mappings' => BiometricEmployeeMapping::with('employee:id,employee_no,first_name,last_name')->where('device_id', $device->id)->orderByDesc('id')->limit(100)->get()]);
    }

    public function logs(Request $r, BiometricDevice $device)
    {
        return response()->json(app(\App\Services\BiometricAttendanceReport::class)->rows($r,$device));
    }

    public function presence(Request $r, BiometricDevice $device)
    {
        return response()->json(app(\App\Services\BiometricPresenceReport::class)->build($r,$device));
    }

    public function networkTest(BiometricDevice $device, \App\Services\BiometricNetworkProbe $probe)
    {
        // Transport check only. Never update authenticated heartbeat or sync timestamps here.
        return response()->json($probe->test($device))->header('Cache-Control', 'no-store');
    }

    public function deviceUsers(Request $r, BiometricDevice $device)
    {
        return $this->table($r, \App\Models\BiometricDeviceUser::where('device_id',$device->id), ['device_user_id','name']);
    }

    public function readAttendance(BiometricDevice $device)
    {
        set_time_limit(150);
        $status=\Illuminate\Support\Facades\Artisan::call('biometric:read-attendance',['device'=>$device->id]);
        $output=trim(\Illuminate\Support\Facades\Artisan::output());
        $summary=json_decode($output,true);
        return response()->json(['message'=>$output,'success'=>$status===0,'summary'=>$summary],$status===0?200:422);
    }

    public function readProgress(BiometricDevice $device)
    {
        abort_unless($device->serial_number==='AEXH223360082',404);
        $path=storage_path('app/private/biometric-read-progress.json');
        $data=is_file($path)?json_decode(file_get_contents($path),true):[];
        return response()->json(['received_bytes'=>(int)($data['received_bytes']??0),'expected_bytes'=>(int)($data['expected_bytes']??0)])->header('Cache-Control','no-store');
    }

    public function employees(Request $r)
    {
        $data = $r->validate(['q' => 'required|string|min:2|max:100']);
        return Employee::where(function ($q) use ($data) {
            $q->where('employee_no', 'like', '%'.$data['q'].'%')->orWhere('first_name', 'like', '%'.$data['q'].'%')->orWhere('last_name', 'like', '%'.$data['q'].'%');
        })->orderBy('employee_no')->limit(30)->get(['id', 'employee_no', 'first_name', 'last_name']);
    }

    public function mapping(Request $r, BiometricDevice $device)
    {
        $data = $r->validate(['device_user_id' => ['required', 'regex:/\A[A-Za-z0-9_-]{1,32}\z/'], 'employee_id' => [Rule::requiredIf(!$r->boolean('replace')), 'nullable', 'exists:employees,id'], 'replace' => 'required|boolean', 'effective_from' => 'required|date_format:Y-m-d H:i:s|before_or_equal:now']);
        DB::transaction(function () use ($device, $data) {
            BiometricDevice::whereKey($device->id)->lockForUpdate()->firstOrFail();
            $old = BiometricEmployeeMapping::where('device_id', $device->id)->exactUserId($data['device_user_id'])->where('active_slot', 1)->first();
            $latest = BiometricEmployeeMapping::where('device_id', $device->id)->exactUserId($data['device_user_id'])->orderByDesc('effective_from')->first();
            abort_if($latest && $data['effective_from'] <= ($latest->ended_at ?? $latest->effective_from), 422, 'Effective time must follow the previous mapping interval.');
            if ($old && $old->employee_id === ($data['employee_id'] ?? null)) return;
            abort_if($old && !$data['replace'], 422, 'Mapping already exists. Explicitly replace it to preserve history.');
            if ($old) $old->update(['active_slot' => null, 'ended_at' => $data['effective_from']]);
            if (!empty($data['employee_id'])) {
                BiometricEmployeeMapping::create(['device_id' => $device->id, 'device_user_id' => $data['device_user_id'], 'employee_id' => $data['employee_id'], 'active_slot' => 1, 'effective_from' => $data['effective_from']]);
            }
            // Existing logs retain the mapping captured at reception. No retroactive reassignment.
        });
        return response()->json(['message' => 'Mapping saved. Historical logs preserved.']);
    }

    private function table(Request $r, $query, array $columns)
    {
        $total = (clone $query)->count();
        $search = mb_substr((string) $r->input('search.value', ''), 0, 100);
        if ($search !== '') $query->where(function ($q) use ($columns, $search) {
            foreach ($columns as $column) $q->orWhere($column, 'like', '%'.$search.'%');
        });
        $filtered = (clone $query)->count();
        return response()->json(['draw' => (int) $r->input('draw', 0), 'recordsTotal' => $total, 'recordsFiltered' => $filtered,
            'data' => $query->orderByDesc('id')->skip(max(0, (int) $r->input('start', 0)))->take(max(1, min(100, (int) $r->input('length', 10))))->get()]);
    }
}


