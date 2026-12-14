@extends('dashboard')
@section('title', 'Accommodation')
@section('page-title', 'Accommodation')
@section('page-subtitle', $canApprove ? 'Follow accommodation requests and their email replies' : 'Request plane, train and hotel for employees')

@push('styles')
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css">
<link rel="stylesheet" href="/css/accommodation.css?v={{ filemtime(public_path('css/accommodation.css')) }}">
@endpush

@section('content')
<div class="acc-list-head">
    <p>
        @if($canApprove)
            Every request is listed here. Submitting emails it right away, and the recipient approves or rejects from the email.
        @else
            Save a draft or submit a request. Submitting emails it right away, and the recipient approves or rejects from the email.
        @endif
    </p>
    @if($canCreate)
    <button type="button" class="acc-btn primary" onclick="openAccModal()"><i class="fas fa-plus" style="font-size:.7rem;"></i> Create Accommodation</button>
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
            <button type="button" class="acc-tab" role="tab" data-status="cancelled" onclick="setAccStatus('cancelled')">Cancelled <span class="n">0</span></button>
        </div>
        <div class="acc-toolbar-right">
        <button type="button" class="acc-btn ghost small" id="accClearCols" onclick="accClearAllColumns()" style="display:none;"><i class="fas fa-xmark" style="font-size:.7rem;"></i> Clear filters<span class="n"></span></button>
        <select id="accMoreCols" class="acc-input acc-morecols" data-no-enhance onchange="accOpenColFromMenu(this)" aria-label="Sort or filter by another column">
            <option value="">Sort or filter by...</option>
            @foreach(['type' => 'Type', 'request_number' => 'Request Number', 'created_date' => 'Date', 'requester_name' => 'Requestor', 'approved_by_name' => 'Approved By', 'email_status' => 'Email'] as $col => $label)
            <option value="{{ $col }}">{{ $label }}</option>
            @endforeach
        </select>
        <label class="acc-search">
            <i class="fas fa-search"></i>
            <input type="search" id="accSearch" class="acc-input" placeholder="Search number, description, employee" oninput="renderAcc()" aria-label="Search requests">
        </label>
        </div>
    </div>

    <div class="acc-table-wrap">
        <table class="acc-table">
            <thead>
                <tr id="accHead">
                    @foreach(['type' => 'Type', 'request_for' => 'Request For', 'description' => 'Desc', 'request_number' => 'Request Number', 'created_date' => 'Date', 'requester_name' => 'Requestor', 'approved_by_name' => 'Approved By', 'status' => 'Status', 'email_status' => 'Email'] as $col => $label)
                    <th data-col="{{ $col }}" aria-sort="none">
                        <button type="button" class="acc-th-btn" onclick="toggleAccCol(event, '{{ $col }}')" aria-haspopup="dialog" title="Sort or filter by {{ $label }}">
                            <span class="t">{{ $label }}</span>
                            <span class="sort" aria-hidden="true">⇅</span>
                            <svg class="caret" viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg><svg class="funnel" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3 5a1 1 0 011-1h12a1 1 0 011 1v1.586a1 1 0 01-.293.707l-4.121 4.121A1 1 0 0012 12.121V15.5l-4 1.5v-4.879a1 1 0 00-.293-.707L3.586 7.293A1 1 0 013.293 6.586L3 5z" clip-rule="evenodd"/></svg>
                        </button>
                    </th>
                    @endforeach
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
                <h3 id="accModalTitle">Create Accommodation</h3>
                <p>The email goes to the addresses you enter below as soon as you submit. The recipient approves or rejects from the email.</p>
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
                        <div class="acc-combo">
                            <input type="text" id="accTicketSearch" class="acc-input" autocomplete="off" role="combobox" aria-autocomplete="list"
                                aria-expanded="false" aria-controls="accTicketResults" placeholder="Choose a ticket or type to search"
                                oninput="searchAccTickets()" onfocus="openAccTickets()" onclick="openAccTickets()" onkeydown="accTicketKey(event)">
                            <button type="button" class="acc-combo-btn" tabindex="-1" aria-label="Show my tickets" onmousedown="event.preventDefault()" onclick="toggleAccTickets()">
                                <i class="fas fa-chevron-down" aria-hidden="true"></i>
                            </button>
                            <input type="hidden" id="accTicketId">
                            <div id="accTicketResults" class="acc-suggest" role="listbox" style="display:none;"></div>
                        </div>
                        <p class="help" id="accTicketPicked">Pick from the list or type a number, subject or word. Consultants see their own tickets, administrators see all.</p>
                    </div>
                    <div id="accProjectBox" class="acc-field" style="display:none;">
                        <label for="accProject">Project <span class="req">*</span></label>
                        <select id="accProject" class="acc-input" data-searchable="true" data-search-placeholder="Search project">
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
                <div id="accRecip" class="acc-recip"></div>
                <p class="acc-recip-hint" id="accCcHint"></p>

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
            <span class="hint">A draft stays private to you and sends nothing until you submit it.</span>
            <div class="btns">
                <button type="button" class="acc-btn ghost" onclick="closeAccModal()">Cancel</button>
                <button type="button" class="acc-btn ghost" id="accDraftBtn" onclick="submitAcc(event, false)">Save as Draft</button>
                <button type="submit" class="acc-btn primary" form="accForm" id="accSubmitBtn">Submit and Send Email</button>
            </div>
        </div>
    </div>
</div>
@endif

<script>
    window.accIsApprover = {{ $canApprove ? 'true' : 'false' }};
    window.accCanCreate  = {{ $canCreate ? 'true' : 'false' }};
</script>
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script src="/js/accommodation-common.js?v={{ filemtime(public_path('js/accommodation-common.js')) }}"></script>
<script src="/js/accommodation-columns.js?v={{ filemtime(public_path('js/accommodation-columns.js')) }}"></script>
<script src="/js/accommodation.js?v={{ filemtime(public_path('js/accommodation.js')) }}"></script>
@endsection
