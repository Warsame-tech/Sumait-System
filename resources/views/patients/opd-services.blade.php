@extends('layouts.app')

@section('title', 'OPD Services')
@section('page_title', 'OPD Services')

@section('content')
    <div class="space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">OPD Services</h1>
            <a href="{{ route('patients.index') }}" class="rounded-lg border border-[var(--theme-border)] bg-white px-4 py-2 text-sm font-semibold">Back to Patients</a>
        </div>
        @if(session('opd_success'))
            <p role="status" class="rounded-lg border border-[var(--theme-primary)] bg-white p-4">{{ session('opd_success') }}</p>
        @endif
        @if($errors->any())
            <ul role="alert" class="rounded-lg border border-[var(--theme-accent)] bg-white p-4">
                @foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif

        <form method="get" action="{{ route('patients.opd-services', $patient) }}" class="rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-5 shadow-sm">
            <div class="grid items-end gap-4 sm:grid-cols-2 lg:grid-cols-5">
                <div><span class="block text-xs">Patient UHID</span><strong>{{ $patient->uhid }}</strong></div>
                <div><span class="block text-xs">Patient Name</span><strong>{{ $patient->full_name }}</strong></div>
                <div><span class="block text-xs">Age / Sex</span><strong>{{ $patient->age_display }} / {{ ucfirst($patient->gender ?? '') }}</strong></div>
                <div>
                    <label for="opdDoctor" class="block text-xs">Requested Doctor</label>
                    <select name="doctor_id" id="opdDoctor" onchange="this.form.submit()" class="mt-1 w-full rounded-lg border border-[var(--theme-border)] bg-[var(--theme-header-bg)] px-3 py-2 text-sm">
                        <option value="">Select doctor</option>
                        @foreach ($doctors as $doctor)
                            <option value="{{ $doctor->id }}" @selected($doctorId === $doctor->id)>{{ $doctor->employee?->full_name }}</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit">Show Services</button></noscript>
                </div>
                <div>
                    <label for="opdArea" class="block text-xs">Service</label>
                    <select name="service_area" id="opdArea" onchange="this.form.submit()" class="mt-1 w-full rounded-lg border border-[var(--theme-border)] bg-[var(--theme-header-bg)] px-3 py-2 text-sm">
                        <option value="">All services</option>
                        <option value="laboratory" @selected($area === 'laboratory')>Laboratory</option>
                        <option value="radiology" @selected($area === 'radiology')>Imaging</option>
                    </select>
                </div>
            </div>
        </form>

        @if($doctorId && $canCreate && !$combined)
            <a href="{{ route('patients.opd-services', ['patient' => $patient, 'doctor_id' => $doctorId, 'checkout' => 1]) }}"
               class="inline-block rounded-lg bg-[var(--theme-button)] px-4 py-2 text-sm font-semibold text-[color:var(--theme-button-text)]">Bill Requested Services</a>
        @endif

        @if($combined)
            @include('patients.partials.opd-combined-checkout')
        @endif
        <div class="grid items-start gap-4 {{ $doctorId && $area && $canCreate ? 'lg:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]' : '' }}">
        @unless($combined)
        <section class="order-1 min-w-0 overflow-hidden rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] shadow-sm" aria-labelledby="opdRequests">
            <h2 id="opdRequests" class="border-b border-[var(--theme-border)] px-5 py-4 font-bold">{{ $doctorId && $area && $canCreate ? 'OPD Billing' : 'Requested Services' }}</h2>
            @if($doctorId && $area && $canCreate)
                <div class="border-b border-[var(--theme-border)] px-5 py-3">
                    <label for="opdCatalog" class="mb-1 block text-sm font-semibold">Add {{ $area === 'laboratory' ? 'Laboratory' : 'Imaging' }} Service</label>
                    <select id="opdCatalog" class="w-full rounded-lg border border-[var(--theme-border)] px-3 py-2 text-sm">
                        <option value="">Search by service name or code</option>
                        @foreach($catalog as $service)
                            <option value="{{ $service->id }}" data-name="{{ $service->test_name }}" data-fee="{{ $service->standard_price }}" @if(in_array($service->id, old('service_ids', []))) data-restore @endif>{{ $service->test_name }} · {{ $service->service_code }} · USD {{ $service->standard_price }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            @if($doctorId && $area && $canCreate)
                <div class="overflow-x-auto">
                    <div class="min-w-[360px]">
                        <div class="opd-service-line bg-[var(--theme-secondary)] font-semibold text-[color:var(--theme-secondary-text)]">
                            <span>Service Name</span><span>Qty</span><span>Rate</span><span>Total</span>
                        </div>
                        <div id="opdBillingRows" class="min-h-40 max-h-80 overflow-y-auto">
                            @foreach($orders as $order)
                                @php
                                    $fee = $fees[$order->kind]->get($order->selection_key);
                                @endphp
                                <div class="opd-service-line" data-opd-row>
                                    <div class="flex items-start gap-2">
                                        @if(in_array($order->id, $billedIds))
                                            <span class="text-xs">Billed</span>
                                        @elseif($fee !== null)
                                            <input type="checkbox" form="opdBill" name="order_ids[]" value="{{ $order->id }}" data-fee="{{ $fee }}" aria-label="Include {{ $order->details['text'] }}" @checked(in_array($order->id, old('order_ids', [])))>
                                        @endif
                                        <span>{{ $order->details['text'] }}<small class="block">{{ $order->reference }}</small></span>
                                    </div>
                                    <span>1</span><span>{{ $fee ?? '—' }}</span><span data-line-total>{{ $fee ?? '—' }}</span>
                                </div>
                            @endforeach
                            <p id="opdEmpty" class="px-4 py-3 text-sm" @if($orders->isNotEmpty()) hidden @endif>Search above to add a service to this bill.</p>
                        </div>
                    </div>
                </div>
                <div class="grid gap-3 border-t border-[var(--theme-border)] p-4 sm:grid-cols-2">
                    <div class="space-y-2">
                        @if($canApprove)
                            <label class="block text-sm"><input type="checkbox" form="opdBill" name="approve_discount" value="1" @checked(old('approve_discount'))> Approve discount as {{ auth()->user()->username }}</label>
                            <label class="block text-sm">Discount Reason
                                <input form="opdBill" name="discount_reason" maxlength="500" value="{{ old('discount_reason') }}" class="block w-full rounded border border-[var(--theme-border)] px-2 py-1">
                            </label>
                        @endif
                    </div>
                    <dl aria-live="polite" class="grid grid-cols-[1fr_auto] items-center gap-2 text-sm tabular-nums">
                        <dt>Total Bill Amount</dt><dd class="text-right" data-total="gross">USD 0.00</dd>
                        <dt><label for="opdDiscount">Discount (USD)</label></dt><dd><input form="opdBill" id="opdDiscount" name="discount_amount" type="number" min="0" step="0.01" required value="{{ old('discount_amount', '0.00') }}" @readonly(!$canApprove) class="w-28 rounded border border-[var(--theme-border)] px-2 py-1 text-right"></dd>
                        <dt class="font-semibold">Total Net Amount</dt><dd class="text-right font-semibold" data-total="net">USD 0.00</dd>
                    </dl>
                </div>
            @elseif ($orders->isEmpty())
                <p class="px-5 py-6 text-sm">{{ $doctorId ? 'No requests for this selection.' : 'Select the requesting doctor to view services and fees.' }}</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead class="bg-[var(--theme-secondary)] text-[color:var(--theme-secondary-text)]">
                            <tr>
                                <th scope="col" class="px-5 py-3 text-left">Service Name</th>
                                <th scope="col" class="px-5 py-3 text-left">Service</th>
                                <th scope="col" class="px-5 py-3 text-left">Reference</th>
                                <th scope="col" class="px-5 py-3 text-left">Status</th>
                                <th scope="col" class="px-5 py-3 text-right">Fee (USD)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($orders as $order)
                                @php
                                    $fee = $fees[$order->kind]->get($order->selection_key);
                                @endphp
                                <tr class="border-b border-[var(--theme-border)] last:border-b-0">
                                    <td class="px-5 py-3 font-semibold">{{ $order->details['text'] }}</td>
                                    <td class="px-5 py-3">{{ $order->kind === 'laboratory' ? 'Laboratory' : 'Imaging' }}</td>
                                    <td class="px-5 py-3">{{ $order->reference }}</td>
                                    <td class="px-5 py-3">{{ ucfirst(str_replace('_', ' ', $order->status)) }}</td>
                                    <td class="whitespace-nowrap px-5 py-3 text-right tabular-nums">{{ $fee ?? 'Not configured' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
        @endunless
        @unless($billingReady)
            <p class="order-3 col-span-full text-sm">OPD billing setup is pending. Requested services and fees are available above.</p>
        @endunless
        @if($bills->isNotEmpty())
            <section class="order-3 col-span-full overflow-x-auto rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-5 shadow-sm">
                <h2 class="mb-3 font-bold">Patient OPD Bills and Payments · USD</h2>
                <table class="w-full text-sm">
                    <thead><tr class="text-left"><th>Reference</th><th>Date</th><th>Service</th><th>Gross</th><th>Discount</th><th>Paid</th><th>Balance</th><th>Payment Status</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($bills as $bill)
                            @php
                                $balance = $bill->balanceCents();
                                $options = $receiptOptions->get($bill->service_area, collect());
                            @endphp
                            <tr class="border-t border-[var(--theme-border)]">
                                <td class="py-2">{{ $bill->reference() }}</td><td>{{ $bill->bill_date }}</td><td>{{ $bill->service_area === 'laboratory' ? 'Laboratory' : 'Imaging' }}</td>
                                <td>{{ $bill->gross_amount }}</td><td>{{ $bill->discount_amount }}</td><td>{{ $bill->paid_amount }}</td><td>{{ \App\Models\Consultation::asMoney($balance) }}</td>
                                <td>{{ $balance > 0 ? ((float) $bill->paid_amount > 0 ? 'Partially paid' : 'On account (AR)') : ((float) $bill->gross_amount > 0 ? 'Paid in full' : 'No charge') }}</td>
                                <td class="py-2">
                                    @if($balance > 0 && $canCollect)
                                        <details @if(old('collection_bill') == $bill->id) open @endif>
                                            <summary class="cursor-pointer font-semibold">Record Payment</summary>
                                            @if($options->isEmpty())
                                                <p>Configure a receipt account for this service in Accounting Settings.</p>
                                            @else
                                                <form method="post" action="{{ route('patients.opd-services.payments.store', [$patient, $bill]) }}" class="mt-2 grid gap-2">
                                                    @csrf
                                                    <input type="hidden" name="collection_bill" value="{{ $bill->id }}">
                                                    <input type="hidden" name="request_key" value="{{ old('collection_bill') == $bill->id ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
                                                    <label>Receipt Account
                                                        <select name="receipt_account_id" required class="block rounded border border-[var(--theme-border)] p-1">
                                                            <option value="">Select receipt account</option>
                                                            @foreach($options as $mapping)
                                                                <option value="{{ $mapping->account_id }}" @selected($mapping->is_default)>{{ $mapping->account->account_code }} · {{ $mapping->account->account_name }}</option>
                                                            @endforeach
                                                        </select>
                                                    </label>
                                                    <label>Partial Amount (USD)
                                                        <input name="paid_amount" type="number" min="0.01" step="0.01" class="block rounded border border-[var(--theme-border)] p-1">
                                                    </label>
                                                    <div class="flex flex-wrap gap-2">
                                                        <button name="payment_mode" value="full" class="rounded bg-[var(--theme-button)] px-2 py-1 text-[color:var(--theme-button-text)]">Pay in Full</button>
                                                        <button name="payment_mode" value="receipt" class="rounded border border-[var(--theme-border)] px-2 py-1">Post Partial Payment</button>
                                                    </div>
                                                </form>
                                            @endif
                                        </details>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <div class="mt-3">{{ $bills->links() }}</div>
            </section>
        @endif
        @if($doctorId && $area && $canCreate)
            <form id="opdBill" method="post" action="{{ route('patients.opd-services.store', $patient) }}" class="order-2 min-w-0 space-y-4 rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-5 shadow-sm">
                @csrf
                <input type="hidden" name="request_key" value="{{ old('collection_bill') ? (string) \Illuminate\Support\Str::uuid() : old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                <input type="hidden" name="doctor_id" value="{{ $doctorId }}">
                <input type="hidden" name="service_area" value="{{ $area }}">
                <fieldset id="opdPayment">
                    <legend class="mb-2 font-bold">Payment</legend>
                    <div class="mb-3 flex flex-wrap gap-2">
                        @foreach($receipts as $mapping)
                            <label class="opd-account rounded border border-[var(--theme-border)] px-2 py-1 text-sm">
                                <input type="radio" name="receipt_account_id" value="{{ $mapping->account_id }}" @checked(old('receipt_account_id', $receipts->firstWhere('is_default', true)?->account_id) == $mapping->account_id)>
                                {{ $mapping->account->account_name }} <small>{{ $mapping->account->account_code }}</small>
                            </label>
                        @endforeach
                        @if($receipts->isEmpty())<p class="text-sm">No receipt account is configured for this service.</p>@endif
                    </div>
                    <div class="grid gap-3">
                        <label class="text-sm">Payment Type
                            <select name="payment_mode" id="opdPaymentMode" class="mt-1 block w-full rounded-lg border border-[var(--theme-border)] px-3 py-2">
                                <option value="due">On account (AR)</option>
                                <option value="full" @selected(old('payment_mode') === 'full')>Pay in full</option>
                                <option value="receipt" @selected(old('payment_mode') === 'receipt')>Partial payment</option>
                            </select>
                        </label>
                        <label class="text-sm">Amount Received (USD)
                            <input id="opdPaid" name="paid_amount" type="number" min="0" step="0.01" required value="{{ old('paid_amount', '0.00') }}" class="mt-1 block w-full rounded-lg border border-[var(--theme-border)] px-3 py-2">
                        </label>
                    </div>
                </fieldset>
                <dl id="opdTotals" aria-live="polite" class="grid grid-cols-[1fr_auto] gap-y-2 rounded-lg border border-[var(--theme-border)] p-3 text-sm tabular-nums">
                    <dt>Amount Received</dt><dd class="text-right" data-total="paid">USD 0.00</dd>
                    <dt class="font-semibold">Remaining Balance</dt><dd class="text-right font-semibold" data-total="balance">USD 0.00</dd>
                </dl>
                <div class="flex justify-end">
                    <button type="submit" class="rounded-lg bg-[var(--theme-button)] px-5 py-2 text-sm font-semibold text-[color:var(--theme-button-text)]">Save</button>
                </div>
            </form>
            <template id="opdServiceRow">
                <div class="opd-service-line" data-opd-row>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" form="opdBill" name="service_ids[]" checked hidden>
                        <button type="button" class="font-bold text-[color:var(--theme-accent-ink)]" data-remove>×</button>
                        <span data-name></span>
                    </div>
                    <span>1</span><span data-price></span><span data-line-total></span>
                </div>
            </template>
            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    const catalog = document.getElementById('opdCatalog');
                    const rows = document.getElementById('opdBillingRows');
                    const empty = document.getElementById('opdEmpty');
                    const added = new Set();
                    const mode = document.getElementById('opdPaymentMode');
                    const paid = document.getElementById('opdPaid');
                    const discount = document.getElementById('opdDiscount');
                    const money = cents => (cents / 100).toFixed(2);
                    const cents = value => Math.round(Number(value) * 100) || 0;
                    function updateTotals() {
                        const gross = [...document.querySelectorAll('[data-fee]:checked')].reduce((total, item) => total + cents(item.dataset.fee), 0);
                        const due = mode.value === 'due';
                        if (due) paid.value = '0.00';
                        const net = gross - cents(discount.value);
                        if (mode.value === 'full') paid.value = money(Math.max(0, net));
                        paid.readOnly = due || mode.value === 'full';
                        const received = cents(paid.value);
                        const totals = {gross, net, paid: received, balance: net - received};
                        for (const [key, value] of Object.entries(totals)) {
                            document.querySelector(`[data-total="${key}"]`).textContent = 'USD ' + money(value);
                        }
                    }
                    function updateCatalog() {
                        for (const option of catalog.options) {
                            if (!option.value) continue;
                            option.disabled = added.has(option.value);
                        }
                    }
                    function addService(option) {
                        if (!option?.value || added.has(option.value)) return;
                        const row = document.getElementById('opdServiceRow').content.firstElementChild.cloneNode(true);
                        const input = row.querySelector('input');
                        input.value = option.value;
                        input.dataset.fee = option.dataset.fee;
                        row.querySelector('[data-name]').textContent = option.dataset.name;
                        row.querySelector('[data-price]').textContent = option.dataset.fee;
                        row.querySelector('[data-line-total]').textContent = option.dataset.fee;
                        const remove = row.querySelector('[data-remove]');
                        remove.setAttribute('aria-label', 'Remove ' + option.dataset.name);
                        remove.addEventListener('click', () => {
                            added.delete(option.value);
                            row.remove();
                            empty.hidden = Boolean(rows.querySelector('[data-opd-row]'));
                            updateCatalog();
                            updateTotals();
                            if (picker) picker.select2('open');
                            else catalog.focus();
                        });
                        added.add(option.value);
                        empty.hidden = true;
                        rows.append(row);
                    }
                    document.querySelectorAll('.opd-account').forEach(account => {
                        account.addEventListener('click', () => {
                            if (mode.value === 'due') mode.value = 'full';
                            updateTotals();
                        });
                    });
                    const picker = window.jQuery?.fn.select2 ? window.jQuery(catalog).select2({
                        width: '100%', placeholder: 'Search by service name or code', minimumResultsForSearch: 0,
                    }) : null;
                    function selectService() {
                        addService(catalog.selectedOptions[0]);
                        catalog.value = '';
                        updateCatalog();
                        if (picker) picker.trigger('change.select2');
                        updateTotals();
                    }
                    if (picker) picker.on('select2:select', selectService);
                    else catalog.addEventListener('change', selectService);
                    catalog.querySelectorAll('[data-restore]').forEach(addService);
                    updateCatalog();
                    document.addEventListener('change', updateTotals);
                    discount.addEventListener('input', updateTotals);
                    paid.addEventListener('input', updateTotals);
                    updateTotals();
                });
            </script>
        @endif
        </div>
    </div>
@endsection

@if($doctorId && $area && $canCreate)
    @push('styles')
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
        <style>
            .opd-service-line { display: grid; grid-template-columns: minmax(0, 1fr) 2rem 5rem 5rem; gap: .5rem; align-items: start; padding: .45rem .75rem; font-size: .875rem; }
            #opdBillingRows .opd-service-line { border-bottom: 1px solid var(--theme-border); }
            #opdBillingRows .opd-service-line:nth-child(odd) { background: color-mix(in srgb, var(--theme-secondary) 6%, transparent); }
            .opd-service-line > :not(:first-child) { text-align: right; font-variant-numeric: tabular-nums; }
            .opd-account:has(input:checked) { border-color: var(--theme-secondary); background: color-mix(in srgb, var(--theme-secondary) 13%, transparent); }
        </style>
    @endpush
    @push('scripts')
        <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
        <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    @endpush
@endif
