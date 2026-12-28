<?php
namespace App\Http\Controllers\Clinical;

use App\Http\Controllers\Controller;
use App\Models\{InpatientAdmission, NursingServiceItem};
use App\Services\Clinical\{ClinicalCatalog, DoctorInpatientAccess};
use App\Services\Nursing\{NursingWorkspace, ServicePanel};
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Service Request window on the Doctor Dashboard, for admissions where the signed-in doctor is assigned. */
class DoctorInpatientController extends Controller
{
    public function __construct(private DoctorInpatientAccess $access, private NursingWorkspace $workspace) {}

    public function panel(Request $r, InpatientAdmission $admission)
    {
        $doctor = $this->access->doctor($r->user());
        $this->access->admission($doctor, $admission);
        return response()->json(app(ServicePanel::class)->build($admission, [$doctor->id], true,
            fn ($item) => (int) $item->request->doctor_id === $doctor->id ? route('clinical.doctor-inpatients.review', [$admission, $item]) : null,
            ['catalog' => route('clinical.doctor-inpatients.catalog', $admission), 'store' => route('clinical.doctor-inpatients.store', $admission)],
            ['auto_send' => true]));
    }

    public function catalog(Request $r, InpatientAdmission $admission)
    {
        $doctor = $this->access->doctor($r->user());
        $this->access->admission($doctor, $admission, true);
        $d = $r->validate(['kind' => 'required|in:'.implode(',', array_keys(NursingWorkspace::KINDS)), 'search' => 'nullable|string|max:100', 'store_id' => 'nullable|integer']);
        return response()->json(app(ClinicalCatalog::class)->search($r->user(), $d['kind'], $d['search'] ?? '', $r->filled('store_id') ? (int) $d['store_id'] : null));
    }

    public function store(Request $r, InpatientAdmission $admission)
    {
        $doctor = $this->access->doctor($r->user());
        return $this->respond(fn () => $this->workspace->request($r->user(), $admission, $r->all(), $doctor), 'Sent to the service queues.');
    }

    public function review(Request $r, InpatientAdmission $admission, NursingServiceItem $item)
    {
        $doctor = $this->access->doctor($r->user());
        return $this->respond(fn () => $this->workspace->review($r->user(), $admission, $item, $r->all(), $doctor), 'Saved successfully.');
    }

    private function respond(callable $work, string $done)
    {
        try { $work(); }
        catch (\DomainException $e) { return response()->json(['message' => $e->getMessage()], 422); }
        catch (HttpException $e) {
            if (!in_array($e->getStatusCode(), [409, 422], true)) throw $e;
            return response()->json(['message' => $e->getMessage()], 422);
        }
        return response()->json(['message' => $done]);
    }
}
