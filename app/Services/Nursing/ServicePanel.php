<?php
namespace App\Services\Nursing;

use App\Models\{Doctor, InpatientAdmission, NursingServiceItem};

/** Builds the Service Request window data for one admission; shared by the nursing and doctor screens. */
class ServicePanel
{
    public static function doctorIds(InpatientAdmission $admission): array
    {
        return array_values(array_map('intval', array_filter([$admission->attending_doctor_id, $admission->secondary_doctor_id, $admission->intake_details['third_doctor_id'] ?? null])));
    }

    /**
     * @param array<int> $doctorIds Doctors offered in the Ordering Doctor list, in display order.
     * @param callable(NursingServiceItem): ?string $reviewUrl Approve/cancel address for an item, or null when this user cannot review it.
     */
    public function build(InpatientAdmission $admission, array $doctorIds, bool $canCreate, callable $reviewUrl, array $urls, array $extra = []): array
    {
        $admission->loadMissing(['patient', 'currentBedAssignment.room', 'currentBedAssignment.bed']);
        $doctors = Doctor::whereIn('id', $doctorIds)->where('is_active', true)->whereHas('employee', fn ($q) => $q->active())->with('employee')->get()
            ->sortBy(fn ($d) => array_search($d->id, $doctorIds))->values()->map(fn ($d) => ['id' => $d->id, 'name' => $d->employee->full_name]);
        $active = $admission->status === 'active';
        $items = NursingServiceItem::whereHas('request', fn ($q) => $q->where('inpatient_admission_id', $admission->id))
            ->with(['request.doctor.employee', 'request.author', 'order', 'reviewer'])->latest('id')->limit(500)->get();
        $canApprove = false;
        $groups = collect(NursingWorkspace::KINDS)->map(function ($label, $kind) use ($items, $active, $reviewUrl, &$canApprove) {
            return ['kind' => $kind, 'label' => $label, 'items' => $items->where('kind', $kind)->values()->map(function ($item) use ($kind, $active, $reviewUrl, &$canApprove) {
                $url = $active && $item->status === 'requested' ? $reviewUrl($item) : null;
                $canApprove = $canApprove || $url !== null;
                return [
                    'id' => $item->id, 'text' => $item->details['text'] ?? '', 'code' => $item->details['code'] ?? null,
                    'price' => $item->details['price'] ?? null, 'status' => $item->status, 'version' => $item->version,
                    'requested_at' => $item->created_at->format('d M Y H:i'), 'requested_by' => $item->request->author?->name,
                    'doctor' => $item->request->doctor?->employee?->full_name, 'notes' => $item->details['request_notes'] ?? '',
                    'prescription' => $kind === 'prescription' ? trim(($item->details['quantity'] ?? '').' · '.($item->details['days'] ?? '').' days · '.($item->details['instructions'] ?? '').' · '.($item->details['store'] ?? ''), ' ·') : null,
                    'reviewed' => $item->reviewer ? $item->reviewer->name.' · '.$item->reviewed_at->format('d M Y H:i') : null, 'review_reason' => $item->review_reason,
                    'order' => $item->order?->reference, 'order_status' => $item->order?->status, 'review_url' => $url,
                ];
            })->all()];
        })->values();
        // $extra may override can_approve or add screen-specific flags.
        return array_merge([
            'admission' => ['id' => $admission->id, 'number' => $admission->admission_number, 'patient' => $admission->patient->full_name, 'uhid' => $admission->patient->uhid,
                'bed' => trim('Room '.($admission->currentBedAssignment?->room?->room_number ?? '—').' · Bed '.($admission->currentBedAssignment?->bed?->bed_number ?? '—')), 'active' => $active],
            'doctors' => $doctors, 'groups' => $groups, 'can_create' => $active && $canCreate, 'can_approve' => $canApprove, 'urls' => $urls,
        ], $extra);
    }
}
