@extends('dashboard')

@section('title', 'Reimbursement - Settings')
@section('page-title', 'Reimbursement')
@section('page-subtitle', 'Approval workflow and reimbursement rules')

@section('content')
@php
    use App\Models\Reimbursement\ReimbursementSetting;

    $input  = 'w-full px-3 py-2 border border-gray-300 rounded-lg text-sm focus:outline-none focus:ring-2 focus:ring-red-800 bg-white';
    $label  = 'block text-xs font-semibold text-gray-500 uppercase tracking-wide mb-1.5';
    $hint   = 'text-xs text-gray-400 mt-1';
    $policies = [
        ReimbursementSetting::OVER_LIMIT_FLAG  => 'Flag it - accept and highlight for the reviewer',
        ReimbursementSetting::OVER_LIMIT_BLOCK => 'Block it - refuse the submission',
    ];
@endphp

{{-- Stays under the sticky page header while the settings scroll; the offsets are measured by the script below. --}}
<div class="lg:sticky z-30 -mt-4 sm:-mt-6 pt-4 sm:pt-6 pb-4 [&>div]:!mb-0" style="top: var(--rb-header-h, 73px); background-color: var(--bg-color);" data-settings-hub>
    @include('hr-general.reimbursement.components.hub-tabs')
</div>
@include('hr-general.recruitment.components.unsaved-guard')
@include('hr-general.reimbursement.components.help-script')

@php
    $tabs = [];
    if ($can('general.settings.reimbursement')) {
        $tabs += [
            'branch'  => ['Branch', 'fa-building'],
            'project' => ['Project', 'fa-diagram-project'],
            'support' => ['Support', 'fa-headset'],
            'funds'   => ['Funds & Exceptions', 'fa-wallet'],
        ];
    }
    if ($can('general.approval-workflow.reimbursement')) {
        $tabs['workflow'] = ['Approval Workflow', 'fa-list-check'];
    }
    if ($can('general.settings.reimbursement')) {
        $tabs['rules'] = ['Rules', 'fa-scale-balanced'];
    }
@endphp

