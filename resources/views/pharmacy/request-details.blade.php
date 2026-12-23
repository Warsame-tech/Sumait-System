@extends('layouts.app')
@section('title','Requested Medicine Details')
@section('content')
<div class="ph-page"><h1>Requested Medicine Details</h1>@include('pharmacy._nav')
<div class="ph-card"><div class="ph-meta"><strong>{{ $orders->first()->patient->uhid }} — {{ $orders->first()->patient->full_name }}</strong><span>{{ $order->created_at->format('d M Y') }}</span></div><div class="ph-meta"><span>Doctor: {{ $orders->first()->doctor?->employee?->full_name }}</span><span>{{ $orders->first()->consultation?->consultation_no ?? $orders->first()->inpatientAdmission?->admission_number }} · {{ $order->details['store']??'' }}</span><strong>Medicines: {{ $orders->count() }}</strong></div></div>
<div class="ph-card ph-scroll"><table class="ph-table"><thead><tr><th>Medicine / Reference</th><th>Dosage / Instructions</th><th>Recorded Total</th><th>Confirmed Physical Units</th><th>Previously Dispensed</th><th>Remaining Units</th><th>Status</th></tr></thead><tbody>
@foreach($orders as $line)<tr><td>{{ $line->details['text'] }}<small>{{ $line->reference }}</small></td><td>{{ $line->details['instructions']??$line->details['frequency']??'' }}<small>{{ $line->details['days']??'' }} days</small></td><td>{{ $line->details['quantity']??'—' }}<small>{{ ($line->details['quantity_basis']??'')==='administrations'?'Scheduled doses':($line->details['unit']??'') }}</small></td><td>{{ $line->fulfillment['physical_quantity']??'Not confirmed' }}</td><td>{{ $line->fulfillment['dispensed'] }}</td><td>{{ $line->fulfillment['remaining']??'Not confirmed' }}</td><td>{{ $line->fulfillment['fulfillment_status'] }}</td></tr>@endforeach
</tbody></table></div>
<div class="ph-nav"><a href="{{ route('pharmacy.requests.index') }}">Back to Requested Medicines</a>
@if($orders->contains(fn($line)=>$line->status!=='cancelled'&&$line->fulfillment['remaining']!=='0.000') && app(\App\Services\PermissionService::class)->can(auth()->user(),'pharmacy.sales.index','can_create'))
<a class="ph-primary" href="{{ route('pharmacy.sales.create',['consultation_id'=>$order->consultation_id,'order_id'=>$order->inpatient_admission_id?$order->id:null,'store_id'=>$order->details['store_id'],'request_date'=>$order->created_at->toDateString()]) }}">Open Dispensing</a>
@endif</div></div>
@endsection
