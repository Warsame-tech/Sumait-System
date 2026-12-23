@extends('layouts.app')

@section('title', 'Purchase Request Approvals')

@section('content')
    <div class="w-full min-w-0 max-w-none space-y-5 pb-8">
        <div>
            <h1 class="text-xl font-bold text-[color:var(--theme-primary-ink)] md:text-2xl">Purchase Request Approvals</h1>
            <p class="mt-1 text-sm text-slate-500">Review and authorize purchase requests submitted by hospital departments.</p>
        </div>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach(['submitted'=>'Awaiting Approval','approved'=>'Approved','partially_approved'=>'Partially Approved','rejected'=>'Rejected'] as $status=>$label)
                <div class="rounded-xl border border-slate-200 bg-white px-5 py-4 shadow-sm">
                    <p class="text-xs font-medium text-slate-500">{{ $label }}</p>
                    <p data-summary="{{ $status }}" class="mt-2 text-2xl font-bold text-[color:var(--theme-primary-ink)]">—</p>
                </div>
            @endforeach
        </div>

        <section class="w-full min-w-0 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-100 px-5 py-5">
                <h2 class="flex items-center gap-2 text-base font-bold text-[color:var(--theme-primary-ink)]">
                    <i data-lucide="clipboard-check" class="h-5 w-5 text-[color:var(--theme-secondary-ink)]"></i>
                    Purchase Request Approval Directory
                </h2>
            </div>
            <div class="p-3 md:p-5">
                <div class="mb-5 grid gap-3 sm:grid-cols-2 xl:grid-cols-6">
                    <label class="approval-filter">Status
                        <select id="approvalStatus">
                            <option value="submitted">Submitted</option>
                            <option value="">All submitted and processed</option>
                            @foreach(['approved','partially_approved','rejected','cancelled'] as $status)
                                <option value="{{ $status }}">{{ ucwords(str_replace('_',' ',$status)) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="approval-filter">Department
                        <select id="approvalDepartment">
                            <option value="">All permitted departments</option>
                            @foreach($departments as $department)
                                <option value="{{ $department->id }}">{{ $department->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="approval-filter">Priority
                        <select id="approvalPriority"><option value="">All priorities</option><option value="normal">Normal</option><option value="urgent">Urgent</option></select>
                    </label>
                    <label class="approval-filter">Date From<input id="approvalDateFrom" type="date"></label>
                    <label class="approval-filter">Date To<input id="approvalDateTo" type="date"></label>
                    <div class="flex items-end"><button id="resetApprovalFilters" type="button" class="rounded-lg border border-slate-300 px-4 py-2.5 text-sm font-medium text-[color:var(--theme-primary-ink)]">Reset Filters</button></div>
                </div>
                <table id="approvalsTable" class="display stripe hover w-full" style="width:100%" aria-label="Purchase request approvals">
                    <thead><tr>
                        @foreach(['PR Number','Request Date','Department','Requested By','Priority','Items','Estimated Amount (USD)','Status','Submitted Date','Actions'] as $heading)
                            <th>{{ $heading }}</th>
                        @endforeach
                    </tr></thead>
                    <tbody></tbody>
                </table>
            </div>
        </section>
    </div>

    <div id="approvalModal" class="hidden" role="dialog" aria-modal="true" aria-hidden="true" aria-labelledby="approvalModalTitle">
        <div class="approval-panel">
            <div class="flex shrink-0 items-center justify-between bg-[var(--theme-primary)] px-5 py-4 text-white sm:px-6">
                <div class="flex items-center gap-3">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-white/10"><i data-lucide="clipboard-check" class="h-5 w-5"></i></div>
                    <div><h2 id="approvalModalTitle" class="text-lg font-semibold">Purchase Request Details</h2><p class="text-xs text-slate-200">Request information and authorization decisions</p></div>
                </div>
                <button type="button" data-close-approval aria-label="Close modal" class="rounded-lg p-2 hover:bg-white/10"><i data-lucide="x" class="h-5 w-5"></i></button>
            </div>
            <form id="approvalForm" class="flex min-h-0 flex-1 flex-col" novalidate>
                @csrf
                <div class="approval-body space-y-5 p-5 sm:p-6">
                    <dl id="approvalInformation" class="grid gap-x-6 gap-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4 sm:grid-cols-2 lg:grid-cols-3"></dl>
                    <div id="approvalItemScroll" class="overflow-x-auto rounded-xl border border-slate-200">
                        <table class="w-full min-w-[1050px] text-sm">
                            <thead class="bg-slate-50 text-left text-xs text-[color:var(--theme-primary-ink)]"><tr>
                                @foreach(['Item','Unit','Requested Qty','Approved Qty','Rejected Qty','Estimated Unit Cost','Estimated Total','Request Remarks','Approval Remarks'] as $heading)<th class="px-3 py-3">{{ $heading }}</th>@endforeach
                            </tr></thead>
                            <tbody id="approvalLines"></tbody>
                        </table>
                    </div>
                    <p id="approvalReviewNotice" class="hidden text-sm text-slate-600" role="status"></p>
                    <label id="approvalRemarksField" class="block text-sm font-medium text-slate-700">General Approval Remarks
                        <textarea id="approvalRemarks" rows="2" maxlength="5000" class="mt-1.5 w-full rounded-lg border border-slate-300 px-3 py-2.5 text-sm"></textarea>
                    </label>
                    <div id="approvalDecisionDetails" class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm"></div>
                </div>
                <div class="flex shrink-0 flex-wrap justify-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4 sm:px-6">
                    <button type="button" data-close-approval class="rounded-lg border border-slate-300 px-5 py-2.5 text-sm font-medium text-[color:var(--theme-primary-ink)]">Close</button>
                    <button type="button" id="rejectApprovalRequest" class="rounded-lg border border-red-200 bg-white px-5 py-2.5 text-sm font-semibold text-red-700">Reject Request</button>
                    <button type="submit" id="confirmApproval" class="rounded-lg bg-[var(--theme-secondary)] px-5 py-2.5 text-sm font-semibold text-white hover:bg-[var(--theme-secondary)]">Confirm Approval</button>
                </div>
            </form>
        </div>
    </div>

    <link rel="stylesheet" href="https://cdn.datatables.net/1.13.8/css/jquery.dataTables.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css">
    <style>

        /*
        |--------------------------------------------------------------------------
        | FULL-WIDTH DEPARTMENT TABLE
        |--------------------------------------------------------------------------
        */

        #approvalsTable {
            width: 100% !important;
            border-collapse: collapse;
        }

        #approvalsTable thead th {
            background: #f8fafc;
            color:var(--theme-primary-ink);
            font-size: 12px;
            font-weight: 700;
            padding: 14px 12px;
            white-space: nowrap;
            border-bottom: 1px solid var(--theme-border);
        }

        #approvalsTable tbody td {
            padding: 13px 12px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            vertical-align: middle;
            white-space: nowrap;
        }

        #approvalsTable tbody tr:hover {
            background: #f8fafc;
        }

        #approvalsTable tbody td:last-child {
            min-width: 165px;
        }

        /*
        |--------------------------------------------------------------------------
        | DATATABLES LAYOUT
        |--------------------------------------------------------------------------
        */

        #approvalsTable_wrapper {
            width: 100%;
            min-width: 0;
        }

        #approvalsTable_wrapper .dataTables_scroll {
            width: 100%;
        }

        #approvalsTable_wrapper .dataTables_scrollBody {
            width: 100%;
        }

        #approvalsTable_wrapper .dataTables_scrollHead {
            width: 100%;
        }

        #approvalsTable_wrapper .dataTables_length,
        #approvalsTable_wrapper .dataTables_filter {
            margin-bottom: 16px;
        }

        #approvalsTable_wrapper .dataTables_length select,
        #approvalsTable_wrapper .dataTables_filter input {
            border: 1px solid var(--theme-border);
            border-radius: 8px;
            background: #fff;
            padding: 8px 10px;
            font-size: 13px;
            color:var(--theme-primary-ink);
            outline: none;
        }

        #approvalsTable_wrapper .dataTables_filter input {
            min-width: 210px;
            margin-left: 10px;
        }

        #approvalsTable_wrapper .dataTables_filter input:focus {
            border-color: var(--theme-secondary);
            box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-secondary) 12%, transparent);
        }

        #approvalsTable_wrapper .dataTables_info,
        #approvalsTable_wrapper .dataTables_paginate {
            padding-top: 18px;
            font-size: 12px;
            color:var(--theme-primary-ink);
        }

        #approvalsTable_wrapper .dataTables_paginate
        .paginate_button {
            border-radius: 8px !important;
        }

        #approvalsTable_wrapper .dataTables_paginate
        .paginate_button.current {
            background: var(--theme-primary) !important;
            color: #fff !important;
            border: 1px solid var(--theme-primary) !important;
        }

        #approvalsTable_wrapper .dataTables_paginate
        .paginate_button.current:hover {
            color: #fff !important;
        }

        /*
        |--------------------------------------------------------------------------
        | SELECT2
        |--------------------------------------------------------------------------
        */

        #approvalModal .select2-container {
            width: 100% !important;
        }

        #approvalModal .select2-container
        .select2-selection--single {
            height: 42px;
            border: 1px solid var(--theme-border);
            border-radius: 8px;
        }

        #approvalModal .select2-container--default
        .select2-selection--single
        .select2-selection__rendered {
            line-height: 40px;
            padding-left: 12px;
            color:var(--theme-primary-ink);
        }

        #approvalModal .select2-container--default
        .select2-selection--single
        .select2-selection__arrow {
            height: 40px;
        }

        /*
        |--------------------------------------------------------------------------
        | RESPONSIVE
        |--------------------------------------------------------------------------
        */

        @media (max-width: 767px) {
            #approvalsTable_wrapper .dataTables_length,
            #approvalsTable_wrapper .dataTables_filter {
                float: none;
                text-align: left;
                width: 100%;
            }

            #approvalsTable_wrapper .dataTables_filter input {
                width: 100%;
                min-width: 0;
                margin: 8px 0 0;
            }

            #approvalsTable_wrapper .dataTables_info,
            #approvalsTable_wrapper .dataTables_paginate {
                float: none;
                text-align: center;
            }
        }
    
        .approval-filter { display:block; min-width:0; font-size:12px; font-weight:500; color:var(--theme-primary-ink); }
        .approval-filter input, .approval-filter select { display:block; width:100%; height:42px; margin-top:6px; border:1px solid var(--theme-border); border-radius:8px; padding:8px 10px; background:#fff; font-size:13px; color:var(--theme-primary-ink); }
        #approvalModal { position:fixed; inset:0; z-index:100; width:100%; height:100dvh; padding:20px; align-items:center; justify-content:center; background:rgba(15,23,42,.6); }
        #approvalModal.hidden { display:none; }
        #approvalModal:not(.hidden) { display:flex; }
        #approvalModal .approval-panel { display:flex; flex-direction:column; width:100%; max-width:1280px; max-height:calc(100dvh - 40px); overflow:hidden; border-radius:16px; background:white; box-shadow:0 20px 60px #0003; }
        #approvalForm { overflow:hidden; }
        .approval-body { min-height:0; flex:1 1 auto; overflow-y:auto; }
        #approvalsTable_wrapper { max-width:100%; overflow:hidden; }
        #approvalsTable_wrapper .dataTables_scrollBody { overflow-x:auto !important; direction:ltr; }
        #approvalsTable_wrapper .dataTables_scrollHead { overflow:hidden !important; direction:ltr; }
        #approvalsTable_wrapper .dataTables_scrollHeadInner { margin-left:0 !important; padding-left:0 !important; }
        #approvalsTable_wrapper table.dataTable { margin-left:0 !important; }
        #approvalItemScroll { max-width:100%; }
        #approvalLines .quantity-invalid { border-color:var(--theme-accent); }
        #approvalLines td { padding:12px; border-top:1px solid var(--theme-border); vertical-align:top; color:var(--theme-primary-ink); }
        #approvalLines input { min-height:42px; border:1px solid var(--theme-border); border-radius:8px; padding:9px 12px; font-size:13px; }
        #approvalModal input:focus, #approvalModal textarea:focus { outline:none; border-color:var(--theme-secondary); box-shadow:0 0 0 3px color-mix(in srgb, var(--theme-secondary) 10%, transparent); }
        #approvalModal button:disabled { opacity:.5; cursor:wait; }
        #approvalDepartment + .select2-container { display:block; margin-top:6px; width:100% !important; }
        @media(max-width:767px) { #approvalModal { padding:12px; } #approvalModal .approval-panel { max-height:calc(100dvh - 24px); } }
    </style>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.datatables.net/1.13.8/js/jquery.dataTables.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            'use strict';
            const base = @json(route('procurement.purchase-request-approvals.index'));
            const canApprove = @json($canApprove);
            const csrf = @json(csrf_token());
            const modal = document.getElementById('approvalModal');
            const form = document.getElementById('approvalForm');
            let table, busy = false, review = false, current = null, lastFocus = null, resetHorizontal = true;
            const escape = value => $('<div>').text(value ?? '').html();
            const money = value => Number(value || 0).toFixed(4);
            const label = value => String(value || '').replaceAll('_', ' ').replace(/\b\w/g, c => c.toUpperCase());
            const date = value => value ? new Date(value).toLocaleString('en-GB', {timeZone:'Africa/Mogadishu'}) : '—';
            const colors = {submitted:'bg-blue-100 text-blue-700',approved:'bg-green-100 text-green-700',partially_approved:'bg-amber-100 text-amber-800',rejected:'bg-red-100 text-red-700',cancelled:'bg-slate-100 text-slate-700'};

            function notify(message, success = false) {
                return Swal.fire({icon:success?'success':'error',text:message,confirmButtonColor:'var(--theme-secondary)'});
            }
            function openModal(show) {
                modal.classList.toggle('hidden', !show);
                modal.setAttribute('aria-hidden', String(!show));
                document.body.style.overflow = show ? 'hidden' : '';
                if (show) modal.querySelector('[data-close-approval]').focus({preventScroll:true});
                else lastFocus?.focus({preventScroll:true});
                if (show) document.getElementById('approvalItemScroll').scrollLeft=0;
            }
            function setBusy(value) {
                busy = value;
                $('#approvalForm button').prop('disabled', value);
            }
            function ajax(url, method, data = {}) {
                return $.ajax({url,method,data,headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}})
                    .fail(xhr => {
                        const response = xhr.responseJSON;
                        notify(response?.errors ? Object.values(response.errors).flat().join('\n') : response?.message || 'The operation could not be completed. Please refresh and try again.');
                    });
            }
            function information(name, value) {
                return `<div><dt class="text-xs text-slate-500">${escape(name)}</dt><dd class="mt-1 break-words text-sm font-medium text-[color:var(--theme-primary-ink)]">${escape(value || '—')}</dd></div>`;
            }
            function render(record, editable, blockReason = null) {
                current = record; review = editable;
                $('#approvalModalTitle').text((editable ? 'Review Purchase Request — ' : 'Purchase Request — ') + record.request_no);
                const person = user => user?.employee ? [user.employee.first_name,user.employee.middle_name,user.employee.last_name].filter(Boolean).join(' ') : user?.username;
                $('#approvalInformation').html([
                    ['PR Number',record.request_no],...(record.legacy_request_no?[['Previous Reference',record.legacy_request_no]]:[]),['Request Date',String(record.request_date).slice(0,10)],['Department',record.department?.name],
                    ['Requested By',person(record.requester)],['Priority',label(record.priority)],['Required Date',String(record.required_date || '').slice(0,10)],
                    ['Status',label(record.status)],['Submission Date',date(record.submitted_at)],['Request Remarks',record.remarks],
                ].map(([name,value])=>information(name,value)).join(''));
                $('#approvalLines').empty();
                record.items.forEach(line => {
                    const row = $('<tr>').attr('data-id',line.id).attr('data-requested',line.quantity);
                    const cell = value => $('<td>').text(value ?? '—').appendTo(row);
                    cell((line.item?.item_code || '') + ' — ' + (line.item?.name || 'Unavailable historical item'));
                    cell(line.item?.unit); cell(line.quantity);
                    if (editable) $('<td>').append($('<input type="number" class="approved-quantity w-28" min="0" step="0.001" required>').attr('max',line.quantity).val(line.quantity)).appendTo(row);
                    else cell(line.approved_quantity ?? 'Pending');
                    if (editable) $('<td class="rejected-quantity tabular-nums">').text('0.000').appendTo(row);
                    else cell(line.rejected_quantity ?? 'Pending');
                    cell(money(line.estimated_unit_cost)); cell(money(Number(line.quantity)*Number(line.estimated_unit_cost))); cell(line.remarks);
                    if (editable) $('<td>').append($('<input class="line-approval-remarks w-48" maxlength="2000" placeholder="Reason if reduced or rejected">')).appendTo(row);
                    else cell(line.approval_remarks);
                    $('#approvalLines').append(row);
                });
                $('#approvalRemarks').val(record.approval_remarks || '');
                $('#approvalRemarksField,#rejectApprovalRequest,#confirmApproval').toggle(editable);
                const decisions = [['Decision Type',label(record.status)]];
                if (record.approved_at) decisions.push(['Approved By',person(record.approver)],['Approval Date',date(record.approved_at)],['Approval Remarks',record.approval_remarks]);
                if (record.rejected_at) decisions.push(['Rejected By',person(record.rejecter)],['Rejection Date',date(record.rejected_at)],['Rejection Reason',record.rejection_reason]);
                if (record.cancelled_at) decisions.push(['Cancelled By',person(record.canceller)],['Cancellation Date',date(record.cancelled_at)],['Cancellation Reason',record.cancellation_reason]);
                $('#approvalDecisionDetails').html(decisions.map(([name,value])=>`<p class="mb-1"><strong>${escape(name)}:</strong> ${escape(value || '—')}</p>`).join('')).toggle(record.status !== 'submitted');
                $('#approvalReviewNotice').text(editable ? 'Rejected quantities are final. Only approved quantities are eligible for future purchase orders.' : (blockReason || '')).toggle(editable || (record.status==='submitted' && !!blockReason));
                openModal(true);
            }
            // Thousandths preserve the existing three-decimal quantity precision.
            function quantityUnits(value) {
                if (!/^\d{1,11}(?:\.\d{1,3})?$/.test(String(value))) return null;
                const [whole,fraction='']=String(value).split('.');
                return Number(whole)*1000+Number(fraction.padEnd(3,'0'));
            }
            function formatUnits(value) {
                return Math.floor(value/1000)+'.'+String(value%1000).padStart(3,'0');
            }
            $('#approvalLines').on('input','.approved-quantity',function () {
                const row=$(this).closest('tr'), approved=quantityUnits(this.value), requested=quantityUnits(row.attr('data-requested'));
                const valid=approved!==null && requested!==null && approved<=requested;
                $(this).toggleClass('quantity-invalid',!valid).attr('aria-invalid',String(!valid));
                row.find('.rejected-quantity').text(valid?formatUnits(requested-approved):'Invalid quantity');
                row.find('.line-approval-remarks').prop('required',valid&&approved<requested);
            });
            function alignTableStart() {
                if (!resetHorizontal) return;
                const wrapper=document.getElementById('approvalsTable_wrapper');
                wrapper?.querySelectorAll('.dataTables_scrollBody,.dataTables_scrollHead').forEach(element=>element.scrollLeft=0);
                resetHorizontal=false;
            }
            document.querySelectorAll('[data-close-approval]').forEach(button => button.addEventListener('click', () => { if (!busy) openModal(false); }));
            modal.addEventListener('click', event => { if (event.target === modal && !busy) openModal(false); });
            document.addEventListener('keydown', event => {
                if (modal.classList.contains('hidden') || Swal.isVisible()) return;
                if (event.key === 'Escape' && !busy) openModal(false);
                if (event.key === 'Tab') {
                    const elements = [...modal.querySelectorAll('button:not(:disabled),input:not(:disabled),textarea:not(:disabled)')].filter(e=>e.offsetParent!==null);
                    const first = elements[0], last = elements[elements.length-1];
                    if (event.shiftKey && document.activeElement===first) { event.preventDefault(); last.focus(); }
                    else if (!event.shiftKey && document.activeElement===last) { event.preventDefault(); first.focus(); }
                }
            });
            function save(action, payload) {
                setBusy(true);
                ajax(base+'/'+current.id+'/'+action,'POST',payload).done(response => {
                    openModal(false); table.ajax.reload(null,false); notify(response.message,true);
                }).always(()=>setBusy(false));
            }
            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (busy || !review || !canApprove) return;
                const items = []; let error = null, positive = false;
                $('#approvalLines tr').each(function () {
                    const raw = $(this).find('.approved-quantity').val(), quantity = quantityUnits(raw), requested = quantityUnits(this.dataset.requested);
                    const remarks = $(this).find('.line-approval-remarks').val().trim();
                    if (quantity===null || requested===null || quantity>requested) error='Enter a valid approved quantity between zero and the requested quantity for every item.';
                    if (quantity!==null && quantity<requested && !remarks) error='Remarks are required for every reduced or rejected line.';
                    if (quantity>0) positive=true;
                    items.push({id:Number(this.dataset.id),approved_quantity:raw,approval_remarks:remarks});
                });
                if (!positive) error='Use Reject Request and provide a rejection reason when all approved quantities are zero.';
                if (error) { notify(error); return; }
                setBusy(true);
                const confirmation=await Swal.fire({title:'Confirm approval decisions?',text:current.request_no,icon:'question',showCancelButton:true,confirmButtonColor:'var(--theme-secondary)'});
                if (confirmation.isConfirmed) save('approve',{items,approval_remarks:$('#approvalRemarks').val()});
                else setBusy(false);
            });
            $('#rejectApprovalRequest').on('click',async function () {
                if (busy || !review || !canApprove) return;
                setBusy(true);
                const confirmation=await Swal.fire({title:'Reject '+current.request_no+'?',icon:'warning',input:'textarea',inputLabel:'Rejection reason *',inputValidator:value=>!value?.trim()?'A rejection reason is required.':value.length>5000?'The reason cannot exceed 5000 characters.':undefined,showCancelButton:true,confirmButtonColor:'var(--theme-accent)'});
                if (confirmation.isConfirmed) save('reject',{rejection_reason:confirmation.value});
                else setBusy(false);
            });
            if ($.fn.select2) $('#approvalDepartment').select2({width:'100%'});
            if (!$.fn.DataTable) { notify('The approval directory could not load. Please reload the page.'); return; }
            const text=$.fn.dataTable.render.text();
            table=$('#approvalsTable').DataTable({
                processing:true,serverSide:true,paging:true,searchDelay:400,pageLength:10,lengthMenu:[10,25,50,100],autoWidth:false,scrollX:true,order:[[8,'asc']],
                ajax:{url:base,data:parameters=>{
                    parameters.status=$('#approvalStatus').val(); parameters.department_id=$('#approvalDepartment').val(); parameters.priority=$('#approvalPriority').val();
                    parameters.date_from=$('#approvalDateFrom').val(); parameters.date_to=$('#approvalDateTo').val();
                },dataSrc:response=>{resetHorizontal=true;document.querySelectorAll('[data-summary]').forEach(element=>element.textContent=Number(response.summary?.[element.dataset.summary] || 0).toLocaleString());return response.data;},error:xhr=>notify(xhr.responseJSON?.message || 'The approval directory could not be loaded.')},
                columns:[
                    {data:'request_no',render:text},{data:'request_date',render:text},{data:'department_name',render:text},{data:'requested_by_name',render:text},
                    {data:'priority',render:value=>escape(label(value))},{data:'items_count'},{data:'estimated_amount',render:money},
                    {data:'status',render:value=>`<span class="inline-flex rounded-full px-3 py-1 text-xs font-semibold ${colors[value] || ''}">${escape(label(value))}</span>`},
                    {data:'submitted_at',render:date},{data:null,orderable:false,searchable:false,render:record=>{
                        const button=(action,name,icon)=>`<button type="button" data-action="${action}" data-id="${Number(record.id)}" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-300 px-3 py-2 text-xs font-medium text-[color:var(--theme-primary-ink)]"><i data-lucide="${icon}" class="h-3.5 w-3.5"></i>${name}</button>`;
                        const blocked=record.status==='submitted' && !record.can_review
                            ? `<span class="inline-flex max-w-[240px] whitespace-normal items-center rounded-lg border border-slate-200 px-3 py-2 text-xs text-slate-500" role="note" title="${escape(record.review_block_reason || 'Review unavailable')}">${escape(record.review_block_reason || 'Review unavailable')}</span>` : '';
                        return `<div class="flex items-center gap-2">${button('view','View','eye')}${canApprove&&record.can_review?button('review','Review','clipboard-check'):blocked}</div>`;
                    }},
                ],initComplete:function(){this.api().columns.adjust();alignTableStart();},drawCallback:()=>{window.lucide?.createIcons();requestAnimationFrame(alignTableStart);},language:{emptyTable:'No purchase requests match the selected approval filters.'},
            });
            $('#approvalsTable').on('click','button[data-action]',function () {
                if (busy) return;
                lastFocus=this;
                const requestedReview=this.dataset.action==='review';
                ajax(base+'/'+this.dataset.id,'GET').done(response=>{
                    if (requestedReview && !response.can_review) { notify(response.review_block_reason || 'This request is no longer available for approval.'); table.ajax.reload(null,false); return; }
                    render(response.data,requestedReview&&response.can_review&&canApprove,response.review_block_reason);
                });
            });
            $('#approvalStatus,#approvalDepartment,#approvalPriority,#approvalDateFrom,#approvalDateTo').on('change',()=>table.ajax.reload());
            $('#resetApprovalFilters').on('click',()=>{
                $('#approvalStatus').val('submitted'); $('#approvalPriority,#approvalDateFrom,#approvalDateTo').val(''); $('#approvalDepartment').val('').trigger('change');
            });
            window.addEventListener('resize',()=>table.columns.adjust());
            window.lucide?.createIcons();
        });
    </script>
@endsection
