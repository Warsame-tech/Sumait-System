<?php

namespace App\Services\Laboratory;

use App\Models\LabReferenceRange;
use Illuminate\Support\Facades\{DB, Log};

class ReferenceRangeAudit
{
    public const DRAFT_TEXT = 'DRAFT - Reference interval pending laboratory validation';

    public function meaningfulText(?string $text): bool
    {
        $text = trim(html_entity_decode(strip_tags($text ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = trim(preg_replace('/[\p{Z}\s]+/u', ' ', $text));
        if ($text === '' || preg_match('/^(draft\b|pending\b|reference example\b|example only\b|not approved\b|n\/?a$|[-–—]+$)/iu', $text)) return false;
        return !preg_match('/pending (laboratory |clinical )?validation|not (clinically )?approved|(?:hospital )?verification required|^(?:tbd|to be (?:defined|confirmed|validated))\b|reference (?:interval|range).*(?:pending|not defined|not set)/iu', $text);
    }

    public function hasContent(array $data): bool
    {
        return (isset($data['lower_limit']) && $data['lower_limit'] !== '') || (isset($data['upper_limit']) && $data['upper_limit'] !== '') || $this->meaningfulText($data['reference_text'] ?? null);
    }

    public function snapshot(): array
    {
        $entries = [];
        $summary = array_fill_keys(['reviewed', 'complete_active', 'complete_inactive', 'incomplete', 'invalid', 'conflict', 'potential_duplicate_records', 'potential_duplicate_pairs', 'active_records', 'examples', 'missing_method', 'all_age', 'expired'], 0);
        // Audit by parameter: bounded batches, eager relationships, no patient data or unbounded browser dataset.
        LabReferenceRange::select('lab_parameter_id')->distinct()->orderBy('lab_parameter_id')->chunk(100, function ($parameters) use (&$entries, &$summary) {
            $rows = LabReferenceRange::with(['labParameter', 'pathologyTest', 'labSample'])->whereIn('lab_parameter_id', $parameters->pluck('lab_parameter_id'))->get();
            $mappings = DB::table('pathology_test_parameters')->whereIn('lab_parameter_id', $parameters->pluck('lab_parameter_id'))->get()->keyBy(fn ($row) => $row->pathology_test_id.':'.$row->lab_parameter_id);
            foreach ($rows->groupBy('lab_parameter_id') as $group) {
                foreach ($group as $row) {
                    $data = $row->getAttributes();
                    $issues = []; $warnings = [];
                    $content = $this->hasContent($data);
                    if (!$row->labParameter) $issues['lab_parameter_id'] = 'Laboratory parameter does not exist.';
                    if ($row->pathology_test_id && !$row->pathologyTest) $issues['pathology_test_id'] = 'Pathology test does not exist.';
                    if ($row->lab_sample_id && !$row->labSample) $issues['lab_sample_id'] = 'Specimen does not exist.';
                    if ($row->pathology_test_id && !isset($mappings[$row->pathology_test_id.':'.$row->lab_parameter_id])) $issues['pathology_test_id'] = 'Parameter is not mapped to the selected test.';
                    if ($row->pathology_test_id && isset($mappings[$row->pathology_test_id.':'.$row->lab_parameter_id]) && !$mappings[$row->pathology_test_id.':'.$row->lab_parameter_id]->is_active) $warnings['mapping'] = 'The test-parameter mapping is inactive; it cannot support activation.';
                    if ($row->labParameter && !$row->labParameter->is_active) $warnings['parameter'] = 'The laboratory parameter is inactive.';
                    if ($row->pathologyTest && !$row->pathologyTest->is_active) $warnings['test'] = 'The pathology test is inactive.';
                    if ($row->labSample && !$row->labSample->is_active) $warnings['specimen'] = 'The specimen master is inactive.';
                    if ($row->pathologyTest && $row->lab_sample_id && $row->pathologyTest->lab_sample_id !== $row->lab_sample_id) $issues['lab_sample_id'] = 'Specimen differs from the selected test specimen.';
                    if (!in_array($row->sex, ['all','male','female'], true)) $issues['sex'] = 'Sex applicability is invalid.';
                    if (($row->age_min_days !== null && $row->age_min_days < 0) || ($row->age_max_days !== null && $row->age_max_days < 0) || ($row->age_min_days !== null && $row->age_max_days !== null && $row->age_min_days > $row->age_max_days)) $issues['age_max_days'] = 'Age boundaries are invalid.';
                    if ($row->lower_limit !== null && $row->upper_limit !== null && $this->decimal($row->lower_limit) > $this->decimal($row->upper_limit)) $issues['upper_limit'] = 'Lower limit exceeds upper limit.';
                    // A unitless parameter (e.g. a ratio such as NLR) has no unit on its range either.
                    if ((!trim($row->unit ?? '') && trim($row->labParameter?->unit ?? '') !== '') || ($row->labParameter?->unit && mb_strtolower(trim($row->unit)) !== mb_strtolower(trim($row->labParameter->unit)))) $issues['unit'] = 'Unit is missing or differs from the parameter unit.';
                    if ($row->labParameter && $row->labParameter->result_type !== 'numeric' && ($row->lower_limit !== null || $row->upper_limit !== null)) $issues['reference_text'] = 'A non-numeric parameter has numeric limits.';
                    if (!$row->effective_from || ($row->effective_to && $row->effective_from > $row->effective_to)) $issues['effective_to'] = 'Effective period is invalid.';
                    if (!$content) $warnings['clinical_content'] = 'Missing meaningful clinical reference limits or qualitative value. Administrative draft messages are not clinical values.';
                    if (!trim($row->method ?? '')) $warnings['method'] = 'Measurement method/provenance is not documented.';
                    if (($row->age_min_days === null || $row->age_min_days === 0) && $row->age_max_days === null) $warnings['age'] = 'All-age applicability requires documented laboratory review; no age-specific interval is inferred.';
                    $example = preg_match('/example|not approved|verification required/iu', $row->reference_text ?? '') === 1;
                    if ($example) $warnings['source'] = 'Externally sourced example; hospital verification is required. Source text is preserved.';
                    $approved = $row->hasRecordedApproval();

                    $expired = $row->effective_to && $row->effective_to->toDateString() < today(config('app.timezone'))->toDateString();
                    $entries[$row->id] = ['id' => $row->id, 'is_active' => $row->is_active, 'has_content' => $content, 'example' => $example, 'expired' => (bool) $expired,
                        'issues' => $issues, 'warnings' => $warnings, 'conflict_ids' => [], 'duplicate_ids' => [], 'approved' => $approved, 'can_activate' => false];
                }
                $list = $group->values();
                for ($i = 0; $i < $list->count(); $i++) for ($j = $i + 1; $j < $list->count(); $j++) {
                    $a = $list[$i]; $b = $list[$j];
                    if (!$this->overlaps($a->getAttributes(), $b->getAttributes())) continue;
                    if ($a->is_active && $b->is_active) { $entries[$a->id]['conflict_ids'][] = $b->id; $entries[$b->id]['conflict_ids'][] = $a->id; }
                    if ($this->sameApplicability($a->getAttributes(), $b->getAttributes())) { $entries[$a->id]['duplicate_ids'][] = $b->id; $entries[$b->id]['duplicate_ids'][] = $a->id; $summary['potential_duplicate_pairs']++; }
                }
            }
        });
        foreach ($entries as &$entry) {
            $summary['reviewed']++;
            if ($entry['is_active']) $summary['active_records']++;
            if ($entry['example']) $summary['examples']++;
            if (isset($entry['warnings']['method'])) $summary['missing_method']++;
            if (isset($entry['warnings']['age'])) $summary['all_age']++;
            if ($entry['expired']) $summary['expired']++;
            if ($entry['duplicate_ids']) $summary['potential_duplicate_records']++;
            if ($entry['conflict_ids']) $summary['conflict']++;
            if ($entry['issues']) $summary['invalid']++;
            if (!$entry['has_content']) $summary['incomplete']++;
            if (!$entry['issues'] && $entry['has_content'] && !$entry['conflict_ids']) $summary[$entry['is_active'] ? 'complete_active' : 'complete_inactive']++;
            $entry['can_activate'] = $entry['has_content'] && !$entry['issues'] && !$entry['conflict_ids'] && !$entry['expired'];
            $entry['status'] = $entry['conflict_ids'] ? 'Conflict' : ($entry['issues'] ? 'Invalid' : (!$entry['has_content'] ? 'Incomplete' : ($entry['expired'] ? 'Expired' : ($entry['is_active'] ? 'Active' : 'Inactive'))));
        }
        unset($entry);
        return ['summary' => $summary, 'records' => $entries, 'approval_supported' => false, 'approval_limitation' => null];
    }

    public function overlaps(array $a, array $b): bool
    {
        if ((int) $a['lab_parameter_id'] !== (int) $b['lab_parameter_id']) return false;
        if ($a['sex'] !== 'all' && $b['sex'] !== 'all' && $a['sex'] !== $b['sex']) return false;
        foreach (['pathology_test_id','lab_sample_id','method'] as $field) {
            $av = trim((string) ($a[$field] ?? '')); $bv = trim((string) ($b[$field] ?? ''));
            if ($av !== '' && $bv !== '' && mb_strtolower($av) !== mb_strtolower($bv)) return false;
        }
        if (($a['age_min_days'] ?? 0) > ($b['age_max_days'] ?? PHP_INT_MAX) || ($b['age_min_days'] ?? 0) > ($a['age_max_days'] ?? PHP_INT_MAX)) return false;
        return !((($a['effective_from'] ?? '') > ($b['effective_to'] ?? '9999-12-31')) || (($b['effective_from'] ?? '') > ($a['effective_to'] ?? '9999-12-31')));
    }

    private function sameApplicability(array $a, array $b): bool
    {
        $a['age_min_days'] ??= 0; $b['age_min_days'] ??= 0;
        foreach (['pathology_test_id','lab_sample_id','sex','age_min_days','age_max_days','method'] as $field) if (mb_strtolower(trim((string) ($a[$field] ?? ''))) !== mb_strtolower(trim((string) ($b[$field] ?? '')))) return false;
        return true;
    }

    private function decimal(string $value): int
    {
        [$whole,$fraction] = array_pad(explode('.', ltrim($value, '-')), 2, '');
        return ((int) $whole * 1000000 + (int) str_pad($fraction, 6, '0')) * (str_starts_with($value, '-') ? -1 : 1);
    }

    public function correctIncompleteDrafts(): array
    {
        return DB::transaction(function () {
            $before = $this->snapshot(); $changed = 0;
            foreach ($before['records'] as $entry) {
                if ($entry['has_content']) continue;
                $record = LabReferenceRange::lockForUpdate()->findOrFail($entry['id']);
                if ($this->hasContent($record->getAttributes())) continue;
                $updates = [];
                if ($record->is_active) $updates['is_active'] = false;
                if (!trim($record->reference_text ?? '')) $updates['reference_text'] = self::DRAFT_TEXT;
                // Preserve IDs, applicability, source notes, and all audit timestamps.
                if ($updates) { DB::table('lab_reference_ranges')->where('id', $record->id)->update($updates); $changed++; }
            }
            Log::info('Reference range draft audit completed', ['reviewed' => $before['summary']['reviewed'], 'incomplete' => $before['summary']['incomplete'], 'changed' => $changed]);
            return ['before' => $before['summary'], 'changed' => $changed, 'after' => $this->snapshot()['summary']];
        });
    }
}
