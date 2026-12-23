<?php
namespace App\Http\Controllers\Clinical;

use App\Http\Controllers\Controller;
use App\Models\{ClinicalNote, ClinicalOrder, Consultation, Department, Doctor};
use App\Services\Clinical\{ClinicalAccess, ClinicalCatalog, ClinicalWorkspace};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DoctorConsultationController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(app(ClinicalAccess::class)->can($request->user()), 403);
        return redirect()->route('dashboards.doctor');
    }
    public function show(Request $request, Consultation $consultation)
    {
        app(ClinicalAccess::class)->authorize($request->user(), $consultation);
        $request->validate(['history' => 'nullable|integer|min:1','edit'=>'nullable|boolean']);
        $active = $consultation;
        $historical = $request->filled('history');
        if ($historical) $consultation = Consultation::where('patient_id', $active->patient_id)->findOrFail($request->integer('history'));
        $consultation->load(['patient', 'doctor.employee.department']);
        $note = ClinicalNote::where('consultation_id', $consultation->id)->first();
        $history = Consultation::with('doctor.employee.department')->where('patient_id', $active->patient_id)->orderByDesc('consultation_date')->orderByDesc('id')->get();
        $orders = ClinicalOrder::where('consultation_id', $consultation->id)->orderBy('id')->get();
        $revisions = DB::table('clinical_revisions as r')->join('users as u','u.id','=','r.user_id')->where('r.consultation_id', $consultation->id)
            ->orderBy('r.id')->get(['r.*','u.username']);
        $ownsVisit = (int)$consultation->doctor->employee_id === (int)$request->user()->employee_id;
        $canEditVisit = ($ownsVisit || app(ClinicalAccess::class)->can($request->user(),'can_verify'))
            && app(ClinicalWorkspace::class)->editable($request->user(), $consultation, $note);
        $editable = $canEditVisit && ((!$historical && !$note?->finalized_at) || $request->boolean('edit'));
        $editUrl = route('clinical.doctor-consultations.show',['consultation'=>$consultation->id,'edit'=>1]);
        $stores = app(ClinicalCatalog::class)->stores($request->user());
        $departments = Department::active()->where('has_admission', true)->orderBy('name')->get();
        $doctors = Doctor::where('is_active', true)->whereHas('employee', fn ($q) => $q->where('employment_status', 'active'))->with('employee')->get();
        $displayDocument = $note?->document ?? [];
        $examinationCategories = \App\Models\ClinicalTerm::where('kind','physical_examination')->where('is_active',true)
            ->whereNotNull('category')->distinct()->orderBy('category')->pluck('category');
        foreach ($displayDocument['prescription'] ?? [] as $i => $line) {
            if ($stores->contains('id', $line['store_id'])) $displayDocument['prescription'][$i] = array_merge($line, app(ClinicalCatalog::class)->stock($line['id'], $line['store_id']));
        }
        return view('clinical.doctor-consultations.show', compact('active','consultation','historical','note','history','orders','revisions','editable','stores','departments','doctors','displayDocument','canEditVisit','editUrl','examinationCategories'));
    }
    public function save(Request $request, Consultation $consultation, string $action = 'draft')
    {
        $note = app(ClinicalWorkspace::class)->save($request->user(), $consultation, $request->all(), $action);
        return response()->json(['message' => $note->finalized_at ? 'Clinical record finalized / amended.' : 'Draft saved.', 'version' => $note->version, 'document' => $note->document]);
    }
    public function catalog(Request $request, Consultation $consultation)
    {
        app(ClinicalAccess::class)->authorize($request->user(), $consultation);
        $data = $request->validate(['kind' => 'required|in:symptom,physical_examination,diagnosis,laboratory,radiology,procedure,prescription',
            'q' => 'nullable|string|max:100', 'store_id' => 'nullable|integer', 'page'=>'nullable|integer|between:1,10000', 'category'=>'nullable|string|max:100']);
        if (array_key_exists($data['kind'], \App\Models\ClinicalTerm::KINDS)) {
            return response()->json(app(ClinicalCatalog::class)->masters($data['kind'],$data['q'] ?? '',(int)($data['page'] ?? 1),$data['category'] ?? null));
        }
        return response()->json(['results' => app(ClinicalCatalog::class)->search($request->user(), $data['kind'], $data['q'] ?? '', $data['store_id'] ?? null)]);
    }
    public function submit(Request $request, Consultation $consultation, string $kind)
    {
        $data = $request->validate(['version' => 'required|integer|min:1','reason' => 'nullable|string|max:2000']);
        return response()->json(app(ClinicalWorkspace::class)->submit($request->user(), $consultation, $kind, $data['version'], $data['reason'] ?? null));
    }
    public function correction(Request $request, Consultation $consultation)
    {
        $d = $request->validate(['reason' => 'required|string|max:2000', 'text' => 'required|string|max:10000']);
        app(ClinicalWorkspace::class)->correction($request->user(), $consultation, $d['reason'], $d['text']);
        return response()->json(['message' => 'Correction appended. Original record preserved.']);
    }
}
