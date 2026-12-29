<?php
namespace App\Services\Nursing;

use App\Models\{AccountingAuditLog, InpatientAdmission, NursingEntry, Patient, User};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};

/**
 * Nursing Assessment Form. Each save is a new chart entry (kind "assessment") with the structured
 * answers, so earlier assessments stay in the chart history unchanged.
 */
class NursingAssessment
{
    public const FORM = 'nursing_assessment_v1';
    /** key => [label, unit, min, max] */
    public const NUMBERS = [
        'height' => ['Height', 'cm', 20, 260], 'weight' => ['Weight', 'kg', 0.3, 400], 'muac' => ['MUAC', 'cm', 5, 60],
        'pulse' => ['Pulse', 'b/min', 0, 300], 'respiratory_rate' => ['Resp', 'b/min', 0, 150], 'temperature' => ['Temp', '°F', 77, 113],
        'systolic' => ['BP systolic', 'mm-Hg', 0, 300], 'diastolic' => ['BP diastolic', 'mm-Hg', 0, 300], 'spo2' => ['SPO2', '%', 0, 100],
    ];
    /** key => [label, options] */
    public const CHOICES = [
        'peripheral_pulse' => ['Peripheral Pulse', ['normal' => 'Normal', 'poor' => 'Poor']],
        'periphery' => ['Periphery', ['warm' => 'Warm', 'cold' => 'Cold', 'cyanosed' => 'Cyanosed']],
        'iv_line' => ['IV Line Condition', ['satisfactory' => 'Satisfactory', 'change' => 'Need To Be Changed', 'na' => 'N/A']],
    ];
    /** Yes / No questions; "Yes" can carry details. */
    public const YES_NO = [
        'bed_sore' => 'Any Bed Sore', 'injury_mark' => 'Any Injury Mark', 'previous_hospitalization' => 'Any History Of Previous Hospitalization',
        'on_medication' => 'If On Any Medication', 'allergy' => 'Drug / Food Allergy', 'transfusion' => 'Blood / Blood Products Transfusion',
        'procedure' => 'Operation / Medical Procedure', 'restraints' => 'Restraints Required', 'pain_medicine' => 'Medicine For Pain',
    ];
    public const TEXTS = ['diet_advised' => 'Diet Advised', 'diet_supplement' => 'Diet Supplement', 'diet_specification' => 'Diet Specification', 'iv_remark' => 'IV Line Remark'];
    public const PAIN = [0 => 'No pain', 2 => 'Mild', 4 => 'Moderate', 6 => 'Severe', 8 => 'Very severe', 10 => 'Worst pain'];

    public function __construct(private NursingAccess $access, private NursingWorkspace $workspace) {}

    public function latest(InpatientAdmission $a): ?NursingEntry
    {
        return NursingEntry::where('inpatient_admission_id', $a->id)->where('kind', 'assessment')->where('content->form', self::FORM)->latest('recorded_at')->latest('id')->first();
    }

    public function save(User $user, InpatientAdmission $hint, array $input): NursingEntry
    {
        $this->access->authorize($user, 'chart', 'can_create', $hint);
        $rules = ['request_key' => 'required|uuid', 'assessment_at' => 'required|date|before_or_equal:now',
            'pain_score' => 'nullable|integer|in:'.implode(',', array_keys(self::PAIN))];
        foreach (self::NUMBERS as $k => [, , $min, $max]) $rules[$k] = "nullable|numeric|between:$min,$max";
        $rules['systolic'] .= '|required_with:diastolic'; $rules['diastolic'] .= '|required_with:systolic';
        foreach (self::CHOICES as $k => [, $options]) $rules[$k] = 'nullable|in:'.implode(',', array_keys($options));
        foreach (self::YES_NO as $k => $label) { $rules[$k] = 'nullable|in:yes,no'; $rules[$k.'_details'] = 'nullable|string|max:1000'; }
        foreach (self::TEXTS as $k => $label) $rules[$k] = 'nullable|string|max:1000';
        $d = Validator::make($input, $rules, [], array_map(fn ($v) => is_array($v) ? $v[0] : $v, self::NUMBERS + self::CHOICES + self::YES_NO + self::TEXTS))->validate();
        $content = ['form' => self::FORM];
        foreach (array_keys($rules) as $k) {
            if (in_array($k, ['request_key', 'assessment_at'], true) || !isset($d[$k]) || trim((string) $d[$k]) === '') continue;
            // Details are kept only for a "Yes" answer.
            if (str_ends_with($k, '_details') && ($d[substr($k, 0, -8)] ?? null) !== 'yes') continue;
            $content[$k] = isset(self::NUMBERS[$k]) ? (float) $d[$k] : ($k === 'pain_score' ? (int) $d[$k] : trim((string) $d[$k]));
        }
        abort_if(count($content) === 1, 422, 'Fill in the assessment before saving.');
        return DB::transaction(function () use ($user, $hint, $d, $content) {
            Patient::whereKey($hint->patient_id)->lockForUpdate()->firstOrFail();
            $a = InpatientAdmission::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            $this->access->admission($user, $a, true);
            $at = CarbonImmutable::parse($d['assessment_at'], config('app.timezone'));
            abort_if($at->lt($a->admission_date), 422, 'The assessment time cannot precede admission.');
            if ($existing = NursingEntry::where('request_key', $d['request_key'])->first()) {
                abort_unless($existing->inpatient_admission_id === $a->id && $existing->created_by === $user->id && $existing->kind === 'assessment' && $existing->content == $content, 409, 'This assessment was already saved with different answers.');
                return $existing;
            }
            $entry = NursingEntry::create(['request_key' => $d['request_key'], 'inpatient_admission_id' => $a->id, 'kind' => 'assessment', 'recorded_at' => $at, 'content' => $content, 'created_by' => $user->id]);
            $this->workspace->audit($user, 'chart_assessment', $entry, ['admission_id' => $a->id, 'recorded_at' => $at->toIso8601String(), 'content' => $content]);
            return $entry;
        }, 3);
    }

    /** Label => value lines for showing a saved assessment in the chart. */
    public static function lines(array $c): array
    {
        $out = [];
        foreach (self::NUMBERS as $k => [$label, $unit]) {
            if ($k === 'diastolic' || !isset($c[$k])) continue;
            $out[$k === 'systolic' ? 'BP' : $label] = $k === 'systolic' ? (float) $c['systolic'].'/'.(float) ($c['diastolic'] ?? 0).' '.$unit : (float) $c[$k].' '.$unit;
        }
        foreach (self::CHOICES as $k => [$label, $options]) if (isset($c[$k])) $out[$label] = $options[$c[$k]] ?? $c[$k];
        foreach (self::TEXTS as $k => $label) if (isset($c[$k])) $out[$label] = $c[$k];
        foreach (self::YES_NO as $k => $label) if (isset($c[$k])) $out[$label] = ucfirst($c[$k]).(isset($c[$k.'_details']) ? ' — '.$c[$k.'_details'] : '');
        if (isset($c['pain_score'])) $out['Pain Score'] = $c['pain_score'].' / 10 · '.(self::PAIN[$c['pain_score']] ?? '');
        return $out;
    }
}
