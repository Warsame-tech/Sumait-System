{{-- Patient Chart window (the daily activity sheet): four timed readings per vital for one day, and a graph of the day. --}}
@php($sheetParams = \App\Services\Nursing\NursingActivitySheet::PARAMETERS)
<dialog class="ns-sr ns-das" id="nsActivitySheet" aria-labelledby="nsDasTitle" data-sheet="{{ route('nursing.activity.show', 0) }}">
    <header class="ns-sr-head"><h2 id="nsDasTitle">Patient Chart</h2><button type="button" data-das-close aria-label="Close patient chart">×</button></header>
    <div class="ns-das-body">
        <div class="ns-das-patient">
            <span>Name: <strong data-das="patient">—</strong>,</span>
            <span>IP Number: <strong data-das="number">—</strong>,</span>
            <span>Date: <strong data-das="date">—</strong>,</span>
            <label>Change Date: <input type="date" id="nsDasDate" aria-label="Change date"></label>
            <small data-das="bed"></small>
        </div>
        <div class="ns-das-scroll">
            <table class="ns-das-table">
                <colgroup>@foreach($sheetParams as $key => $p)<col class="ns-das-col-time"><col class="ns-das-col-data{{ $key === 'blood_pressure' ? ' ns-das-col-bp' : '' }}">@endforeach</colgroup>
                <thead>
                    <tr>@foreach($sheetParams as $key => [$label])<th colspan="2" class="ns-das-group">{{ $label }}@if($loop->last)<button type="button" class="ns-sr-primary ns-sr-small" id="nsDasSave">Save</button>@endif</th>@endforeach</tr>
                    <tr>@foreach($sheetParams as $key => $p)<th class="ns-das-sub">Time</th><th class="ns-das-sub">Data</th>@endforeach</tr>
                </thead>
                <tbody>
                @for($slot = 0; $slot < \App\Services\Nursing\NursingActivitySheet::SLOTS; $slot++)
                    <tr>@foreach($sheetParams as $key => [$label, $unit, $min, $max])
                        <td class="ns-das-time"><input type="time" data-p="{{ $key }}" data-slot="{{ $slot }}" data-f="time" aria-label="{{ $label }} time, row {{ $slot + 1 }}"></td>
                        <td class="ns-das-data"><span class="ns-das-cell">
                            @if($key === 'blood_pressure')
                                <span class="ns-das-bp"><input type="number" step="any" min="{{ $min }}" max="{{ $max }}" placeholder="min" data-p="{{ $key }}" data-slot="{{ $slot }}" data-f="value" aria-label="Blood pressure min, row {{ $slot + 1 }}"><input type="number" step="any" min="{{ $min }}" max="{{ $max }}" placeholder="max" data-p="{{ $key }}" data-slot="{{ $slot }}" data-f="max" aria-label="Blood pressure max, row {{ $slot + 1 }}"></span>
                            @else
                                <input type="number" step="any" min="{{ $min }}" max="{{ $max }}" data-p="{{ $key }}" data-slot="{{ $slot }}" data-f="value" aria-label="{{ $label }}, row {{ $slot + 1 }}">
                            @endif
                            <small>{{ $unit }}</small></span></td>
                    @endforeach</tr>
                @endfor
                </tbody>
            </table>
        </div>
        <section class="ns-das-graph" aria-label="Graph of the day's readings">
            <header><h3>Graph Between Time And Temperature / Heart Rate / Blood Pressure / Respiratory Rate / SPO / CVP</h3>
                <div><button type="button" class="ns-sr-primary ns-sr-small" id="nsDasRefresh">Refresh</button><button type="button" class="ns-sr-primary ns-sr-small" id="nsDasPrint">Print</button></div></header>
            <div class="ns-das-chart" id="nsDasChart"></div>
            <ul class="ns-das-legend" id="nsDasLegend"></ul>
        </section>
    </div>
    <footer class="ns-sr-foot"><small id="nsDasMessage" role="status"></small><button type="button" class="ns-sr-primary" data-das-close>Close</button></footer>
</dialog>
@push('scripts')<script src="{{ asset('js/nursing-activity-sheet.js').'?v='.filemtime(public_path('js/nursing-activity-sheet.js')) }}" defer></script>@endpush
