<?php
require dirname(__DIR__).'/vendor/autoload.php';$app=require dirname(__DIR__).'/bootstrap/app.php';$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB,Schema};
$task=$argv[1]??'1';$dir=storage_path('app/audits/procurement-2026-11-04');if(!is_dir($dir))mkdir($dir,0777,true);
$tables=['item_categories','items','suppliers','purchase_requests','purchase_request_items','rfqs','rfq_items','rfq_suppliers','supplier_quotations','supplier_quotation_items','purchase_orders','purchase_order_items','goods_receipts','goods_receipt_items','inventory_batches','inventory_movements','store_transfers','store_transfer_items','supplier_invoices','supplier_invoice_items','supplier_payments','supplier_payment_allocations','accounts','accounting_settings','journal_entries','journal_entry_lines'];
$snapshot=[];foreach($tables as $table){if(!Schema::hasTable($table))continue;$hash=hash_init('sha256');$count=0;foreach(DB::table($table)->orderBy('id')->cursor() as $row){hash_update($hash,json_encode($row));$count++;}$snapshot[$table]=['count'=>$count,'sha256'=>hash_final($hash)];}
$baseline=$dir.'/baseline.json';if(!is_file($baseline))file_put_contents($baseline,json_encode($snapshot,JSON_PRETTY_PRINT));
$checks=[];
if($task==='1'){
 foreach(['item_categories'=>'code','items'=>'item_code','suppliers'=>'supplier_code'] as $table=>$column){$checks[$table]=['rows'=>DB::table($table)->count(),'columns'=>Schema::getColumnListing($table),'duplicate_codes'=>DB::table($table)->selectRaw('LOWER(TRIM('.$column.')) as code, COUNT(*) as count')->groupByRaw('LOWER(TRIM('.$column.'))')->havingRaw('COUNT(*) > 1')->get()->toArray()];}
 $checks['invalid_item_prices']=DB::table('items')->where(fn($q)=>$q->where('purchase_cost','<',0)->orWhere('selling_price','<',0))->count();
 $checks['orphan_item_categories']=DB::table('items as i')->leftJoin('item_categories as c','c.id','=','i.item_category_id')->whereNull('c.id')->count();
 $checks['duplicate_supplier_identity']=DB::table('suppliers')->selectRaw('identity_hash, COUNT(*) as count')->groupBy('identity_hash')->havingRaw('COUNT(*)>1')->get()->toArray();
}
$original=json_decode(file_get_contents($baseline),true);$changed=[];foreach($snapshot as $table=>$value)if(isset($original[$table])&&$original[$table]!==$value)$changed[]=$table;
$result=['task'=>$task,'checked_at'=>now('Africa/Nairobi')->toIso8601String(),'checks'=>$checks,'snapshot'=>$snapshot,'changed_since_baseline'=>$changed];file_put_contents($dir.'/task-'.$task.'.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode(['task'=>$task,'checks'=>$checks,'changed_since_baseline'=>$changed],JSON_PRETTY_PRINT).PHP_EOL;
