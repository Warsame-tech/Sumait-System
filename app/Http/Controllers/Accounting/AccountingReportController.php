<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\Accounting\AccountingReportService;
use App\Services\PermissionService;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

class AccountingReportController extends Controller
{
    public function __construct(private readonly AccountingReportService $reports, private readonly PermissionService $permissions) {}

    public function generalLedger(Request $request)
    {
        return $this->report($request, 'general-ledger', 'General Ledger');
    }

    public function trialBalance(Request $request)
    {
        return $this->report($request, 'trial-balance', 'Trial Balance');
    }

    private function report(Request $request, string $kind, string $title)
    {
        abort_unless($this->permissions->can($request->user(), 'accounting.reports.'.$kind, 'can_view'), 403);
        $data = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'account_id' => ['nullable', 'integer', Rule::exists('accounts', 'id')],
            'show_zero' => ['nullable', 'boolean'],
        ]);
        $today = CarbonImmutable::today(config('app.timezone'));
        $to = $data['date_to'] ?? $today->toDateString();
        $from = $data['date_from'] ?? ($kind === 'trial-balance'
            ? CarbonImmutable::parse($to, config('app.timezone'))->startOfMonth()->toDateString()
            : $today->startOfYear()->toDateString());
        if ($from > $to) {
            throw \Illuminate\Validation\ValidationException::withMessages(['date_to' => 'The end date must be on or after the start date.']);
        }
        $account = $kind === 'general-ledger' && !empty($data['account_id']) ? (int) $data['account_id'] : null;
        $result = ['accounts' => [], 'totals' => [], 'balanced' => true, 'difference' => 0];
        $error = null;
        try {
            $result = $this->reports->generate($from, $to, $account, $kind === 'general-ledger', !empty($data['show_zero']));
        } catch (Throwable $e) {
            Log::error('Accounting report failed', ['report' => $kind, 'user_id' => $request->user()?->id, 'exception' => $e]);
            $error = $e instanceof DomainException ? $e->getMessage() : 'Unable to generate this report. Please try again.';
        }
        $view = ['kind' => $kind, 'title' => $title, 'from' => $from, 'to' => $to,
            'selectedAccount' => $account, 'showZero' => !empty($data['show_zero']), 'report' => $result, 'reportError' => $error,
            'ledgerAccounts' => Account::query()->orderBy('account_code')->get(['id', 'account_code', 'account_name']),
            'generatedAt' => now(config('app.timezone'))->format('d M Y H:i T'), 'preparedBy' => $request->user()->name ?: $request->user()->username];
        if ($request->expectsJson()) {
            return response()->json(['success' => !$error, 'data' => $result, 'message' => $error], $error ? 500 : 200);
        }
        return response()->view('accounting.reports.index', $view, $error ? 500 : 200);
    }
}
