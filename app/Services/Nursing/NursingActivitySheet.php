<?php
namespace App\Services\Nursing;

use App\Models\{AccountingAuditLog, InpatientAdmission, Patient, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};

/** Daily Activity Sheet: four timed readings per vital per day, plotted on one graph. */
class NursingActivitySheet
{
    /** parameter => [label, unit, min, max]. Blood pressure stores min (diastolic) in value and max (systolic) in value_max. */
    public const PARAMETERS = [
        'temperature' => ['Temperature', 'F', 77, 113],
        'heart_rate' => ['Heart Rate', 'b/M', 0, 300],
        'respiratory_rate' => ['Respiratory Rate', 'b/M', 0, 150],
        'blood_pressure' => ['Blood Pressure', 'mm/Hg', 0, 300],
        'spo2' => ['SPO', '%', 0, 100],
        'cvp' => ['CVP', 'cmH₂O', -10, 50],
    ];
    public const SLOTS = 4;

    public function __construct(private NursingAccess $access) {}

    /** The admission's sheet dates run from the admission day to today (or the discharge day). */
    public function range(InpatientAdmission $admission): array
    {
        $tz = config('app.timezone');
        $first = CarbonImmutable::parse($admission->admission_date, $tz)->startOfDay();
        $end = $admission->discharged_at ?? $admission->cancelled_at;
        $last = ($end ? CarbonImmutable::parse($end, $tz) : CarbonImmutable::now($tz))->startOfDay();
        return [$first, $last->lt($first) ? $first : $last];
    }

    public function date(InpatientAdmission $admission, ?string $value): CarbonImmutable
    {
        [$first, $last] = $this->range($admission);
        if (!$value) return CarbonImmutable::now(config('app.timezone'))->startOfDay()->min($last)->max($first);
        abort_unless(preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) && ($d = CarbonImmutable::createFromFormat('!Y-m-d', $value, config('app.timezone'))) && $d->format('Y-m-d') === $value, 422, 'Select a valid date.');
        abort_if($d->lt($first) || $d->gt($last), 422, 'Select a date between '.$first->format('d/m/Y').' and '.$last->format('d/m/Y').'.');
        return $d;
    }

    public function readings(InpatientAdmission $admission, CarbonImmutable $date): array
    {
        $rows = DB::table('nursing_activity_readings')->where('inpatient_admission_id', $admission->id)->where('sheet_date', $date->toDateString())
            ->orderBy('parameter')->orderBy('slot')->get();
        $sheet = [];
        foreach (array_keys(self::PARAMETERS) as $p) {
            for ($s = 1; $s <= self::SLOTS; $s++) {
                $r = $rows->first(fn ($row) => $row->parameter === $p && (int) $row->slot === $s);
                $sheet[$p][] = $r ? ['time' => $r->reading_time, 'value' => $this->number($r->value), 'max' => $r->value_max === null ? null : $this->number($r->value_max)] : null;
            }
        }
        return $sheet;
    }

    /** A fingerprint of the saved day, so a save over someone else's newer change is refused. */
    public function version(array $sheet): string { return hash('sha256', json_encode($sheet)); }

    public function save(User $user, InpatientAdmission $hint, array $input): array
    {
        $this->access->authorize($user, 'chart', 'can_create', $hint);
        $rules = ['date' => 'required|string', 'version' => 'required|string|size:64', 'readings' => 'present|array'];
        foreach (self::PARAMETERS as $p => [$label, , $min, $max]) {
            $rules["readings.$p"] = 'nullable|array|max:'.self::SLOTS;
            $rules["readings.$p.*.time"] = ['nullable', 'date_format:H:i'];
            $rules["readings.$p.*.value"] = ['nullable', 'numeric', 'between:'.$min.','.$max];
            if ($p === 'blood_pressure') $rules["readings.$p.*.max"] = ['nullable', 'numeric', 'between:'.$min.','.$max];
        }
        $d = Validator::make($input, $rules, [], $this->attributes())->validate();
        // Keep each reading's row position (validated data can drop empty rows and shift the rest up).
        $d['readings'] = array_intersect_key(is_array($input['readings'] ?? null) ? $input['readings'] : [], self::PARAMETERS);
        return DB::transaction(function () use ($user, $hint, $d) {
            Patient::whereKey($hint->patient_id)->lockForUpdate()->firstOrFail();
            $a = InpatientAdmission::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            $this->access->admission($user, $a, true);
            $date = $this->date($a, $d['date']);
            $before = $this->readings($a, $date);
            abort_unless(hash_equals($this->version($before), $d['version']), 409, 'This sheet was changed by someone else. Reload the date before saving.');
            $rows = [];
            foreach (self::PARAMETERS as $p => [$label]) {
                foreach (array_values(is_array($d['readings'][$p] ?? null) ? $d['readings'][$p] : []) as $i => $line) {
                    $line = is_array($line) ? $line : [];
                    $time = $line['time'] ?? null; $value = $line['value'] ?? null; $max = $line['max'] ?? null;
                    $filled = array_filter([$time, $value, $max], fn ($v) => $v !== null && $v !== '');
                    if (!$filled) continue;
                    $row = $i + 1;
                    abort_if($time === null || $time === '', 422, "$label row $row: enter the time.");
                    if ($p === 'blood_pressure') {
                        abort_if($value === null || $max === null, 422, "Blood Pressure row $row: enter both min and max.");
                        abort_if((float) $max < (float) $value, 422, "Blood Pressure row $row: max must not be lower than min.");
                    } else {
                        abort_if($value === null, 422, "$label row $row: enter the reading.");
                    }
                    $rows[] = ['parameter' => $p, 'slot' => $row, 'reading_time' => $time, 'value' => $value, 'value_max' => $p === 'blood_pressure' ? $max : null];
                }
            }
            abort_if($date->isToday() && collect($rows)->contains(fn ($r) => $r['reading_time'] > now(config('app.timezone'))->format('H:i')), 422, 'A reading time cannot be later than now.');
            DB::table('nursing_activity_readings')->where('inpatient_admission_id', $a->id)->where('sheet_date', $date->toDateString())->delete();
            foreach ($rows as $r) {
                DB::table('nursing_activity_readings')->insert($r + ['inpatient_admission_id' => $a->id, 'sheet_date' => $date->toDateString(),
                    'recorded_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            $after = $this->readings($a, $date);
            if ($after != $before) {
                AccountingAuditLog::create(['module' => 'nursing', 'action' => 'activity_sheet_saved', 'record_type' => InpatientAdmission::class, 'record_id' => $a->id,
                    'user_id' => $user->id, 'before_data' => ['date' => $date->toDateString(), 'readings' => $before], 'after_data' => ['date' => $date->toDateString(), 'readings' => $after]]);
            }
            return $after;
        }, 3);
    }

    private function number($v): float|int { $f = (float) $v; return floor($f) == $f ? (int) $f : round($f, 2); }

    private function attributes(): array
    {
        $names = [];
        foreach (self::PARAMETERS as $p => [$label]) {
            $names["readings.$p.*.time"] = "$label time"; $names["readings.$p.*.value"] = $p === 'blood_pressure' ? 'Blood Pressure min' : $label;
            if ($p === 'blood_pressure') $names["readings.$p.*.max"] = 'Blood Pressure max';
        }
        return $names;
    }
}
