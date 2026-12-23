<?php

namespace App\Http\Controllers;

use App\Models\ConsultationPolicy;
use App\Services\ConsultationPolicyService;
use App\Services\PermissionService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Throwable;

class ConsultationPolicyController extends Controller
{
    private const SUBMENU_ROUTE = 'consultation-policies.index';

    public function __construct(
        private readonly PermissionService $permissions,
        private readonly ConsultationPolicyService $policies
    ) {
    }

    public function index(Request $request): View|JsonResponse
    {
        if (!$this->allowed($request, 'can_view')) {
            if ($request->ajax() || $request->expectsJson()) {
                return $this->denied();
            }
            abort(403, 'Access denied.');
        }

        if (!$request->ajax() && !$request->expectsJson()) {
            try {
                return view('consultation-policies.index', [
                    'canCreate' => $this->allowed($request, 'can_create'),
                    'canEdit' => $this->allowed($request, 'can_edit'),
                    'today' => now(config('app.timezone'))->toDateString(),
                    'hasApplicablePolicy' => $this->hasApplicablePolicy(),
                ]);
            } catch (Throwable $e) {
                return $this->failure($e, $request, 'load');
            }
        }

        $filters = Validator::make($request->all(), [
            'name' => ['nullable', 'string', 'max:100'],
            'is_active' => ['nullable', 'boolean'],
            'effective_from' => ['nullable', 'date_format:Y-m-d'],
            'effective_to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('effective_from') ? ['after_or_equal:effective_from'] : [])],
        ]);
        if ($filters->fails()) {
            return $this->invalid($filters->errors()->toArray());
        }

        try {
            $query = ConsultationPolicy::query()->with(['createdBy.employee', 'updatedBy.employee']);
            $total = ConsultationPolicy::query()->count();
            foreach (['name', 'search.value'] as $key) {
                $value = $request->input($key, '');
                $search = is_scalar($value) ? addcslashes(mb_substr(trim((string) $value), 0, 100), '%_\\') : '';
                if ($search !== '') {
                    $query->where('name', 'like', "%{$search}%");
                }
            }
            if ($request->filled('is_active')) {
                $query->where('is_active', (int) $request->input('is_active'));
            }
            if ($request->filled('effective_from')) {
                $query->whereDate('effective_from', '>=', $request->input('effective_from'));
            }
            if ($request->filled('effective_to')) {
                $query->whereDate('effective_from', '<=', $request->input('effective_to'));
            }
            $filtered = (clone $query)->count();
            $columns = [
                0 => 'id', 1 => 'name', 2 => 'follow_up_days', 3 => 'same_doctor_required',
                4 => 'same_department_required', 5 => 'allow_expired_follow_up',
                6 => 'expired_follow_up_requires_approval', 7 => 'expired_follow_up_max_days',
                8 => 'effective_from', 9 => 'is_active',
            ];
            $column = $columns[(int) $request->input('order.0.column', 8)] ?? 'effective_from';
            $direction = $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc';
            $length = (int) $request->input('length', 10);
            $length = in_array($length, [10, 25, 50, 100], true) ? $length : 10;

            return response()->json([
                'draw' => max(0, (int) $request->input('draw', 0)),
                'recordsTotal' => $total,
                'recordsFiltered' => $filtered,
                'data' => $query->orderBy($column, $direction)->orderByDesc('id')
                    ->skip(max(0, (int) $request->input('start', 0)))->take($length)->get()
                    ->map(fn (ConsultationPolicy $policy) => $this->policyData($policy)),
            ]);
        } catch (Throwable $e) {
            return $this->failure($e, $request, 'load');
        }
    }

    public function store(Request $request): JsonResponse
    {
        if (!$this->allowed($request, 'can_create')) {
            return $this->denied();
        }

        return $this->save($request);
    }

    public function update(Request $request, ConsultationPolicy $consultationPolicy): JsonResponse
    {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        return $this->save($request, $consultationPolicy);
    }

