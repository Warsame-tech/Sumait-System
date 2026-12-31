<?php

namespace Database\Seeders;

use App\Models\{ClinicalOrder, Consultation, DiagnosticTest, Doctor, User};
use App\Services\Clinical\ClinicalWorkspace;
use App\Services\ConsultationEligibilityService;
use App\Services\Radiology\RadiologyWorkflow;
use App\Services\RadiologyTemplateHtml;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * OPTIONAL demo data for the Radiology menu (remove before go-live):
 * - imaging report templates and two more imaging tests (SAMPLE prices);
 * - 7 SAMPLE patients, each with a paid consultation (posted to accounting like a real one)
 *   and radiology requests the doctor signed, left at different stages:
 *   Initial (Confirm Request), Pending (Report Entry), Result Entered (Approve Report), Approved (Print).
 * Radiology charges are billed later in OPD Billing, which posts them to accounting.
 * Idempotent: a sample patient that already exists is skipped.
 *
 *   php artisan db:seed --class=RadiologySampleDataSeeder --force
 */
class RadiologySampleDataSeeder extends Seeder
{
    /** [first, middle, last, gender, birth date, [test code => stage], emergency, complaint] — fictitious people. */
    private const PATIENTS = [
        ['Hodan', 'Yusuf', 'Warsame', 'female', '1991-03-14', ['USG-ABD' => 'initial'], false, 'Upper abdominal pain for 2 weeks'],
        ['Sahra', 'Abdullahi', 'Nur', 'female', '1987-07-02', ['USG-PELV-TVS' => 'initial'], true, 'Severe lower abdominal pain and bleeding'],
        ['Mohamed', 'Hassan', 'Farah', 'male', '1979-11-20', ['XR-CHEST' => 'initial'], false, 'Cough for 3 weeks'],
        ['Amina', 'Osman', 'Ali', 'female', '1994-01-09', ['USG-PELV' => 'confirmed'], false, 'Irregular menstruation'],
        ['Abdirahman', 'Said', 'Jama', 'male', '1983-05-27', ['XR-LSPINE' => 'confirmed'], false, 'Low back pain after lifting'],
        ['Faadumo', 'Ismail', 'Hirsi', 'female', '1996-09-15', ['USG-OBS' => 'resulted'], false, 'Pregnancy follow-up'],
        ['Yusuf', 'Ahmed', 'Guled', 'male', '1975-12-03', ['CT-HEAD' => 'approved', 'CT-THORAX' => 'resulted'], true, 'Head injury after a road accident'],
    ];

    /** Sample reports for the tests that reach Result Entered or Approved. */
    private const REPORTS = [
        'USG-OBS' => '<p><strong>Number of fetuses:</strong> Single</p><p><strong>Fetal heart activity:</strong> Present, regular (146 bpm)</p><p><strong>Gestational age:</strong> 24 weeks 3 days by biometry</p><p><strong>Placenta:</strong> Posterior, not low lying</p><p><strong>Amniotic fluid:</strong> Adequate</p><p><strong>Impression:</strong> Single live intrauterine pregnancy of about 24 weeks. No abnormality seen.</p>',
        'CT-HEAD' => '<p><strong>Technique:</strong> Non-contrast axial CT of the brain.</p><p><strong>Findings:</strong> No intracranial haemorrhage. No mass effect or midline shift. Ventricles and sulci are normal for age. No skull fracture.</p><p><strong>Impression:</strong> Normal CT brain.</p>',
        'CT-THORAX' => '<p><strong>Technique:</strong> Axial CT of the chest.</p><p><strong>Lungs:</strong> Clear. No pneumothorax.</p><p><strong>Mediastinum:</strong> Normal.</p><p><strong>Bones:</strong> Undisplaced fracture of the right 6th rib.</p><p><strong>Impression:</strong> Right 6th rib fracture. No lung injury.</p>',
    ];