{{-- The sections are a mini sidebar, so they do not read as a second row of tabs under the hub tabs. On narrow screens it wraps above the content. --}}
<div class="flex flex-col lg:flex-row gap-4 items-start" data-settings-root>
    <aside class="w-full lg:w-48 shrink-0 lg:sticky bg-white rounded-xl border border-gray-200 shadow-sm p-2" style="top: var(--rb-aside-top, 9rem);">
        <div class="flex flex-wrap gap-1 lg:flex-col" role="tablist" aria-label="Reimbursement settings">
            @foreach($tabs as $tabKey => [$tabLabel, $tabIcon])
                <button type="button" role="tab" data-settings-tab-btn="{{ $tabKey }}" aria-selected="false"
                        class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs font-semibold text-left text-gray-600 hover:bg-gray-50 lg:w-full transition-colors">
                    <i class="fas {{ $tabIcon }} w-4 text-center shrink-0" aria-hidden="true"></i><span>{{ $tabLabel }}</span>
                </button>
            @endforeach
        </div>
    </aside>

    <div class="flex-1 min-w-0 w-full space-y-4">

    <div id="helpBanner" hidden class="flex items-start justify-between gap-3 rounded-xl border border-blue-200 bg-blue-50 px-4 py-3 print:hidden">
        <p class="text-sm text-blue-900"><i class="fa-regular fa-circle-question mr-1" aria-hidden="true"></i> New: the <strong>?</strong> icon next to each section explains the setting, suggests a value, and links to the guide. It only helps; nothing changes until you save.</p>
        <button type="button" data-help-banner-close class="shrink-0 text-xs font-semibold text-blue-800 hover:underline">Got it</button>
    </div>

    {{-- Approval Workflow - its own slug (D180): shown only to its holders. --}}
    @if($can('general.approval-workflow.reimbursement'))
        <div data-settings-tab="workflow" hidden>
            @include('hr-general.reimbursement.components.step-editor')
        </div>
    @endif

    {{-- Objects and funds (Project / Office / Support) - same slug as the rules. --}}
    @if($can('general.settings.reimbursement'))
        @include('hr-general.reimbursement.components.object-settings')
    @endif

    {{-- Rules - shown only to holders of `general.settings.reimbursement`; saved by the same slug. --}}
    @if($can('general.settings.reimbursement'))
    <form id="rulesForm" method="POST" action="{{ route('general.reimbursement.settings.update') }}" class="bg-white rounded-xl p-5 shadow-sm space-y-6" data-settings-tab="rules" hidden data-unsaved-label="Reimbursement Rules"
          data-confirm="These rules apply to every reimbursement submitted from now on. Documents already submitted keep the rules they were submitted under." data-confirm-title="Save reimbursement rules?" data-confirm-ok="Save rules" data-cancel-message="Cancelled. The reimbursement rules were not changed.">
        @csrf

        <div class="pb-3 border-b-2 border-gray-100">
            <div class="flex items-center gap-1"><h2 class="text-base font-bold text-gray-900">Reimbursement Rules</h2>@include('hr-general.reimbursement.components.help-tip', ['key' => 'rules.main', 'form' => 'rulesForm'])</div>
            <p class="text-sm text-gray-500 mt-0.5">
                <strong>0</strong> means no limit. A rule set to <em>flag</em> only highlights the document; <em>block</em> refuses it.
            </p>
        </div>

        {{-- ── Printed document ─────────────────────────────────────────── --}}
        <section>
            <div class="flex items-center gap-1 mb-3"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Printed Document</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'rules.printed', 'form' => 'rulesForm'])</div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
                <div>
                    <label class="{{ $label }}">Document title</label>
                    <input type="text" name="document_title" maxlength="100" required
                           value="{{ old('document_title', $settings->document_title ?: 'Reimbursement') }}" class="{{ $input }}">
                    <p class="{{ $hint }}">The first line of the printout and the Excel export.</p>
                    @error('document_title')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $label }}">Company name</label>
                    <input type="text" name="company_name" maxlength="150" required
                           value="{{ old('company_name', $settings->company_name) }}" class="{{ $input }}">
                    <p class="{{ $hint }}">The second line, under the title.</p>
                    @error('company_name')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $label }}">Company line shows</label>
                    <select name="use_branch_name_in_header" class="{{ $input }}">
                        <option value="0" @selected(!old('use_branch_name_in_header', $settings->use_branch_name_in_header))>Always the company name above</option>
                        <option value="1" @selected(old('use_branch_name_in_header', $settings->use_branch_name_in_header))>The branch name, when all items are from one branch</option>
                    </select>
                    <p class="{{ $hint }}">Choose the first option to print your own company name on every document.</p>
                </div>

                <div>
                    <label class="{{ $label }}">Paper size</label>
                    <select name="paper_size" class="{{ $input }}">
                        @foreach(ReimbursementSetting::PAPER_SIZES as $size => [$paperW, $paperH])
                            <option value="{{ $size }}" @selected(old('paper_size', $settings->paper_size ?: 'A4') === $size)>{{ $size }} ({{ $paperW }} x {{ $paperH }} mm)</option>
                        @endforeach
                    </select>
                    @error('paper_size')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $label }}">Letterhead</label>
                    <select name="letterhead_id" data-searchable="true" data-search-placeholder="Search letterhead…" class="{{ $input }}">
                        <option value="">- Plain paper -</option>
                        @foreach($letterheads as $letterhead)
                            <option value="{{ $letterhead->id }}" @selected((int) old('letterhead_id', $settings->letterhead_id) === (int) $letterhead->id)>{{ $letterhead->name }}</option>
                        @endforeach
                    </select>
                    <p class="{{ $hint }}">
                        Printed on a letterhead from Document Identity → Letterheads.
                        @if($can('general.letters.settings.letterheads'))
                            <a href="{{ route('general.document-identity.index', ['section' => 'letterheads']) }}" class="underline font-semibold">Manage letterheads</a>
                        @endif
                    </p>
                    @error('letterhead_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <label class="flex items-start gap-2">
                    <input type="checkbox" name="auto_capitalize" value="1" @checked($settings->auto_capitalize ?? true)
                           class="mt-0.5 w-4 h-4 text-red-800 border-gray-300 rounded focus:ring-red-800">
                    <span class="text-sm">
                        <span class="font-semibold text-gray-800">Correct capital letters automatically</span>
                        <span class="block text-xs text-gray-500">On: the title and company name print in CAPITALS, and the claim title and item descriptions start with a capital letter. Off: everything prints exactly as typed.</span>
                    </span>
                </label>
            </div>
        </section>

        {{-- ── Dates & deadlines ────────────────────────────────────────── --}}
        <section>
            <div class="flex items-center gap-1 mb-3"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Dates &amp; Deadlines</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'rules.dates', 'form' => 'rulesForm'])</div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="{{ $label }}">Closed reporting period</label>
                    <select name="locked_period_policy" class="{{ $input }}">
                        @foreach([
                            ReimbursementSetting::LOCK_OFF            => 'Ignore - allow everything',
                            ReimbursementSetting::LOCK_BLOCK_EMPLOYEE => 'Block employees only',
                            ReimbursementSetting::LOCK_BLOCK_ALL      => 'Block everyone',
                        ] as $value => $text)
                            <option value="{{ $value }}" @selected($settings->locked_period_policy === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                    <p class="{{ $hint }}">“Employees only” still lets New RB through.</p>
                </div>
                <div>
                    <label class="{{ $label }}">Maximum receipt age (days)</label>
                    <input type="number" name="receipt_max_age_days" min="0" max="3650" required
                           value="{{ old('receipt_max_age_days', $settings->receipt_max_age_days) }}" class="{{ $input }}">
                    <p class="{{ $hint }}">Counted back from the request date. 0 = no limit.</p>
                    @error('receipt_max_age_days')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="{{ $label }}">When a receipt is too old</label>
                    <select name="receipt_age_policy" class="{{ $input }}">
                        @foreach($policies as $value => $text)
                            <option value="{{ $value }}" @selected($settings->receipt_age_policy === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <p class="{{ $hint }}">The request date is not a setting: My Reimbursement always uses today, New RB accepts any date.</p>
            @if($settings->blocksOldReceipt() === false && $settings->receipt_age_policy === 'block' && !$settings->hasReceiptAgeLimit())
                <p class="mt-3 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded px-3 py-2">
                    This blocking rule does nothing while the age is 0 (no limit).
                </p>
            @endif
        </section>

        {{-- ── Items & amounts ──────────────────────────────────────────── --}}
        <section>
            <div class="flex items-center gap-1 mb-3"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Items &amp; Amounts</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'rules.amounts', 'form' => 'rulesForm'])</div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <div>
                    <label class="{{ $label }}">Maximum items per document</label>
                    <input type="number" name="max_items_per_request" min="0" max="255" required
                           value="{{ old('max_items_per_request', $settings->max_items_per_request) }}" class="{{ $input }}">
                    <p class="{{ $hint }}"><strong>Blocks</strong> when exceeded.</p>
                    @error('max_items_per_request')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $label }}">Minimum amount per item (IDR)</label>
                    <input type="number" name="min_item_amount" min="0" step="1" required
                           value="{{ old('min_item_amount', (int) $settings->min_item_amount) }}" class="{{ $input }}">
                    <p class="{{ $hint }}">Items below it are <strong>flagged</strong>, never blocked.</p>
                    @error('min_item_amount')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div>
                    <label class="{{ $label }}">Maximum total per document (IDR)</label>
                    <input type="number" name="max_request_amount" min="0" step="1" required
                           value="{{ old('max_request_amount', (int) $settings->max_request_amount) }}" class="{{ $input }}">
                    <p class="{{ $hint }}">Applies to IDR documents.</p>
                    @error('max_request_amount')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="md:col-span-3">
                    <label class="{{ $label }}">When the total is exceeded</label>
                    <select name="over_limit_policy" class="{{ $input }} md:w-1/2">
                        @foreach($policies as $value => $text)
                            <option value="{{ $value }}" @selected($settings->over_limit_policy === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                    @if($settings->blocksOverLimit() && !$settings->hasAmountLimit())
                        <p class="mt-2 text-sm text-amber-800 bg-amber-50 border border-amber-200 rounded px-3 py-2">
                            This blocking rule does nothing while the maximum is 0 (no limit).
                        </p>
                    @endif
                </div>
            </div>
        </section>

        {{-- ── Evidence & completeness ──────────────────────────────────── --}}
        <section>
            <div class="flex items-center gap-1 mb-3"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Evidence &amp; Completeness</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'rules.evidence', 'form' => 'rulesForm'])</div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="require_supporting_url" value="1" @checked($settings->require_supporting_url)
                           class="mt-0.5 w-4 h-4 text-red-800 border-gray-300 rounded focus:ring-red-800">
                    <span class="text-sm">
                        <span class="font-semibold text-gray-800">Require a supporting document link</span>
                        <span class="block text-xs text-gray-500">Off: a missing link is only flagged.</span>
                    </span>
                </label>

                <label class="flex items-start gap-2">
                    <input type="checkbox" name="require_receipt_no" value="1" @checked($settings->require_receipt_no)
                           class="mt-0.5 w-4 h-4 text-red-800 border-gray-300 rounded focus:ring-red-800">
                    <span class="text-sm">
                        <span class="font-semibold text-gray-800">Require a receipt number</span>
                        <span class="block text-xs text-gray-500">Off: items without one are flagged.</span>
                    </span>
                </label>

                <div>
                    <label class="{{ $label }}">Minimum title length</label>
                    <input type="number" name="require_title_min_chars" min="0" max="200" required
                           value="{{ old('require_title_min_chars', $settings->require_title_min_chars) }}" class="{{ $input }}">
                    @error('require_title_min_chars')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>

                <div class="md:col-span-3">
                    <label class="{{ $label }}">Allowed link hosts</label>
                    <input type="text" name="supporting_url_allowed_hosts" maxlength="255"
                           value="{{ old('supporting_url_allowed_hosts', $settings->supporting_url_allowed_hosts) }}"
                           placeholder="drive.google.com,docs.google.com" class="{{ $input }}">
                    <p class="{{ $hint }}">Comma separated; full URLs are trimmed to the host. Empty accepts any link - only while the link is not required.</p>
                    @error('supporting_url_allowed_hosts')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        {{-- ── Approval rules ───────────────────────────────────────────── --}}
        <section>
            <div class="flex items-center gap-1 mb-3"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Approval Rules</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'rules.approval', 'form' => 'rulesForm'])</div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
                <label class="flex items-start gap-2">
                    <input type="checkbox" name="allow_self_approval" value="1" @checked($settings->allow_self_approval)
                           class="mt-0.5 w-4 h-4 text-red-800 border-gray-300 rounded focus:ring-red-800">
                    <span class="text-sm">
                        <span class="font-semibold text-gray-800">Allow self-approval</span>
                        <span class="block text-xs text-gray-500">A requester holding an approver position may approve their own document. Always flagged.</span>
                    </span>
                </label>

                <label class="flex items-start gap-2">
                    <input type="checkbox" name="allow_approver_adjust_amount" value="1" @checked($settings->allow_approver_adjust_amount)
                           class="mt-0.5 w-4 h-4 text-red-800 border-gray-300 rounded focus:ring-red-800">
                    <span class="text-sm">
                        <span class="font-semibold text-gray-800">Approvers may adjust amounts</span>
                        <span class="block text-xs text-gray-500">Only while the document waits for their own step; every change is flagged and logged.</span>
                    </span>
                </label>

                <div>
                    <label class="{{ $label }}">Fallback approver position</label>
                    <select name="self_approval_fallback_role_id" data-searchable="true" data-search-placeholder="Search position…" class="{{ $input }}">
                        <option value="">- none -</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}" @selected($settings->self_approval_fallback_role_id === $role->id)>{{ $role->name }}</option>
                        @endforeach
                    </select>
                    <p class="{{ $hint }}">Suggested to whoever is blocked when self-approval is off.</p>
                </div>
            </div>

            @if($settings->allow_self_approval && $steps->where('is_active', true)->count() < 2)
                <p class="mt-4 text-sm text-amber-900 bg-amber-50 border border-amber-200 rounded-lg px-4 py-3">
                    <span class="font-semibold">Self-approval is on with only {{ $steps->where('is_active', true)->count() }} active step(s).</span>
                    A requester holding the approver position can take their own document to approved unseen. Add a second step to remove this.
                </p>
            @endif
        </section>

        {{-- ── Timesheet to Reimbursement ───────────────────────────────── --}}
        @if(ReimbursementSetting::supportsTimesheet())
        <section>
            <div class="flex items-center gap-1 mb-1"><h3 class="text-sm font-bold text-gray-900 uppercase tracking-wide">Timesheet to Reimbursement</h3>@include('hr-general.reimbursement.components.help-tip', ['key' => 'rules.timesheet', 'form' => 'rulesForm'])</div>
            <p class="text-sm text-gray-500 mb-3">Amount = paid days &times; daily rate. These values are for reimbursements created from timesheets.</p>

            @php $payeeMode = old('ts_payee_mode', $settings->ts_payee_mode ?? ReimbursementSetting::TS_PAYEE_EACH); @endphp
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="{{ $label }}" for="ts_payee_mode">Pay to</label>
                    <select id="ts_payee_mode" name="ts_payee_mode" class="{{ $input }}">
                        <option value="{{ ReimbursementSetting::TS_PAYEE_EACH }}" @selected($payeeMode === ReimbursementSetting::TS_PAYEE_EACH)>Each employee</option>
                        <option value="{{ ReimbursementSetting::TS_PAYEE_ONE }}" @selected($payeeMode === ReimbursementSetting::TS_PAYEE_ONE)>One coordinator</option>
                    </select>
                    <p class="{{ $hint }}">Each employee: one document per person.</p>
                </div>
                <div class="md:col-span-2" data-ts-coordinator @if($payeeMode !== ReimbursementSetting::TS_PAYEE_ONE) hidden @endif>
                    <label class="{{ $label }}">Coordinator</label>
                    <select name="ts_coordinator_id" data-searchable="true" data-search-placeholder="Search employee…" class="{{ $input }}">
                        <option value="">- choose -</option>
                        @foreach($coordinators as $person)
                            <option value="{{ $person['id'] }}" @selected((string) old('ts_coordinator_id', $settings->ts_coordinator_id) === (string) $person['id'])>{{ $person['label'] }}</option>
                        @endforeach
                    </select>
                    @error('ts_coordinator_id')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                @foreach(['ts_rate_project' => 'Daily rate, Project (IDR)', 'ts_rate_non_project' => 'Daily rate, Non Project (IDR)', 'ts_rate_office' => 'Daily rate, Office (IDR)'] as $field => $text)
                    <div>
                        <label class="{{ $label }}" for="{{ $field }}">{{ $text }}</label>
                        <input type="number" id="{{ $field }}" name="{{ $field }}" min="1" step="any"
                               value="{{ old($field, $settings->{$field} !== null ? (float) $settings->{$field} : '') }}" class="{{ $input }}">
                        <p class="{{ $hint }}">Empty = not paid.</p>
                        @error($field)<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                    </div>
                @endforeach
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mt-4">
                <div>
                    <label class="{{ $label }}" for="ts_paid_presence">Paid presence</label>
                    <select id="ts_paid_presence" name="ts_paid_presence" class="{{ $input }}">
                        <option value="{{ ReimbursementSetting::TS_PRESENCE_ALL }}" @selected(old('ts_paid_presence', $settings->ts_paid_presence) !== ReimbursementSetting::TS_PRESENCE_ONSITE)>All presence</option>
                        <option value="{{ ReimbursementSetting::TS_PRESENCE_ONSITE }}" @selected(old('ts_paid_presence', $settings->ts_paid_presence) === ReimbursementSetting::TS_PRESENCE_ONSITE)>On site only</option>
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}" for="ts_min_hours">Minimum hours for one day</label>
                    <input type="number" id="ts_min_hours" name="ts_min_hours" min="0" max="16" step="0.25" required
                           value="{{ old('ts_min_hours', (float) ($settings->ts_min_hours ?? 0)) }}" class="{{ $input }}">
                    <p class="{{ $hint }}">0 = any duration counts.</p>
                    @error('ts_min_hours')<p class="text-xs text-red-600 mt-1">{{ $message }}</p>@enderror
                </div>
                <label class="flex items-start gap-2 md:pt-6">
                    <input type="checkbox" name="ts_count_non_working" value="1" @checked($settings->ts_count_non_working ?? true)
                           class="mt-0.5 w-4 h-4 text-red-800 border-gray-300 rounded focus:ring-red-800">
                    <span class="text-sm">
                        <span class="font-semibold text-gray-800">Count non-working days</span>
                        <span class="block text-xs text-gray-500">Weekends and holidays with approved entries are paid.</span>
                    </span>
                </label>
            </div>
        </section>
        @endif

        <div class="sticky bottom-0 -mx-5 -mb-5 px-5 py-3 bg-white/95 backdrop-blur border-t border-gray-100 rounded-b-xl">
            <button type="submit" class="px-5 py-2.5 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all">
                Save Settings
            </button>
        </div>
    </form>
    @endif
    </div>
