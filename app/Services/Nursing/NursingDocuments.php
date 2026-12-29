<?php
namespace App\Services\Nursing;

use App\Models\{AccountingAuditLog, ClinicalOrder, InpatientAdmission, Patient, User};
use App\Services\RadiologyTemplateHtml;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Validator};

/**
 * Discharge Summary and General Template documents. A template's [[placeholders]] are filled
 * with the patient's details; all stored HTML passes the same sanitizer as radiology reports.
 */
class NursingDocuments
{
    public const KINDS = ['discharge_summary' => 'Discharge Summary', 'general' => 'General Template'];
    public const PLACEHOLDERS = ['patient_name', 'age_sex', 'uhid', 'admission_number', 'admission_date', 'discharge_date', 'ward', 'primary_doctor', 'secondary_doctor',
        'department', 'diagnosis', 'admission_reason', 'pathology_results', 'radiology_results', 'procedures', 'medications', 'latest_vitals', 'staff_name', 'today'];

    public function __construct(private NursingAccess $access, private RadiologyTemplateHtml $html) {}

    public function templates(string $kind)
    {
        return DB::table('nursing_templates')->where('kind', $kind)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
    }

    public function documents(InpatientAdmission $a, string $kind)
    {
        return DB::table('nursing_documents as d')->leftJoin('users as u', 'u.id', '=', 'd.updated_by')->where('d.inpatient_admission_id', $a->id)->where('d.kind', $kind)
            ->orderByDesc('d.updated_at')->orderByDesc('d.id')->get(['d.id', 'd.title', 'd.nursing_template_id', 'd.body', 'd.version', 'd.updated_at', 'u.username as updated_by']);
    }

    /** The template's HTML with this patient's details filled in. */
    public function render(User $user, InpatientAdmission $a, int $templateId, string $kind): array
    {
        $t = DB::table('nursing_templates')->where('id', $templateId)->where('kind', $kind)->where('is_active', true)->first();
        abort_unless($t, 422, 'Select an active template.');
        $values = $this->values($user, $a);
        $body = preg_replace_callback('/\[\[([a-z_]+)\]\]/', fn ($m) => $values[$m[1]] ?? $m[0], $t->body);
        return ['id' => $t->id, 'name' => $t->name, 'body' => $this->html->sanitize($body)];
    }