    public function run(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $doctorUser = User::where('username', 'doctor.demo')->firstOrFail();
        $radiology = User::where('username', 'radiology')->firstOrFail();
        $doctor = Doctor::where('employee_id', $doctorUser->employee_id)->where('is_active', true)->firstOrFail();
        $this->masters();

        $made = 0;
        DB::transaction(function () use ($admin, $doctorUser, $radiology, $doctor, &$made) {
            foreach (self::PATIENTS as $i => [$first, $middle, $last, $gender, $dob, $tests, $emergency, $complaint]) {
                if (DB::table('patients')->where(['first_name' => $first, 'middle_name' => $middle, 'last_name' => $last])->exists()) continue;
                $patientId = DB::table('patients')->insertGetId(['uhid' => $this->nextUhid(), 'first_name' => $first, 'middle_name' => $middle, 'last_name' => $last,
                    'gender' => $gender, 'date_of_birth' => $dob, 'mobile_number' => '+252 61 000 00'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT),
                    'address' => 'Mogadishu (SAMPLE)', 'nationality' => 'Somali', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

                // A paid consultation, registered as reception would (posts the consultation journal).
                $fee = number_format((float) $doctor->consultation_fee, 2, '.', '');
                $visit = app(ConsultationEligibilityService::class)->save(['patient_id' => $patientId, 'doctor_id' => $doctor->id,
                    'consultation_date' => now(config('app.timezone'))->subMinutes(10 * (count(self::PATIENTS) - $i))->format('Y-m-d\TH:i'),
                    'visit_type' => 'new', 'discount_amount' => '0.00', 'payment_mode' => (float) $fee > 0 ? 'receipt' : 'due', 'paid_amount' => $fee], $admin);

                // The doctor signs the consultation with the radiology requests.
                $ids = collect($tests)->keys()->map(fn ($code) => DiagnosticTest::where('service_code', $code)->value('id') ?? throw new RuntimeException("Imaging test $code missing"));
                app(ClinicalWorkspace::class)->save($doctorUser, Consultation::findOrFail($visit->id), ['version' => 0, 'document' => [
                    'chief_complaint' => $complaint.' (SAMPLE)', 'priority' => $emergency ? 'emergency' : 'routine',
                    'symptom' => [], 'diagnosis' => [], 'laboratory' => [], 'procedure' => [], 'prescription' => [],
                    'radiology' => $ids->map(fn ($id) => ['id' => $id])->values()->all()]], 'finalize');

                // Radiology moves each request to its sample stage.
                $orders = ClinicalOrder::where('consultation_id', $visit->id)->where('kind', 'radiology')->get()->keyBy(fn ($o) => $o->details['code'] ?? '');
                $workflow = app(RadiologyWorkflow::class);
                foreach ($tests as $code => $stage) {
                    $order = $orders[$code] ?? throw new RuntimeException("Order for $code was not created");
                    if ($stage === 'initial') continue;
                    $workflow->confirm($radiology, [$order->id]);
                    if ($stage === 'confirmed') continue;
                    $workflow->saveReport($radiology, $order, self::REPORTS[$code]);
                    if ($stage === 'approved') $workflow->approve($radiology, [$order->id]);
                }
                $made++;
            }
        });
        $this->command?->info("Radiology sample data: $made patient(s) added.");
    }

    /** Report templates for every sample imaging test, and two more tests. */
    private function masters(): void
    {
        $html = app(RadiologyTemplateHtml::class);
        $now = now();
        $templates = [
            ['TPL-XR-LSPINE', 'Lumbar Spine X-Ray Report', 'XR', '<p><strong>Technique:</strong> AP and lateral views.</p><p><strong>Alignment:</strong> </p><p><strong>Vertebral bodies:</strong> </p><p><strong>Disc spaces:</strong> </p><p><strong>Impression:</strong> </p>'],
            ['TPL-USG-PELV', 'Pelvic Ultrasound Report', 'US', '<p><strong>Uterus:</strong> </p><p><strong>Endometrium:</strong> </p><p><strong>Right ovary:</strong> </p><p><strong>Left ovary:</strong> </p><p><strong>Free fluid:</strong> </p><p><strong>Impression:</strong> </p>'],
            ['TPL-CT-HEAD', 'CT Brain Report', 'CT', '<p><strong>Technique:</strong> Non-contrast axial CT of the brain.</p><p><strong>Findings:</strong> </p><p><strong>Impression:</strong> </p>'],
            ['TPL-CT-THORAX', 'CT Thorax Report', 'CT', '<p><strong>Technique:</strong> Axial CT of the chest.</p><p><strong>Lungs:</strong> </p><p><strong>Mediastinum:</strong> </p><p><strong>Bones:</strong> </p><p><strong>Impression:</strong> </p>'],
        ];
        $ids = [];
        foreach ($templates as [$code, $name, $modality, $content]) {
            $ids[$code] = DB::table('diagnostic_templates')->where('template_code', $code)->value('id')
                ?? DB::table('diagnostic_templates')->insertGetId(['template_code' => $code, 'template_name' => $name, 'modality' => $modality,
                    'template_content' => $html->sanitize($content), 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach (['XR-LSPINE' => 'TPL-XR-LSPINE', 'USG-PELV' => 'TPL-USG-PELV', 'CT-HEAD' => 'TPL-CT-HEAD'] as $test => $template) {
            DB::table('diagnostic_tests')->where('service_code', $test)->whereNull('diagnostic_template_id')->update(['diagnostic_template_id' => $ids[$template], 'updated_at' => $now]);
        }
        $groups = DB::table('diagnostic_groups')->pluck('id', 'group_code');
        if (!isset($groups['CT'], $groups['USG'])) throw new RuntimeException('Run ClinicalSampleDataSeeder first (imaging groups are missing).');
        foreach ([['CT-THORAX', 'CT Scan Thorax', 'CT', 'TPL-CT-THORAX', 100, 'all', 90], ['USG-PELV-TVS', 'Pelvic Ultrasound (TVS)', 'USG', 'TPL-USG-PELV', 25, 'female', 55]]
            as [$code, $name, $group, $template, $price, $gender, $sort]) {
            if (DB::table('diagnostic_tests')->where('service_code', $code)->exists()) continue;
            DB::table('diagnostic_tests')->insert(['service_code' => $code, 'test_name' => $name, 'diagnostic_group_id' => $groups[$group], 'diagnostic_template_id' => $ids[$template],
                'sort_order' => $sort, 'standard_price' => $price, 'is_supplementary' => false, 'doctor_required' => true, 'doctor_amount' => 0, 'doctor_amount_percent' => 0,
                'gender' => $gender, 'is_confidential' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** Same UHID series as patient registration (DSH + year + 5 digits). */
    private function nextUhid(): string
    {
        $year = (int) now()->format('Y');
        DB::table('patient_uhid_sequences')->insertOrIgnore(['year' => $year, 'last_number' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $next = (int) DB::table('patient_uhid_sequences')->where('year', $year)->lockForUpdate()->value('last_number') + 1;
        DB::table('patient_uhid_sequences')->where('year', $year)->update(['last_number' => $next, 'updated_at' => now()]);
        return 'DSH'.$year.str_pad((string) $next, 5, '0', STR_PAD_LEFT);
    }
}
