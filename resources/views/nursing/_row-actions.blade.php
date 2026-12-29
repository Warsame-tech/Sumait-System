{{-- One horizontal row of patient buttons, used on the Nursing Dashboard and the Doctor Dashboard. --}}
<div class="ns-row-actions" role="group" aria-label="Actions for {{ $a->patient?->full_name }}">
    @if($canRequests)<button type="button" class="ns-button ns-small" data-service-request="{{ $a->id }}">Service Request</button>@endif
    @if($canChart)<button type="button" class="ns-button ns-small" data-activity-sheet="{{ $a->id }}">Patient Chart</button>@endif
    @if($canTransfer)<button type="button" class="ns-button ns-small" data-transfer-patient="{{ $a->id }}">Transfer Patient</button><button type="button" class="ns-button ns-small" data-change-doctor="{{ $a->id }}">Transfer Doctor</button>@endif
    @if($canChart)<button type="button" class="ns-button ns-small" data-discharge="{{ $a->id }}">Discharge Intimation</button><button type="button" class="ns-button ns-small" data-document="{{ $a->id }}" data-kind="discharge_summary">Discharge Summary</button><button type="button" class="ns-button ns-small" data-document="{{ $a->id }}" data-kind="general">General Template</button><button type="button" class="ns-button ns-small" data-assessment="{{ $a->id }}">Nursing Assessment</button>@endif
</div>
