@if($admission->intake_details)
    @php($intake = $admission->intake_details)
    <section class="ipd-detail-section"><h3>Admission Details</h3><dl class="ipd-details">
        <div><dt>Admission Type</dt><dd>{{ ucfirst($intake['classification'] ?? '') ?: '—' }}</dd></div>
        <div><dt>Consent Taken</dt><dd>{{ ($intake['consent_taken'] ?? null) === null ? 'Not recorded' : ($intake['consent_taken'] ? 'Yes' : 'No') }}</dd></div>
        <div><dt>Billing Category</dt><dd>{{ ($intake['billing_category'] ?? 'self_pay') === 'company' ? 'Company sponsored' : 'Self-pay' }}</dd></div>
        @if(!empty($intake['billing_room']))<div><dt>Billing Room Rate at Admission</dt><dd>{{ $intake['billing_room']['number'] }} · {{ $intake['billing_room']['code'] }} · USD {{ $intake['billing_room']['base_rate'] }} / {{ str_replace('_', ' ', $intake['billing_room']['billing_basis']) }}</dd></div>@endif
        @if(!empty($intake['billing_room']['override_reason']))<div><dt>Billing Rate Override Reason</dt><dd>{{ $intake['billing_room']['override_reason'] }}</dd></div>@endif
        @if(!empty($intake['referred_by']))<div><dt>Referred By</dt><dd>{{ $intake['referred_by'] }}</dd></div>@endif
        @if(!empty($intake['order_of']))<div><dt>Order Of</dt><dd>{{ $intake['order_of'] }}</dd></div>@endif
        @if(!empty($intake['authorized_by']))<div><dt>Authorized By</dt><dd>{{ $intake['authorized_by']['name'] }}</dd></div>@endif
        @foreach(['third_doctor' => 'Consulting Doctor 3', 'rmo' => 'RMO', 'supervisor' => 'Supervisor', 'nurse' => 'Nurse'] as $key => $label)
            @if(!empty($intake[$key]))<div><dt>{{ $label }}</dt><dd>{{ $intake[$key]['name'] }}</dd></div>@endif
        @endforeach
        @if(!empty($intake['diagnoses']))<div class="ipd-span"><dt>Diagnosis</dt><dd>{{ collect($intake['diagnoses'])->map(fn ($d) => $d['name'].(!empty($d['code']) ? ' ('.$d['code'].')' : ''))->join(', ') }}</dd></div>@endif
        @if(!empty($intake['emergency_contact']))<div class="ipd-span"><dt>Emergency Contact</dt><dd>{{ $intake['emergency_contact']['name'] }} · {{ $intake['emergency_contact']['phone'] }}<br>{{ $intake['emergency_contact']['address'] ?? '' }}</dd></div>@endif
        @if(!empty($intake['mlc']))<div><dt>MLC Number / Type</dt><dd>{{ $intake['mlc']['number'] }} / {{ $intake['mlc']['type'] }}</dd></div>@endif
        @if(!empty($intake['company']))
            <div><dt>Company</dt><dd>{{ $intake['company']['name'] }}</dd></div><div><dt>Employee Name / Code</dt><dd>{{ $intake['company']['employee_name'] }} / {{ $intake['company']['employee_code'] }}</dd></div>
            <div><dt>Designation</dt><dd>{{ $intake['company']['designation'] ?: '—' }}</dd></div><div><dt>Patient / Company Contribution</dt><dd>{{ $intake['company']['patient_percentage'] }}% / {{ $intake['company']['company_percentage'] }}%</dd></div>
        @endif
    </dl></section>
@endif
@if($admission->deposit_journal_id)
    <section class="ipd-detail-section"><h3>Admission Deposit Receipt</h3><dl class="ipd-details"><div><dt>Amount Received</dt><dd>USD {{ $admission->deposit_amount }}</dd></div><div><dt>Receipt Account</dt><dd>{{ $admission->deposit_snapshot['receipt_account'] }}</dd></div><div><dt>Journal</dt><dd>{{ $admission->deposit_snapshot['journal_number'] }}</dd></div><div><dt>Received At (EAT)</dt><dd>{{ \Carbon\CarbonImmutable::parse($admission->deposit_snapshot['collected_at'])->timezone(config('app.timezone'))->format('d M Y H:i:s') }}</dd></div><div><dt>Reference</dt><dd>{{ $admission->deposit_snapshot['reference'] ?: '—' }}</dd></div><div><dt>Received By</dt><dd>{{ $admission->deposit_snapshot['collected_by_name'] }}</dd></div></dl><p class="ipd-controls"><a class="ipd-link" href="{{ route('patients.inpatient-admission.deposit-receipt', ['patient' => $admission->patient_id, 'admission' => $admission->id]) }}" target="_blank" rel="noopener">Print Deposit Receipt</a></p></section>
@endif
