@extends('layouts.app')
@section('title', $label)
@push('styles')<link rel="stylesheet" href="{{ asset('css/pathology.css').'?v='.filemtime(public_path('css/pathology.css')) }}">@endpush
@php
    $isSample = $type === 'sample_type';
    $singular = ['sample_type' => 'Sample Type', 'injection' => 'Injection', 'container' => 'Container'][$type];
    $editing = $records->firstWhere('id', (int) request('edit'));
@endphp
@section('content')
<div class="lb-page">
    @include('pathology._head', ['title' => $label, 'nav' => [], 'note' => $singular.' list used at Sample Collection.'.($isSample ? ' Pathology Master tests use the same sample types.' : '')])
    <div class="lb-master">
        @if($editing ? $canEdit : $canCreate)
        <form class="lb-card" method="post" action="{{ $editing ? route('pathology.masters.'.$type.'.update', $editing->id) : route('pathology.masters.'.$type.'.store') }}">
            @csrf @if($editing) @method('PUT') @endif
            <h2 style="margin:0;font-size:16px">{{ $editing ? 'Edit '.$singular : 'Add '.$singular }}</h2>
            @if($isSample)<label>Code<input name="sample_code" value="{{ old('sample_code', $editing?->sample_code) }}" maxlength="30" required placeholder="e.g. BLOOD"></label>@endif
            <label>Name<input name="{{ $column }}" value="{{ old($column, $editing?->{$column}) }}" maxlength="150" required placeholder="{{ ['sample_type' => 'e.g. Blood', 'injection' => 'e.g. 5 ml', 'container' => 'e.g. Urine Container'][$type] }}"></label>
            <label>Description<textarea name="description" rows="2" maxlength="1000">{{ old('description', $editing?->description) }}</textarea></label>
            <label class="lb-check"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $editing?->is_active ?? true))> Active</label>
            <div class="lb-actions">@if($editing)<a class="lb-btn lb-btn-light" href="{{ route('pathology.masters.'.$type) }}">Cancel</a>@endif<button class="lb-btn" type="submit">{{ $editing ? 'Save' : 'Add' }}</button></div>
        </form>
        @endif
        <section class="lb-card lb-scroll">
            <table class="lb-table">
                <thead><tr><th>Sr. No.</th>@if($isSample)<th>Code</th>@endif<th>Name</th><th>Description</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($records as $r)
                    <tr style="background:{{ $loop->odd ? '#f6f9fb' : '#fff' }}">
                        <td>{{ $loop->iteration }}</td>@if($isSample)<td>{{ $r->sample_code }}</td>@endif
                        <td>{{ $r->{$column} }}</td><td>{{ $r->description }}</td>
                        <td><span class="lb-badge {{ $r->is_active ? 'lb-badge-on' : 'lb-badge-off' }}">{{ $r->is_active ? 'Active' : 'Inactive' }}</span></td>
                        <td>@if($canEdit)<a class="lb-btn lb-btn-sm lb-btn-light" href="{{ route('pathology.masters.'.$type, ['edit' => $r->id]) }}">Edit</a>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="lb-empty">Nothing registered yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </section>
    </div>
</div>
@endsection
