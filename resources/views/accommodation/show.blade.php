@extends('dashboard')
@section('content-class', 'p-4')
@section('title', 'Accommodation')
@section('page-title', 'Accommodation')
@section('page-subtitle', 'Request details and conversation')

@push('styles')
{{-- Same rich text editor as the support ticket reply (Quill from the same CDN). Without it the box falls back to plain text. --}}
<link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
<link rel="preconnect" href="https://cdn.quilljs.com" crossorigin>
<script src="https://cdn.quilljs.com/1.3.7/quill.min.js" defer></script>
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

        {{-- Who the email went to (or will go to), shown above the message box like a ticket reply. Read only. --}}
        <div class="acc-strip" id="adRecipStrip" hidden aria-label="Email recipients"></div>

        <form class="acc-composer" id="adChatForm" onsubmit="return false;" style="display:none;">
            <div class="acc-replybar" id="adReplyBar" hidden></div>
            {{-- Rich text editor (filled by JS). The plain box below only shows when the editor could not load. --}}
            <div class="acc-editor" id="adEditorBox" style="display:none;">
                <div id="adResize" class="acc-resize" role="separator" aria-orientation="horizontal" tabindex="0"
                    title="Drag to resize the message box. Double-click to reset." aria-label="Resize the message box (Up and Down arrow keys)"></div>
                <div id="adEditor"></div>
            </div>
            <textarea id="adMsg" class="acc-plain" rows="2" maxlength="2000" placeholder="Write a message" style="display:none;"
                aria-label="Message" onkeydown="accMsgKey(event)" oninput="accComposerInput()"></textarea>
            <div class="acc-composer-foot">
                <button type="button" id="adNoteBtn" class="acc-btn note" onclick="sendAccMessage('note')"
                    title="Nothing is emailed. Seen by the people on this request, and on a Support request also by the staff in the ticket chat.">Internal Note</button>
                <span class="count" id="adMsgCount"></span>
                <button type="button" id="adSendBtn" class="acc-btn primary" onclick="sendAccMessage('email')"
                    title="Emails this message to the To, CC and BCC addresses above and adds it to the conversation.">Send via Email</button>
            </div>
        </form>
    </div>

    <div class="acc-side" id="accSide">
        <div class="acc-card acc-hidden" id="adActionsCard">
            <h4>Actions</h4>
            <div id="adFooter" class="acc-actions">
                <button type="button" id="adSubmitDraftBtn" onclick="submitDraftAcc()" class="acc-btn primary"><i class="fas fa-paper-plane" style="font-size:.7rem;"></i> Submit and Send Email</button>
                <button type="button" id="adEditBtn" onclick="editAcc()" class="acc-btn ghost"><i class="fas fa-pen" style="font-size:.7rem;"></i> Edit</button>
                <button type="button" id="adCopyBtn" onclick="copyAcc()" class="acc-btn primary"><i class="fas fa-copy" style="font-size:.7rem;"></i> Copy as New Request</button>
                <button type="button" id="adDeleteBtn" onclick="deleteAcc()" class="acc-btn danger">Delete Draft</button>
                <button type="button" id="adApproveBtn" onclick="startApproveAcc()" class="acc-btn approve"><i class="fas fa-check" style="font-size:.7rem;"></i> Approve</button>
                <button type="button" id="adRejectBtn" onclick="startRejectAcc()" class="acc-btn danger">Reject</button>
                <button type="button" id="adResendBtn" onclick="resendAcc()" class="acc-btn primary">Resend Email</button>
                <button type="button" id="adCancelBtn" onclick="startCancelAcc()" class="acc-btn danger">Cancel Request</button>
            </div>
        </div>

        <div class="acc-card alert-bad" id="adRejectBox" style="display:none;">
            <h4 id="adRejectTitle">Rejection reason</h4>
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

{{-- Approve, Reject and Cancel Request ask here: a note when approving, a reason otherwise. --}}
<div id="adDecideModal" class="acc-modal" role="dialog" aria-modal="true" aria-labelledby="adDecideTitle">
    <div class="acc-dialog acc-decide">
        <div class="acc-dialog-head">
            <div class="acc-decide-head">
                <span class="acc-decide-ico" id="adDecideIco" aria-hidden="true"></span>
                <div>
                    <h3 id="adDecideTitle">Approve Request</h3>
                    <p id="adDecideHint"></p>
                </div>
            </div>
            <button type="button" class="acc-x" onclick="closeAccDecide()" aria-label="Close">&#10005;</button>
        </div>
        <div class="acc-dialog-body">
            <div class="acc-field">
                <label for="adReason" id="adReasonLabel"></label>
                <textarea id="adReason" class="acc-input" rows="4" maxlength="1000"></textarea>
                <p class="err" id="adReasonError" role="alert" hidden></p>
            </div>
        </div>
        <div class="acc-dialog-foot">
            <span class="hint" id="adReasonCount"></span>
            <div class="btns">
                <button type="button" class="acc-btn ghost" id="adKeepBtn" onclick="closeAccDecide()">Cancel</button>
                <button type="button" class="acc-btn primary" id="adDecideBtn" onclick="confirmAccDecide()">Confirm</button>
            </div>
        </div>
    </div>
</div>

{{-- Edit an internal note (same editor as the message box). --}}
<div id="adEditModal" class="acc-modal" role="dialog" aria-modal="true" aria-labelledby="adEditTitle">
    <div class="acc-dialog" style="max-width:640px;">
        <div class="acc-dialog-head">
            <div><h3 id="adEditTitle">Edit note</h3><p>Notes can be edited within 10 minutes of posting.</p></div>
            <button type="button" class="acc-x" onclick="closeAccEdit()" aria-label="Close">&#10005;</button>
        </div>
        <div class="acc-dialog-body">
            <div class="acc-editor" id="adEditBox"><div id="adEditEditor"></div></div>
            <textarea id="adEditPlain" class="acc-plain" rows="5" maxlength="2000" aria-label="Note" style="display:none;"></textarea>
        </div>
        <div class="acc-dialog-foot">
            <span class="hint"></span>
            <div class="btns">
                <button type="button" class="acc-btn ghost" onclick="closeAccEdit()">Cancel</button>
                <button type="button" class="acc-btn primary" id="adEditSaveBtn" onclick="saveAccEdit()">Save</button>
            </div>
        </div>
    </div>
</div>

<script>
    window.ACC_ID = {{ (int) $id }};
</script>
<script src="/js/accommodation-common.js?v={{ filemtime(public_path('js/accommodation-common.js')) }}"></script>
<script src="/js/accommodation-show.js?v={{ filemtime(public_path('js/accommodation-show.js')) }}"></script>
@endsection