</div>
@endsection

@push('scripts')
<style>
    [data-settings-tab][hidden], #helpBanner[hidden] { display: none !important; }
    [data-settings-tab-btn][aria-selected="true"] { background: var(--primary-color); color: #fff; }
</style>
<script>
(function () {
    const root    = document.querySelector('[data-settings-root]');

    const payee       = document.getElementById('ts_payee_mode');
    const coordinator = document.querySelector('[data-ts-coordinator]');
    payee?.addEventListener('change', () => { coordinator.hidden = payee.value !== 'one'; });

    const header = document.querySelector('#mainContent > header');
    const hub    = document.querySelector('[data-settings-hub]');
    function measure() {
        const top = header ? header.offsetHeight : 0;
        const style = document.documentElement.style;
        style.setProperty('--rb-header-h', top + 'px');
        style.setProperty('--rb-aside-top', (top + (hub ? hub.offsetHeight : 0)) + 'px');
    }
    measure();
    if (window.ResizeObserver) {
        const watcher = new ResizeObserver(measure);
        [header, hub].forEach(el => el && watcher.observe(el));
    }
    const buttons = Array.from(root.querySelectorAll('[data-settings-tab-btn]'));
    const panels  = Array.from(root.querySelectorAll('[data-settings-tab]'));
    const keys    = buttons.map(b => b.dataset.settingsTabBtn);
    const store   = 'rb-settings-tab';
    if (!keys.length) return;

    function show(key) {
        buttons.forEach(b => b.setAttribute('aria-selected', b.dataset.settingsTabBtn === key ? 'true' : 'false'));
        panels.forEach(p => { p.hidden = p.dataset.settingsTab !== key; });
        try { sessionStorage.setItem(store, key); } catch (e) {}
    }

    // A link to #some-id opens the tab that holds it; otherwise the last tab used, so saving returns to it.
    function fromHash() {
        const target = location.hash ? document.getElementById(location.hash.slice(1)) : null;
        const panel  = target ? target.closest('[data-settings-tab]') : null;
        return panel ? { key: panel.dataset.settingsTab, target: target } : null;
    }

    buttons.forEach(b => b.addEventListener('click', () => show(b.dataset.settingsTabBtn)));

    const linked = fromHash();
    let start = linked ? linked.key : null;
    if (!start) { try { start = sessionStorage.getItem(store); } catch (e) {} }
    show(keys.includes(start) ? start : keys[0]);
    if (linked) linked.target.scrollIntoView();
    window.addEventListener('hashchange', () => { const h = fromHash(); if (h) { show(h.key); h.target.scrollIntoView(); } });
})();
</script>
@endpush
