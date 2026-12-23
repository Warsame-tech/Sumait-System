<form id="opdCombined" method="post" action="{{ route('patients.opd-services.store', $patient) }}"
      class="space-y-4 rounded-xl border border-[var(--theme-border)] bg-[var(--theme-header-bg)] p-4 shadow-sm">
    @csrf
    <input type="hidden" name="request_key" value="{{ old('collection_bill') ? (string) \Illuminate\Support\Str::uuid() : old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
    <input type="hidden" name="doctor_id" value="{{ $doctorId }}">
    <h2 class="font-bold">OPD Billing</h2>
    <label for="opdCombinedCatalog" class="block text-sm font-semibold">Add Laboratory or Imaging Service</label>
    <select id="opdCombinedCatalog" class="w-full rounded-lg border border-[var(--theme-border)] px-3 py-2">
        <option value="">Search by service name or code</option>
        @foreach(['laboratory' => 'Laboratory', 'radiology' => 'Imaging'] as $kind => $label)
            <optgroup label="{{ $label }}">
                @foreach($combinedCatalog[$kind] as $service)
                    <option value="{{ $kind }}:{{ $service->id }}" data-kind="{{ $kind }}" data-id="{{ $service->id }}"
                            data-name="{{ $service->test_name }}" data-fee="{{ $service->standard_price }}"
                            @if(in_array($service->id, old("sections.$kind.service_ids", []))) data-restore @endif>
                        {{ $service->test_name }} · {{ $service->service_code }} · USD {{ $service->standard_price }}
                    </option>
                @endforeach
            </optgroup>
        @endforeach
    </select>

    <div class="grid items-start gap-4 lg:grid-cols-[2fr_1fr]">
    <div class="overflow-hidden rounded-lg border border-[var(--theme-border)]">
    @foreach(['laboratory' => 'Laboratory', 'radiology' => 'Imaging'] as $kind => $label)
        @php
            $field = "sections[$kind]";
        @endphp
        <section data-opd-kind="{{ $kind }}" class="border-b border-[var(--theme-border)] p-3 last:border-b-0">
            <div class="min-w-0">
                <h3 class="rounded bg-[var(--theme-secondary)] px-3 py-2 text-sm font-semibold text-[color:var(--theme-secondary-text)]">{{ $label }} Services</h3>
                <div data-service-rows>
                    @foreach($orders->where('kind', $kind) as $order)
                        @php
                            $fee = $fees[$kind]->get($order->selection_key);
                            $billed = in_array($order->id, $billedIds);
                        @endphp
                        <div data-bill-line class="flex flex-wrap items-center gap-2 border-b border-[var(--theme-border)] px-3 py-2 text-sm">
                            @if(!$billed && $fee !== null)
                                <button type="button" data-remove-request aria-label="Remove {{ $order->details['text'] }} from checkout"
                                        title="Remove from checkout" class="inline-flex h-6 w-6 shrink-0 items-center justify-center rounded border border-[var(--theme-border)] text-lg font-bold">×</button>
                                <input type="checkbox" name="{{ $field }}[order_ids][]" value="{{ $order->id }}" data-price="{{ $fee }}"
                                       @checked(!session()->hasOldInput() || in_array($order->id, old("sections.$kind.order_ids", [])))>
                            @endif
                            <span class="flex-1">{{ $order->details['text'] }} <small>{{ $order->reference }}</small></span>
                            <span>{{ $billed ? 'Billed' : ($fee === null ? 'No configured fee' : 'USD '.$fee) }}</span>
                            @if(!$billed && $fee !== null)
                                <label class="text-xs">Discount
                                    <input data-line-discount name="{{ $field }}[order_discounts][{{ $order->id }}]" type="number" min="0"
                                           max="{{ \App\Models\Consultation::asMoney(max(0, \App\Models\Consultation::asCents($fee) - 1)) }}" step="0.01" required
                                           value="{{ old("sections.$kind.order_discounts.$order->id", '0.00') }}" @readonly(!$canApprove || (float) $fee === 0.0)
                                           aria-label="Discount for {{ $order->details['text'] }}" class="w-20 rounded border border-[var(--theme-border)] px-2 py-1">
                                </label>
                                <output data-line-net class="w-24 text-right tabular-nums"></output>
                            @endif
                        </div>
                    @endforeach
                </div>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    @if($canApprove)
                        <label class="text-sm">Discount Reason
                            <input name="{{ $field }}[discount_reason]" maxlength="500" value="{{ old("sections.$kind.discount_reason") }}" class="block w-full rounded border border-[var(--theme-border)] px-2 py-1">
                        </label>
                        <label class="text-sm"><input type="checkbox" name="{{ $field }}[approve_discount]" value="1" @checked(old("sections.$kind.approve_discount"))> Approve discount</label>
                    @endif
                </div>
            </div>
        </section>
    @endforeach
    </div>
    <fieldset class="min-w-0 space-y-3 rounded-lg border border-[var(--theme-border)] p-3 text-sm">
        <legend class="font-semibold">Patient Payment</legend>
        <label class="block">Payment Type
            <select data-mode name="payment_mode" class="block w-full rounded border border-[var(--theme-border)] px-2 py-1">
                <option value="full" @selected(old('payment_mode', 'full') === 'full')>Pay in Full</option>
                <option value="receipt" @selected(old('payment_mode') === 'receipt')>Partial Payment</option>
                <option value="due" @selected(old('payment_mode') === 'due')>On Account (AR)</option>
            </select>
        </label>
        <label class="block">Receipt Account
            <select data-account name="receipt_account_id" class="block w-full rounded border border-[var(--theme-border)] px-2 py-1">
                <option value="">Select configured account</option>
                @foreach($receiptOptions->flatten(1)->groupBy('account_id') as $accountId => $mappings)
                    <option value="{{ $accountId }}" data-areas="{{ $mappings->pluck('service_area')->unique()->implode(' ') }}"
                            @selected(old('receipt_account_id') == $accountId)>{{ $mappings->first()->account->account_name }} · {{ $mappings->first()->account->account_code }}</option>
                @endforeach
            </select>
        </label>
        <p data-account-note class="text-sm" hidden>No single receipt account is configured for the services being paid. Check Accounting Settings.</p>
        <label class="block">Amount Received (USD)
            <input data-paid name="paid_amount" type="number" min="0" step="0.01" required value="{{ old('paid_amount', '0.00') }}" class="block w-full rounded border border-[var(--theme-border)] px-2 py-1">
        </label>
        <output data-summary class="block font-semibold" aria-live="polite"></output>
    </fieldset>
    </div>
    <div class="flex justify-end">
        <button type="submit" class="rounded-lg bg-[var(--theme-button)] px-5 py-2 text-sm font-semibold text-[color:var(--theme-button-text)]">Save</button>
    </div>
