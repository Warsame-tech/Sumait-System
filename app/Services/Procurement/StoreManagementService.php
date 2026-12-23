<?php

namespace App\Services\Procurement;

use App\Models\Account;
use App\Models\AccountingAuditLog;
use App\Models\AccountingSetting;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Menu;
use App\Models\Store;
use App\Models\User;
use App\Services\PermissionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class StoreManagementService
{
    public function authorize(User $user, string $ability): void
    {
        if (! app(PermissionService::class)->can($user, 'procurement.stores.index', $ability)) {
            throw new AuthorizationException('Store permission is required.');
        }
    }

    public function eligibleAccounts(): Builder
    {
        $heading = Account::where('account_code', '110300')->first();
        $ids = $heading ? [$heading->id] : [];
        $front = $ids;
        while ($front) {
            $next = Account::whereIn('parent_id', $front)->pluck('id')->all();
            $front = array_values(array_diff($next, $ids));
            $ids = array_merge($ids, $front);
        }

        return Account::postable()->whereIn('id', $ids)->where('normal_balance', 'debit')->where('is_contra', false)->whereHas('accountType', fn ($q) => $q->where('category', 'asset')->where('is_active', true));
    }

    public function resolveInventoryAccount(Store|int $store): Account
    {
        $store = Store::findOrFail($store instanceof Store ? $store->id : $store);
        if (! $store->is_active) {
            throw new \DomainException('Inactive stores cannot receive new stock.');
        }
        $mappings = AccountingSetting::mapping('store', $store->store_code)->where('service_area', 'general')->active()->get();
        if ($mappings->count() !== 1 || ! $mappings[0]->is_default) {
            throw new \DomainException('The receiving store requires one unambiguous active inventory mapping.');
        }
        $account = $this->eligibleAccounts()->find($mappings[0]->account_id);
        if (! $account) {
            throw new \DomainException('The receiving store inventory account is missing, inactive or not a postable inventory asset.');
        }

        return $account;
    }

    public function defaultReceivingStore(): Store
    {
        $stores = Store::active()->where('is_default_receiving', true)->get();
        if ($stores->count() !== 1) {
            throw new \DomainException('Configure exactly one active default receiving store.');
        }
        $this->resolveInventoryAccount($stores[0]);

        return $stores[0];
    }

    public function save(User $user, array $input, ?int $id = null): Store
    {
        $this->authorize($user, $id ? 'can_edit' : 'can_create');
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:180'], 'store_type' => ['required', Rule::in(array_keys(Store::TYPES))],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'], 'responsible_employee_id' => ['nullable', 'integer', 'exists:employees,id'],
            'location' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'inventory_account_id' => ['required', 'integer', 'exists:accounts,id'], 'is_default_receiving' => ['required', 'boolean'], 'is_active' => ['required', 'boolean'],
            'mapping_change_reason' => ['nullable', 'string', 'max:2000'],
            'store_code' => ['prohibited'], 'created_by' => ['prohibited'], 'updated_by' => ['prohibited'],
        ])->validate();

        return DB::transaction(fn () => $this->write($user, $data, $id), 5);
    }

    private function write(?User $user, array $data, ?int $id = null): Store
    {
        Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
        $store = $id ? Store::lockForUpdate()->findOrFail($id) : new Store;
        $before = $id ? $store->load('inventoryMapping')->toArray() : null;
        $nameKey = Store::nameKey($data['name']);
        if (Store::where('name_key', $nameKey)->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
            throw new \DomainException('A store with this name already exists.');
        }
        if (! $data['is_active'] && $data['is_default_receiving']) {
            throw new \DomainException('Default receiving stores must be active.');
        }
        if ($id && $store->is_default_receiving && (! $data['is_default_receiving'] || ! $data['is_active'])) {
            throw new \DomainException('Assign another active default receiving store before removing this default.');
        }
        foreach (['department_id' => Department::class, 'responsible_employee_id' => Employee::class] as $field => $class) {
            $value = $data[$field] ?? null;
            if ($value && (! $id || $value != $store->$field)) {
                $record = $class::lockForUpdate()->findOrFail($value);
                if ($field === 'department_id' ? ! $record->is_active : $record->employment_status !== 'active') {
                    throw new \DomainException('Select an active department and an active responsible employee.');
                }
            }
        }
        $account = $this->eligibleAccounts()->lockForUpdate()->find($data['inventory_account_id']);
        if (! $account) {
            throw new \DomainException('Choose an active, postable debit inventory asset account; headings and allowances are not eligible.');
        }
        if ($id && ((! $data['is_active'] && $store->is_active) || $data['store_type'] !== $store->store_type)) {
            $this->assertNoDependencies($store);
        }
        $oldAccount = $id ? AccountingSetting::mapping('store', $store->store_code)->where('service_area', 'general')->value('account_id') : null;
        if ($id && $oldAccount != $account->id && trim($data['mapping_change_reason'] ?? '') === '') {
            throw new \DomainException('Provide a reason for changing the inventory account. The change applies to future postings only.');
        }
        $previousDefaults = Store::where('is_default_receiving', true)->pluck('id')->all();
        // This is a future-posting assignment. Existing journal lines are never updated.
        if ($data['is_default_receiving']) {
            Store::where('is_default_receiving', true)->when($id, fn ($q) => $q->whereKeyNot($id))->update(['is_default_receiving' => false, 'updated_by' => $user?->id, 'updated_at' => now()]);
        }
        $store->fill(collect($data)->except('inventory_account_id')->all());
        if (! $id) {
            $store->store_code = 'PENDING-'.bin2hex(random_bytes(12));
            $store->created_by = $user?->id;
        }
        $store->updated_by = $user?->id;
        $store->save();
        if (! $id) {
            if ($store->id > 999999) {
                throw new \DomainException('Store code capacity exhausted.');
            }$store->store_code = sprintf('STR-%06d', $store->id);
            $store->save();
        }
        $mappings = AccountingSetting::mapping('store', $store->store_code)->where('service_area', 'general')->lockForUpdate()->get();
        if ($mappings->count() > 1) {
            throw new \DomainException('Resolve ambiguous inventory mappings before changing this store.');
        }
        $mapping = $mappings->first() ?? new AccountingSetting(['setting_group' => 'store', 'setting_key' => $store->store_code, 'service_area' => 'general', 'created_by' => $user?->id]);
        $mapping->fill(['account_id' => $account->id, 'is_default' => true, 'is_active' => true, 'updated_by' => $user?->id])->save();
        if ($user) {
            AccountingAuditLog::create(['module' => 'procurement', 'action' => 'store_saved', 'record_type' => Store::class, 'record_id' => $store->id, 'user_id' => $user->id, 'before_data' => $before, 'after_data' => ['store' => $store->toArray(), 'previous_inventory_account_id' => $oldAccount, 'inventory_account_id' => $account->id, 'mapping_effect' => 'Future postings only', 'mapping_change_reason' => $data['mapping_change_reason'] ?? null, 'previous_default_ids' => $previousDefaults]]);
        }

        return $store;
    }

    public function changeStatus(User $user, int $id, bool $active): Store
    {
        $this->authorize($user, 'can_edit');

        return DB::transaction(function () use ($user, $id, $active) {
            Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $store = Store::lockForUpdate()->findOrFail($id);
            if ($store->is_active === $active) {
                return $store;
            }
            if (! $active && $store->is_default_receiving) {
                throw new \DomainException('Assign another default receiving store before deactivation.');
            }
            if (! $active) {
                $this->assertNoDependencies($store);
            } else {
                $store->is_active = true;
                $store->save();
                $this->resolveInventoryAccount($store);
            }
            $store->is_active = $active;
            $store->updated_by = $user->id;
            $store->save();
            $this->audit($user, $store, 'store_status_changed', ['is_active' => $active]);

            return $store;
        }, 5);
    }

    public function setDefault(User $user, int $id): Store
    {
        $this->authorize($user, 'can_edit');

        return DB::transaction(function () use ($user, $id) {
            Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            $store = Store::lockForUpdate()->findOrFail($id);
            $this->resolveInventoryAccount($store);
            $old = Store::where('is_default_receiving', true)->pluck('id')->all();
            Store::where('is_default_receiving', true)->whereKeyNot($id)->update(['is_default_receiving' => false, 'updated_by' => $user->id, 'updated_at' => now()]);
            $store->is_default_receiving = true;
            $store->updated_by = $user->id;
            $store->save();
            $this->audit($user, $store, 'store_default_changed', ['previous_default_ids' => $old]);

            return $store;
        }, 5);
    }

    public function assertNoDependencies(Store $store): void
    {
        // No inventory engine exists in this hospital database yet. Fail closed once any location-linked operations exist.
        foreach (Schema::getTables(DB::getDriverName() === 'sqlite' ? null : DB::connection()->getDatabaseName()) as $table) {
            if (($table['schema'] ?? DB::connection()->getDatabaseName()) !== DB::connection()->getDatabaseName() && DB::getDriverName() !== 'sqlite') {
                continue;
            }
            $name = $table['name'];
            if (in_array($name, ['stores', 'accounting_settings'], true)) {
                continue;
            }
            $columns = Schema::getColumnListing($name);
            foreach (array_intersect($columns, ['store_id', 'receiving_store_id', 'source_store_id', 'destination_store_id', 'from_store_id', 'to_store_id']) as $column) {
                if (DB::table($name)->where($column, $store->id)->exists()) {
                    throw new \DomainException('This store has stock or operational references. Resolve them through a controlled migration before deactivation or a type change.');
                }
            }
        }
    }

    public function initializeDefaults(): void
    {
        DB::transaction(function () {
            Menu::where('name', 'Procurement')->lockForUpdate()->firstOrFail();
            foreach ([['Central Store', 'central', '110303'], ['Pharmacy Store', 'pharmacy', '110301'], ['Medical Supplies Store', 'medical_supplies', '110302']] as [$name,$type,$code]) {
                if (Store::where('name_key', Store::nameKey($name))->exists()) {
                    continue;
                }
                $account = $this->eligibleAccounts()->where('account_code', $code)->firstOrFail();
                $this->write(null, ['name' => $name, 'store_type' => $type, 'department_id' => null, 'responsible_employee_id' => null, 'location' => null, 'description' => null, 'inventory_account_id' => $account->id, 'is_active' => true, 'is_default_receiving' => $type === 'central' && ! Store::where('is_default_receiving', true)->exists()]);
            }
        }, 5);
    }

    private function audit(User $user, Store $store, string $action, array $after): void
    {
        AccountingAuditLog::create(['module' => 'procurement', 'action' => $action, 'record_type' => Store::class, 'record_id' => $store->id, 'user_id' => $user->id, 'after_data' => $after]);
    }
}
