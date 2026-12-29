{{-- Service Request window: left = new request (service, station, search, selected list); right = this admission's services by category.
     Used by Nursing and the Doctor Dashboard: $panelUrl is the panel address with admission id 0. --}}
<dialog class="ns-sr" id="nsServiceRequest" aria-labelledby="nsSrTitle"
    data-panel="{{ $panelUrl ?? route('nursing.services.panel', 0) }}" data-reload-on-change="{{ $reloadOnChange ?? false ? '1' : '0' }}">
    <header class="ns-sr-head"><h2 id="nsSrTitle">Service Request</h2><button type="button" data-sr-close aria-label="Close service request">×</button></header>
    <div class="ns-sr-patient" id="nsSrPatient">
        <div><span>Admission</span><strong data-sr-field="number">—</strong></div>
        <div><span>Patient</span><strong data-sr-field="patient">—</strong></div>
        <div><span>Room / Bed</span><strong data-sr-field="bed">—</strong></div>
        <label>Ordering Doctor<select id="nsSrDoctor" aria-label="Ordering doctor"></select></label>
    </div>
    <div class="ns-sr-body">
        <section class="ns-sr-left" aria-label="New service request">
            <div class="ns-sr-toolbar">
                <select id="nsSrKind" aria-label="Select service">
                    <option value="">Select Service</option>
                    @foreach(\App\Services\Nursing\NursingWorkspace::KINDS as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                </select>
                <select id="nsSrStation" aria-label="Select station" disabled>
                    <option value="">Select station</option>
                    {{-- Stations are pharmacy stores only: Pharmacy Dispensing serves pharmacy-type stores. --}}
                    @php($stations = $stores->where('store_type', 'pharmacy')->values())
                    @foreach($stations as $store)<option value="{{ $store->id }}">{{ $stations->count() > 1 ? 'Pharmacy — '.$store->name : 'Pharmacy' }}</option>@endforeach
                </select>
                <button type="button" class="ns-sr-primary" id="nsSrSubmit" disabled>Approve</button>
            </div>
            <div class="ns-sr-search">
                <input id="nsSrSearch" type="search" maxlength="100" placeholder="Search service name or code" autocomplete="off" aria-label="Search service">
                <button type="button" id="nsSrSearchButton" aria-label="Search"><svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg></button>
                <div class="ns-sr-results" id="nsSrResults" role="listbox" hidden></div>
            </div>
            <div class="ns-sr-list" id="nsSrList" aria-live="polite">
                <p class="ns-sr-empty" id="nsSrEmpty"><b>!</b> Please Add Service.</p>
            </div>
            <p class="ns-sr-note" id="nsSrMedNote" hidden>{{ $medNote ?? 'Approved medicines go straight to Pharmacy for dispensing under the selected ordering doctor.' }}</p>
        </section>
        <section class="ns-sr-right" id="nsSrGroups" aria-label="Requested services by category">
            @foreach(\App\Services\Nursing\NursingWorkspace::KINDS as $key => $label)
                <details class="ns-sr-group" data-group="{{ $key }}"><summary>{{ $label }} <span class="ns-sr-count">0</span></summary><div class="ns-sr-items"><p class="ns-sr-none">No {{ strtolower($label) }} requested.</p></div></details>
            @endforeach
        </section>
    </div>
    <footer class="ns-sr-foot"><small id="nsSrMessage" role="status"></small><button type="button" class="ns-sr-primary" data-sr-close>Close</button></footer>
</dialog>
@push('scripts')<script src="{{ asset('js/nursing-service-request.js').'?v='.filemtime(public_path('js/nursing-service-request.js')) }}" defer></script>@endpush
