<?php
namespace App\Services\Clinical;

use App\Models\{ClinicalTerm, DiagnosticTest, Item, PathologyTest, Store, User};
use App\Services\{PermissionService};
use App\Services\Procurement\InventoryAccess;
use Illuminate\Support\Facades\DB;

class ClinicalCatalog
{
    public function masters(string $kind, string $term, int $page = 1, ?string $category = null): array
    {
        $pattern = '%'.addcslashes(ClinicalTerm::normalize($term), '%_\\').'%';
        $rows = ClinicalTerm::where('kind',$kind)->where('is_active',true)
            ->where(fn($q)=>$q->whereRaw('LOWER(name) LIKE ?',[$pattern])->orWhereRaw('LOWER(code) LIKE ?',[$pattern]))
            ->when($category, fn($q)=>$q->where('category',$category))
            ->orderBy('sort_order')->orderBy('name')->orderBy('id')->offset(($page-1)*30)->limit(31)->get();
        return ['results'=>$rows->take(30)->map(fn($row)=>['id'=>$row->id,
            'text'=>($row->code ? $row->code.' — ' : '').$row->name])->values()->all(),
            'pagination'=>['more'=>$rows->count()>30]];
    }

    public function stores(User $user)
    {
        $ids = Store::active()->where('store_type', 'pharmacy')->pluck('id');
        if (app(PermissionService::class)->canAny($user, 'procurement.stock-movements.index', ['can_view'])
            || app(PermissionService::class)->can($user, 'procurement.inventory.index')) {
            $ids = $ids->merge(app(InventoryAccess::class)->stores($user)->active()->pluck('id'))->unique();
        }
        return Store::active()->whereIn('id', $ids)->orderByRaw("CASE WHEN store_type = 'pharmacy' THEN 0 ELSE 1 END")->orderBy('id')->get();
    }
    public function search(User $user, string $kind, string $term, ?int $storeId): array
    {
        $term = '%'.addcslashes(trim($term), '%_\\').'%';
        if ($kind === 'laboratory') {
            return PathologyTest::selectable()->with('pathologyGroup')->where(fn ($q) => $q->where('test_name', 'like', $term)->orWhere('service_code', 'like', $term)->orWhereHas('pathologyGroup', fn ($g) => $g->where('group_name', 'like', $term)))
                ->orderBy('test_name')->limit(30)->get()->map(fn ($t) => ['id' => $t->id, 'text' => $t->test_name.' — '.$t->pathologyGroup->group_name.' ('.$t->service_code.')'])->all();
        }
        if ($kind === 'radiology') {
            return DiagnosticTest::selectable()->with('group')->where(fn ($q) => $q->where('test_name', 'like', $term)->orWhere('service_code', 'like', $term)->orWhereHas('group', fn ($g) => $g->where('group_name', 'like', $term)))
                ->orderBy('test_name')->limit(30)->get()->map(fn ($t) => ['id' => $t->id, 'text' => $t->test_name.' — '.$t->group->group_name.' ('.$t->service_code.')'])->all();
        }
        if ($kind === 'prescription') {
            abort_unless($this->stores($user)->contains('id', $storeId), 403, 'Store is not available for prescribing.');
            return Item::selectable()->where('item_type', 'medicine')->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('item_code', 'like', $term))
                ->orderBy('name')->limit(30)->get()->map(function ($item) use ($storeId) {
                    $stock = $this->stock($item->id, $storeId);
                    return ['id' => $item->id, 'text' => $item->name.' ('.$item->item_code.')', 'unit' => $item->unit,
                        'selling_price' => $item->selling_price, 'store_id' => $storeId, ...$stock];
                })->all();
        }
        abort_unless(in_array($kind, ['symptom', 'diagnosis'], true) || array_key_exists($kind, ClinicalTerm::SERVICE_KINDS), 422);
        return DB::table('clinical_terms')->where('kind', $kind)->where('is_active', true)
            ->where(fn ($q) => $q->where('name', 'like', $term)->orWhere('code', 'like', $term))->orderBy('sort_order')->orderBy('name')->limit(30)->get()
            ->map(fn ($t) => ['id' => $t->id, 'text' => trim(($t->code ? $t->code.' — ' : '').$t->name), 'price' => $t->price ?? null, 'category' => $t->category ?? null])->all();
    }
    public function stock(int $itemId, int $storeId): array
    {
        // Same signed inventory ledger as Stock Movement, scoped to store and batch.
        $rows = DB::table('inventory_movements as m')->leftJoin('inventory_batches as b', 'b.id', '=', 'm.inventory_batch_id')
            ->where('m.item_id', $itemId)->where('m.store_id', $storeId)
            ->groupBy('m.inventory_batch_id', 'b.batch_no', 'b.expiry_date')
            ->selectRaw('m.inventory_batch_id, b.batch_no, b.expiry_date, SUM(m.quantity) as balance')->get();
        $batches = $rows->filter(fn ($b) => (float) $b->balance > 0 && (!$b->expiry_date || $b->expiry_date >= today()->toDateString()))->values();
        return ['available' => round($batches->sum(fn ($b) => (float) $b->balance), 3), 'batches' => $batches->all()];
    }
    public function resolve(User $user, string $kind, array $line): array
    {
        $id = (int) ($line['id'] ?? 0);
        if (array_key_exists($kind, ClinicalTerm::KINDS)) {
            $term = ClinicalTerm::where('kind',$kind)->where('is_active',true)->find($id);
            abort_unless($term,422,'Select an active '.str_replace('_',' ',$kind).' from Clinical Masters.');
            return ['id'=>$term->id, 'text'=>$term->name, 'code'=>$term->code, 'category'=>$term->category,
                'classification'=>$term->classification,'version'=>$term->version,
                'primary'=>(bool)($line['primary'] ?? false), 'diagnosis_type'=>$line['diagnosis_type'] ?? 'secondary',
                'finding'=>$line['finding'] ?? '', 'severity'=>$line['severity'] ?? '', 'notes'=>$line['notes'] ?? ''];
        }
        if ($kind === 'procedure') {
            if (!$id) {
                $name = trim((string) ($line['text'] ?? ''));
                abort_unless($name !== '' && mb_strlen($name) <= 180, 422, 'Enter a valid clinical term.');
                $key = mb_strtolower(preg_replace('/\s+/u', ' ', $name));
                DB::table('clinical_terms')->insertOrIgnore(['kind' => $kind, 'name' => $name, 'name_key' => $key, 'created_by' => $user->id, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
                $id = DB::table('clinical_terms')->where('kind', $kind)->where('name_key', $key)->value('id');
            }
            $t = DB::table('clinical_terms')->where('kind', $kind)->where('is_active', true)->find($id);
            abort_unless($t, 422, 'Clinical term is unavailable.');
            return ['id' => $t->id, 'text' => $t->name, 'code' => $t->code, 'primary' => (bool) ($line['primary'] ?? false), 'notes' => $line['notes'] ?? '']
                + (isset($t->price) ? ['price' => $t->price] : []);
        }
        if (array_key_exists($kind, ClinicalTerm::SERVICE_KINDS)) {
            // OT procedures, packages, other charges and doctor visits come only from their masters.
            $t = ClinicalTerm::where('kind', $kind)->where('is_active', true)->find($id);
            abort_unless($t, 422, 'Select an active service from the '.ClinicalTerm::SERVICE_KINDS[$kind].'.');
            return ['id' => $t->id, 'text' => $t->name, 'code' => $t->code, 'category' => $t->category, 'price' => $t->price, 'notes' => $line['notes'] ?? ''];
        }
        if ($kind === 'laboratory') {
            $t = PathologyTest::selectable()->with('pathologyGroup')->find($id);
            abort_unless($t, 422, 'Laboratory test is unavailable.');
            return ['id' => $id, 'text' => $t->test_name, 'code' => $t->service_code, 'group' => $t->pathologyGroup->group_name];
        }
        if ($kind === 'radiology') {
            $t = DiagnosticTest::selectable()->with('group')->find($id);
            abort_unless($t, 422, 'Radiology test is unavailable.');
            return ['id' => $id, 'text' => $t->test_name, 'code' => $t->service_code, 'group' => $t->group->group_name];
        }
        $item = Item::selectable()->where('item_type', 'medicine')->find($id);
        abort_unless($item, 422, 'Medicine is unavailable in Item Master.');
        $store = $this->stores($user)->firstWhere('id', (int) ($line['store_id'] ?? 0));
        abort_unless($store, 422, 'Select an authorized pharmacy store.');
        $frequency = config('clinical.frequencies')[$line['frequency'] ?? ''] ?? null;
        if ($frequency) {
            $line['instructions'] = trim($line['instructions'] ?? '') ?: $frequency[0];
            if ($frequency[1] !== null && !empty($line['days'])) {
                // Count scheduled administrations, never infer tablets, mL or bottles per dose.
                $line['quantity'] = round((float)$line['days'] * $frequency[1], 3);
                $line['quantity_basis'] = 'administrations';
            } else $line['quantity_basis'] = 'dispensing_units';
        }
        return array_merge(array_intersect_key($line, array_flip(['dose', 'dose_unit', 'route', 'frequency', 'days', 'quantity', 'quantity_basis', 'instructions', 'strength', 'formulation'])),
            ['id' => $id, 'text' => $item->name, 'code' => $item->item_code, 'unit' => $item->unit, 'store_id' => $store->id, 'store' => $store->name]);
    }
}
