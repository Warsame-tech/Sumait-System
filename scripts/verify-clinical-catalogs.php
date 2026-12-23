<?php
// Local read-only catalog integration check. No patient, order or inventory writes.
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use App\Models\{PathologyTest, DiagnosticTest, Item, Store, User};
use App\Services\Clinical\ClinicalCatalog;
$result=['database_driver'=>config('database.default'),'selectable_lab_tests'=>PathologyTest::selectable()->count(),'selectable_radiology_tests'=>DiagnosticTest::selectable()->count(),'selectable_medicines'=>Item::selectable()->where('item_type','medicine')->count(),'pharmacy_stores'=>Store::active()->where('store_type','pharmacy')->get(['id','name'])->toArray()];
$user=User::whereHas('group',fn($q)=>$q->where('name','Doctor'))->where('is_active',true)->whereNotNull('employee_id')->first();
if($user){$catalog=app(ClinicalCatalog::class);$store=$catalog->stores($user)->first();$result['laboratory_search_results']=count($catalog->search($user,'laboratory','',null));$result['radiology_search_results']=count($catalog->search($user,'radiology','',null));$result['medicine_search_results']=$store?count($catalog->search($user,'prescription','',$store->id)):0;}
echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
