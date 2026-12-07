@extends('dashboard')
@section('content-class', 'p-4')
@section('title', 'Accommodation')
@section('page-title', 'Accommodation')
@section('page-subtitle', 'Request details and conversation')

@push('styles')
<link rel="stylesheet" href="/css/accommodation.css?v={{ filemtime(public_path('css/accommodation.css')) }}">
@endpush

{{-- Same layout as a support ticket: inbox of requests in the sidebar, conversation in the middle,
     properties and actions on the right. --}}
@section('sidebar-nav')
<div class="flex flex-col h-full">
    <div class="px-4 pt-4 pb-2">
        <a href="{{ route('accommodation.index') }}" class="flex items-center gap-2 px-3 py-2 rounded-lg text-white/80 hover:bg-white/10 transition-all text-sm">
            <i class="fas fa-arrow-left text-xs"></i>
            <span class="font-medium">Back to Accommodation</span>
        </a>
    </div>

    <div class="px-4 pb-3">
        <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <i class="fas fa-search text-white/40 text-xs"></i>
            </div>
            <input type="text" id="accInboxSearch" placeholder="Search requests..." oninput="renderAccInbox()"
                class="w-full pl-9 pr-3 py-2 bg-white/10 border border-white/20 rounded-lg text-sm text-white placeholder-white/50 focus:outline-none focus:bg-white/15 transition-all">
        </div>
    </div>

    <div id="accInbox" class="flex-1 overflow-y-auto px-2 pb-4" style="display:flex;flex-direction:column;gap:6px;"></div>
</div>
@endsection

@section('content')
<div class="acc-page">
    <div class="acc-main">
        <div class="acc-head">
            <div style="min-width:0;flex:1;">
                <div class="line1">
                    <h2 id="adTitle">Request</h2>
                    <span class="acc-num" id="adNumber"></span>
                    <span id="adStatus"></span>
                    <span id="adType"></span>
                </div>
                <div class="acc-meta" id="adSubtitle"></div>
            </div>
            <button type="button" id="accToggleSide" class="acc-toggle" onclick="toggleAccSide()" title="Toggle Properties Panel" aria-label="Toggle Properties Panel">
                <i class="fas fa-chevron-right" id="accToggleIcon"></i>
            </button>
        </div>

        <p id="accPageError" class="acc-banner" role="alert"></p>

        <div class="acc-chat-list" id="adChat" aria-live="polite">
            <div class="acc-empty"><div class="ico"><i class="fas fa-comments"></i></div><span>Loading the conversation...</span></div>
        </div>

        <form class="acc-composer" id="adChatForm" onsubmit="sendAccMessage(event)" style="display:none;">
            <div class="acc-composer-row">
                <textarea id="adMsg" rows="1" maxlength="2000" placeholder="Write a message"
                    aria-label="Message" onkeydown="accMsgKey(event)" oninput="accComposerInput()"></textarea>
                <button type="submit" id="adSendBtn" class="acc-btn primary" aria-label="Send"><i class="fas fa-paper-plane"></i> Send</button>
            </div>
            <div class="tip"><span>Enter sends, Shift+Enter adds a line.</span><span class="count" id="adMsgCount"></span></div>
        </form>
    </div>

    <div class="acc-side" id="accSide">
        <div class="acc-card acc-hidden" id="adActionsCard">
            <h4>Actions</h4>
            <div id="adRejectForm" class="acc-field acc-hidden" style="margin-bottom:.75rem;">
                <label for="adReason">Reason for rejection <span class="req">*</span></label>
                <textarea id="adReason" class="acc-input" rows="3" maxlength="1000" placeholder="Tell the requester what to fix"></textarea>
            </div>
            <div id="adFooter" class="acc-actions">
                <button type="button" id="adApproveBtn" onclick="approveAcc()" class="acc-btn primary"><i class="fas fa-check"></i> Approve and Send Email</button>
                <button type="button" id="adRejectBtn" onclick="startRejectAcc()" class="acc-btn danger">Reject</button>
                <button type="button" id="adConfirmRejectBtn" onclick="confirmRejectAcc()" class="acc-btn solid-danger acc-hidden">Confirm Reject</button>
                <button type="button" id="adCancelRejectBtn" onclick="cancelRejectAcc()" class="acc-btn ghost acc-hidden">Cancel</button>
                <button type="button" id="adSubmitDraftBtn" onclick="submitDraftAcc()" class="acc-btn primary">Submit Request</button>
                <button type="button" id="adEditBtn" onclick="editAcc()" class="acc-btn ghost"><i class="fas fa-pen" style="font-size:.7rem;"></i> Edit</button>
                <button type="button" id="adDeleteBtn" onclick="deleteAcc()" class="acc-btn danger">Delete Draft</button>
                <button type="button" id="adResendBtn" onclick="resendAcc()" class="acc-btn primary">Resend Email</button>
            </div>
        </div>

        <div class="acc-card alert-bad" id="adRejectBox" style="display:none;">
            <h4>Rejection reason</h4>
            <p id="adRejectReason" style="white-space:pre-line;color:#7f1d1d;"></p>
        </div>

        <div class="acc-card" id="adEmailBox" style="display:none;"></div>

        <div class="acc-card" id="adItemsBox" style="display:none;">
            <h4>Employees <span class="count" id="adItemsCount"></span></h4>
            <div id="adItems"></div>
        </div>

        <div class="acc-card">
            <h4>Properties</h4>
            <dl class="acc-dl" id="adFacts"></dl>
        </div>

        <div class="acc-card" id="adNotesBox" style="display:none;">
            <h4>Notes</h4>
            <p id="adNotes" style="white-space:pre-line;color:var(--acc-text);"></p>
        </div>

        <div class="acc-card" id="adFilesBox" style="display:none;">
            <h4>Attachments</h4>
            <ul class="acc-files-list" id="adFiles"></ul>
        </div>
    </div>
</div>

<script>
    window.ACC_ID = {{ (int) $id }};
</script>
<script src="/js/accommodation-common.js?v={{ filemtime(public_path('js/accommodation-common.js')) }}"></script>
<script src="/js/accommodation-show.js?v={{ filemtime(public_path('js/accommodation-show.js')) }}"></script>
@endsection
