{{-- Transfer Patient window: new ward/bed, the billing ward rate charged from now, and the reason. --}}
<dialog class="ns-sr ns-tp" id="nsTransferPatient" aria-labelledby="nsTpTitle" data-panel="{{ route('nursing.transfer.panel', 0) }}">
    <header class="ns-sr-head"><h2 id="nsTpTitle">Transfer Patient</h2><button type="button" data-tp-close aria-label="Close transfer patient">×</button></header>
    <form class="ns-tp-body" id="nsTpForm" novalidate>
        <p class="ns-tp-patient"><span>Patient: <strong data-tp="patient">—</strong></span><span>IP Number: <strong data-tp="number">—</strong></span><span>Now in: <strong data-tp="bed">—</strong></span><span>Billing: <strong data-tp="billing">—</strong></span></p>
        <div class="ns-tp-row"><label for="nsTpWard">Ward</label><select id="nsTpWard" required><option value="">-Select Ward-</option></select></div>
        <div class="ns-tp-row"><label for="nsTpBilling">Billing Ward</label><select id="nsTpBilling"><option value="">-Same as new ward-</option></select></div>
        <div class="ns-tp-row" id="nsTpBillingWhy" hidden><label for="nsTpBillingReason">Billing Ward Reason</label><input id="nsTpBillingReason" maxlength="1000" placeholder="Why a different room rate is charged"></div>
        <div class="ns-tp-row"><label for="nsTpReason">Transfer Reason</label><select id="nsTpReason" required><option value="">Select Transfer Reason</option></select></div>
        <div class="ns-tp-row" id="nsTpOtherRow" hidden><label for="nsTpOther">Reason Details</label><input id="nsTpOther" maxlength="1500" placeholder="Describe the reason"></div>
        <div class="ns-tp-row"><span></span><div><button type="submit" class="ns-sr-primary" id="nsTpSubmit">Transfer</button><small class="ns-tp-hint" id="nsTpHint"></small></div></div>
    </form>
    <footer class="ns-sr-foot"><small id="nsTpMessage" role="status"></small><button type="button" class="ns-sr-primary" data-tp-close>Close</button></footer>
</dialog>
@push('scripts')<script src="{{ asset('js/nursing-transfer.js').'?v='.filemtime(public_path('js/nursing-transfer.js')) }}" defer></script>@endpush