    public function save(User $user, InpatientAdmission $hint, array $input): object
    {
        $this->access->authorize($user, 'chart', 'can_create', $hint);
        $d = Validator::make($input, ['kind' => 'required|in:'.implode(',', array_keys(self::KINDS)), 'id' => 'nullable|integer', 'version' => 'nullable|integer|min:1',
            'template_id' => 'nullable|integer', 'title' => 'nullable|string|max:180', 'body' => 'required|string|max:300000'])->validate();
        $body = $this->html->sanitize($d['body']);
        abort_unless($this->html->meaningful($body), 422, 'Write the document before saving.');
        return DB::transaction(function () use ($user, $hint, $d, $body) {
            Patient::whereKey($hint->patient_id)->lockForUpdate()->firstOrFail();
            $a = InpatientAdmission::whereKey($hint->id)->lockForUpdate()->firstOrFail();
            $this->access->admission($user, $a, true);
            $template = !empty($d['template_id']) ? DB::table('nursing_templates')->where('id', $d['template_id'])->where('kind', $d['kind'])->first() : null;
            $title = trim($d['title'] ?? '') ?: ($template->name ?? self::KINDS[$d['kind']]);
            $existing = !empty($d['id']) ? DB::table('nursing_documents')->where('id', $d['id'])->where('inpatient_admission_id', $a->id)->where('kind', $d['kind'])->lockForUpdate()->first() : null;
            abort_if(!empty($d['id']) && !$existing, 404);
            // One discharge summary per admission: a second "new" summary means the window is out of date.
            if (!$existing && $d['kind'] === 'discharge_summary') {
                abort_if(DB::table('nursing_documents')->where('inpatient_admission_id', $a->id)->where('kind', 'discharge_summary')->exists(), 409, 'A discharge summary was already saved. Reload it before saving.');
            }
            if ($existing) {
                abort_unless((int) ($d['version'] ?? 0) === (int) $existing->version, 409, 'This document was changed by someone else. Reload it before saving.');
                DB::table('nursing_documents')->where('id', $existing->id)->update(['title' => $title, 'body' => $body, 'nursing_template_id' => $template->id ?? $existing->nursing_template_id,
                    'version' => $existing->version + 1, 'updated_by' => $user->id, 'updated_at' => now()]);
                $id = $existing->id;
            } else {
                $id = DB::table('nursing_documents')->insertGetId(['inpatient_admission_id' => $a->id, 'kind' => $d['kind'], 'nursing_template_id' => $template->id ?? null, 'title' => $title,
                    'body' => $body, 'version' => 1, 'created_by' => $user->id, 'updated_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            AccountingAuditLog::create(['module' => 'nursing', 'action' => $d['kind'].'_saved', 'record_type' => InpatientAdmission::class, 'record_id' => $a->id, 'user_id' => $user->id,
                'before_data' => $existing ? ['document_id' => $existing->id, 'version' => $existing->version, 'body' => $existing->body] : null,
                'after_data' => ['document_id' => $id, 'title' => $title, 'body' => $body]]);
            return DB::table('nursing_documents')->find($id);
        }, 3);
    }

    /** Supervisors (Approve on the Nursing Dashboard) can keep the current content as a new template. */
    public function saveTemplate(User $user, array $input): int
    {
        $this->access->authorize($user, 'chart', 'can_approve');
        $d = Validator::make($input, ['kind' => 'required|in:'.implode(',', array_keys(self::KINDS)), 'name' => 'required|string|min:2|max:150', 'body' => 'required|string|max:300000'])->validate();
        $body = $this->html->sanitize($d['body']);
        abort_unless($this->html->meaningful($body), 422, 'Write the template before saving.');
        abort_if(DB::table('nursing_templates')->where('kind', $d['kind'])->where('name', trim($d['name']))->exists(), 422, 'A template with this name already exists.');
        $id = DB::table('nursing_templates')->insertGetId(['kind' => $d['kind'], 'name' => trim($d['name']), 'body' => $body, 'is_active' => true, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        AccountingAuditLog::create(['module' => 'nursing', 'action' => 'template_created', 'record_type' => 'nursing_templates', 'record_id' => $id, 'user_id' => $user->id, 'after_data' => ['kind' => $d['kind'], 'name' => trim($d['name'])]]);
        return $id;
    }

    private function values(User $user, InpatientAdmission $a): array
    {
        $a->loadMissing(['patient', 'doctor.employee', 'secondaryDoctor.employee', 'department', 'currentBedAssignment.room', 'currentBedAssignment.bed']);
        $tz = config('app.timezone');
        $stay = DB::table('nursing_stays')->where('inpatient_admission_id', $a->id)->first();
        $orders = ClinicalOrder::where('inpatient_admission_id', $a->id)->orderBy('created_at')->get();
        $table = function (array $head, $rows) {
            if (!count($rows)) return '<p>None recorded.</p>';
            $html = '<table style="width: 100%; border-collapse: collapse;" border="1" cellpadding="4"><thead><tr>'.implode('', array_map(fn ($h) => '<th>'.e($h).'</th>', $head)).'</tr></thead><tbody>';
            foreach ($rows as $r) $html .= '<tr>'.implode('', array_map(fn ($c) => '<td>'.nl2br(e((string) $c), false).'</td>', $r)).'</tr>';
            return $html.'</tbody></table>';
        };
        $rows = fn ($kinds) => $orders->whereIn('kind', (array) $kinds)->map(fn ($o) => [$o->created_at->timezone($tz)->format('Y-m-d H:i'), $o->details['text'] ?? '', $o->result ?: '—', ucfirst($o->status)])->values()->all();
        $diagnoses = collect($a->intake_details['diagnoses'] ?? [])->map(fn ($d) => trim(($d['code'] ?? '').' '.($d['name'] ?? '')))->filter()->implode(', ');
        return array_map(fn ($v) => is_string($v) && str_starts_with($v, '<') ? $v : e((string) $v), [
            'patient_name' => $a->patient->full_name, 'age_sex' => trim(($a->patient->age_display ?? '').' / '.ucfirst($a->patient->gender ?? ''), ' /'), 'uhid' => $a->patient->uhid,
            'admission_number' => $a->admission_number, 'admission_date' => CarbonImmutable::parse($a->admission_date, $tz)->format('d M Y H:i'),
            'discharge_date' => $a->discharged_at ? CarbonImmutable::parse($a->discharged_at, $tz)->format('d M Y H:i') : ($stay?->discharge_notice && $stay->expected_discharge_at ? CarbonImmutable::parse($stay->expected_discharge_at, $tz)->format('d M Y H:i') : '—'),
            'ward' => trim(ucfirst($a->currentBedAssignment?->room?->room_type ?? '').' · Room '.($a->currentBedAssignment?->room?->room_number ?? '—').' · Bed '.($a->currentBedAssignment?->bed?->bed_number ?? '—'), ' ·'),
            'primary_doctor' => $a->doctor?->employee?->full_name ?? '—', 'secondary_doctor' => $a->secondaryDoctor?->employee?->full_name ?? '—', 'department' => $a->department?->name ?? '—',
            'diagnosis' => $diagnoses ?: '—', 'admission_reason' => $a->admission_reason ?: '—',
            'pathology_results' => $table(['Date', 'Investigation', 'Result', 'Status'], $rows('laboratory')),
            'radiology_results' => $table(['Date', 'Investigation', 'Result', 'Status'], $rows('radiology')),
            'procedures' => $table(['Date', 'Service', 'Result / Notes', 'Status'], $rows(['procedure', 'ot_procedure', 'ipd_package', 'other_charge', 'doctor_visit'])),
            'medications' => $table(['Date', 'Medicine', 'Quantity / Days / Instructions', 'Status'], $orders->where('kind', 'prescription')->map(fn ($o) => [$o->created_at->timezone($tz)->format('Y-m-d H:i'),
                $o->details['text'] ?? '', trim(($o->details['quantity'] ?? '').' · '.($o->details['days'] ?? '').' days · '.($o->details['instructions'] ?? ''), ' ·'), ucfirst($o->status)])->values()->all()),
            'latest_vitals' => $this->latestVitals($a) ?: '—',
            'staff_name' => $user->employee?->full_name ?? $user->username, 'today' => CarbonImmutable::now($tz)->format('d M Y H:i'),
        ]);
    }

    private function latestVitals(InpatientAdmission $a): string
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('nursing_activity_readings')) return '';
        $parts = [];
        foreach (NursingActivitySheet::PARAMETERS as $p => [$label, $unit]) {
            $r = DB::table('nursing_activity_readings')->where('inpatient_admission_id', $a->id)->where('parameter', $p)->orderByDesc('sheet_date')->orderByDesc('reading_time')->first();
            if ($r) $parts[] = $label.' '.(float) $r->value.($r->value_max !== null ? '/'.(float) $r->value_max : '').' '.$unit;
        }
        return implode(' · ', $parts);
    }
}
