@extends('layouts.app')
@section('title','Sales & Dispensing')
@section('content')
<div class="ph-page ph-sale-page">
<div class="ph-sale-heading"><div><span class="ph-eyebrow">Pharmacy · Sales & Dispensing</span><h1>{{ $orders->isNotEmpty()?'Doctor Prescription':'Walk-in / Counter Sale' }}</h1></div><a class="ph-link" href="{{ route('pharmacy.requests.index') }}">Back to Requests</a></div>
@include('pharmacy._nav')
@include('pharmacy._accounting-status')
<section class="ph-card ph-sale-context">
@if($orders->isNotEmpty())
<div class="ph-context-item"><span>Patient</span><strong>{{ $orders->first()->patient->full_name }}</strong><small>{{ $orders->first()->patient->uhid }}</small></div>
<div class="ph-context-item"><span>Requested doctor</span><strong>{{ $orders->first()->doctor?->employee?->full_name }}</strong><small>{{ $orders->first()->consultation?->consultation_no ?? $orders->first()->inpatientAdmission?->admission_number }}</small></div>
<div class="ph-context-item"><span>Prescription</span><strong>{{ request('request_date')?\Carbon\CarbonImmutable::parse(request('request_date'))->format('d M Y'):$orders->first()->created_at->format('d M Y') }}</strong><small>{{ $orders->count() }} medicines</small></div>
@else<div class="ph-context-item"><span>Customer type</span><strong>Counter Sale</strong><small>Registered patient or outside customer</small></div>@endif
<form method="get" class="ph-location-form"><label for="saleLocation">Pharmacy location</label><select id="saleLocation" name="store_id" onchange="this.form.submit()">@foreach($stores as $s)<option value="{{ $s->id }}" @selected($storeId==$s->id)>{{ $s->name }}</option>@endforeach</select>@if($orders->isNotEmpty())<input type="hidden" name="consultation_id" value="{{ $orders->first()->consultation_id }}">@endif @if($orders->isNotEmpty() && $orders->first()->inpatient_admission_id)<input type="hidden" name="order_id" value="{{ $orders->first()->id }}">@endif @if(request('request_date'))<input type="hidden" name="request_date" value="{{ request('request_date') }}">@endif</form>
</section>
<form id="pharmacySaleForm" method="post" action="{{ $sale?route('pharmacy.sales.update',$sale):route('pharmacy.sales.store') }}" data-patient-url="{{ route('pharmacy.patients') }}">
@csrf @if($sale)@method('put')@endif
<input type="hidden" name="intent" value="{{ $canComplete?'complete':'draft' }}">
<input type="hidden" name="request_key" value="{{ $sale?->request_key??old('request_key',(string)Str::uuid()) }}"><input type="hidden" name="source" value="{{ $orders->isNotEmpty()?'prescription':'walk_in' }}"><input type="hidden" name="store_id" value="{{ $storeId }}">
@if($orders->isEmpty())<section class="ph-card"><h2>Customer Details</h2><div class="ph-field-grid"><label>Registered patient (optional)<input id="patientSearch" placeholder="Search UHID or name" autocomplete="off"><select name="patient_id" id="patientChoice"><option value="">Outside / walk-in customer</option>@if($sale?->patient)<option value="{{ $sale->patient_id }}" selected>{{ $sale->patient->uhid }} — {{ $sale->patient->full_name }}</option>@endif</select></label><label>Outside customer name<input name="customer_name" value="{{ old('customer_name',$sale?->customer_name) }}" placeholder="Customer name"></label><label>Phone<input name="customer_phone" value="{{ old('customer_phone',$sale?->customer_phone) }}" placeholder="Phone number"></label></div></section>@endif
<section class="ph-card"><div class="ph-section-heading"><div><h2>Requested Medicines</h2></div><label class="ph-medicine-search" for="medicineSearch">Find medicine<input id="medicineSearch" placeholder="Search medicine name or code"></label></div>
<div class="ph-compact-scroll"><table id="dispenseLines" class="ph-compact-table"><thead><tr><th class="ph-select-col">✓</th><th class="ph-name-col">Medicine / Instructions</th><th>Requested Qty</th><th title="Valid stock in the selected Pharmacy Store">In stock</th><th>Actual units now</th><th>Price USD</th><th>Discount USD</th><th>Total USD</th><th></th></tr></thead><tbody>
@foreach($lines as $line)
@php
$m=$line['item'];$o=$line['order'];$saved=$line['saved'];$f=$line['fulfillment'];$i=$loop->index;
$available=$stock->get($m->id,collect())->reduce(fn($t,$b)=>$t->plus(\Brick\Math\BigDecimal::max(0,$b->on_hand_quantity)),\Brick\Math\BigDecimal::zero());
$outOfStock=!$available->isGreaterThan(0);
$blocked=$outOfStock||(!$o&&$m->requires_prescription)||($o&&($f['remaining']==='0.000'||$f['physical_quantity']===null));
$requested=$o?->details['quantity']??null;
$defaultQuantity=$blocked?null:($saved?->quantity??($o?$f['remaining']:null));
if($saved===null && $defaultQuantity!==null)$defaultQuantity=(string)\Brick\Math\BigDecimal::min($available,$defaultQuantity)->toScale(3);
if($defaultQuantity!==null && \Brick\Math\BigDecimal::of((string)$defaultQuantity)->isLessThanOrEqualTo(0))$defaultQuantity=null;
$defaultSelected=$saved!==null||($o&&$f['physical_quantity']!==null&&!$blocked);
@endphp
<tr data-available="{{ $available }}" data-requested="{{ $requested }}" data-dispensed="{{ $f['dispensed']??'0' }}" data-unit="{{ $m->unit }}" data-price="{{ $m->selling_price }}" data-medicine="{{ Str::lower($m->name.' '.$m->item_code) }}">
<td><input type="checkbox" name="items[{{ $i }}][include]" value="1" aria-label="Include {{ $m->name }}" @checked(old('items.'.$i.'.include',$defaultSelected)) @disabled($blocked)><input type="hidden" name="items[{{ $i }}][item_id]" value="{{ $m->id }}">@if($o)<input type="hidden" name="items[{{ $i }}][order_id]" value="{{ $o->id }}">@endif</td>
<td class="ph-medicine-cell"><strong>{{ $m->name }}</strong><small>{{ $m->unit }}@if($o) · {{ $o->details['instructions']??$o->details['frequency']??'' }} · {{ $o->details['days']??'' }} days @elseif($m->requires_prescription) · Prescription required @endif</small>@if($o)<small>Dispensed {{ $f['dispensed'] }} · Left {{ $f['remaining']??'Invalid requested quantity' }}</small>@endif</td>
<td class="ph-requested-quantity">@if($o)<strong>{{ $requested??'—' }}</strong><small>{{ $m->unit }}</small>@else—@endif</td>
<td class="ph-stock-cell">@if($outOfStock)<span class="ph-unavailable" title="No valid {{ $m->name }} stock is recorded in the selected Pharmacy Store">Stock ma jiro</span>@else<strong class="ph-number">{{ $available }}</strong><small>{{ $m->unit }}</small>@endif</td>

