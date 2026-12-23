<?php

namespace App\Services\Laboratory;

use App\Models\{LabParameter, LabReferenceRange, MicrobiologyAntibioticMapping, PathologyGroupSeries, PathologyTest, PathologyTestParameter, User};
use App\Services\PermissionService;
use Illuminate\Database\Eloquent\{Builder, Model};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\ValidationException;

class LaboratoryConfigurationService
{
    public function __construct(private readonly PathologyMasterRegistry $registry, private readonly PermissionService $permissions) {}

    public function save(string $module, array $input, User $user, ?int $id = null): Model
    {
        $definition = $this->registry->get($module);
        foreach ($input as $name => $value) if (is_string($value)) $input[$name] = trim($value);
        if ($definition['code'] && isset($input[$definition['code']]) && is_string($input[$definition['code']])) {
            $input[$definition['code']] = mb_strtoupper($input[$definition['code']]);
        }
        return DB::transaction(function () use ($module, $definition, $input, $user, $id) {
            // Authorize during the actual transaction as well as at the HTTP boundary.
            abort_unless($this->permissions->can($user, 'pathology-master.index', $id ? 'can_edit' : 'can_create'), 403);
            $current = $id ? $definition['model']::query()->lockForUpdate()->findOrFail($id) : null;
            $data = Validator::make($input, $this->registry->rules($module, $current?->id))->validate();
            if ($module === 'reference-ranges' && !$data['is_active'] && !app(ReferenceRangeAudit::class)->hasContent($data) && empty($data['reference_text'])) $data['reference_text'] = ReferenceRangeAudit::DRAFT_TEXT;
            if ($module === 'reference-ranges' && $current && !$data['is_active']) {
                // Deactivation must remain possible even when a legacy definition has invalid fields.
                $unchanged = true;
                foreach ($data as $field => $value) {
                    if ($field === 'is_active') continue;
                    $old = $current->getRawOriginal($field);
                    if ((string) $old !== (string) $value && !($this->isDecimalField($field) && $old !== null && $value !== null && $this->scaled($old) === $this->scaled($value))) $unchanged = false;
                }
                if ($unchanged) { $current->is_active = false; $current->save(); return $current->fresh(); }
            }
            foreach ($definition['fields'] as $field) {
                if (!str_starts_with($field['kind'], 'fk') || empty($data[$field['name']])) continue;
                $target = $this->registry->relationTarget($field['options']);
                $parent = $target['model']::query()->lockForUpdate()->findOrFail($data[$field['name']]);
                $unchanged = $current && (int) $current->{$field['name']} === (int) $parent->id;
                $activating = $current && !$current->is_active && $data['is_active'];
                if ((!$unchanged || $activating) && (!$parent->is_active || ($field['options'] === 'tests' && !PathologyTest::selectable()->whereKey($parent->id)->exists()))) {
                    $this->invalid($field['name'], 'Choose an active '.$field['label'].' for a new assignment.');
                }
            }
            if ($definition['sensitive']) {
                if ($data['is_active'] && $module !== 'reference-ranges') abort_unless($this->permissions->can($user, 'pathology-master.index', 'can_approve'), 403, 'Laboratory configuration approval permission is required to activate this definition.');
                $draftRepair = $module === 'reference-ranges' && $current && !$current->is_active && (!app(ReferenceRangeAudit::class)->hasContent($current->getAttributes()) || preg_match('/^DRAFT\b/i', trim($current->reference_text ?? '')));
                if ($module === 'reference-ranges' && ($current?->is_active || $current?->approved_at)) {
                    foreach ($data as $field => $value) {
                        if (in_array($field, ['is_active', 'effective_to'], true)) continue;
                        $old = $current->getRawOriginal($field);
                        if ((string) $old !== (string) $value && !($this->isDecimalField($field) && $old !== null && $value !== null && $this->scaled($old) === $this->scaled($value))) {
                            $this->invalid($field, 'An active reference definition is retained for history. Deactivate or end it and create a replacement; its clinical values cannot be overwritten.');
                        }
                    }
                }
                if (!$draftRepair) $this->preserveEffectiveDefinition($current, $data);
            }
            if ($module === 'reference-ranges') $this->validateReferenceRange($data, $current);
            if ($module === 'antibiotic-mappings') $this->validateAntibioticMapping($data, $current);
            if ($module === 'group-series') {
                $number = (string) $data['initial_number'];
                if (strlen($number) === 20 && strcmp($number, '18446744073709551615') > 0) $this->invalid('initial_number', 'The initial number exceeds the unsigned 64-bit limit.');
                if ($data['is_active'] && PathologyGroupSeries::active()->where('pathology_group_id', $data['pathology_group_id'])->when($current, fn (Builder $q) => $q->whereKeyNot($current->id))->exists()) {
                    $this->invalid('pathology_group_id', 'Only one active numbering configuration is permitted per pathology group. Deactivate its current configuration first.');
                }
            }
            if ($module === 'test-parameters' && PathologyTestParameter::where('pathology_test_id', $data['pathology_test_id'])->where('lab_parameter_id', $data['lab_parameter_id'])
                ->when($current, fn (Builder $q) => $q->whereKeyNot($current->id))->exists()) {
                $this->invalid('lab_parameter_id', 'This parameter is already mapped to the selected test, including inactive mappings. Edit that mapping instead.');
            }
            if ($module === 'parameters' && $data['result_type'] !== 'numeric' && isset($data['decimal_places'])) {
                $this->invalid('decimal_places', 'Decimal places apply only to numeric parameters. Leave this field empty for text, qualitative, or boolean results.');
            }
            if ($module === 'parameters' && $current && LabReferenceRange::where('lab_parameter_id', $current->id)->exists()) {
                foreach (['unit', 'result_type'] as $field) if (($data[$field] ?? null) !== $current->$field) $this->invalid($field, 'Reference definitions already use this parameter. Preserve its unit and result type; create a separate parameter for a new measurement.');
            }
            if ($module === 'methods' && $current && MicrobiologyAntibioticMapping::where('microbiology_method_id', $current->id)->exists()
                && ($data['unit'] ?? null) !== $current->unit) {
                $this->invalid('unit', 'Susceptibility definitions already use this method. Create a new method for a different measurement unit.');
            }
            if ($current) { $current->fill($data)->save(); return $current->fresh(); }
            return $definition['model']::query()->create($data);
        }, 3);
    }

