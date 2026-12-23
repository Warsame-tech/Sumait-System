<?php

namespace Database\Seeders;

use App\Models\Account;
use App\Models\AccountingAuditLog;
use App\Models\AccountingSetting;
use App\Models\Store;
use DomainException;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PharmacyAccountingSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function () {
            AccountingSetting::whereIn('setting_group', ['pharmacy', 'receipts', 'store'])->lockForUpdate()->get();
            foreach ([
                'revenue_account' => ['430101', 'Pharmacy Sales Revenue', 'revenue', 'credit'],
                'inventory_account' => ['110301', 'Pharmacy Inventory', 'asset', 'debit'],
                'cogs_account' => ['510104', 'Pharmacy Cost of Goods Sold', 'expense', 'debit'],
            ] as $key => [$code, $name, $category, $balance]) {
                $existing = AccountingSetting::mapping('pharmacy', $key)->where('service_area', 'general')->get();
                if ($existing->isNotEmpty()) {
                    if ($existing->count() !== 1 || ! $existing[0]->is_active || ! $this->eligible($existing[0]->account_id, $category, $balance)) {
                        throw new DomainException('Review the existing Pharmacy '.$key.' mapping in Accounting Settings.');
                    }

                    continue;
                }
                $account = Account::where('account_code', $code)->where('account_name', $name)->lockForUpdate()->first();
                if (! $account || ! $this->eligible($account->id, $category, $balance)) {
                    throw new DomainException('Configure the existing '.$name.' account before Pharmacy setup.');
                }
                $this->createMapping('pharmacy', $key, 'general', $account->id, true);
            }

            $inventory = AccountingSetting::active()->mapping('pharmacy', 'inventory_account')->where('service_area', 'general')->sole();
            foreach (Store::active()->where('store_type', 'pharmacy')->get() as $store) {
                $mappings = AccountingSetting::active()->mapping('store', $store->store_code)->where('service_area', 'general')->get();
                if ($mappings->count() !== 1 || (int) $mappings[0]->account_id !== $inventory->account_id) {
                    throw new DomainException('Pharmacy Inventory must match the existing inventory mapping for '.$store->name.'.');
                }
            }

            // Reuse the configured general receipt accounts through explicit Pharmacy grants.
            // Existing service assignments and intentional inactive Pharmacy grants are preserved.
            if (AccountingSetting::mapping('receipts', 'receipt_account')->where('service_area', 'pharmacy')->exists()) {
                return;
            }
            $sources = AccountingSetting::active()->mapping('receipts', 'receipt_account')->where('service_area', 'general')->get();
            if ($sources->isEmpty() || $sources->where('is_default', true)->count() > 1) {
                throw new DomainException('Configure eligible general Receipt Accounts with at most one default before Pharmacy setup.');
            }
            foreach ($sources as $source) {
                if (! $this->eligible($source->account_id, 'asset', 'debit')) {
                    throw new DomainException('Review configured Receipt Account '.$source->account_id.' before Pharmacy setup.');
                }
                $this->createMapping('receipts', 'receipt_account', 'pharmacy', $source->account_id, $source->is_default, $source->id);
            }
        });
    }

    private function eligible(int $id, string $category, string $balance): bool
    {
        return Account::postable()->whereKey($id)->where('normal_balance', $balance)->where('is_contra', false)
            ->whereHas('accountType', fn ($q) => $q->where('is_active', true)->where('category', $category))->exists();
    }

    private function createMapping(string $group, string $key, string $area, int $accountId, bool $default, ?int $sourceId = null): void
    {
        $mapping = AccountingSetting::create([
            'setting_group' => $group, 'setting_key' => $key, 'service_area' => $area,
            'account_id' => $accountId, 'is_default' => $default, 'is_active' => true,
        ]);
        AccountingAuditLog::create([
            'module' => 'pharmacy', 'action' => 'accounting_mapping_configured',
            'record_type' => AccountingSetting::class, 'record_id' => $mapping->id,
            'after_data' => ['mapping' => $mapping->toArray(), 'source_receipt_mapping_id' => $sourceId, 'setup' => self::class],
        ]);
    }
}
