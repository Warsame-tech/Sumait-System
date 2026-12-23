<?php
// Read-only comparison of existing hospital records before/after the additive clinical installation.
require dirname(__DIR__).'/vendor/autoload.php';
$app=require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\{DB, Schema};
$mode=$argv[1]??'after';
if(!in_array($mode,['before','after'],true))throw new InvalidArgumentException('Use before or after.');
$dir=storage_path('app/audits/clinical-workspace-2026-11-04');if(!is_dir($dir))mkdir($dir,0777,true);
$tables=['patients','consultations','doctors','items','stores','inventory_batches','inventory_movements','accounts','accounting_settings','journal_entries','journal_entry_lines','purchase_orders','purchase_order_items','goods_receipts','goods_receipt_items','store_transfers','store_transfer_items','supplier_invoices','supplier_invoice_items','supplier_payments','supplier_payment_allocations','lab_reference_ranges','pathology_tests','diagnostic_tests'];
$snapshot=[];
foreach($tables as $table){if(!Schema::hasTable($table))continue;$hash=hash_init('sha256');$count=0;foreach(DB::table($table)->orderBy('id')->cursor() as $row){hash_update($hash,json_encode($row,JSON_THROW_ON_ERROR));$count++;}$snapshot[$table]=['rows'=>$count,'sha256'=>hash_final($hash)];}
$path=$dir.'/before.json';
if($mode==='before'){if(is_file($path))throw new RuntimeException('Baseline already exists; refusing to overwrite it.');file_put_contents($path,json_encode($snapshot,JSON_PRETTY_PRINT));echo 'Baseline captured for '.count($snapshot).' existing tables.'.PHP_EOL;exit;}
$before=json_decode(file_get_contents($path),true);$changed=[];foreach($before as $table=>$value)if(($snapshot[$table]??null)!==$value)$changed[]=$table;
$new=[];foreach(['clinical_notes','clinical_revisions','clinical_terms','clinical_orders'] as $t)$new[$t]=Schema::hasTable($t)?DB::table($t)->count():null;
$result=['checked_at'=>now()->toIso8601String(),'existing_tables_checked'=>count($snapshot),'changed_existing_tables'=>$changed,'new_clinical_rows'=>$new];
file_put_contents($dir.'/after.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
if($changed)exit(1);