</form>

@push('styles')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
@endpush
@push('scripts')
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            const form = document.getElementById('opdCombined');
            const catalog = document.getElementById('opdCombinedCatalog');
            const picker = window.jQuery?.fn.select2 ? window.jQuery(catalog).select2({
                width: '100%', placeholder: 'Search by service name or code', minimumResultsForSearch: 0
            }) : null;
            const sections = new Map([...form.querySelectorAll('[data-opd-kind]')].map(el => [el.dataset.opdKind, el]));
            const mode = form.querySelector('[data-mode]');
            const paid = form.querySelector('[data-paid]');
            const account = form.querySelector('[data-account]');
            const accountNote = form.querySelector('[data-account-note]');
            const canApprove = @json($canApprove);
            const previous = @json(old('sections', []));
            const cents = value => Math.round(Number(value) * 100) || 0;
            const money = value => (value / 100).toFixed(2);
            function update() {
                const amounts = new Map();
                for (const [kind, section] of sections) {
                    let total = 0;
                    for (const row of section.querySelectorAll('[data-bill-line]')) {
                        const item = row.querySelector('[data-price]');
                        const discount = row.querySelector('[data-line-discount]');
                        if (!item || !discount) continue;
                        discount.disabled = !item.checked;
                        const net = Math.max(0, cents(item.dataset.price) - cents(discount.value));
                        row.querySelector('[data-line-net]').textContent = item.checked ? 'USD ' + money(net) : '—';
                        if (item.checked) total += net;
                    }
                    amounts.set(kind, total);
                }
                const total = [...amounts.values()].reduce((sum, amount) => sum + amount, 0);
                paid.readOnly = mode.value !== 'receipt';
                if (paid.readOnly) paid.value = money(mode.value === 'full' ? total : 0);
                let remaining = cents(paid.value);
                const paidAreas = [];
                for (const [kind, net] of amounts) {
                    const applied = Math.min(net, remaining);
                    if (applied > 0) paidAreas.push(kind);
                    remaining -= applied;
                }
                const options = [...account.options].filter(option => option.value);
                options.forEach(option => {
                    option.disabled = !paidAreas.every(kind => option.dataset.areas.split(' ').includes(kind));
                });
                account.disabled = mode.value === 'due' || total === 0;
                account.required = !account.disabled && paidAreas.length > 0;
                if (account.selectedOptions[0]?.disabled) account.value = '';
                const available = options.find(option => !option.disabled);
                if (account.required && !account.value && available) account.value = available.value;
                accountNote.hidden = !account.required || Boolean(available);
                form.querySelector('[data-summary]').textContent = 'Net USD ' + money(total) + ' · Balance USD ' + money(total - cents(paid.value));
            }
            function addService(option) {
                if (!option?.value || option.disabled) return;
                const {kind, id, name, fee} = option.dataset;
                const row = document.createElement('div');
                row.className = 'flex flex-wrap items-center gap-2 border-b px-3 py-2 text-sm';
                row.dataset.billLine = '';
                const input = document.createElement('input');
                input.type = 'checkbox';
                input.checked = true;
                input.hidden = true;
                input.name = 'sections[' + kind + '][service_ids][]';
                input.value = id;
                input.dataset.price = fee;
                const description = document.createElement('span');
                description.className = 'flex-1';
                description.textContent = name + ' · USD ' + fee;
                const label = document.createElement('label');
                label.className = 'text-xs';
                label.textContent = 'Discount ';
                const discount = document.createElement('input');
                discount.type = 'number';
                discount.name = 'sections[' + kind + '][service_discounts][' + id + ']';
                discount.min = '0';
                discount.max = money(Math.max(0, cents(fee) - 1));
                discount.step = '0.01';
                discount.required = true;
                discount.readOnly = !canApprove || cents(fee) === 0;
                discount.value = previous[kind]?.service_discounts?.[id] ?? '0.00';
                discount.className = 'w-20 rounded border px-2 py-1';
                discount.setAttribute('aria-label', 'Discount for ' + name);
                discount.dataset.lineDiscount = '';
                label.append(discount);
                const net = document.createElement('output');
                net.dataset.lineNet = '';
                net.className = 'w-24 text-right tabular-nums';
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.textContent = '×';
                remove.title = 'Remove from checkout';
                remove.className = 'inline-flex h-6 w-6 shrink-0 items-center justify-center rounded border text-lg font-bold';
                remove.setAttribute('aria-label', 'Remove ' + name);
                remove.addEventListener('click', () => {
                    row.remove();
                    option.disabled = false;
                    update();
                });
                row.append(input, description, label, net, remove);
                sections.get(kind).querySelector('[data-service-rows]').append(row);
                option.disabled = true;
            }
            function selectService() {
                addService(catalog.selectedOptions[0]);
                catalog.value = '';
                picker?.trigger('change.select2');
                update();
            }
            if (picker) picker.on('select2:select', selectService);
            else catalog.addEventListener('change', selectService);
            catalog.querySelectorAll('[data-restore]').forEach(addService);
            form.querySelectorAll('[data-remove-request]').forEach(button => {
                button.addEventListener('click', () => {
                    const row = button.closest('[data-bill-line]');
                    row.querySelector('[data-price]').checked = false;
                    row.hidden = true;
                    row.style.display = 'none';
                    update();
                });
            });
            form.addEventListener('input', update);
            form.addEventListener('change', update);
            update();
        });
    </script>
@endpush