    private function preserveEffectiveDefinition(?Model $current, array $data): void
    {
        if (!$current?->effective_from || $current->effective_from->isFuture()) return;
        // Without an approval-history table we conservatively preserve every already-effective definition.
        foreach ($data as $field => $value) {
            if (in_array($field, ['is_active', 'effective_to'], true)) continue;
            $old = $current->getRawOriginal($field);
            if ($old === null && $value === null) continue;
            if ((string) $old !== (string) $value && !($this->isDecimalField($field) && $old !== null && $value !== null && $this->scaled($old) === $this->scaled($value))) {
                $this->invalid($field, 'This effective definition is retained for history. Create a replacement with a future effective date instead of overwriting it.');
            }
        }
        $oldEnd = $current->effective_to?->format('Y-m-d');
        $newEnd = $data['effective_to'] ?? null;
        if ($oldEnd !== $newEnd && (($oldEnd && $oldEnd < today()->toDateString()) || ($newEnd && $newEnd < today()->toDateString()))) {
            $this->invalid('effective_to', 'A historical effective period cannot be rewritten.');
        }
    }

    private function validateReferenceRange(array $data, ?Model $current): void
    {
        $this->dates($data);
        if (isset($data['age_min_days'], $data['age_max_days']) && $data['age_min_days'] > $data['age_max_days']) $this->invalid('age_max_days', 'Maximum age must be greater than or equal to minimum age. Ages are inclusive and measured in days.');
        if (isset($data['lower_limit'], $data['upper_limit']) && $this->scaled($data['lower_limit']) > $this->scaled($data['upper_limit'])) $this->invalid('upper_limit', 'Upper limit must be greater than or equal to lower limit.');
        $parameter = LabParameter::findOrFail($data['lab_parameter_id']);
        if ($parameter->unit && mb_strtolower($data['unit']) !== mb_strtolower($parameter->unit)) $this->invalid('unit', 'Use the unit defined on this laboratory parameter. No automatic unit conversion is performed.');
        if ($parameter->result_type !== 'numeric' && (isset($data['lower_limit']) || isset($data['upper_limit']))) $this->invalid('reference_text', 'Non-numeric parameters require a qualitative reference value instead of numeric limits.');
        $audit = app(ReferenceRangeAudit::class);
        $meaningful = $audit->hasContent($data);
        if ($data['is_active'] && !$meaningful) $this->invalid('reference_text', 'Incomplete draft: enter meaningful clinical limits or a laboratory-validated qualitative reference value. Administrative draft text is not a clinical reference.');
        if (!empty($data['pathology_test_id'])) {
            $test = PathologyTest::findOrFail($data['pathology_test_id']);
            if (!empty($data['lab_sample_id']) && $test->lab_sample_id !== (int) $data['lab_sample_id']) $this->invalid('lab_sample_id', 'The specimen must match the selected test specimen.');
            if (!PathologyTestParameter::where('pathology_test_id', $test->id)->where('lab_parameter_id', $parameter->id)->exists()) $this->invalid('pathology_test_id', 'Map this parameter to the selected pathology test before defining a test-specific interval.');
        }
        if (!$data['is_active']) return;
        $activationIssues = [];
        if (!empty($data['pathology_test_id']) && !PathologyTestParameter::active()->where('pathology_test_id', $data['pathology_test_id'])->where('lab_parameter_id', $parameter->id)->exists()) {
            $activationIssues['pathology_test_id'] = 'An active test-parameter mapping is required before activation.';
        }
        $query = LabReferenceRange::active()->where('lab_parameter_id', $data['lab_parameter_id'])->when($current, fn (Builder $q) => $q->whereKeyNot($current->id));
        $this->overlappingDates($query, $data);
        if ($data['sex'] !== 'all') $query->whereIn('sex', ['all', $data['sex']]);
        foreach (['pathology_test_id', 'lab_sample_id', 'method'] as $field) $this->overlappingOptional($query, $field, $data[$field] ?? null);
        if (isset($data['age_max_days'])) $query->where(fn (Builder $q) => $q->whereNull('age_min_days')->orWhere('age_min_days', '<=', $data['age_max_days']));
        $query->where(fn (Builder $q) => $q->whereNull('age_max_days')->orWhere('age_max_days', '>=', $data['age_min_days'] ?? 0));
        if ($query->exists()) $this->invalid('effective_from', 'An active reference definition overlaps this parameter, sex, inclusive age range, specimen, test, method, and effective period. End or deactivate the conflicting definition first. Unspecified applicability matches all values.');
        if ($activationIssues) {
            throw ValidationException::withMessages($activationIssues);
        }
        if (!empty($data['effective_to']) && $data['effective_to'] < today(config('app.timezone'))->toDateString()) $this->invalid('effective_to', 'Expired reference definitions cannot be activated.');
    }

