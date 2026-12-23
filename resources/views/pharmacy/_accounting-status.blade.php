@if($accountingIssues)
<div class="ph-alert report-controls" role="alert">
    <strong>Pharmacy accounting setup needs attention</strong>
    @foreach($accountingIssues as $issue)<p>{{ $issue }}</p>@endforeach
    @if(app(\App\Services\PermissionService::class)->can(auth()->user(), 'accounting.settings.index', 'can_view'))
        <a class="ph-link" href="{{ route('accounting.settings.index') }}">Open Accounting Settings</a>
    @endif
</div>
@endif
