@extends('layouts.app')

@section('title', 'General Ledger Journals')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $canApprove = (bool) ($canApprove ?? false);
        $canPost = (bool) ($canPost ?? false);
        $canReverse = (bool) ($canReverse ?? false);
    @endphp

    <div class="w-full max-w-none space-y-5 pb-8">

        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[color:var(--theme-primary-ink)]">
                    General Ledger Journals
                </h1>
                <p class="mt-1 text-sm text-slate-500">
                    Controlled manual journals, approvals, posting and reversals.
                </p>
            </div>

            @if($canCreate)
                <button id="addJournal" type="button"
                        class="rounded-xl bg-[var(--theme-secondary)] px-5 py-3
                       text-sm font-semibold text-white">
                    + New Manual Journal
                </button>
            @endif
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div class="grid gap-4 sm:grid-cols-3">
                <div>
                    <label class="j-label">Journal Status</label>
                    <select id="filterStatus" class="j-input">
                        <option value="">All Statuses</option>
                        <option value="draft">Draft</option>
                        <option value="submitted">Submitted</option>
                        <option value="approved">Approved</option>
                        <option value="posted">Posted</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                </div>

                <div class="flex items-end">
                    <button id="resetJournalFilters" type="button"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm">
                        Reset Filters
                    </button>
                </div>

                <div class="rounded-xl bg-slate-50 p-3">
                    <p class="text-xs font-semibold text-slate-500">
                        Accounting Currency
                    </p>
                    <p class="text-xl font-bold text-[color:var(--theme-primary-ink)]">
                        USD
                    </p>
                </div>
            </div>
        </div>

        <div class="rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4">
                <h2 class="font-bold text-[color:var(--theme-primary-ink)]">Journal Directory</h2>
            </div>

            <div class="p-4">
                <table id="journalsTable" class="display stripe w-full"
                       style="width:100%">
                    <thead>
                    <tr>
                        <th>Journal No.</th>
                        <th>Date</th>
                        <th>Reference</th>
                        <th>Description</th>
                        <th>Debit USD</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                    </thead>
                    <tbody></tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- SINGLE JOURNAL MODAL --}}
    <div id="journalModal"
         class="fixed inset-0 z-[100] hidden items-center
            justify-center bg-slate-950/60 p-3"
         role="dialog" aria-modal="true" aria-hidden="true"
         aria-labelledby="journalModalTitle">

        <div class="flex max-h-[95vh] w-full max-w-6xl flex-col
                overflow-hidden rounded-2xl bg-white shadow-2xl">

            <div class="flex shrink-0 items-center justify-between
                    bg-[var(--theme-primary)] px-6 py-4 text-white">
                <div>
                    <h2 id="journalModalTitle" class="text-lg font-bold">
                        New Manual Journal
                    </h2>
                    <p id="journalModalSubtitle"
                       class="mt-1 text-xs text-slate-200">
                        Prepare a balanced journal in USD.
                    </p>
                </div>

                <button id="closeJournalModal" type="button"
                        aria-label="Close" class="text-2xl">
                    &times;
                </button>
            </div>

            <form id="journalForm"
                  class="flex min-h-0 flex-1 flex-col" novalidate>
                @csrf

                <div class="min-h-0 flex-1 overflow-y-auto p-5">

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                        <div>
                            <label for="entryDate" class="j-label">Journal Date *</label>
                            <input id="entryDate" type="date"
                                   name="entry_date" required class="j-input">
                        </div>

                        <div>
                            <label for="fiscalYear" class="j-label">Fiscal Year *</label>
                            <select id="fiscalYear" name="fiscal_year_id"
                                    required class="j-input">
                                <option value="">Select Year</option>
                                @foreach($years as $year)
                                    @if($year->status !== 'closed')
                                        <option value="{{ $year->id }}">
                                            {{ $year->code }}
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="accountingPeriod" class="j-label">
                                Accounting Period *
                            </label>
                            <select id="accountingPeriod"
                                    name="accounting_period_id"
                                    required class="j-input">
                                <option value="">Select Period</option>
                                @foreach($periods as $period)
                                    @if($period->status !== 'closed')
                                        <option value="{{ $period->id }}"
                                                data-year="{{ $period->fiscal_year_id }}"
                                                data-start="{{ $period->start_date->format('Y-m-d') }}"
                                                data-end="{{ $period->end_date->format('Y-m-d') }}">
                                            {{ $period->code }} — {{ $period->name }}
                                        </option>
                                    @endif
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="journalReference" class="j-label">
                                Reference
                            </label>
                            <input id="journalReference" name="reference"
                                   maxlength="100" class="j-input">
                        </div>

                        <div class="md:col-span-4">
                            <label for="journalDescription" class="j-label">
                                Journal Description *
                            </label>
                            <textarea id="journalDescription"
                                      name="description"
                                      rows="2" maxlength="5000"
                                      required class="j-input"></textarea>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-wrap items-center
                            justify-between gap-3">
                        <h3 class="font-bold text-[color:var(--theme-primary-ink)]">
                            Debit and Credit Lines
                        </h3>
                        <button id="addJournalLine" type="button"
                                class="rounded-lg border border-[var(--theme-secondary)]
                                   px-4 py-2 text-xs font-semibold
                                   text-[color:var(--theme-secondary-ink)]">
                            + Add Line
                        </button>
                    </div>

                    <div class="mt-3 overflow-x-auto rounded-xl border
                            border-slate-200">
                        <table class="w-full min-w-[950px] text-xs">
                            <thead class="bg-slate-50 text-[color:var(--theme-primary-ink)]">
                            <tr>
                                <th class="p-3 text-left">Account *</th>
                                <th class="p-3 text-left">Cost Center</th>
                                <th class="p-3 text-left">Description</th>
                                <th class="p-3 text-right">Debit USD</th>
                                <th class="p-3 text-right">Credit USD</th>
                                <th class="p-3">Action</th>
                            </tr>
                            </thead>

                            <tbody id="journalLines"></tbody>

                            <tfoot class="bg-slate-50 font-bold">
                            <tr>
                                <td colspan="3" class="p-3 text-right">
                                    TOTAL
                                </td>
                                <td id="totalDebit"
                                    class="p-3 text-right">0.00</td>
                                <td id="totalCredit"
                                    class="p-3 text-right">0.00</td>
                                <td></td>
                            </tr>
                            </tfoot>
                        </table>
                    </div>

                    <div id="balanceMessage"
                         class="mt-3 rounded-lg bg-amber-50 p-3
                            text-sm text-amber-800">
                        Enter balanced debit and credit amounts.
                    </div>

                    <div id="journalErrors"
                         role="alert"
                         class="mt-3 hidden rounded-lg bg-red-50
                            p-3 text-sm text-red-700"></div>
                </div>

                <div class="flex shrink-0 justify-end gap-3
                        border-t border-slate-200 bg-slate-50 px-5 py-4">
                    <button id="cancelJournalModal" type="button"
                            class="rounded-lg border border-slate-300
                               px-5 py-2.5 text-sm">
                        Close
                    </button>

                    <button id="saveJournal" type="submit"
                            class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5
                               text-sm font-semibold text-white">
                        Save Draft
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- REVERSAL MODAL --}}
    <div id="reversalModal"
         class="fixed inset-0 z-[110] hidden items-center
            justify-center bg-slate-950/60 p-3"
         role="dialog" aria-modal="true"
         aria-labelledby="reversalModalTitle">

        <div class="w-full max-w-lg rounded-2xl bg-white shadow-2xl">
            <div class="rounded-t-2xl bg-[var(--theme-primary)] px-5 py-4 text-white">
                <h2 id="reversalModalTitle" class="font-bold">
                    Prepare Journal Reversal
                </h2>
            </div>

            <form id="reversalForm" class="space-y-4 p-5">
                @csrf

                <div>
                    <label for="reversalDate" class="j-label">
                        Reversal Date *
                    </label>
                    <input type="date" id="reversalDate"
                           name="entry_date" class="j-input" required>
                </div>

                <div>
                    <label for="reversalYear" class="j-label">
                        Fiscal Year *
                    </label>
                    <select id="reversalYear" name="fiscal_year_id"
                            class="j-input" required>
                        <option value="">Select Year</option>
                        @foreach($years as $year)
                            @if($year->status === 'open')
                                <option value="{{ $year->id }}">
                                    {{ $year->code }}
                                </option>
                            @endif
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="reversalPeriod" class="j-label">
                        Accounting Period *
                    </label>
                    <select id="reversalPeriod"
                            name="accounting_period_id"
                            class="j-input" required>
                        <option value="">Select Period</option>
                        @foreach($periods as $period)
                            @if($period->status === 'open')
                                <option value="{{ $period->id }}"
                                        data-year="{{ $period->fiscal_year_id }}">
                                    {{ $period->code }}
                                </option>
                            @endif
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="reversalReason" class="j-label">
                        Reversal Reason *
                    </label>
                    <textarea id="reversalReason"
                              name="reason" rows="3"
                              minlength="10" maxlength="1000"
                              class="j-input" required></textarea>
                </div>

                <div class="flex justify-end gap-3">
                    <button type="button" id="cancelReversal"
                            class="rounded-lg border border-slate-300
                               px-4 py-2 text-sm">
                        Cancel
                    </button>
                    <button type="submit" id="saveReversal"
                            class="rounded-lg bg-[var(--theme-secondary)]
                               px-5 py-2 text-sm font-semibold text-white">
                        Create Reversal Draft
                    </button>
                </div>
            </form>
        </div>
    </div>

    <link rel="stylesheet"
          href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">

    <style>
        .j-label {
            display:block;
            margin-bottom:6px;
            font-size:12px;
            font-weight:600;
            color:var(--theme-primary-ink);
        }
        .j-input {
            width:100%;
            min-height:40px;
            padding:8px 10px;
            border:1px solid var(--theme-border);
            border-radius:8px;
            background:white;
            font-size:12px;
            color:var(--theme-primary-ink);
        }
        .j-input:disabled {
            background:#f1f5f9;
        }
        .j-action {
            margin:2px;
            padding:6px 9px;
            border:1px solid var(--theme-border);
            border-radius:7px;
            background:white;
            font-size:11px;
            font-weight:600;
            white-space:nowrap;
        }
        .j-action:hover {
            background:#f1f5f9;
        }
        #journalsTable thead th {
            background:#f8fafc;
            color:var(--theme-primary-ink);
            white-space:nowrap;
            font-size:12px;
            padding:12px;
        }
        #journalsTable tbody td {
            font-size:12px;
            padding:11px;
        }
    </style>

    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';

            const $ = window.jQuery;
            const el = id => document.getElementById(id);
            const csrf = @json(csrf_token());

            const permissions = {
                create: @json($canCreate),
                edit: @json($canEdit),
                approve: @json($canApprove),
                post: @json($canPost),
                reverse: @json($canReverse),
            };

            const routes = {
                index: @json(route('accounting.journals.index')),
                store: @json(route('accounting.journals.store')),
                show: @json(route('accounting.journals.show', ['journalEntry' => '__ID__'])),
                update: @json(route('accounting.journals.update', ['journalEntry' => '__ID__'])),
                submit: @json(route('accounting.journals.submit', ['journalEntry' => '__ID__'])),
                approve: @json(route('accounting.journals.approve', ['journalEntry' => '__ID__'])),
                post: @json(route('accounting.journals.post', ['journalEntry' => '__ID__'])),
                cancel: @json(route('accounting.journals.cancel', ['journalEntry' => '__ID__'])),
                reverse: @json(route('accounting.journals.reverse', ['journalEntry' => '__ID__'])),
            };

            const urlFor = (url, id) =>
                url.replace('__ID__', encodeURIComponent(id));

            const modal = el('journalModal');
            const form = el('journalForm');
            const reversalModal = el('reversalModal');

            let current = null;
            let mode = 'create';
            let reversalId = null;
            let saving = false;

            const escapeHtml = value =>
                $('<div>').text(String(value ?? '')).html();

            const accountOptions = `
        <option value="">Select Account</option>
        @foreach($accounts as $account)
            <option value="{{ $account->id }}">
            {{ $account->account_code }} — {{ $account->account_name }}
            </option>
@endforeach
            `;

            const centerOptions = `
        <option value="">No Cost Center</option>
        @foreach($centers as $center)
            <option value="{{ $center->id }}">
            {{ $center->code }} — {{ $center->name }}
            </option>
@endforeach
            `;

            function notify(message, success = true) {
                if (window.Swal) {
                    return Swal.fire({
                        icon:success ? 'success' : 'error',
                        title:success ? 'Success' : 'Unable to Continue',
                        text:String(message),
                        confirmButtonColor:'var(--theme-primary)',
                    });
                }

                alert(message);
                return Promise.resolve();
            }

            async function confirmAction(title, text) {
                if (!window.Swal) {
                    await notify('Confirmation service unavailable.', false);
                    return false;
                }

                const result = await Swal.fire({
                    title,
                    text,
                    icon:'question',
                    showCancelButton:true,
                    confirmButtonText:'Yes, Continue',
                    confirmButtonColor:'var(--theme-primary)',
                });

                return result.isConfirmed;
            }

            function openModal() {
                modal.classList.remove('hidden');
                modal.classList.add('flex');
                modal.setAttribute('aria-hidden', 'false');
                document.body.style.overflow = 'hidden';
            }

            function closeModal() {
                if (saving) return;

                modal.classList.add('hidden');
                modal.classList.remove('flex');
                modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = '';
            }

            function filterPeriod(selectId, yearId) {
                const select = el(selectId);

                Array.from(select.options).forEach(option => {
                    if (!option.value) return;
                    option.hidden = option.dataset.year !== String(yearId);
                    option.disabled = option.hidden;
                });

                if (select.selectedOptions[0]?.disabled) {
                    select.value = '';
                }
            }

            el('fiscalYear').addEventListener('change', () => {
                filterPeriod('accountingPeriod', el('fiscalYear').value);
            });

            el('reversalYear').addEventListener('change', () => {
                filterPeriod('reversalPeriod', el('reversalYear').value);
            });

            function addLine(data = {}) {
                const tbody = el('journalLines');
                const tr = document.createElement('tr');

                tr.className = 'border-t border-slate-100 journal-line';

                tr.innerHTML = `
            <td class="p-2">
                <select class="j-input line-account" required>
                    ${accountOptions}
                </select>
            </td>
            <td class="p-2">
                <select class="j-input line-center">
                    ${centerOptions}
                </select>
            </td>
            <td class="p-2">
                <input class="j-input line-description"
                       maxlength="500">
            </td>
            <td class="p-2">
                <input type="text" inputmode="decimal"
                       class="j-input line-debit text-right"
                       value="0.00">
            </td>
            <td class="p-2">
                <input type="text" inputmode="decimal"
                       class="j-input line-credit text-right"
                       value="0.00">
            </td>
            <td class="p-2 text-center">
                <button type="button"
                        class="j-action remove-line text-red-700">
                    Remove
                </button>
            </td>
        `;

                tbody.appendChild(tr);

                tr.querySelector('.line-account').value =
                    String(data.account_id ?? '');

                tr.querySelector('.line-center').value =
                    String(data.cost_center_id ?? '');

                tr.querySelector('.line-description').value =
                    data.description ?? '';

                tr.querySelector('.line-debit').value =
                    data.debit ?? '0.00';

                tr.querySelector('.line-credit').value =
                    data.credit ?? '0.00';

                tr.querySelectorAll('.line-debit, .line-credit')
                    .forEach(input => input.addEventListener('input', calculateTotals));

                tr.querySelector('.remove-line').addEventListener('click', () => {
                    if (tbody.children.length <= 2) {
                        notify('A journal requires at least two lines.', false);
                        return;
                    }

                    tr.remove();
                    calculateTotals();
                });

                calculateTotals();
            }

            function cents(raw) {
                const value = String(raw || '').trim();

                if (!/^\d{1,16}(\.\d{1,2})?$/.test(value)) {
                    throw new Error('Enter valid USD amounts with two decimal places.');
                }

                const parts = value.split('.');
                return Number(parts[0]) * 100 +
                    Number((parts[1] || '').padEnd(2, '0'));
            }

            function money(value) {
                return (value / 100).toFixed(2);
            }

            function calculateTotals() {
                let debit = 0;
                let credit = 0;

                try {
                    el('journalLines').querySelectorAll('tr').forEach(tr => {
                        debit += cents(tr.querySelector('.line-debit').value);
                        credit += cents(tr.querySelector('.line-credit').value);
                    });

                    el('totalDebit').textContent = money(debit);
                    el('totalCredit').textContent = money(credit);

                    const balanced = debit > 0 && debit === credit;

                    el('balanceMessage').textContent = balanced
                        ? 'Journal is balanced.'
                        : 'Total debits must equal total credits.';

                    el('balanceMessage').className = balanced
                        ? 'mt-3 rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800'
                        : 'mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-800';

                } catch (error) {
                    el('balanceMessage').textContent = error.message;
                    el('balanceMessage').className =
                        'mt-3 rounded-lg bg-red-50 p-3 text-sm text-red-700';
                }
            }

            function resetForm() {
                form.reset();

                el('journalLines').innerHTML = '';
                el('journalErrors').classList.add('hidden');
                el('journalErrors').textContent = '';

                current = null;
                mode = 'create';

                for (const field of form.elements) {
                    field.disabled = false;
                    field.readOnly = false;
                }

                el('addJournalLine').classList.remove('hidden');
                el('saveJournal').classList.remove('hidden');
                el('saveJournal').disabled = false;
                el('saveJournal').textContent = 'Save Draft';

                addLine();
                addLine();

                filterPeriod('accountingPeriod', '');
            }

            function addJournal() {
                if (!permissions.create) return;

                resetForm();

                el('journalModalTitle').textContent = 'New Manual Journal';
                el('journalModalSubtitle').textContent =
                    'Prepare a balanced debit/credit journal in USD.';

                openModal();
            }

            function populate(data) {
                el('entryDate').value = data.entry_date;
                el('fiscalYear').value = data.fiscal_year_id;

                filterPeriod('accountingPeriod', data.fiscal_year_id);

                el('accountingPeriod').value = data.accounting_period_id;
                el('journalReference').value = data.reference || '';
                el('journalDescription').value = data.description || '';

                el('journalLines').innerHTML = '';

                (data.lines || []).forEach(line => addLine(line));

                calculateTotals();
            }

            function loadJournal(id, displayMode) {
                $.ajax({
                    url:urlFor(routes.show, id),
                    method:'GET',
                    headers:{Accept:'application/json'},
                    success:function (response) {
                        resetForm();

                        const data = response.data;

                        current = data;
                        mode = displayMode;

                        populate(data);

                        el('journalModalTitle').textContent =
                            displayMode === 'view'
                                ? 'Journal Details'
                                : 'Edit Draft Journal';

                        el('journalModalSubtitle').textContent =
                            data.journal_number || `Draft #${data.id}`;

                        if (displayMode === 'view') {
                            for (const field of form.elements) {
                                field.disabled = true;
                                field.readOnly = true;
                            }

                            el('addJournalLine').classList.add('hidden');
                            el('saveJournal').classList.add('hidden');
                        } else {
                            el('saveJournal').textContent = 'Update Draft';
                        }

                        openModal();
                    },
                    error:xhr => notify(
                        xhr.responseJSON?.message ||
                        'Unable to load journal details.',
                        false
                    ),
                });
            }

            function collectLines() {
                return Array.from(
                    el('journalLines').querySelectorAll('tr')
                ).map(tr => ({
                    account_id:tr.querySelector('.line-account').value,
                    cost_center_id:tr.querySelector('.line-center').value || null,
                    description:tr.querySelector('.line-description').value,
                    debit:tr.querySelector('.line-debit').value,
                    credit:tr.querySelector('.line-credit').value,
                }));
            }

            const table = $('#journalsTable').DataTable({
                processing:true,
                serverSide:true,
                pageLength:10,
                lengthMenu:[10,25,50,100],
                scrollX:true,
                autoWidth:false,
                order:[[1,'desc']],

                ajax:{
                    url:routes.index,
                    method:'GET',
                    headers:{Accept:'application/json'},
                    data:data => {
                        data.status = el('filterStatus').value;
                    },
                    error:xhr => notify(
                        xhr.responseJSON?.message ||
                        'Unable to load journals.',
                        false
                    ),
                },

                columns:[
                    {
                        data:'journal_number',
                        render:$.fn.dataTable.render.text(),
                    },
                    {
                        data:'entry_date',
                        render:$.fn.dataTable.render.text(),
                    },
                    {
                        data:'reference',
                        render:value => escapeHtml(value || '—'),
                    },
                    {
                        data:'description',
                        render:value => escapeHtml(value || ''),
                    },
                    {
                        data:'total_debit',
                        render:value => escapeHtml(value ?? '0.00'),
                    },
                    {
                        data:'status',
                        render:value =>
                            '<span class="font-semibold text-[color:var(--theme-primary-ink)]">' +
                            escapeHtml(String(value).toUpperCase()) + '</span>',
                    },
                    {
                        data:null,
                        orderable:false,
                        searchable:false,
                        render:function (value, type, row) {
                            if (type !== 'display') return '';

                            let actions = `
                        <button type="button" data-action="view"
                                class="j-action">View</button>
                    `;

                            if (row.status === 'draft') {
                                if (permissions.edit && !row.reversal_of_id) {
                                    actions += `
                                <button type="button" data-action="edit"
                                        class="j-action">Edit</button>`;
                                }

                                if (permissions.edit) {
                                    actions += `
                                <button type="button" data-action="submit"
                                        class="j-action">Submit</button>
                                <button type="button" data-action="cancel"
                                        class="j-action">Cancel</button>`;
                                }
                            }

                            if (row.status === 'submitted' &&
                                permissions.approve) {
                                actions += `
                            <button type="button" data-action="approve"
                                    class="j-action">Approve</button>`;
                            }

                            if (row.status === 'approved' && permissions.post) {
                                actions += `
                            <button type="button" data-action="post"
                                    class="j-action">Post</button>`;
                            }

                            if (row.status === 'posted' &&
                                permissions.reverse &&
                                !row.reversal_of_id) {
                                actions += `
                            <button type="button" data-action="reverse"
                                    class="j-action">Reverse</button>`;
                            }

                            return '<div class="flex flex-wrap">' +
                                actions + '</div>';
                        },
                    },
                ],
            });

            function reload() {
                table.ajax.reload(null, false);
            }

            el('filterStatus').addEventListener('change', reload);

            el('resetJournalFilters').addEventListener('click', () => {
                el('filterStatus').value = '';
                table.search('');
                reload();
            });

            el('addJournal')?.addEventListener('click', addJournal);

            el('addJournalLine').addEventListener('click', () => {
                if (mode !== 'view') addLine();
            });

            el('closeJournalModal').addEventListener('click', closeModal);
            el('cancelJournalModal').addEventListener('click', closeModal);

            modal.addEventListener('click', event => {
                if (event.target === modal) closeModal();
            });

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                if (saving || mode === 'view') return;

                const editing = mode === 'edit';

                if (
                    (editing && !permissions.edit) ||
                    (!editing && !permissions.create)
                ) return;

                const lines = collectLines();

                try {
                    let debit = 0;
                    let credit = 0;

                    lines.forEach(line => {
                        const d = cents(line.debit);
                        const c = cents(line.credit);

                        if ((d > 0) === (c > 0)) {
                            throw new Error(
                                'Each line must have a debit or credit, not both.'
                            );
                        }

                        debit += d;
                        credit += c;
                    });

                    if (debit <= 0 || debit !== credit) {
                        throw new Error('Journal debits and credits must balance.');
                    }

                    if (!Number.isSafeInteger(debit) ||
                        !Number.isSafeInteger(credit)) {
                        throw new Error('Amount is too large for browser validation.');
                    }

                } catch (error) {
                    notify(error.message, false);
                    return;
                }

                const payload = new FormData(form);

                lines.forEach((line, index) => {
                    Object.entries(line).forEach(([field, value]) => {
                        payload.append(
                            `lines[${index}][${field}]`,
                            value ?? ''
                        );
                    });
                });

                if (editing) {
                    payload.append('_method', 'PUT');
                }

                saving = true;
                el('saveJournal').disabled = true;

                $.ajax({
                    url:editing
                        ? urlFor(routes.update, current.id)
                        : routes.store,
                    method:'POST',
                    data:payload,
                    processData:false,
                    contentType:false,
                    headers:{
                        'X-CSRF-TOKEN':csrf,
                        Accept:'application/json',
                    },
                    success:async function (response) {
                        saving = false;
                        closeModal();
                        reload();
                        await notify(response.message || 'Journal saved.');
                    },
                    error:function (xhr) {
                        const errors = xhr.responseJSON?.errors || {};
                        const messages = Object.values(errors).flat();

                        if (messages.length) {
                            el('journalErrors').textContent =
                                messages.join(' ');
                            el('journalErrors').classList.remove('hidden');
                        }

                        notify(
                            xhr.responseJSON?.message ||
                            'Unable to save journal.',
                            false
                        );
                    },
                    complete:function () {
                        saving = false;
                        el('saveJournal').disabled = false;
                    },
                });
            });

            $('#journalsTable tbody').on(
                'click',
                'button[data-action]',
                async function () {
                    const button = $(this);
                    let row = table.row(button.closest('tr')).data();

                    if (!row) {
                        row = table.row(button.closest('tr').prev()).data();
                    }

                    if (!row) return;

                    const action = button.data('action');

                    if (action === 'view') {
                        loadJournal(row.id, 'view');
                        return;
                    }

                    if (action === 'edit') {
                        loadJournal(row.id, 'edit');
                        return;
                    }

                    if (action === 'reverse') {
                        reversalId = row.id;
                        el('reversalForm').reset();

                        reversalModal.classList.remove('hidden');
                        reversalModal.classList.add('flex');
                        return;
                    }

                    if (!['submit', 'approve', 'post', 'cancel'].includes(action)) {
                        return;
                    }

                    const confirmed = await confirmAction(
                        action.toUpperCase() + ' JOURNAL?',
                        `${row.journal_number}: ${row.description}`
                    );

                    if (!confirmed) return;

                    button.prop('disabled', true);

                    $.ajax({
                        url:urlFor(routes[action], row.id),
                        method:'POST',
                        headers:{
                            'X-CSRF-TOKEN':csrf,
                            Accept:'application/json',
                        },
                        success:response => {
                            reload();
                            notify(response.message);
                        },
                        error:xhr => notify(
                            xhr.responseJSON?.message ||
                            'Unable to process journal.',
                            false
                        ),
                        complete:() => button.prop('disabled', false),
                    });
                }
            );

            el('cancelReversal').addEventListener('click', () => {
                reversalModal.classList.add('hidden');
                reversalModal.classList.remove('flex');
            });

            el('reversalForm').addEventListener('submit', function (event) {
                event.preventDefault();

                if (!permissions.reverse || !reversalId) return;

                const button = el('saveReversal');
                button.disabled = true;

                $.ajax({
                    url:urlFor(routes.reverse, reversalId),
                    method:'POST',
                    data:$(this).serialize(),
                    headers:{
                        'X-CSRF-TOKEN':csrf,
                        Accept:'application/json',
                    },
                    success:response => {
                        reversalModal.classList.add('hidden');
                        reversalModal.classList.remove('flex');
                        reload();
                        notify(response.message);
                    },
                    error:xhr => notify(
                        xhr.responseJSON?.message ||
                        'Unable to prepare reversal.',
                        false
                    ),
                    complete:() => button.disabled = false,
                });
            });

            filterPeriod('accountingPeriod', '');
            filterPeriod('reversalPeriod', '');
        });
    </script>

@endsection