<td><input aria-label="Actual units for {{ $m->name }}" type="number" step="0.001" min="0.001" max="{{ $available }}" name="items[{{ $i }}][quantity]" value="{{ old('items.'.$i.'.quantity',$defaultQuantity) }}" placeholder="{{ $outOfStock?'No stock':'Qty' }}" @disabled($blocked) data-selected-required></td>
<td class="ph-number">{{ $m->selling_price??'Not set' }}</td>
<td><input aria-label="Discount for {{ $m->name }}" type="number" min="0" step="0.01" name="items[{{ $i }}][discount]" value="{{ old('items.'.$i.'.discount',$saved?->discount_amount??'0.00') }}"></td>
<td class="ph-number"><strong data-line-net>0.00</strong></td>
<td><button type="button" class="ph-options-button" data-open-options aria-label="Batch options for {{ $m->name }}">⋯</button><dialog class="ph-batch-dialog"><div class="ph-batch-dialog-body"><h2>{{ $m->name }}</h2><label>Batch allocation<select name="items[{{ $i }}][preferred_batch_id]"><option value="">Automatic FEFO</option>@foreach($stock->get($m->id,collect()) as $batch)@if(\Brick\Math\BigDecimal::of($batch->on_hand_quantity)->isGreaterThan(0))<option value="{{ $batch->id }}" @selected(old('items.'.$i.'.preferred_batch_id',$saved?->preferred_batch_id)==$batch->id)>{{ $batch->batch_no }} · {{ $batch->expiry_date??'No expiry' }} · {{ $batch->on_hand_quantity }}</option>@endif @endforeach</select></label><label>Override reason (approval required)<input name="items[{{ $i }}][override_reason]" value="{{ old('items.'.$i.'.override_reason',$saved?->override_reason) }}" placeholder="Explain the batch preference"></label><button type="button" data-close-options>Done</button></div></dialog></td>
</tr>
@endforeach
</tbody></table></div></section>
<section class="ph-card ph-payment-panel"><h2>Payment Summary</h2><div id="dispenseEstimate" class="ph-sale-totals" aria-live="polite"><div><span>Gross amount</span><strong data-estimate="gross">USD 0.00</strong></div><div><span>Discount</span><strong data-estimate="discount">USD 0.00</strong></div><div class="ph-net-total"><span>Net payable</span><strong data-estimate="net">USD 0.00</strong></div><div><span>Outstanding</span><strong data-estimate="outstanding">USD 0.00</strong></div></div>
<div class="ph-field-grid ph-payment-fields"><label>Receipt account<select name="payment_account_id"><option value="">Select configured receipt account</option>@foreach($receipts as $a)<option value="{{ $a->account_id }}" @selected(old('payment_account_id',$sale ? $sale->payment_account_id : $receipts->firstWhere('is_default',true)?->account_id)==$a->account_id)>{{ $a->account->display_name }}</option>@endforeach</select>@if($receipts->isEmpty())<small>No active Pharmacy receipt account configured.</small>@endif</label><label>Amount paid (USD)<input name="paid_amount" type="number" min="0" step="0.01" value="{{ old('paid_amount',$sale?->paid_amount??'0.00') }}" required></label><label>Discount reason<input name="discount_reason" value="{{ old('discount_reason',$sale?->discount_reason) }}" placeholder="Required when a discount is applied"></label></div>
<div class="ph-save-bar"><span class="ph-muted">{{ $canComplete?'Completing dispenses stock and posts accounting.':'Posting permission is required to complete a sale.' }}</span><button type="submit" data-sale-submit>{{ $canComplete?'Complete Sale & Dispense':'Save Draft & Review' }}</button></div></section>
</form></div>
@endsection
@push('styles')<link rel="stylesheet" href="{{ asset('css/pharmacy-sale.css').'?v='.filemtime(public_path('css/pharmacy-sale.css')) }}">@endpush
@push('scripts')<script src="{{ asset('js/pharmacy-sale.js').'?v='.filemtime(public_path('js/pharmacy-sale.js')) }}" defer></script>@endpush
