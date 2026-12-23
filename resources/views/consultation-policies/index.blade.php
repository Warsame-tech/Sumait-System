@extends('layouts.app')

@section('title', 'Consultation Policies')

@section('content')
    @php
        $canCreate = (bool) ($canCreate ?? false);
        $canEdit = (bool) ($canEdit ?? false);
        $booleanFields = [
            'same_doctor_required' => 'Same Doctor Required',
            'same_department_required' => 'Same Department Required',
            'allow_expired_follow_up' => 'Allow Expired Follow-Up',
            'expired_follow_up_requires_approval' => 'Require Supervisor Approval',
            'require_expired_follow_up_reason' => 'Require Exception Reason',
        ];
    @endphp

    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Consultation Policies</h1>
                <p class="mt-1 text-sm text-slate-500">Configure OPD follow-up eligibility, expiry periods and exceptional follow-up approvals.</p>
            </div>
            @if($canCreate)
                <button id="addPolicyButton" type="button" class="inline-flex items-center gap-2 rounded-xl bg-[var(--theme-secondary)] px-5 py-3 text-sm font-semibold text-white hover:bg-[var(--theme-secondary)]">
                    <i data-lucide="plus" class="h-4 w-4"></i> Add Consultation Policy
                </button>
            @endif
        </div>
        <div id="policyFeedback" class="hidden" role="status"></div>
        <div id="policyCoverageNote" @class(['rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-800', 'hidden' => $hasApplicablePolicy ?? false])>
            No active policy applies today. Configure an active policy effective today or earlier before using consultation eligibility.
        </div>
        <section class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-4"><h2 class="text-base font-bold text-[color:var(--theme-primary-ink)]">Policy Search</h2></div>
            <form id="policySearchForm" class="p-4 md:p-5">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="policy-field"><label for="searchPolicyName">Policy Name</label><input id="searchPolicyName" name="name" maxlength="100" placeholder="Policy name" class="policy-input"></div>
                    <div class="policy-field"><label for="searchPolicyStatus">Status</label><select id="searchPolicyStatus" name="is_active" class="policy-input"><option value="">All Statuses</option><option value="1">Active</option><option value="0">Inactive</option></select></div>
                    <div class="policy-field"><label for="searchEffectiveFrom">Effective Date From</label><input id="searchEffectiveFrom" name="effective_from" type="date" class="policy-input"></div>
                    <div class="policy-field"><label for="searchEffectiveTo">Effective Date To</label><input id="searchEffectiveTo" name="effective_to" type="date" class="policy-input"></div>
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button id="resetPolicySearch" type="button" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700">Reset</button>
                    <button type="submit" class="rounded-lg bg-[var(--theme-primary)] px-6 py-2.5 text-sm font-semibold text-white">Search Policies</button>
                </div>
            </form>
        </section>
        <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
                <h2 class="text-base font-bold text-[color:var(--theme-primary-ink)]">Consultation Policies Directory</h2>
                <span class="text-xs text-slate-500">Effective-dated follow-up eligibility</span>
            </div>
            <div class="min-w-0 p-3 md:p-5">
                <table id="policiesTable" class="display stripe hover w-full" style="width:100%" aria-label="Consultation policies directory">
                    <thead><tr><th>No.</th><th>Policy Name</th><th>Follow-Up Days</th><th>Same Doctor Required</th><th>Same Department Required</th><th>Expired Follow-Up Allowed</th><th>Approval Required</th><th>Maximum Extra Days</th><th>Effective From</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>

    {{-- SINGLE ADD / EDIT / VIEW MODAL --}}
    <div id="policyModal" class="fixed inset-0 z-[100] hidden items-center justify-center bg-slate-950/60 p-2 sm:p-4"
         role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="policyModalTitle">
        <div class="flex max-h-[95vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl">
            <div class="flex shrink-0 items-center justify-between border-b bg-[var(--theme-primary)] px-5 py-4 text-white">
                <div><h2 id="policyModalTitle" class="text-lg font-bold">Add Consultation Policy</h2><p class="mt-1 text-xs text-slate-200">Standard eligibility and exceptional follow-up rules</p></div>
                <button type="button" data-close-policy class="rounded-lg p-2 hover:bg-white/10" aria-label="Close policy dialog"><i data-lucide="x" class="h-5 w-5"></i></button>
            </div>
            <form id="policyForm" class="min-h-0 overflow-y-auto" novalidate>
                <div class="space-y-5 p-4 md:p-6">
                    <div id="policyFormError" class="hidden rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700" role="alert"></div>
                    <div id="policyHistoryNote" class="hidden rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800">
                        This policy has consultation history. To change its rules, choose a future effective date and Active status. Saving creates a replacement and preserves the original policy. Creating replacements requires Add permission.
                    </div>
                    <section class="rounded-xl border border-slate-200 p-4">
                        <h3 class="mb-4 text-sm font-bold text-[color:var(--theme-primary-ink)]">Policy Information</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="policy-field"><label for="policyName">Policy Name <span class="text-red-600">*</span></label><input id="policyName" name="name" maxlength="100" required class="policy-input"><p data-error="name" class="policy-error hidden"></p></div>
                            <div class="policy-field"><label for="policyDays">Follow-Up Days <span class="text-red-600">*</span></label><input id="policyDays" name="follow_up_days" type="number" min="1" max="65535" step="1" value="7" required class="policy-input"><p data-error="follow_up_days" class="policy-error hidden"></p></div>
                            <div class="policy-field"><label for="policyEffectiveFrom">Effective From <span class="text-red-600">*</span></label><input id="policyEffectiveFrom" name="effective_from" type="date" value="{{ $today }}" required class="policy-input"><p data-error="effective_from" class="policy-error hidden"></p></div>
                            <div class="policy-field"><label for="policyStatus">Active Status</label><select id="policyStatus" name="is_active" class="policy-input"><option value="1">Active</option><option value="0">Inactive</option></select><p data-error="is_active" class="policy-error hidden"></p></div>
                        </div>
                        <p class="mt-3 text-xs text-slate-500">The latest active policy effective on or before the registration date applies. Only one active policy may start on each date.</p>
                    </section>
                    <section class="rounded-xl border border-slate-200 p-4">
                        <h3 class="mb-4 text-sm font-bold text-[color:var(--theme-primary-ink)]">Standard Eligibility Rules</h3>
                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            @foreach(array_slice($booleanFields, 0, 2, true) as $field => $label)
                                <div class="policy-field"><label for="policy_{{ $field }}">{{ $label }}</label><select id="policy_{{ $field }}" name="{{ $field }}" class="policy-input policy-select"><option value="1">Yes</option><option value="0">No</option></select><p data-error="{{ $field }}" class="policy-error hidden"></p></div>
                            @endforeach
                        </div>
                        <p class="mt-3 text-xs text-slate-500">The standard expiry is the original consultation date plus Follow-Up Days. The expiry date is included, using calendar days in the hospital timezone.</p>
                    </section>
                    <section class="rounded-xl border border-slate-200 p-4">
                        <h3 class="mb-4 text-sm font-bold text-[color:var(--theme-primary-ink)]">Expired Follow-Up Settings</h3>
                        <div class="policy-field sm:max-w-sm">
                            <label for="policy_allow_expired_follow_up">Allow Expired Follow-Up</label>
                            <select id="policy_allow_expired_follow_up" name="allow_expired_follow_up" class="policy-input policy-select"><option value="0">No</option><option value="1">Yes</option></select>
                            <p data-error="allow_expired_follow_up" class="policy-error hidden"></p>
                        </div>
                        <p id="expiredPolicyDisabledNote" class="mt-3 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">After expiry, patients must register as First Visit using the selected doctor's consultation fee.</p>
                        <div id="expiredPolicyOptions" class="mt-4 hidden grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach(array_slice($booleanFields, 3, null, true) as $field => $label)
                                <div class="policy-field"><label for="policy_{{ $field }}">{{ $label }}</label><select id="policy_{{ $field }}" name="{{ $field }}" class="policy-input policy-select"><option value="1">Yes</option><option value="0">No</option></select><p data-error="{{ $field }}" class="policy-error hidden"></p></div>
                            @endforeach
                            <div class="policy-field">
                                <label for="policyMaximumDays">Maximum Additional Days After Expiry</label><input id="policyMaximumDays" name="expired_follow_up_max_days" type="number" min="1" max="65535" step="1" class="policy-input" placeholder="No additional day limit">
                                <p class="mt-1 text-xs text-slate-500">Leave blank for no additional day limit.</p><p data-error="expired_follow_up_max_days" class="policy-error hidden"></p>
                            </div>
                        </div>
                    </section>
                    <p class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm font-semibold text-emerald-800">All approved or eligible Follow-Up consultations are FREE ($0.00).</p>
                    <section id="policyStoredSummary" class="hidden rounded-xl bg-slate-50 p-4">
                        <h3 class="mb-2 text-sm font-bold text-[color:var(--theme-primary-ink)]">Saved Policy Summary</h3>
                        <p id="policySummary" class="text-sm leading-6 text-slate-600"></p>
                        <dl id="policyAudit" class="mt-4 grid grid-cols-1 gap-3 text-xs sm:grid-cols-2"></dl>
                    </section>
                </div>
                <div class="sticky bottom-0 flex justify-end gap-2 border-t bg-white px-5 py-4">
                    <button type="button" data-close-policy id="cancelPolicyButton" class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-semibold text-slate-700">Cancel</button>
                    <button id="savePolicyButton" type="submit" class="rounded-lg bg-[var(--theme-secondary)] px-6 py-2.5 text-sm font-semibold text-white disabled:opacity-50">Save Policy</button>
                </div>
            </form>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>
        .policy-field label { display:block; margin-bottom:6px; color:var(--theme-primary-ink); font-size:12px; font-weight:600; }
        .policy-input { width:100%; min-width:0; min-height:41px; border:1px solid var(--theme-border); border-radius:8px; padding:9px 11px; color:var(--theme-primary-ink); font-size:13px; }
        .policy-input:focus { outline:none; border-color:var(--theme-secondary); box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent); }
        .policy-input[readonly], .policy-input:disabled { background:#f8fafc; }
        .policy-error { margin-top:5px; color:var(--theme-accent-ink); font-size:12px; }
        #policyModal .select2-container { width:100% !important; }
        #policyModal .select2-selection--single { height:41px !important; border:1px solid var(--theme-border) !important; border-radius:8px !important; }
        #policyModal .select2-selection__rendered { line-height:39px !important; font-size:13px; }
        #policyModal .select2-selection__arrow { height:39px !important; }
        #policiesTable { width:100% !important; }
        #policiesTable thead th { background:#f8fafc; color:var(--theme-primary-ink); padding:13px 11px; font-size:12px; white-space:nowrap; }
        #policiesTable tbody td { padding:12px 11px; color:var(--theme-primary-ink); font-size:12px; vertical-align:middle; }
        #policiesTable_wrapper .dataTables_length, #policiesTable_wrapper .dataTables_filter { margin-bottom:15px; }
        #policiesTable_wrapper .dataTables_length select, #policiesTable_wrapper .dataTables_filter input { border:1px solid var(--theme-border); padding:8px; border-radius:8px; }
        #policiesTable_wrapper .dataTables_paginate .paginate_button.current { background:var(--theme-primary) !important; border:1px solid var(--theme-primary) !important; color:white !important; }
        .policy-action-button { display:inline-flex; align-items:center; gap:5px; padding:7px 9px; border:1px solid var(--theme-primary); border-radius:5px; background:var(--theme-primary); color:var(--theme-primary-text); font-size:11px; font-weight:600; white-space:nowrap; }
        .policy-action-button:hover { background:var(--theme-primary); }
        .policy-action-button-secondary { background:white; border-color:#b8c8d5; color:var(--theme-primary-ink); }
        .policy-action-button-danger { background:white; border-color:color-mix(in srgb, var(--theme-accent) 10%, white); color:var(--theme-accent-ink); }
        .policy-action-button:disabled { opacity:.55; cursor:not-allowed; }
        @media(max-width:640px) { #policiesTable_wrapper .dataTables_length, #policiesTable_wrapper .dataTables_filter { float:none; text-align:left; } }
    </style>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';
            const $ = window.jQuery;
            const canCreate = @json($canCreate);
            const canEdit = @json($canEdit);
            const csrf = @json(csrf_token());
            const urls = {
                index:@json(route('consultation-policies.index')),
                store:@json(route('consultation-policies.store')),
                update:@json(route('consultation-policies.update', ['consultationPolicy' => '__ID__'])),
                status:@json(route('consultation-policies.status', ['consultationPolicy' => '__ID__'])),
            };
            const byId = id => document.getElementById(id);
            const modal = byId('policyModal'), form = byId('policyForm'), saveButton = byId('savePolicyButton');
            const fields = ['name','follow_up_days','effective_from','is_active','same_doctor_required','same_department_required','allow_expired_follow_up','expired_follow_up_requires_approval','expired_follow_up_max_days','require_expired_follow_up_reason'];
            const booleanFields = ['is_active','same_doctor_required','same_department_required','allow_expired_follow_up','expired_follow_up_requires_approval','require_expired_follow_up_reason'];
            const urlFor = (template, id) => template.replace('__ID__', encodeURIComponent(id));
            const escapeHtml = value => $('<div>').text(String(value ?? '')).html();
            const pendingStatus = new Set();
            let selected = null, viewMode = false, saving = false, previousFocus = null, previousOverflow = '';

            function notify(message, success = true) {
                if (window.Swal) return Swal.fire({icon:success ? 'success' : 'error', title:success ? 'Success' : 'Unable to Continue', text:String(message), confirmButtonColor:'var(--theme-primary)'});
                const feedback = byId('policyFeedback');
                feedback.className = 'rounded-xl border p-4 text-sm ' + (success ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-red-200 bg-red-50 text-red-800');
                feedback.textContent = message;
            }
            function safeError(xhr, fallback) {
                if ([401,419].includes(xhr.status)) return 'Your session expired. Please sign in again.';
                if (xhr.status === 403) return 'You do not have permission to perform this action.';
                if ([409,422].includes(xhr.status)) return xhr.responseJSON?.message || 'Please correct the highlighted fields.';
                return fallback;
            }
            $('.policy-select').select2({dropdownParent:$('#policyModal'), width:'100%', minimumResultsForSearch:Infinity});

            function expiredSettings() {
                const enabled = form.elements.allow_expired_follow_up.value === '1';
                byId('expiredPolicyOptions').classList.toggle('hidden', !enabled && !viewMode);
                byId('expiredPolicyDisabledNote').classList.toggle('hidden', enabled);
                byId('expiredPolicyDisabledNote').textContent = viewMode
                    ? 'Expired follow-ups are disabled. The saved exception settings below are ignored.'
                    : "After expiry, patients must register as First Visit using the selected doctor's consultation fee.";
                byId('expiredPolicyOptions').querySelectorAll('[name]').forEach(node => { node.disabled = viewMode || saving || !enabled; });
            }
            $('#policy_allow_expired_follow_up').on('change', expiredSettings);

            function clearErrors() {
                form.querySelectorAll('[data-error]').forEach(node => { node.textContent = ''; node.classList.add('hidden'); });
                form.querySelectorAll('[aria-invalid]').forEach(node => node.removeAttribute('aria-invalid'));
                byId('policyFormError').classList.add('hidden');
            }
            function showErrors(xhr) {
                const errors = xhr.responseJSON?.errors || {};
                Object.entries(errors).forEach(([field, messages]) => {
                    const node = [...form.querySelectorAll('[data-error]')].find(item => item.dataset.error === field);
                    if (node) { node.textContent = messages[0]; node.classList.remove('hidden'); }
                    form.elements[field]?.setAttribute('aria-invalid', 'true');
                });
                byId('policyFormError').textContent = [safeError(xhr, 'Unable to save policy. Please try again.'), ...Object.values(errors).flat()].join(' ');
                byId('policyFormError').classList.remove('hidden');
                byId('policyFormError').scrollIntoView({block:'nearest'});
            }

            $.fn.dataTable.ext.errMode = 'none';
            const text = $.fn.dataTable.render.text();
            const yesNo = value => value ? 'Yes' : 'No';
            const table = $('#policiesTable').DataTable({
                processing:true, serverSide:true, scrollX:true, autoWidth:false,
                pageLength:10, lengthMenu:[10,25,50,100], order:[[8,'desc']],
                ajax:{url:urls.index, data:function (data) { $('#policySearchForm').serializeArray().forEach(field => { data[field.name] = field.value; }); },
                    error:xhr => notify(xhr.status === 422 ? Object.values(xhr.responseJSON?.errors || {}).flat().join(' ') : safeError(xhr, 'Unable to load consultation policies.'), false)},
                columns:[
                    {data:null, render:(data,type,row,meta) => meta.settings._iDisplayStart + meta.row + 1},
                    {data:'name', render:text}, {data:'follow_up_days'},
                    {data:'same_doctor_required', render:yesNo}, {data:'same_department_required', render:yesNo},
                    {data:'allow_expired_follow_up', render:yesNo},
                    {data:'expired_follow_up_requires_approval', render:(value,type,row) => row.allow_expired_follow_up ? yesNo(value) : '—'},
                    {data:'expired_follow_up_max_days', render:(value,type,row) => row.allow_expired_follow_up ? (value ?? 'No limit') : '—'},
                    {data:'effective_from_display', render:text},
                    {data:'is_active', render:active => active ? '<span class="rounded-full bg-emerald-50 px-2 py-1 text-emerald-700">Active</span>' : '<span class="rounded-full bg-slate-100 px-2 py-1 text-slate-600">Inactive</span>'},
                    {data:null, orderable:false, searchable:false, render:function (data,type,row) {
                        let buttons = '<button type="button" data-action="view" class="policy-action-button policy-action-button-secondary"><i data-lucide="eye" class="h-3 w-3"></i>View</button>';
                        if (canEdit) {
                            buttons += '<button type="button" data-action="edit" class="policy-action-button"><i data-lucide="pencil" class="h-3 w-3"></i>Edit</button>';
                            buttons += '<button type="button" data-action="status" class="policy-action-button ' + (row.is_active ? 'policy-action-button-danger' : 'policy-action-button-secondary') + '">' + (row.is_active ? 'Deactivate' : 'Activate') + '</button>';
                        }
                        return '<div class="flex items-center gap-1.5 whitespace-nowrap">' + buttons + '</div>';
                    }},
                ],
                language:{emptyTable:'No consultation policies have been configured.', zeroRecords:'No policies match your search.'},
                drawCallback:() => { if (window.lucide) lucide.createIcons(); },
            });

            function openPolicy(row = null, readonly = false) {
                if (!readonly && !(row ? canEdit : canCreate)) return;
                selected = row;
                viewMode = readonly;
                form.reset();
                clearErrors();
                fields.forEach(name => {
                    const field = form.elements[name];
                    if (row) field.value = booleanFields.includes(name) ? (row[name] ? '1' : '0') : (row[name] ?? '');
                    field.disabled = readonly;
                    if (field.tagName === 'INPUT') field.readOnly = readonly;
                });
                $('.policy-select').trigger('change');
                expiredSettings();
                byId('policyModalTitle').textContent = readonly ? 'View Consultation Policy' : (row ? 'Edit Consultation Policy' : 'Add Consultation Policy');
                byId('policyHistoryNote').classList.toggle('hidden', !row?.has_consultations || readonly);
                byId('policyStoredSummary').classList.toggle('hidden', !row);
                byId('policySummary').textContent = row?.summary || '';
                byId('policyAudit').innerHTML = row ? [
                    ['Created By', row.created_by_name], ['Updated By', row.updated_by_name], ['Created Date', row.created_at], ['Updated Date', row.updated_at],
                ].map(([label,value]) => '<div><dt class="font-semibold text-slate-500">' + label + '</dt><dd class="mt-1 text-slate-700">' + escapeHtml(value || '—') + '</dd></div>').join('') : '';
                saveButton.classList.toggle('hidden', readonly);
                saveButton.textContent = row ? 'Update Policy' : 'Save Policy';
                byId('cancelPolicyButton').textContent = readonly ? 'Close' : 'Cancel';
                previousFocus = document.activeElement;
                previousOverflow = document.body.style.overflow;
                document.body.style.overflow = 'hidden';
                modal.classList.remove('hidden'); modal.classList.add('flex'); modal.setAttribute('aria-hidden', 'false');
                modal.querySelector('[data-close-policy]').focus();
                if (window.lucide) lucide.createIcons();
            }
            function closePolicy() {
                if (saving) return;
                $('.policy-select').select2('close');
                modal.classList.add('hidden'); modal.classList.remove('flex'); modal.setAttribute('aria-hidden', 'true');
                document.body.style.overflow = previousOverflow;
                previousFocus?.focus();
            }
            $('#addPolicyButton').on('click', () => openPolicy());
            $('[data-close-policy]').on('click', closePolicy);
            modal.addEventListener('click', event => { if (event.target === modal) closePolicy(); });
            modal.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') { event.preventDefault(); closePolicy(); }
                if (event.key !== 'Tab') return;
                const nodes = [...modal.querySelectorAll('button:not(:disabled),input:not(:disabled),select:not(:disabled),[tabindex="0"]')].filter(node => node.getClientRects().length);
                const first = nodes[0], last = nodes[nodes.length - 1];
                if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
                if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
            });
            $('#policySearchForm').on('submit', function (event) { event.preventDefault(); table.ajax.reload(); });
            $('#resetPolicySearch').on('click', function () { byId('policySearchForm').reset(); table.search('').ajax.reload(); });

            $('#policiesTable').on('click', '[data-action]', async function () {
                const row = table.row($(this).closest('tr')).data();
                if (!row) return;
                if (this.dataset.action === 'view') return openPolicy(row, true);
                if (this.dataset.action === 'edit') return openPolicy(row);
                if (!canEdit || pendingStatus.has(row.id)) return;
                if (!window.Swal) return notify('Confirmation service unavailable. Please reload the page.', false);
                pendingStatus.add(row.id); this.disabled = true;
                try {
                    const result = await Swal.fire({title:row.is_active ? 'Deactivate Policy?' : 'Activate Policy?', text:'This changes policy availability. Historical consultation rules are preserved.', icon:'question', showCancelButton:true, confirmButtonColor:'var(--theme-primary)'});
                    if (!result.isConfirmed) return;
                    const response = await $.ajax({url:urlFor(urls.status,row.id), method:'PATCH', headers:{'X-CSRF-TOKEN':csrf, Accept:'application/json'}});
                    table.ajax.reload(null,false); notify(response.message);
                    byId('policyCoverageNote').classList.toggle('hidden', response.has_applicable_policy);
                } catch (xhr) { notify(safeError(xhr,'Unable to change policy status.'),false); }
                finally { pendingStatus.delete(row.id); this.disabled = false; }
            });
            $('#policyForm').on('submit', function (event) {
                event.preventDefault();
                if (saving || viewMode || !(selected ? canEdit : canCreate)) return;
                clearErrors();
                const data = {};
                fields.forEach(name => { data[name] = form.elements[name].value; });
                saving = true; saveButton.disabled = true; saveButton.textContent = 'Saving…';
                form.querySelectorAll('[name]').forEach(node => { node.disabled = true; });
                $.ajax({url:selected ? urlFor(urls.update,selected.id) : urls.store, method:selected ? 'PUT' : 'POST', data, headers:{'X-CSRF-TOKEN':csrf, Accept:'application/json'}})
                    .done(function (response) {
                        saving = false; closePolicy(); table.ajax.reload(null,!selected); notify(response.message);
                        byId('policyCoverageNote').classList.toggle('hidden', response.has_applicable_policy);
                    }).fail(showErrors).always(function () {
                        saving = false; saveButton.disabled = false; saveButton.textContent = selected ? 'Update Policy' : 'Save Policy';
                        form.querySelectorAll('[name]').forEach(node => { node.disabled = false; }); expiredSettings();
                    });
            });
        });
    </script>
@endsection
