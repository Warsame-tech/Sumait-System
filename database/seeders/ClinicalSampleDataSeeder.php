<?php

namespace Database\Seeders;

use App\Models\ClinicalTerm;
use App\Services\RadiologyTemplateHtml;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * OPTIONAL demo data for learning and testing: symptoms, examinations, ICD-10 diagnoses,
 * laboratory groups/samples/tests/parameters and imaging groups/templates/tests.
 * Prices are SAMPLE values: review them before real use. The only reference ranges added are the CBC ones
 * from the hospital's CBC-DIFF analyzer report (CbcDifferentialSeeder). Idempotent: existing codes/names are skipped.
 *
 *   php artisan db:seed --class=ClinicalSampleDataSeeder --force
 */
class ClinicalSampleDataSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        $stamp = ['created_at' => $now, 'updated_at' => $now];
        $count = [];
        $put = function (string $table, array $match, array $values) use ($stamp, &$count) {
            if (DB::table($table)->where($match)->exists()) return DB::table($table)->where($match)->value('id');
            $count[$table] = ($count[$table] ?? 0) + 1;
            $row = $match + $values + $stamp;
            if (Illuminate\Support\Facades\Schema::hasColumn($table, 'created_by')) $row += ['created_by' => 1, 'updated_by' => 1];
            return DB::table($table)->insertGetId($row);
        };

        DB::transaction(function () use ($put, &$count) {
            // ---- Symptom / Physical Examination / Diagnosis masters (clinical_terms)
            $symptoms = ['General' => ['Fever', 'Fatigue', 'Loss of appetite', 'Weight loss', 'Dizziness'],
                'Respiratory' => ['Cough', 'Shortness of breath', 'Sore throat', 'Runny nose'],
                'Gastrointestinal' => ['Abdominal pain', 'Diarrhoea', 'Vomiting', 'Nausea'],
                'Neurological' => ['Headache'], 'Cardiovascular' => ['Chest pain', 'Palpitations'],
                'Urinary' => ['Burning urination', 'Frequent urination'], 'Musculoskeletal' => ['Joint pain', 'Back pain'],
                'Skin' => ['Skin rash', 'Itching']];
            $exams = ['General' => ['General appearance', 'Pallor', 'Jaundice', 'Dehydration', 'Lymph nodes', 'Oedema'],
                'Cardiovascular' => ['Heart sounds', 'Peripheral pulses'], 'Respiratory' => ['Chest auscultation', 'Breathing pattern'],
                'Abdomen' => ['Abdominal tenderness', 'Liver size', 'Spleen size', 'Bowel sounds'],
                'Neurological' => ['Level of consciousness', 'Neck stiffness'], 'ENT' => ['Throat examination', 'Ear examination']];
            foreach (['symptom' => $symptoms, 'physical_examination' => $exams] as $kind => $groups) {
                $order = 0;
                foreach ($groups as $category => $names) foreach ($names as $name) {
                    $order += 10;
                    if (ClinicalTerm::where('kind', $kind)->where('name_key', ClinicalTerm::normalize($name))->exists()) continue;
                    ClinicalTerm::create(['kind' => $kind, 'name' => $name, 'name_key' => ClinicalTerm::normalize($name), 'category' => $category,
                        'sort_order' => $order, 'is_active' => true, 'created_by' => 1, 'updated_by' => 1]);
                    $count['clinical_terms:'.$kind] = ($count['clinical_terms:'.$kind] ?? 0) + 1;
                }
            }
            // Diagnoses: ICD-10 codes (same identity rule as ClinicalMasterController).
            $diagnoses = [['B54', 'Malaria, unspecified', 'Infectious'], ['A01.0', 'Typhoid fever', 'Infectious'],
                ['A09', 'Infectious gastroenteritis and colitis, unspecified', 'Infectious'], ['J06.9', 'Acute upper respiratory infection, unspecified', 'Respiratory'],
                ['J18.9', 'Pneumonia, unspecified organism', 'Respiratory'], ['J45.9', 'Asthma, unspecified', 'Respiratory'],
                ['I10', 'Essential (primary) hypertension', 'Cardiovascular'], ['E11.9', 'Type 2 diabetes mellitus without complications', 'Endocrine'],
                ['D64.9', 'Anaemia, unspecified', 'Blood'], ['K29.7', 'Gastritis, unspecified', 'Digestive'],
                ['N39.0', 'Urinary tract infection, site not specified', 'Urinary'], ['N76.0', 'Acute vaginitis', 'Gynaecology'],
                ['M54.5', 'Low back pain', 'Musculoskeletal'], ['L30.9', 'Dermatitis, unspecified', 'Skin'], ['R50.9', 'Fever, unspecified', 'Symptoms']];
            foreach ($diagnoses as $i => [$code, $name, $category]) {
                $identity = hash('sha256', json_encode([ClinicalTerm::normalize($code), 'icd-10', '2019']));
                if (ClinicalTerm::where('kind', 'diagnosis')->where('code_identity', $identity)->exists()) continue;
                ClinicalTerm::create(['kind' => 'diagnosis', 'name' => $name, 'code' => $code, 'name_key' => 'diagnosis:'.$identity, 'code_identity' => $identity,
                    'classification' => 'ICD-10', 'version' => '2019', 'category' => $category, 'sort_order' => ($i + 1) * 10, 'is_active' => true,
                    'created_by' => 1, 'updated_by' => 1]);
                $count['clinical_terms:diagnosis'] = ($count['clinical_terms:diagnosis'] ?? 0) + 1;
            }

            // ---- Inpatient service masters requested from Nursing → Service Requests (SAMPLE prices, USD)
            $services = [
                'procedure' => [['BP-001', 'Wound dressing (simple)', 'Nursing', 5], ['BP-002', 'Wound dressing (complex)', 'Nursing', 10], ['BP-003', 'Suturing of minor wound', 'Minor procedure', 15],
                    ['BP-004', 'IV cannula insertion', 'Nursing', 3], ['BP-005', 'Urinary catheterization', 'Nursing', 8], ['BP-006', 'Nasogastric tube insertion', 'Nursing', 8],
                    ['BP-007', 'Nebulization', 'Respiratory', 4], ['BP-008', 'Oxygen therapy (per day)', 'Respiratory', 15], ['BP-009', 'Blood transfusion administration', 'Nursing', 20],
                    ['BP-010', 'Incision and drainage of abscess', 'Minor procedure', 25], ['BP-011', 'Removal of sutures', 'Nursing', 5], ['BP-012', 'Enema', 'Nursing', 6]],
                'ot_procedure' => [['OT-001', 'Appendectomy', 'General Surgery', 350], ['OT-002', 'Inguinal hernia repair', 'General Surgery', 300], ['OT-003', 'Caesarean section', 'Obstetrics', 400],
                    ['OT-004', 'Dilation and curettage (D&C)', 'Gynaecology', 150], ['OT-005', 'Laparotomy', 'General Surgery', 500], ['OT-006', 'Circumcision', 'General Surgery', 80],
                    ['OT-007', 'Open fracture reduction and fixation', 'Orthopaedics', 600], ['OT-008', 'Cholecystectomy', 'General Surgery', 550]],
                'ipd_package' => [['PKG-001', 'Normal delivery package (2 days)', 'Obstetrics', 120], ['PKG-002', 'Caesarean section package (4 days)', 'Obstetrics', 650],
                    ['PKG-003', 'Appendectomy package (3 days)', 'General Surgery', 500], ['PKG-004', 'Hernia repair package (2 days)', 'General Surgery', 420],
                    ['PKG-005', 'Malaria admission package (3 days)', 'Medicine', 90]],
                'other_charge' => [['OC-001', 'Admission / registration fee', 'Administration', 5], ['OC-002', 'Ambulance service (within city)', 'Transport', 20],
                    ['OC-003', 'Medical certificate', 'Administration', 5], ['OC-004', 'Patient attendant bed (per night)', 'Accommodation', 5],
                    ['OC-005', 'Meals (per day)', 'Accommodation', 6], ['OC-006', 'Medical report copy', 'Administration', 3]],
                'doctor_visit' => [['DV-001', 'Ward round visit (general doctor)', 'General', 10], ['DV-002', 'Specialist visit', 'Specialist', 25],
                    ['DV-003', 'Emergency night call visit', 'Emergency', 30], ['DV-004', 'Cross-consultation (other department)', 'Specialist', 20]],
            ];
            foreach ($services as $kind => $rows) {
                foreach ($rows as $i => [$code, $name, $category, $price]) {
                    if (ClinicalTerm::where('kind', $kind)->where('name_key', ClinicalTerm::normalize($name))->exists()) continue;
                    ClinicalTerm::create(['kind' => $kind, 'name' => $name, 'code' => $code, 'name_key' => ClinicalTerm::normalize($name), 'category' => $category,
                        'price' => $price, 'sort_order' => ($i + 1) * 10, 'is_active' => true, 'created_by' => 1]);
                    $count['clinical_terms:'.$kind] = ($count['clinical_terms:'.$kind] ?? 0) + 1;
                }
            }

            // ---- Laboratory: groups, samples, tests (sample prices), result parameters
            $lab = DB::table('departments')->where('name', 'like', '%Lab%')->value('id');
            $groups = [];
            foreach ([['HAEM', 'Haematology'], ['BIOC', 'Biochemistry'], ['MICRO', 'Microbiology'], ['SERO', 'Serology'], ['PARA', 'Parasitology']] as [$code, $name])
                $groups[$code] = $put('pathology_groups', ['group_code' => $code], ['group_name' => $name, 'department_id' => $lab, 'delay_alert_hours' => 24, 'separate_entry_required' => false, 'is_active' => true]);
            $samples = [];
            foreach ([['BLD', 'Whole Blood (EDTA)', 'Purple-top EDTA tube'], ['SER', 'Serum', 'Red/yellow-top tube'], ['URN', 'Urine', 'Clean-catch midstream urine'],
                ['STL', 'Stool', 'Fresh stool in a clean container'], ['SPT', 'Sputum', 'Early-morning sputum']] as [$code, $name, $desc])
                $samples[$code] = $put('lab_samples', ['sample_code' => $code], ['sample_name' => $name, 'description' => $desc, 'is_active' => true]);
            $tests = [];
            foreach ([['CBC', 'Complete Blood Count (CBC)', 'HAEM', 'BLD', 5], ['ESR', 'Erythrocyte Sedimentation Rate (ESR)', 'HAEM', 'BLD', 3],
                ['BGRP', 'Blood Group & Rh', 'HAEM', 'BLD', 3], ['RBS', 'Random Blood Sugar', 'BIOC', 'SER', 2], ['HBA1C', 'HbA1c', 'BIOC', 'BLD', 10],
                ['LFT', 'Liver Function Test', 'BIOC', 'SER', 12], ['RFT', 'Renal Function Test', 'BIOC', 'SER', 12], ['LIPID', 'Lipid Profile', 'BIOC', 'SER', 12],
                ['WIDAL', 'Widal Test', 'SERO', 'SER', 4], ['HBSAG', 'Hepatitis B Surface Antigen', 'SERO', 'SER', 5], ['HIV', 'HIV Screening', 'SERO', 'SER', 5],
                ['HPYL', 'H. pylori Stool Antigen', 'SERO', 'STL', 6], ['MAL', 'Malaria Blood Film', 'PARA', 'BLD', 3], ['STOOL', 'Stool Examination', 'PARA', 'STL', 3],
                ['URINE', 'Urinalysis', 'MICRO', 'URN', 3], ['UCULT', 'Urine Culture & Sensitivity', 'MICRO', 'URN', 10], ['AFB', 'Sputum AFB', 'MICRO', 'SPT', 4]]
                as $i => [$code, $name, $group, $sample, $price])
                $tests[$code] = $put('pathology_tests', ['service_code' => 'LAB-'.$code], ['test_name' => $name, 'pathology_group_id' => $groups[$group],
                    'lab_sample_id' => $samples[$sample], 'standard_price' => $price, 'sort_order' => ($i + 1) * 10, 'culture_reporting' => $code === 'UCULT', 'is_active' => true]);
            $params = [];
            foreach ([['HB', 'Haemoglobin', 'g/dL', 'numeric', 1], ['WBC', 'White Blood Cells', '10^9/L', 'numeric', 1], ['RBC', 'Red Blood Cells', '10^12/L', 'numeric', 2],
                ['PLT', 'Platelets', '10^9/L', 'numeric', 0], ['HCT', 'Haematocrit', '%', 'numeric', 1], ['GLU', 'Glucose', 'mg/dL', 'numeric', 0],
                ['MPS', 'Malaria Parasites', null, 'qualitative', null], ['ESRV', 'ESR', 'mm/hr', 'numeric', 0]] as [$code, $name, $unit, $type, $dp])
                $params[$code] = $put('lab_parameters', ['parameter_code' => $code], ['parameter_name' => $name, 'unit' => $unit, 'result_type' => $type, 'decimal_places' => $dp, 'is_active' => true]);
            // CBC parameters and ranges come from CbcDifferentialSeeder (run below).
            foreach (['RBS' => ['GLU'], 'MAL' => ['MPS'], 'ESR' => ['ESRV']] as $test => $list)
                foreach ($list as $i => $p) $put('pathology_test_parameters', ['pathology_test_id' => $tests[$test], 'lab_parameter_id' => $params[$p]], ['sort_order' => ($i + 1) * 10, 'is_required' => true, 'is_active' => true]);

            // ---- Imaging: groups, report templates, tests (sample prices)
            $dg = [];
            foreach ([['XRAY', 'X-Ray'], ['USG', 'Ultrasound'], ['CT', 'CT Scan'], ['ECG', 'ECG']] as [$code, $name])
                $dg[$code] = $put('diagnostic_groups', ['group_code' => $code], ['group_name' => $name, 'is_active' => true]);
            $html = app(RadiologyTemplateHtml::class);
            $tpl = [];
            foreach ([['TPL-CXR', 'Chest X-Ray Report', 'XR', '<p><strong>Technique:</strong> PA view.</p><p><strong>Lungs:</strong> </p><p><strong>Heart:</strong> </p><p><strong>Bones and soft tissues:</strong> </p><p><strong>Impression:</strong> </p>'],
                ['TPL-USG-ABD', 'Abdominal Ultrasound Report', 'US', '<p><strong>Liver:</strong> </p><p><strong>Gallbladder:</strong> </p><p><strong>Kidneys:</strong> </p><p><strong>Spleen:</strong> </p><p><strong>Urinary bladder:</strong> </p><p><strong>Impression:</strong> </p>'],
                ['TPL-USG-OBS', 'Obstetric Ultrasound Report', 'US', '<p><strong>Number of fetuses:</strong> </p><p><strong>Fetal heart activity:</strong> </p><p><strong>Gestational age:</strong> </p><p><strong>Placenta:</strong> </p><p><strong>Amniotic fluid:</strong> </p><p><strong>Impression:</strong> </p>'],
                ['TPL-ECG', 'ECG Report', 'ECG', '<p><strong>Rhythm:</strong> </p><p><strong>Rate:</strong> </p><p><strong>Axis:</strong> </p><p><strong>Intervals:</strong> </p><p><strong>Impression:</strong> </p>']] as [$code, $name, $modality, $content]) {
                $clean = $html->sanitize($content);
                if (!$html->meaningful($clean)) throw new RuntimeException("Template $code rejected by sanitizer");
                $tpl[$code] = $put('diagnostic_templates', ['template_code' => $code], ['template_name' => $name, 'modality' => $modality, 'template_content' => $clean, 'is_active' => true]);
            }
            foreach ([['XR-CHEST', 'Chest X-Ray (PA)', 'XRAY', 'TPL-CXR', 15, 'all'], ['XR-LSPINE', 'Lumbar Spine X-Ray', 'XRAY', null, 20, 'all'],
                ['XR-HAND', 'Hand X-Ray', 'XRAY', null, 12, 'all'], ['USG-ABD', 'Abdominal Ultrasound', 'USG', 'TPL-USG-ABD', 20, 'all'],
                ['USG-PELV', 'Pelvic Ultrasound', 'USG', null, 20, 'female'], ['USG-OBS', 'Obstetric Ultrasound', 'USG', 'TPL-USG-OBS', 25, 'female'],
                ['CT-HEAD', 'CT Head (Brain)', 'CT', null, 80, 'all'], ['ECG-12', '12-Lead ECG', 'ECG', 'TPL-ECG', 10, 'all']]
                as $i => [$code, $name, $group, $template, $price, $gender])
                $put('diagnostic_tests', ['service_code' => $code], ['test_name' => $name, 'diagnostic_group_id' => $dg[$group], 'diagnostic_template_id' => $template ? $tpl[$template] : null,
                    'sort_order' => ($i + 1) * 10, 'standard_price' => $price, 'is_supplementary' => false, 'doctor_required' => true, 'doctor_amount' => 0,
                    'doctor_amount_percent' => 0, 'gender' => $gender, 'is_confidential' => false, 'is_active' => true]);
        });
        CbcDifferentialSeeder::apply();

        ksort($count);
        foreach ($count as $table => $n) $this->command?->info(str_pad($table, 34).$n);
    }
}