    private function validateAntibioticMapping(array $data, ?Model $current): void
    {
        $this->dates($data);
        if (isset($data['resistant_min'], $data['resistant_max']) && $this->scaled($data['resistant_min']) > $this->scaled($data['resistant_max'])) $this->invalid('resistant_max', 'Resistant maximum cannot be less than resistant minimum.');
        $method = \App\Models\MicrobiologyMethod::findOrFail($data['microbiology_method_id']);
        if ($method->unit && mb_strtolower($method->unit) !== mb_strtolower($data['unit'])) $this->invalid('unit', 'Use the unit defined for this testing method. Threshold direction and interpretation are not inferred.');
        if (!$data['is_active']) return; // Incomplete configurations may be retained as inactive drafts.
        foreach (['interpretation_standard', 'standard_version', 'effective_from'] as $field) if (empty($data[$field])) $this->invalid($field, 'Active susceptibility configurations require an approved standard, its version, and an effective start date.');
        if (!isset($data['susceptible_max']) && !isset($data['resistant_min']) && !isset($data['resistant_max']) && !isset($data['intermediate_min'])) $this->invalid('susceptible_max', 'Enter at least one hospital-validated method-specific threshold before activation. No breakpoints are supplied automatically.');
        $query = MicrobiologyAntibioticMapping::active()->where('microbiology_organism_id', $data['microbiology_organism_id'])
            ->where('microbiology_antibiotic_id', $data['microbiology_antibiotic_id'])->where('microbiology_method_id', $data['microbiology_method_id'])
            ->when($current, fn (Builder $q) => $q->whereKeyNot($current->id));
        $this->overlappingOptional($query, 'lab_sample_id', $data['lab_sample_id'] ?? null);
        $this->overlappingDates($query, $data);
        if ($query->exists()) $this->invalid('effective_from', 'An active organism/antibiotic/method/specimen configuration already covers this effective period. Standards and versions cannot be used to create competing active interpretations.');
    }

    private function dates(array $data): void
    {
        if (!empty($data['effective_to']) && (empty($data['effective_from']) || $data['effective_to'] < $data['effective_from'])) $this->invalid('effective_to', 'Effective end must be on or after the effective start date.');
    }

    private function overlappingOptional(Builder $query, string $field, mixed $value): void
    {
        if ($value !== null && $value !== '') $query->where(function (Builder $q) use ($field, $value) {
            $q->whereNull($field);
            if ($field === 'method') $q->orWhereRaw("TRIM(method) = ''")->orWhereRaw('LOWER(TRIM(method)) = ?', [mb_strtolower(trim($value))]);
            else $q->orWhere($field, $value);
        });
    }

    private function overlappingDates(Builder $query, array $data): void
    {
        if (!empty($data['effective_to'])) $query->where(fn (Builder $q) => $q->whereNull('effective_from')->orWhere('effective_from', '<=', $data['effective_to']));
        if (!empty($data['effective_from'])) $query->where(fn (Builder $q) => $q->whereNull('effective_to')->orWhere('effective_to', '>=', $data['effective_from']));
    }

    private function scaled(mixed $value): int
    {
        $negative = str_starts_with((string) $value, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim((string) $value, '-')), 2, '');
        return ((int) $whole * 1000000 + (int) str_pad($fraction, 6, '0')) * ($negative ? -1 : 1);
    }

    private function isDecimalField(string $field): bool
    {
        return in_array($field, ['lower_limit', 'upper_limit', 'susceptible_max', 'resistant_min', 'resistant_max', 'intermediate_min'], true);
    }

    private function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
