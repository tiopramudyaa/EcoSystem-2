{{--
    Signature boxes of a NEW reimbursement. Filled by item-rows-script from the reviewer preview: the requester, then one box
    per "Approve & sign" step of the Objects chosen on the items. A step with several people becomes a dropdown.
--}}
<div id="signaturePreview" data-old='@json((object) old('step_signer', []))'>
    <h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide mb-3">Signatures</h3>
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4" data-signature-boxes>
        <div class="border border-gray-200 rounded-lg px-3 py-2 bg-gray-50">
            <p class="text-xs font-semibold text-gray-500 uppercase tracking-wide">Requester</p>
            <p class="text-sm text-gray-800 mt-1" data-signature-requester>{{ $requesterName ?? '-' }}</p>
        </div>
    </div>
    <p class="text-xs text-gray-400 mt-2" data-signature-hint>Choose an Object on each item to see who signs this reimbursement.</p>
</div>
