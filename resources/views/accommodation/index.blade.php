@extends('dashboard')
@section('title', 'Accommodation')
@section('page-title', 'Accommodation')
@section('page-subtitle', $canApprove ? 'Review accommodation requests and send them by email' : 'Request plane, train and hotel for employees')

@push('styles')
<link rel="stylesheet" href="/css/accommodation.css?v={{ filemtime(public_path('css/accommodation.css')) }}">
@endpush

@section('content')
<div class="acc-list-head">
    <p>
        @if($canApprove)
            Every submitted request is listed here. Approving a request sends the email.
        @else
            Save a draft or submit a request. Once it is approved, the email is sent automatically.
        @endif
    </p>
    @if($canCreate)
    <button type="button" class="acc-btn primary" onclick="openAccModal()"><i class="fas fa-plus" style="font-size:.7rem;"></i> Create</button>
    @endif
</div>

<div class="acc-panel">
    <div class="acc-toolbar">
        <div class="acc-tabs" id="accTabs" role="tablist" aria-label="Filter by status">
            <button type="button" class="acc-tab on" role="tab" data-status="" onclick="setAccStatus('')">All <span class="n">0</span></button>
            <button type="button" class="acc-tab" role="tab" data-status="draft" onclick="setAccStatus('draft')">Draft <span class="n">0</span></button>
            <button type="button" class="acc-tab" role="tab" data-status="submitted" onclick="setAccStatus('submitted')">Submitted <span class="n">0</span></button>
            <button type="button" class="acc-tab" role="tab" data-status="approved" onclick="setAccStatus('approved')">Approved <span class="n">0</span></button>
            <button type="button" class="acc-tab" role="tab" data-status="rejected" onclick="setAccStatus('rejected')">Rejected <span class="n">0</span></button>
        </div>
        <label class="acc-search">
            <i class="fas fa-search"></i>
            <input type="search" id="accSearch" class="acc-input" placeholder="Search number, description, employee" oninput="renderAcc()" aria-label="Search requests">
        </label>
    </div>

    <div class="acc-table-wrap">
        <table class="acc-table">
            <thead>
                <tr>
                    <th>Type</th>
                    <th>Request For</th>
                    <th>Desc</th>
                    <th>Request Number</th>
                    <th>Date</th>
                    <th>Requestor</th>
                    <th>Approved By</th>
                    <th>Status</th>
                    <th>Email</th>
                </tr>
            </thead>
            <tbody id="accBody">
                @for($i = 0; $i < 5; $i++)
                <tr class="acc-skel"><td colspan="9"><i style="width:{{ 55 + ($i * 7) % 35 }}%"></i></td></tr>
                @endfor
            </tbody>
        </table>
    </div>
</div>