    private function validatePolicy(Request $request): array|JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:100'],
            'follow_up_days' => ['required', 'integer', 'min:1', 'max:65535'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'is_active' => ['required', 'boolean'],
            'same_doctor_required' => ['required', 'boolean'],
            'same_department_required' => ['required', 'boolean'],
            'allow_expired_follow_up' => ['required', 'boolean'],
            'expired_follow_up_requires_approval' => ['required', 'boolean'],
            'expired_follow_up_max_days' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'require_expired_follow_up_reason' => ['required', 'boolean'],
        ]);

        return $validator->fails() ? $this->invalid($validator->errors()->toArray()) : $validator->validated();
    }

    private function save(Request $request, ?ConsultationPolicy $policy = null): JsonResponse
    {
        $data = $this->validatePolicy($request);
        if ($data instanceof JsonResponse) {
            return $data;
        }

        try {
            return DB::transaction(function () use ($request, $data, $policy) {
                $this->lockPolicies();
                $current = $policy ? ConsultationPolicy::query()->lockForUpdate()->findOrFail($policy->id) : null;
                $replacement = false;

                if ($current && $this->materiallyChanged($current, $data) && $this->policies->hasConsultations($current)) {
                    if (!$this->allowed($request, 'can_create')) {
                        return $this->denied();
                    }
                    $today = now(config('app.timezone'))->toDateString();
                    if ($data['effective_from'] <= $today || $data['effective_from'] <= $current->effective_from->toDateString()) {
                        return $this->conflict('This policy has consultation history. Choose a future effective date to create a replacement.', 'effective_from');
                    }
                    if (!(bool) $data['is_active']) {
                        return $this->conflict('A replacement must be active and have a future effective date.', 'is_active');
                    }
                    $replacement = true;
                }

                $target = $replacement ? null : $current;
                if ($conflict = $this->checkConflict($data, $target)) {
                    return $conflict;
                }

                if ($target) {
                    $target->update([...$data, 'updated_by' => $request->user()->id]);
                    $saved = $target;
                } else {
                    $saved = ConsultationPolicy::query()->create([
                        ...$data, 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
                    ]);
                }

                return response()->json([
                    'success' => true,
                    'message' => $replacement ? 'Future replacement policy created. The original policy and consultation history are unchanged.'
                        : ($current ? 'Consultation policy updated successfully.' : 'Consultation policy created successfully.'),
                    'policy_id' => $saved->id,
                    'created_replacement' => $replacement,
                    'has_applicable_policy' => $this->hasApplicablePolicy(),
                ], $policy ? 200 : 201);
            }, 3);
        } catch (Throwable $e) {
            return $this->failure($e, $request, $policy ? 'update' : 'create');
        }
    }

    public function toggleStatus(Request $request, ConsultationPolicy $consultationPolicy): JsonResponse
    {
        if (!$this->allowed($request, 'can_edit')) {
            return $this->denied();
        }

        try {
            return DB::transaction(function () use ($request, $consultationPolicy) {
                $this->lockPolicies();
                $policy = ConsultationPolicy::query()->lockForUpdate()->findOrFail($consultationPolicy->id);
                $data = ['effective_from' => $policy->effective_from->toDateString(), 'is_active' => !$policy->is_active];
                if ($conflict = $this->checkConflict($data, $policy)) {
                    return $conflict;
                }
                $policy->update(['is_active' => !$policy->is_active, 'updated_by' => $request->user()->id]);

                return response()->json([
                    'success' => true,
                    'message' => 'Consultation policy status updated successfully.',
                    'has_applicable_policy' => $this->hasApplicablePolicy(),
                ]);
            }, 3);
        } catch (Throwable $e) {
            return $this->failure($e, $request, 'change status');
        }
    }

    private function lockPolicies(): void
    {
        // A stable existing row serializes writes even when no policies exist yet.
        DB::table('submenus')->where('route_name', self::SUBMENU_ROUTE)->lockForUpdate()->firstOrFail();
    }

    private function hasApplicablePolicy(): bool
    {
        return ConsultationPolicy::query()->active()->applicableOn(now())->exists();
    }

    private function materiallyChanged(ConsultationPolicy $policy, array $data): bool
    {
        $candidate = (clone $policy)->fill($data);
        foreach (ConsultationPolicy::RULE_FIELDS as $field) {
            if ($candidate->$field !== $policy->$field) {
                return true;
            }
        }

        return $candidate->effective_from->toDateString() !== $policy->effective_from->toDateString();
    }

    private function checkConflict(array $data, ?ConsultationPolicy $current): ?JsonResponse
    {
        $active = (bool) $data['is_active'];
        $date = $data['effective_from'];
        if ($active && ConsultationPolicy::query()->active()->whereDate('effective_from', $date)
            ->when($current, fn (Builder $query) => $query->where('id', '!=', $current->id))->exists()) {
            return $this->conflict('An active policy already starts on this date. Choose a different effective date.', 'effective_from');
        }

        $today = now(config('app.timezone'))->toDateString();
        $applicable = ConsultationPolicy::query()->active()->applicableOn($today)->first();
        if ($active && $date <= $today && $applicable && $date > $applicable->effective_from->toDateString()
            && (!$current || $current->id !== $applicable->id)) {
            return $this->conflict('A policy already applies today. Schedule the new rules for a future date.', 'effective_from');
        }

        if ($applicable) {
            $otherCoverage = ConsultationPolicy::query()->active()->whereDate('effective_from', '<=', $today)
                ->when($current, fn (Builder $query) => $query->where('id', '!=', $current->id))->exists();
            if (!$otherCoverage && !($active && $date <= $today)) {
                return $this->conflict('Keep an active policy applicable today before deactivating or rescheduling this policy.', 'is_active');
            }
        }

        return null;
    }

    private function policyData(ConsultationPolicy $policy): array
    {
        return [
            ...$policy->only(['id', 'name', ...ConsultationPolicy::RULE_FIELDS, 'is_active']),
            'effective_from' => $policy->effective_from->toDateString(),
            'effective_from_display' => $policy->effective_from->format('d M Y'),
            'summary' => $policy->summary(),
            'has_consultations' => $this->policies->hasConsultations($policy),
            'created_by_name' => $policy->createdBy?->name,
            'updated_by_name' => $policy->updatedBy?->name,
            'created_at' => $policy->created_at?->format('d M Y H:i'),
            'updated_at' => $policy->updated_at?->format('d M Y H:i'),
        ];
    }

    private function allowed(Request $request, string $permission): bool
    {
        return $this->permissions->can($request->user(), self::SUBMENU_ROUTE, $permission);
    }

    private function denied(): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'You do not have permission to perform this action.'], 403);
    }

    private function invalid(array $errors): JsonResponse
    {
        return response()->json(['success' => false, 'message' => 'Please correct the highlighted fields.', 'errors' => $errors], 422);
    }

    private function conflict(string $message, string $field): JsonResponse
    {
        return response()->json(['success' => false, 'message' => $message, 'errors' => [$field => [$message]]], 409);
    }

    private function failure(Throwable $e, Request $request, string $action): JsonResponse
    {
        Log::error('Consultation policy operation failed', [
            'action' => $action, 'user_id' => $request->user()?->id, 'exception' => $e,
        ]);

        return response()->json(['success' => false, 'message' => 'Unable to ' . $action . ' consultation policies. Please try again.'], 500);
    }
}
