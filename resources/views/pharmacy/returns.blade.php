@extends('layouts.app')
@section('title','Pharmacy Returns')
@section('content')
<div class="ph-page"><h1>Pharmacy Returns</h1>@include('pharmacy._nav')<div class="ph-card ph-scroll"><table class="ph-table"><thead><tr><th>Return</th><th>Date</th><th>Original Sale</th><th>Net refund / credit USD</th><th>Reason</th><th>Journal</th></tr></thead><tbody>@forelse($returns as $r)<tr><td>{{ $r->id }}</td><td>{{ $r->created_at }}</td><td><a href="{{ route('pharmacy.sales.show',$r->pharmacy_sale_id) }}">{{ $r->sale_number }}</a></td><td>{{ $r->refund_amount }}</td><td>{{ $r->reason }}</td><td>{{ $r->journal_entry_id }}</td></tr>@empty<tr><td colspan="6">No returns.</td></tr>@endforelse</tbody></table></div>{{ $returns->links() }}</div>
@endsection