{{-- Create / edit request --}}
@if($canCreate)
<div id="accModal" class="acc-modal" role="dialog" aria-modal="true" aria-labelledby="accModalTitle">
    <div class="acc-dialog">
        <div class="acc-dialog-head">
            <div>
                <h3 id="accModalTitle">Create Request</h3>
                <p>The email goes to the address you enter below once the request is approved.</p>
            </div>
            <button type="button" class="acc-x" onclick="closeAccModal()" aria-label="Close">&#10005;</button>
        </div>

        <form id="accForm" class="acc-dialog-body" onsubmit="submitAcc(event, true)" novalidate>
            {{-- Filled by the system. Shown as plain text so it does not look editable. --}}
            <dl class="acc-meta-strip">
                <div><dt>Request Number</dt><dd id="accRoNumber" class="dim">Given when saved</dd></div>
                <div><dt>Request Date</dt><dd id="accRoDate"></dd></div>
                <div><dt>Request By</dt><dd id="accRoBy"></dd></div>
                <div><dt>Approved By</dt><dd id="accRoApproved" class="dim">-</dd></div>
            </dl>

            <section class="acc-section">
                <h4><span class="step">1</span> Request</h4>
                <div class="acc-grid c2">
                    <div class="acc-field">
                        <label for="accType">Type <span class="req">*</span></label>
                        <select id="accType" required onchange="onAccTypeChange()" class="acc-input">
                            <option value="">Select a type</option>
                            <option value="support">Support</option>
                            <option value="project">Project</option>
                        </select>
                    </div>
                    <div id="accTicketBox" class="acc-field rel" style="display:none;">
                        <label for="accTicketSearch">Ticket <span class="req">*</span></label>
                        <input type="text" id="accTicketSearch" class="acc-input" autocomplete="off" placeholder="Type at least 3 characters of the ticket number" oninput="searchAccTickets()">
                        <input type="hidden" id="accTicketId">
                        <div id="accTicketResults" class="acc-suggest" style="display:none;"></div>
                        <p class="help" id="accTicketPicked"></p>
                    </div>
                    <div id="accProjectBox" class="acc-field" style="display:none;">
                        <label for="accProject">Project <span class="req">*</span></label>
                        <select id="accProject" class="acc-input">
                            <option value="">Select a project</option>
                        </select>
                    </div>
                </div>
                <div class="acc-field" style="margin-top:1rem;">
                    <label for="accDescription">Description <span class="req">*</span></label>
                    <input type="text" id="accDescription" class="acc-input" maxlength="200" required placeholder="Short reason, for example kick off project">
                </div>
            </section>

            <section class="acc-section">
                <h4><span class="step">2</span> Recipients</h4>
                <div class="acc-grid c3">
                    <div class="acc-field">
                        <label for="accTo">To <span class="req">*</span></label>
                        <input type="email" id="accTo" class="acc-input" maxlength="255" required placeholder="name@example.com">
                    </div>
                    <div class="acc-field">
                        <label for="accCc">CC <span class="opt">(optional)</span></label>
                        <input type="text" id="accCc" class="acc-input" placeholder="Separate with a comma">
                    </div>
                    <div class="acc-field">
                        <label for="accBcc">BCC <span class="opt">(optional)</span></label>
                        <input type="text" id="accBcc" class="acc-input" placeholder="Separate with a comma">
                    </div>
                </div>
                <p class="help" id="accCcHint" style="margin:.4rem 0 0;font-size:.73rem;color:var(--acc-faint);"></p>

                <div class="acc-grid c2" style="margin-top:1rem;">
                    <div class="acc-field">
                        <label for="accNotes">Notes <span class="opt">(optional)</span></label>
                        <textarea id="accNotes" class="acc-input" rows="3" maxlength="2000" placeholder="Anything the recipient should know"></textarea>
                    </div>
                    <div class="acc-field acc-files">
                        <label for="accFiles">Attachment <span class="opt">(optional)</span></label>
                        <input type="file" id="accFiles" multiple onchange="checkAccFiles()">
                        <p class="help" id="accFilesHint"></p>
                        <p class="err" id="accFilesError" style="display:none;"></p>
                        <div id="accExistingBox" style="display:none;margin-top:.6rem;">
                            <p class="help" style="margin:0;">Current attachments (tick to remove)</p>
                            <ul class="acc-existing" id="accExisting"></ul>
                        </div>
                    </div>
                </div>
            </section>

            <section class="acc-section">
                <h4>
                    <span class="step">3</span> Employees
                    <span class="opt" id="accItemsHint"></span>
                </h4>
                <div class="acc-items-wrap">
                    <table class="acc-items">
                        <thead>
                            <tr>
                                <th style="width:30px;">#</th>
                                <th style="min-width:180px;">Employee</th>
                                <th style="min-width:128px;">Start Date</th>
                                <th style="min-width:128px;">Finish Date</th>
                                <th style="min-width:130px;">Leave From</th>
                                <th style="min-width:130px;">Destination</th>
                                <th style="min-width:130px;">Accommodation Type</th>
                                <th style="min-width:160px;">Notes</th>
                                <th style="width:66px;"></th>
                            </tr>
                        </thead>
                        <tbody id="accItems"></tbody>
                    </table>
                </div>
                <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;margin-top:.6rem;">
                    <p class="help" style="margin:0;font-size:.73rem;color:var(--acc-faint);">Plane and train need Leave From. A hotel stay needs a Finish Date after the Start Date.</p>
                    <button type="button" class="acc-btn ghost small" onclick="addAccRow()"><i class="fas fa-plus" style="font-size:.65rem;"></i> Add row</button>
                </div>
            </section>

            <p id="accFormError" class="acc-form-error" role="alert"></p>
        </form>

        <div class="acc-dialog-foot">
            <span class="hint">A draft stays private to you until you submit it.</span>
            <div class="btns">
                <button type="button" class="acc-btn ghost" onclick="closeAccModal()">Cancel</button>
                <button type="button" class="acc-btn ghost" id="accDraftBtn" onclick="submitAcc(event, false)">Save as Draft</button>
                <button type="submit" class="acc-btn primary" form="accForm" id="accSubmitBtn">Submit Request</button>
            </div>
        </div>
    </div>
</div>
@endif

<script>
    window.accIsApprover = {{ $canApprove ? 'true' : 'false' }};
    window.accCanCreate  = {{ $canCreate ? 'true' : 'false' }};
</script>
<script src="/js/accommodation-common.js?v={{ filemtime(public_path('js/accommodation-common.js')) }}"></script>
<script src="/js/accommodation.js?v={{ filemtime(public_path('js/accommodation.js')) }}"></script>
@endsection
