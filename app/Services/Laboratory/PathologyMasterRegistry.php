<?php

namespace App\Services\Laboratory;

use Illuminate\Validation\Rule;

class PathologyMasterRegistry
{
    public const MODULES = [
        'groups' => [
            'model' => 'App\\Models\\PathologyGroup',
            'table' => 'pathology_groups',
            'label' => 'Pathology Groups',
            'name' => 'group_name',
            'code' => 'group_code',
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'group_code', 'label' => 'Group Code', 'kind' => 'code', 'options' => 30, ),
                array ( 'name' => 'group_name', 'label' => 'Group Name', 'kind' => 'string', 'options' => 150, ),
                array ( 'name' => 'department_id', 'label' => 'Department', 'kind' => 'fk?', 'options' => 'departments', 'relation' => 'department', ),
                array ( 'name' => 'delay_alert_hours', 'label' => 'Delay Alert (hours)', 'kind' => 'decimal:8,2', 'options' => 0, ),
                array ( 'name' => 'separate_entry_required', 'label' => 'Separate Entry Required', 'kind' => 'bool', 'options' => false, ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'group_code', 1 => 'group_name', 2 => 'department_id', 3 => 'is_active', ),
        ],
        'samples' => [
            'model' => 'App\\Models\\LabSample',
            'table' => 'lab_samples',
            'label' => 'Sample Master',
            'name' => 'sample_name',
            'code' => 'sample_code',
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'sample_code', 'label' => 'Sample Code', 'kind' => 'code', 'options' => 30, ),
                array ( 'name' => 'sample_name', 'label' => 'Sample Name', 'kind' => 'string', 'options' => 150, ),
                array ( 'name' => 'description', 'label' => 'Description', 'kind' => 'text?', ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'sample_code', 1 => 'sample_name', 2 => 'is_active', ),
        ],
        'tests' => [
            'model' => 'App\\Models\\PathologyTest',
            'table' => 'pathology_tests',
            'label' => 'Pathology Test Master',
            'name' => 'test_name',
            'code' => 'service_code',
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'pathology_group_id', 'label' => 'Pathology Group', 'kind' => 'fk', 'options' => 'groups', 'relation' => 'pathologyGroup', ),
                array ( 'name' => 'lab_sample_id', 'label' => 'Sample Type', 'kind' => 'fk', 'options' => 'samples', 'relation' => 'labSample', ),
                array ( 'name' => 'test_name', 'label' => 'Test Name', 'kind' => 'string', 'options' => 200, ),
                array ( 'name' => 'service_code', 'label' => 'Service Code', 'kind' => 'code', 'options' => 50, ),
                array ( 'name' => 'sort_order', 'label' => 'Sort Order', 'kind' => 'uint', 'options' => 0, ),
                array ( 'name' => 'standard_price', 'label' => 'Standard Price (USD)', 'kind' => 'decimal:12,2', 'options' => 0, ),
                array ( 'name' => 'doctor_amount_percent', 'label' => 'Doctor Amount (%)', 'kind' => 'percent?', ),
                array ( 'name' => 'machine_code', 'label' => 'Machine Code', 'kind' => 'string?', 'options' => 50, ),
                array ( 'name' => 'requires_upload', 'label' => 'Requires Upload', 'kind' => 'bool', 'options' => false, ),
                array ( 'name' => 'requires_template', 'label' => 'Requires Template', 'kind' => 'bool', 'options' => false, ),
                array ( 'name' => 'culture_reporting', 'label' => 'Culture Reporting', 'kind' => 'bool', 'options' => false, ),
                array ( 'name' => 'separate_entry_required', 'label' => 'Separate Entry Required', 'kind' => 'bool', 'options' => false, ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'service_code', 1 => 'test_name', 2 => 'pathology_group_id', 3 => 'lab_sample_id', 4 => 'standard_price', 5 => 'culture_reporting', 6 => 'is_active', ),
        ],
        'parameters' => [
            'model' => 'App\\Models\\LabParameter',
            'table' => 'lab_parameters',
            'label' => 'Lab Parameter Master',
            'name' => 'parameter_name',
            'code' => 'parameter_code',
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'parameter_code', 'label' => 'Parameter Code', 'kind' => 'code', 'options' => 50, ),
                array ( 'name' => 'parameter_name', 'label' => 'Parameter Name', 'kind' => 'string', 'options' => 200, ),
                array ( 'name' => 'unit', 'label' => 'Unit', 'kind' => 'string?', 'options' => 50, ),
                array ( 'name' => 'result_type', 'label' => 'Result Type', 'kind' => 'enum', 'options' => array ( 0 => 'numeric', 1 => 'text', 2 => 'qualitative', 3 => 'boolean', ), ),
                array ( 'name' => 'decimal_places', 'label' => 'Decimal Places', 'kind' => 'small?', ),
                array ( 'name' => 'description', 'label' => 'Description', 'kind' => 'text?', ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'parameter_code', 1 => 'parameter_name', 2 => 'result_type', 3 => 'unit', 4 => 'is_active', ),
        ],
        'test-parameters' => [
            'model' => 'App\\Models\\PathologyTestParameter',
            'table' => 'pathology_test_parameters',
            'label' => 'Test-Parameter Mapping',
            'name' => NULL,
            'code' => NULL,
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'pathology_test_id', 'label' => 'Pathology Test', 'kind' => 'fk', 'options' => 'tests', 'relation' => 'pathologyTest', ),
                array ( 'name' => 'lab_parameter_id', 'label' => 'Laboratory Parameter', 'kind' => 'fk', 'options' => 'parameters', 'relation' => 'labParameter', ),
                array ( 'name' => 'sort_order', 'label' => 'Sort Order', 'kind' => 'uint', 'options' => 0, ),
                array ( 'name' => 'is_required', 'label' => 'Required', 'kind' => 'bool', 'options' => true, ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'pathology_test_id', 1 => 'lab_parameter_id', 2 => 'sort_order', 3 => 'is_required', 4 => 'is_active', ),
        ],
        'reference-ranges' => [
            'model' => 'App\\Models\\LabReferenceRange',
            'table' => 'lab_reference_ranges',
            'label' => 'Lab Reference Ranges',
            'name' => NULL,
            'code' => NULL,
            'sensitive' => true,
            'fields' => [
                array ( 'name' => 'lab_parameter_id', 'label' => 'Laboratory Parameter', 'kind' => 'fk', 'options' => 'parameters', 'relation' => 'labParameter', ),
                array ( 'name' => 'pathology_test_id', 'label' => 'Pathology Test', 'kind' => 'fk?', 'options' => 'tests', 'relation' => 'pathologyTest', ),
                array ( 'name' => 'lab_sample_id', 'label' => 'Sample Type', 'kind' => 'fk?', 'options' => 'samples', 'relation' => 'labSample', ),
                array ( 'name' => 'sex', 'label' => 'Sex', 'kind' => 'enum', 'options' => array ( 0 => 'all', 1 => 'male', 2 => 'female', ), ),
                array ( 'name' => 'age_min_days', 'label' => 'Minimum Age (days)', 'kind' => 'uint?', ),
                array ( 'name' => 'age_max_days', 'label' => 'Maximum Age (days)', 'kind' => 'uint?', ),
                array ( 'name' => 'lower_limit', 'label' => 'Lower Limit', 'kind' => 'signed?', ),
                array ( 'name' => 'upper_limit', 'label' => 'Upper Limit', 'kind' => 'signed?', ),
                array ( 'name' => 'reference_text', 'label' => 'Reference Text', 'kind' => 'text?', ),
                array ( 'name' => 'unit', 'label' => 'Unit', 'kind' => 'string', 'options' => 50, ),
                array ( 'name' => 'method', 'label' => 'Method', 'kind' => 'string?', 'options' => 100, ),
                array ( 'name' => 'effective_from', 'label' => 'Effective From', 'kind' => 'date', ),
                array ( 'name' => 'effective_to', 'label' => 'Effective To', 'kind' => 'date?', ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => false, ),
            ],
            'columns' => array ( 0 => 'lab_parameter_id', 1 => 'pathology_test_id', 2 => 'lab_sample_id', 3 => 'sex', 4 => 'age_min_days', 5 => 'age_max_days', 6 => 'lower_limit', 7 => 'upper_limit', 8 => 'reference_text', 9 => 'unit', 10 => 'method', 11 => 'effective_from', 12 => 'effective_to', 13 => 'is_active', ),
        ],
        'organisms' => [
            'model' => 'App\\Models\\MicrobiologyOrganism',
            'table' => 'microbiology_organisms',
            'label' => 'Microbiology Organisms',
            'name' => 'organism_name',
            'code' => 'organism_code',
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'organism_name', 'label' => 'Organism Name', 'kind' => 'string', 'options' => 200, ),
                array ( 'name' => 'organism_code', 'label' => 'Organism Code', 'kind' => 'code', 'options' => 50, ),
                array ( 'name' => 'description', 'label' => 'Description', 'kind' => 'text?', ),
                array ( 'name' => 'sort_order', 'label' => 'Sort Order', 'kind' => 'uint', 'options' => 0, ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'organism_code', 1 => 'organism_name', 2 => 'is_active', ),
        ],
        'antibiotics' => [
            'model' => 'App\\Models\\MicrobiologyAntibiotic',
            'table' => 'microbiology_antibiotics',
            'label' => 'Microbiology Antibiotics',
            'name' => 'antibiotic_name',
            'code' => 'antibiotic_code',
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'antibiotic_code', 'label' => 'Antibiotic Code', 'kind' => 'code', 'options' => 50, ),
                array ( 'name' => 'antibiotic_name', 'label' => 'Antibiotic Name', 'kind' => 'string', 'options' => 200, ),
                array ( 'name' => 'description', 'label' => 'Description', 'kind' => 'text?', ),
                array ( 'name' => 'sort_order', 'label' => 'Sort Order', 'kind' => 'uint', 'options' => 0, ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'antibiotic_code', 1 => 'antibiotic_name', 2 => 'is_active', ),
        ],
        'methods' => [
            'model' => 'App\\Models\\MicrobiologyMethod',
            'table' => 'microbiology_methods',
            'label' => 'Microbiology Methods',
            'name' => 'method_name',
            'code' => 'method_code',
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'method_code', 'label' => 'Method Code', 'kind' => 'code', 'options' => 50, ),
                array ( 'name' => 'method_name', 'label' => 'Method Name', 'kind' => 'string', 'options' => 150, ),
                array ( 'name' => 'unit', 'label' => 'Measurement Unit', 'kind' => 'string?', 'options' => 50, ),
                array ( 'name' => 'description', 'label' => 'Description', 'kind' => 'text?', ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'method_code', 1 => 'method_name', 2 => 'unit', 3 => 'is_active', ),
        ],
        'antibiotic-mappings' => [
            'model' => 'App\\Models\\MicrobiologyAntibioticMapping',
            'table' => 'microbiology_antibiotic_mappings',
            'label' => 'Antibiotic Susceptibility Mapping',
            'name' => NULL,
            'code' => NULL,
            'sensitive' => true,
            'fields' => [
                array ( 'name' => 'microbiology_organism_id', 'label' => 'Organism', 'kind' => 'fk', 'options' => 'organisms', 'relation' => 'microbiologyOrganism', ),
                array ( 'name' => 'microbiology_antibiotic_id', 'label' => 'Antibiotic', 'kind' => 'fk', 'options' => 'antibiotics', 'relation' => 'microbiologyAntibiotic', ),
                array ( 'name' => 'microbiology_method_id', 'label' => 'Testing Method', 'kind' => 'fk', 'options' => 'methods', 'relation' => 'microbiologyMethod', ),
                array ( 'name' => 'lab_sample_id', 'label' => 'Sample Type', 'kind' => 'fk?', 'options' => 'samples', 'relation' => 'labSample', ),
                array ( 'name' => 'unit', 'label' => 'Measurement Unit', 'kind' => 'string', 'options' => 50, ),
                array ( 'name' => 'susceptible_max', 'label' => 'Susceptible Maximum', 'kind' => 'threshold?', ),
                array ( 'name' => 'resistant_min', 'label' => 'Resistant Minimum', 'kind' => 'threshold?', ),
                array ( 'name' => 'resistant_max', 'label' => 'Resistant Maximum', 'kind' => 'threshold?', ),
                array ( 'name' => 'intermediate_min', 'label' => 'Intermediate Minimum', 'kind' => 'threshold?', ),
                array ( 'name' => 'interpretation_standard', 'label' => 'Interpretation Standard', 'kind' => 'string?', 'options' => 50, ),
                array ( 'name' => 'standard_version', 'label' => 'Standard Version', 'kind' => 'string?', 'options' => 50, ),
                array ( 'name' => 'effective_from', 'label' => 'Effective From', 'kind' => 'date?', ),
                array ( 'name' => 'effective_to', 'label' => 'Effective To', 'kind' => 'date?', ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => false, ),
            ],
            'columns' => array ( 0 => 'microbiology_organism_id', 1 => 'microbiology_antibiotic_id', 2 => 'microbiology_method_id', 3 => 'lab_sample_id', 4 => 'unit', 5 => 'susceptible_max', 6 => 'intermediate_min', 7 => 'resistant_min', 8 => 'resistant_max', 9 => 'interpretation_standard', 10 => 'standard_version', 11 => 'effective_from', 12 => 'effective_to', 13 => 'is_active', ),
        ],
        'group-series' => [
            'model' => 'App\\Models\\PathologyGroupSeries',
            'table' => 'pathology_group_series',
            'label' => 'Pathology Group Series',
            'name' => NULL,
            'code' => NULL,
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'pathology_group_id', 'label' => 'Pathology Group', 'kind' => 'fk', 'options' => 'groups', 'relation' => 'pathologyGroup', ),
                array ( 'name' => 'prefix_suffix', 'label' => 'Position', 'kind' => 'enum', 'options' => array ( 0 => 'prefix', 1 => 'suffix', ), ),
                array ( 'name' => 'series_value', 'label' => 'Series Value', 'kind' => 'string', 'options' => 30, ),
                array ( 'name' => 'reset_basis', 'label' => 'Reset Basis', 'kind' => 'enum', 'options' => array ( 0 => 'never', 1 => 'yearly', 2 => 'monthly', 3 => 'daily', ), ),
                array ( 'name' => 'initial_number', 'label' => 'Initial Number', 'kind' => 'biguint', 'options' => 1, ),
                array ( 'name' => 'effective_from', 'label' => 'Effective From', 'kind' => 'date', ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'pathology_group_id', 1 => 'prefix_suffix', 2 => 'series_value', 3 => 'reset_basis', 4 => 'initial_number', 5 => 'effective_from', 6 => 'is_active', ),
        ],
        'external-laboratories' => [
            'model' => 'App\\Models\\ExternalLaboratory',
            'table' => 'external_laboratories',
            'label' => 'External Laboratories',
            'name' => 'laboratory_name',
            'code' => NULL,
            'sensitive' => false,
            'fields' => [
                array ( 'name' => 'laboratory_name', 'label' => 'Laboratory Name', 'kind' => 'string', 'options' => 200, ),
                array ( 'name' => 'email', 'label' => 'Email', 'kind' => 'email?', 'options' => 150, ),
                array ( 'name' => 'phone', 'label' => 'Phone', 'kind' => 'string?', 'options' => 50, ),
                array ( 'name' => 'address', 'label' => 'Address', 'kind' => 'text?', ),
                array ( 'name' => 'is_active', 'label' => 'Status', 'kind' => 'bool', 'options' => true, ),
            ],
            'columns' => array ( 0 => 'laboratory_name', 1 => 'email', 2 => 'phone', 3 => 'is_active', ),
        ],
    ];

    public function get(string $module): array
    {
        abort_unless(isset(self::MODULES[$module]), 404);
        $definition = self::MODULES[$module];
        if ($module === 'reference-ranges') $definition['columns'] = ['lab_parameter_id', 'pathology_test_id', 'lab_sample_id', 'sex', 'age_range', 'reference_interval', 'unit', 'method', 'effective_period', 'is_active'];
        if ($module === 'antibiotic-mappings') $definition['columns'] = ['microbiology_organism_id', 'microbiology_antibiotic_id', 'microbiology_method_id', 'lab_sample_id', 'unit', 'susceptible_max', 'intermediate_min', 'resistant_range', 'standard_label', 'effective_period', 'is_active'];
        if ($module === 'group-series') $definition['columns'][] = 'format_preview';
        return $definition;
    }

    public function relationTarget(string $module): array
    {
        if ($module === 'departments') return ['model' => \App\Models\Department::class, 'name' => 'name', 'code' => 'code', 'table' => 'departments'];
        $definition = $this->get($module);
        abort_unless($definition['name'] !== null, 404);
        return $definition;
    }

    public function rules(string $module, ?int $id = null): array
    {
        $definition = $this->get($module);
        $rules = [];
        foreach ($definition['fields'] as $field) {
            $kind = rtrim($field['kind'], '?');
            $optional = str_ends_with($field['kind'], '?');
            $rule = [$optional ? 'nullable' : 'required'];
            switch ($kind) {
                case 'code':
                    $rule = [...$rule, 'string', 'max:'.$field['options'], Rule::unique($definition['table'], $field['name'])->ignore($id)]; break;
                case 'string': case 'email':
                    $rule = [...$rule, $kind === 'email' ? 'email:rfc' : 'string', 'max:'.$field['options']]; break;
                case 'text': $rule = [...$rule, 'string', 'max:5000']; break;
                case 'bool': $rule[] = 'boolean'; break;
                case 'uint': $rule = [...$rule, 'integer', 'min:0', 'max:4294967295']; break;
                case 'small': $rule = [...$rule, 'integer', 'min:0', 'max:6']; break;
                case 'biguint': $rule = [...$rule, 'regex:/^(0|[1-9]\\d{0,19})$/D']; break;
                case 'fk': $rule = [...$rule, 'integer', 'exists:'.$this->relationTarget($field['options'])['table'].',id']; break;
                case 'date': $rule[] = 'date_format:Y-m-d'; break;
                case 'enum': $rule[] = Rule::in($field['options']); break;
                case 'percent': $rule = [...$rule, 'numeric', 'between:0,100', 'regex:/^\\d{1,3}(\\.\\d{1,2})?$/D']; break;
                case 'signed': $rule[] = 'regex:/^-?\\d{1,10}(\\.\\d{1,6})?$/D'; break;
                case 'threshold': $rule[] = 'regex:/^\\d{1,10}(\\.\\d{1,6})?$/D'; break;
                default:
                    if (str_starts_with($kind, 'decimal:')) {
                        [$precision, $scale] = explode(',', substr($kind, 8));
                        $digits = (int) $precision - (int) $scale;
                        $rule[] = 'regex:/^\\d{1,'.$digits.'}(\\.\\d{1,'.$scale.'})?$/D';
                    }
            }
            $rules[$field['name']] = $rule;
        }
        if ($module === 'external-laboratories') $rules['laboratory_name'][] = Rule::unique('external_laboratories', 'laboratory_name')->ignore($id);
        return $rules;
    }
}

