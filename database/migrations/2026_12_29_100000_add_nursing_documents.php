<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Nursing Dashboard windows: discharge type on the discharge intimation, and the Discharge Summary /
 * General Template documents with their reusable templates ([[placeholders]] are filled per patient).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('nursing_stays') && !Schema::hasColumn('nursing_stays', 'discharge_type')) {
            Schema::table('nursing_stays', fn (Blueprint $t) => $t->string('discharge_type', 30)->nullable()->after('expected_discharge_at'));
        }
        if (!Schema::hasTable('nursing_templates')) {
            Schema::create('nursing_templates', function (Blueprint $t) {
                $t->id(); $t->string('kind', 30); $t->string('name', 150); $t->longText('body');
                $t->boolean('is_active')->default(true); $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete(); $t->timestamps();
                $t->unique(['kind', 'name']);
            });
        }
        if (!Schema::hasTable('nursing_documents')) {
            Schema::create('nursing_documents', function (Blueprint $t) {
                $t->id(); $t->foreignId('inpatient_admission_id')->constrained()->restrictOnDelete();
                $t->string('kind', 30); $t->foreignId('nursing_template_id')->nullable()->constrained()->nullOnDelete();
                $t->string('title', 180); $t->longText('body'); $t->unsignedInteger('version')->default(1);
                $t->foreignId('created_by')->constrained('users')->restrictOnDelete(); $t->foreignId('updated_by')->constrained('users')->restrictOnDelete();
                $t->timestamps(); $t->index(['inpatient_admission_id', 'kind']);
            });
        }
        $now = now();
        foreach ($this->templates() as [$kind, $name, $body]) {
            if (!DB::table('nursing_templates')->where('kind', $kind)->where('name', $name)->exists()) {
                DB::table('nursing_templates')->insert(['kind' => $kind, 'name' => $name, 'body' => $body, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('nursing_documents');
        Schema::dropIfExists('nursing_templates');
        if (Schema::hasColumn('nursing_stays', 'discharge_type')) Schema::table('nursing_stays', fn (Blueprint $t) => $t->dropColumn('discharge_type'));
    }

    private function templates(): array
    {
        $head = '<table style="width: 100%; border-collapse: collapse;" border="1" cellpadding="4"><tbody>'
            .'<tr><td><strong>Patient</strong></td><td>[[patient_name]] ([[age_sex]])</td><td><strong>UHID</strong></td><td>[[uhid]]</td></tr>'
            .'<tr><td><strong>Admission No.</strong></td><td>[[admission_number]]</td><td><strong>Ward</strong></td><td>[[ward]]</td></tr>'
            .'<tr><td><strong>Admitted</strong></td><td>[[admission_date]]</td><td><strong>Discharge</strong></td><td>[[discharge_date]]</td></tr>'
            .'<tr><td><strong>Primary Doctor</strong></td><td>[[primary_doctor]]</td><td><strong>Department</strong></td><td>[[department]]</td></tr>'
            .'</tbody></table>';
        return [
            ['discharge_summary', 'Discharge Summary', '<h2 style="text-align: center;">Discharge Summary</h2>'.$head
                .'<p><strong>Reason for admission:</strong> [[admission_reason]]</p><p><strong>Diagnosis:</strong> [[diagnosis]]</p>'
                .'<p><strong>Course in hospital:</strong></p><p>&nbsp;</p>'
                .'<p><strong>Pathology Tests with results:-</strong></p>[[pathology_results]]'
                .'<p><strong>Radiology:</strong></p>[[radiology_results]]'
                .'<p><strong>Procedures:</strong></p>[[procedures]]'
                .'<p><strong>Medicines given:</strong></p>[[medications]]'
                .'<p><strong>Condition at discharge / last vitals:</strong> [[latest_vitals]]</p>'
                .'<p><strong>Advice on discharge:</strong></p><p>&nbsp;</p><p><strong>Follow-up:</strong></p><p>&nbsp;</p>'
                .'<p>Prepared by: [[staff_name]] · [[today]]</p>'],
            ['general', 'ECG Template', '<h2 style="text-align: center;">ECG Report</h2>'.$head
                .'<p><strong>Rhythm:</strong> </p><p><strong>Rate:</strong> /min</p><p><strong>PR interval:</strong> </p><p><strong>QRS:</strong> </p>'
                .'<p><strong>QT / QTc:</strong> </p><p><strong>Axis:</strong> </p><p><strong>ST / T changes:</strong> </p><p><strong>Impression:</strong> </p>'
                .'<p>Recorded by: [[staff_name]] · [[today]]</p>'],
            ['general', 'Wound Care Note', '<h2 style="text-align: center;">Wound Care Note</h2>'.$head
                .'<p><strong>Wound site:</strong> </p><p><strong>Size / depth:</strong> </p><p><strong>Exudate:</strong> </p><p><strong>Dressing used:</strong> </p>'
                .'<p><strong>Next dressing due:</strong> </p><p>Recorded by: [[staff_name]] · [[today]]</p>'],
        ];
    }
};
