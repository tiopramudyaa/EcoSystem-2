@extends('dashboard')
@section('content-class', 'p-4')
@section('title', 'Ticket ' . $ticket->ticket_number)
@section('page-title', 'Support Ticket')
@section('page-subtitle')
{{-- Baris 1 = nomor+deskripsi + badge manager/admin di sampingnya; baris 2 = badge DS.
     white-space:normal meng-override `truncate` dari layout dashboard agar bisa multi-baris. --}}
<span id="headbarSubtitleCol" style="display:flex;flex-direction:column;gap:3px;white-space:normal;line-height:1.35;">
    <span style="display:inline-flex;flex-wrap:wrap;align-items:center;gap:6px;">
        <span>#{{ $ticket->ticket_number }} - {{ Str::limit($ticket->description, 50) }}</span>
        @if(isset($deliverySupport) && $deliverySupport)
        @php
            $managerLabel = $deliverySupport->support_manager_name ?: '<span class="italic opacity-50">Unassigned</span>';
            $adminLabel   = $deliverySupport->support_admin_name   ?: '<span class="italic opacity-50">Unassigned</span>';
            $hasAny = $deliverySupport->support_manager_name || $deliverySupport->support_admin_name;
        @endphp
        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-semibold align-middle {{ $hasAny ? 'bg-gray-100 text-gray-600' : 'bg-yellow-50 text-yellow-600 border border-yellow-200' }}">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-3 h-3 flex-shrink-0"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19.128a9.38 9.38 0 0 0 2.625.372 9.337 9.337 0 0 0 4.121-.952 4.125 4.125 0 0 0-7.533-2.493M15 19.128v-.003c0-1.113-.285-2.16-.786-3.07M15 19.128v.106A12.318 12.318 0 0 1 8.624 21c-2.331 0-4.512-.645-6.374-1.766l-.001-.109a6.375 6.375 0 0 1 11.964-3.07M12 6.375a3.375 3.375 0 1 1-6.75 0 3.375 3.375 0 0 1 6.75 0Zm8.25 2.25a2.625 2.625 0 1 1-5.25 0 2.625 2.625 0 0 1 5.25 0Z" /></svg>
            {!! $managerLabel !!} / {!! $adminLabel !!}
        </span>
        @endif
    </span>
    <span id="headbarBadgeRow" style="display:inline-flex;flex-wrap:wrap;align-items:center;gap:4px;">
        @if(isset($deliverySupport) && $deliverySupport)
        <span id="headbarTopDsBadge" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-semibold bg-blue-100 text-blue-700 align-middle">
            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-3 h-3"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z" /></svg>
            DS: {{ $deliverySupport->name }}@if($deliverySupport->type) <span class="opacity-70">({{ $deliverySupport->type }})</span>@endif
        </span>
        @endif
    </span>
</span>
@endsection

@section('page-actions')
@endsection

{{-- Override sidebar with ticket inbox --}}
@section('sidebar-nav')
{{-- Resize handle - draggable right edge --}}
<div id="sidebarResizeHandle"
     style="position:absolute;top:0;right:0;width:5px;height:100%;cursor:col-resize;z-index:200;background:transparent;"
     onmousedown="sidebarResizeStart(event)"></div>
<div class="flex flex-col h-full">
    {{-- Back to Tickets --}}
    <div class="px-4 pt-4 pb-2">
        <a href="{{ route('ticket.index') }}" class="flex items-center gap-2 px-3 py-2 rounded-lg text-white/80 hover:bg-white/10 transition-all text-sm">
            <i class="fas fa-arrow-left text-xs"></i>
            <span class="font-medium">Back to Tickets</span>
        </a>
    </div>

    {{-- Filter Tabs --}}
    @if($can('room-chat.tab-all-ticket') || $can('room-chat.tab-my-ticket'))
    <div class="px-4 pb-3">
        <div class="flex bg-white/10 rounded-lg p-0.5 gap-0.5">
            @if($can('room-chat.tab-all-ticket'))
            <button id="sidebarTabAll" onclick="switchSidebarView('all')"
                class="flex-1 py-1.5 text-xs font-semibold rounded-md transition-all text-white" style="background:rgba(255,255,255,0.2)">
                All Ticket
            </button>
            @endif
            @if($can('room-chat.tab-my-ticket'))
            <button id="sidebarTabMy" onclick="switchSidebarView('my')"
                class="flex-1 py-1.5 text-xs font-semibold rounded-md transition-all text-white opacity-60">
                My Ticket
            </button>
            @endif
        </div>
    </div>
    @endif

    {{-- Search --}}
    <div class="px-4 pb-3">
        <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                <i class="fas fa-search text-white/40 text-xs"></i>
            </div>
            <input type="text" id="sidebarTicketSearch" placeholder="Search tickets..."
                class="w-full pl-9 pr-3 py-2 bg-white/10 border border-white/20 rounded-lg text-sm text-white placeholder-white/50 focus:outline-none focus:bg-white/15 transition-all"
                onkeyup="filterSidebarTickets()">
        </div>
    </div>

    {{-- Ticket List --}}
    <div id="sidebarTicketList" class="flex-1 overflow-y-auto px-2 pb-4 space-y-1.5">
        {{-- Loaded via JS --}}
    </div>

    {{-- Sidebar Loading --}}
    <div id="sidebarLoading" class="flex-1 flex items-center justify-center">
        <div class="text-center">
            <i class="fas fa-spinner fa-spin text-white/50 text-lg mb-2"></i>
            <p class="text-white/50 text-xs">Loading...</p>
        </div>
    </div>
</div>
@endsection

@section('content')
{{-- Quill.js CDN --}}
<link href="https://cdn.quilljs.com/1.3.7/quill.snow.css" rel="stylesheet">
<link rel="preconnect" href="https://cdn.quilljs.com" crossorigin>
<script src="https://cdn.quilljs.com/1.3.7/quill.min.js" defer></script>
@php $customDdVer = file_exists(public_path('js/custom-dropdown.js')) ? filemtime(public_path('js/custom-dropdown.js')) : time(); @endphp
<script src="/js/custom-dropdown.js?v={{ $customDdVer }}"></script>

<div class="flex gap-4" style="height: calc(100vh - 106px); min-height: 500px;">
    {{-- Main Content: Conversation Thread --}}
    <div class="flex-1 flex flex-col bg-white rounded-xl border border-gray-200 shadow-sm overflow-hidden">
        {{-- Ticket Header --}}
        <div class="flex items-start justify-between px-6 py-4 border-b border-gray-200 flex-shrink-0 sticky top-0 bg-white z-10">
            <div class="flex-1 min-w-0">
                <div class="flex items-center gap-3 mb-1 flex-wrap">
                    <h2 class="text-lg font-bold text-gray-900">{{ $ticket->description ?: 'No description' }}</h2>
                    <span class="text-sm text-gray-400 font-mono">{{ $ticket->ticket_number }}</span>
                    @php
                        $statusColors = [
                            'open'                    => 'bg-blue-100 text-blue-700',
                            'inprocess'               => 'bg-yellow-100 text-yellow-700',
                            'waiting_on_customer'     => 'bg-amber-100 text-amber-700',
                            'waiting_on_3rd_party'    => 'bg-indigo-100 text-indigo-700',
                            'waiting_to_confirmation' => 'bg-teal-100 text-teal-700',
                            'hold'                    => 'bg-orange-100 text-orange-700',
                            'cancelled'               => 'bg-gray-100 text-gray-500',
                            'closed'                  => 'bg-green-100 text-green-700',
                        ];
                        $statusLabels = [
                            'open'                    => 'Open',
                            'inprocess'               => 'Inprocess',
                            'waiting_on_customer'     => 'Waiting on Customer',
                            'waiting_on_3rd_party'    => 'Waiting on 3rd Party',
                            'waiting_to_confirmation' => 'Waiting to Confirmation',
                            'hold'                    => 'Hold',
                            'cancelled'               => 'Cancelled',
                            'closed'                  => 'Closed',
                        ];
                    @endphp
                    <span id="ticketStatusBadge" class="inline-block px-2.5 py-0.5 rounded-md text-xs font-semibold {{ $statusColors[$ticket->status] ?? 'bg-gray-100 text-gray-600' }}">
                        {{ $statusLabels[$ticket->status] ?? ucfirst($ticket->status) }}
                    </span>
                    @if($ticket->ticket_type)
                    @php
                        $typeColors = [
                            'Incident'        => 'bg-red-100 text-red-700',
                            'Change Request'  => 'bg-amber-100 text-amber-700',
                            'Service Request' => 'bg-indigo-100 text-indigo-700',
                            'EWA'             => 'bg-orange-100 text-orange-700',
                            'RISE'            => 'bg-violet-100 text-violet-700',
                            'Consult'         => 'bg-teal-100 text-teal-700',
                            'Internal'        => 'bg-slate-200 text-slate-700',
                        ];
                    @endphp
                    <span class="inline-block px-2.5 py-0.5 rounded-md text-xs font-semibold {{ $typeColors[$ticket->ticket_type] ?? 'bg-gray-100 text-gray-600' }}">
                        {{ $ticket->ticket_type }}
                    </span>
                    @endif
                </div>
                <div id="ticketHeadbarMeta" class="flex items-center gap-3 text-sm text-gray-500 flex-wrap">
                    <span>{{ $ticket->customer?->basicData?->name_1 ?? 'Unknown Customer' }}</span>
                    <span class="text-gray-300">|</span>
                    <span>{{ $ticket->created_at->format('d M Y H:i') }} WIB</span>
                    @if($ticket->ticketLead)
                        <span class="text-gray-300">|</span>
                        <span>Ticket Lead: {{ $ticket->ticketLead->basicData ? ($ticket->ticketLead->basicData->nick_name ?: trim($ticket->ticketLead->basicData->first_name . ' ' . ($ticket->ticketLead->basicData->last_name ?? ''))) : 'Assigned' }}</span>
                    @endif
                </div>
            </div>
            @php
                $canViewCredential = $can('ticket.view-credential')
                    || $ticket->ticket_lead_id == $user->id
                    || $ticket->members->contains('employee_id', $user->id);
            @endphp
            @if($canViewCredential && ($ticket->end_customer_id || $ticket->customer_id))
            <button onclick="openCredentialModal()"
                title="Customer Credential"
                class="ml-4 flex-shrink-0 h-9 px-3 flex items-center justify-center rounded-lg border border-gray-300 text-gray-500 text-xs font-semibold hover:bg-gray-50 hover:text-gray-700 transition-all">
                Credential
            </button>
            @endif
            @if($can('ticket.sla-log') && $ticket->ticket_type === 'Incident')
            <button onclick="openSlaLogModal()"
                title="Log SLA"
                class="ml-2 flex-shrink-0 h-9 px-3 flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 text-gray-500 text-xs font-semibold hover:bg-gray-50 hover:text-gray-700 transition-all">
                <i class="fas fa-history text-xs"></i> Log SLA
            </button>
            @endif
            @if($can('ticket.shifting-log'))
            {{-- Shortcut ke modal Log Shifting (data sama dengan klik-kanan di list ticket).
                 Berlaku untuk SEMUA ticket type, tidak hanya Incident seperti Log SLA. --}}
            <button onclick="openLogShiftingTicketModal()"
                title="Log Shifting"
                class="ml-2 flex-shrink-0 h-9 px-3 flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 text-gray-500 text-xs font-semibold hover:bg-gray-50 hover:text-gray-700 transition-all">
                <i class="fas fa-exchange-alt text-xs"></i> Log Shifting
            </button>
            @endif
            @if($can('ticket.export-chat'))
            {{-- Unduh percakapan tiket (tanpa internal note) sebagai PDF. --}}
            <a href="{{ route('ticket.export-chat', $ticket->ticket_id) }}"
                title="Export Chat to PDF"
                class="ml-2 flex-shrink-0 h-9 px-3 flex items-center justify-center gap-1.5 rounded-lg border border-gray-300 text-gray-500 text-xs font-semibold hover:bg-gray-50 hover:text-gray-700 transition-all">
                <i class="fas fa-file-pdf text-xs"></i> Export Chat
            </a>
            @endif
            {{-- Toggle right panel --}}
            <button id="toggleRightPanelBtn" onclick="toggleRightPanel()" title="Toggle Properties Panel"
                class="ml-2 flex-shrink-0 w-9 h-9 hidden xl:flex items-center justify-center rounded-lg border border-gray-300 text-gray-500 hover:bg-gray-50 hover:text-gray-700 transition-all">
                <svg id="rightPanelIconCollapse" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                </svg>
                <svg id="rightPanelIconExpand" class="w-4 h-4 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/>
                </svg>
            </button>
        </div>

        {{-- Messages Thread --}}
        {{-- `min-height:0` overrides the flex default (`min-height:auto`), which
             normally stops a `flex-1` child from shrinking below its own content's
             height. Without it, dragging the reply editor's resize handle taller
             couldn't shrink this thread to make room, so the parent card (which is
             `overflow-hidden`, see the wrapper above) clipped the overflow - hiding
             the Internal Note / Meeting / Send buttons below the visible area with
             no way to scroll to them. This lets the thread shrink and scroll
             internally instead, so the compose area (and its buttons) always stays
             fully visible regardless of how tall the editor is dragged. --}}
        <div id="messagesThread" class="flex-1 overflow-y-auto px-6 py-4 space-y-4" style="min-height:0;">
            <div id="messagesLoading" class="flex items-center justify-center py-8">
                <svg class="animate-spin h-6 w-6 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                </svg>
            </div>
        </div>

        {{-- Compose Area with Quill Editor --}}
        <div class="border-t border-gray-200 flex-shrink-0">

            {{-- Toggle strip: channel indicator + collapse button --}}
            <div class="flex items-center pr-3">
                <div class="flex-1">
                    @if($ticket->channel === 'email' || $ticket->email_thread_id)
                    <div class="px-4 pt-2 pb-0.5 flex items-center gap-1.5 text-xs text-blue-700">
                        <i class="fas fa-envelope text-[10px]"></i>
                        <span>Replies will be sent to customer via <strong>Email</strong></span>
                    </div>
                    @elseif($ticket->channel === 'imported')
                    {{-- Imported ticket: offer option to start email thread --}}
                    <div class="px-4 pt-2 pb-0.5 flex items-center gap-2">
                        <i class="fas fa-comment text-[10px] text-gray-400"></i>
                        <span class="text-xs text-gray-400 flex-1">Replies saved internally - no email will be sent to customer</span>
                        <button onclick="showEmailInitMode()" id="btnStartEmailThread"
                            class="inline-flex items-center gap-1 text-xs text-blue-600 hover:text-blue-800 font-medium hover:underline transition-colors">
                            <i class="fas fa-envelope text-[10px]"></i> Start Email to Customer
                        </button>
                    </div>
                    @else
                    {{-- Ticket web biasa (bukan import): tidak ada opsi email --}}
                    <div class="px-4 pt-2 pb-0.5 flex items-center gap-1.5 text-xs text-gray-400">
                        <i class="fas fa-comment text-[10px]"></i>
                        <span>Replies saved internally - no email will be sent to customer</span>
                    </div>
                    @endif
                </div>
                <button onclick="toggleReplyBox()" title="Toggle reply box"
                    class="flex-shrink-0 w-7 h-7 flex items-center justify-center rounded-md text-gray-400 hover:bg-gray-100 hover:text-gray-600 transition-all">
                    <svg id="replyToggleIconDown" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                    </svg>
                    <svg id="replyToggleIconUp" class="w-4 h-4 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 15l7-7 7 7"/>
                    </svg>
                </button>
            </div>

            {{-- Collapsible compose content --}}
            {{-- overflow:visible (default expanded) agar dropdown picker Quill ("Normal") tidak ter-clip.
                 Saat collapse via toggleReplyBox(), JS akan switch ke overflow:hidden sementara untuk
                 menyembunyikan konten yang ter-collapse.
                 max-height dipakai HANYA sebagai target animasi collapse/expand (transition butuh
                 nilai px konkret, tidak bisa dari/ke "none"). Nilainya sengaja dibuat jauh lebih besar
                 (2000px) daripada tinggi konten realistis (To/CC row + editor di-drag maksimal + tombol
                 aksi, sekitar ~900px), karena max-height + overflow:visible adalah kombinasi yang mudah
                 jebak: kalau max-height < tinggi konten sebenarnya, box ini dianggap "hanya setinggi
                 max-height" oleh flexbox parent (jadi area lain dialokasikan ruang seolah compose area
                 sekecil itu), padahal isinya (termasuk baris tombol Send/Internal Note/Meeting di paling
                 bawah) tetap dirender melebihi itu karena overflow:visible - hasilnya baris tombol
                 ter-render di luar area yang diperhitungkan layout lalu ter-potong oleh overflow-hidden
                 milik card pembungkus. Menjaga max-height selalu > tinggi konten maksimum menghilangkan
                 celah ini. Nilai ini harus sama dengan yang di-set toggleReplyBox() (lihat JS). --}}
            <div id="replyComposeInner" style="max-height:2000px;overflow:visible;opacity:1;transition:max-height .2s ease,opacity .2s ease;">

            {{-- To Row: selalu dirender; untuk non-email ticket dikontrol JS (showEmailInitMode/hideEmailInitMode) --}}
            <div class="px-4 pt-1.5" id="toRow" @if(!($ticket->channel === 'email' || $ticket->email_thread_id)) style="display:none" @endif>
                <div id="toDropZone"
                     class="flex flex-wrap items-center gap-1 min-h-[30px] border border-gray-200 rounded-lg bg-gray-50 px-2 py-1 cursor-text transition-colors"
                     onclick="document.getElementById('toInput').focus()"
                     ondragover="emailChipDragOver(event)"
                     ondragenter="emailChipDragEnter(event,'to')"
                     ondragleave="emailChipDragLeave(event,'to')"
                     ondrop="emailChipDrop(event,'to')">
                    <span class="text-[11px] text-gray-500 font-semibold mr-0.5 flex-shrink-0">To</span>
                    <div id="toTagsContainer" class="flex flex-wrap gap-1 items-center"></div>
                    <div class="relative flex-1 min-w-[150px]">
                        <input type="text" id="toInput"
                               placeholder="Add email and press Enter..."
                               class="text-xs border-none bg-transparent outline-none w-full placeholder-gray-300 py-0.5"
                               onkeydown="handleToKeydown(event)"
                               oninput="showEmailSuggest(event,'to')"
                               onblur="handleToBlur()"
                               onpaste="handleToPaste(event)">
                        <div id="toSuggest" class="hidden absolute left-0 top-full mt-0.5 w-64 bg-white border border-gray-200 rounded-lg shadow-lg z-50 py-1 max-h-44 overflow-y-auto"></div>
                    </div>
                </div>
            </div>

            {{-- CC Row: selalu dirender; untuk non-email ticket dikontrol JS --}}
            <div class="px-4 pt-1.5" id="ccRow" @if(!($ticket->channel === 'email' || $ticket->email_thread_id)) style="display:none" @endif>
                <div id="ccDropZone"
                     class="flex flex-wrap items-center gap-1 min-h-[30px] border border-gray-200 rounded-lg bg-gray-50 px-2 py-1 cursor-text transition-colors"
                     onclick="document.getElementById('ccInput').focus()"
                     ondragover="emailChipDragOver(event)"
                     ondragenter="emailChipDragEnter(event,'cc')"
                     ondragleave="emailChipDragLeave(event,'cc')"
                     ondrop="emailChipDrop(event,'cc')">
                    <span class="text-[11px] text-gray-500 font-semibold mr-0.5 flex-shrink-0">CC</span>
                    <div id="ccTagsContainer" class="flex flex-wrap gap-1 items-center"></div>
                    <div class="relative flex-1 min-w-[150px]">
                        <input type="text" id="ccInput"
                               placeholder="Add email and press Enter..."
                               class="text-xs border-none bg-transparent outline-none w-full placeholder-gray-300 py-0.5"
                               onkeydown="handleCcKeydown(event)"
                               oninput="showEmailSuggest(event,'cc')"
                               onblur="handleCcBlur()"
                               onpaste="handleCcPaste(event)">
                        <div id="ccSuggest" class="hidden absolute left-0 top-full mt-0.5 w-64 bg-white border border-gray-200 rounded-lg shadow-lg z-50 py-1 max-h-44 overflow-y-auto"></div>
                    </div>
                </div>
            </div>

            {{-- Reply-to context bar (WhatsApp-style) --}}
            <div id="replyContextBar" class="hidden px-4 pt-2">
                <div class="flex items-center gap-2 bg-amber-50 border-l-4 border-amber-400 rounded-r-lg px-3 py-2">
                    <svg class="w-3.5 h-3.5 text-amber-500 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
                    </svg>
                    <div class="flex-1 min-w-0">
                        <span class="text-[10px] font-bold text-amber-700 block" id="replyContextName"></span>
                        <span class="text-xs text-gray-500 truncate block" id="replyContextText"></span>
                    </div>
                    <button onclick="cancelReply()" class="flex-shrink-0 text-gray-400 hover:text-gray-600 transition-colors" title="Cancel reply">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                        </svg>
                    </button>
                </div>
            </div>

            <div class="px-4 pt-2 pb-2">
                {{-- Mention dropdown (positioned relative to editor wrapper) --}}
                {{-- NOTE: wrapper TIDAK pakai overflow-hidden - itu memotong dropdown picker
                     "Normal" Quill yang muncul ke bawah. Border-radius cukup pakai rounded-lg
                     tanpa overflow clip; konten editor sudah dibatasi oleh .ql-editor overflow. --}}

                <div class="relative">
                    <div class="bg-white border border-gray-300 rounded-lg">
                        <div id="replyResizeHandle" class="reply-resize-handle" title="Drag to resize the editor"></div>
                        <div id="quillEditor" style="min-height: 80px;"></div>
                    </div>
                    {{-- @mention autocomplete dropdown - fixed so it's never clipped by overflow parents --}}
                    <div id="mentionDropdown" class="hidden fixed z-[9999] bg-white border border-gray-200 rounded-xl shadow-xl overflow-y-auto" style="max-height:192px;">
                        <div id="mentionList" class="py-1"></div>
                    </div>
                </div>

                {{-- Attachment Preview Area (toggled via JS: style.display flex/none) --}}
                <div id="attachmentPreview" style="display:none" class="mt-2 flex-wrap gap-2"></div>

                {{-- Hidden file input (button injected into Quill toolbar via JS) --}}
                <input type="file" id="attachInput" multiple class="hidden"
                       accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip,.rar,.csv">
                <div class="flex items-center mt-2 mb-1 gap-2">
                    {{-- Internal Note dipindah ke kiri agar tidak bersebelahan dengan Send (mencegah salah klik) --}}
                    <button onclick="sendReply('internal_note')" class="inline-flex items-center px-3 py-1.5 bg-amber-50 text-amber-700 border border-amber-200 text-xs font-semibold rounded-lg hover:bg-amber-100 transition-all duration-200">
                        Internal Note
                    </button>
                    @if($can('ticket.meeting'))
                    <button id="meetingBtn" onclick="openMeetingPanel()"
                        {{ $inMeeting ? 'title=\'Meeting in progress - click to schedule a new meeting\'' : '' }}
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold rounded-lg border transition-all duration-200 bg-purple-50 text-purple-700 border-purple-200 hover:bg-purple-100">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.069A1 1 0 0121 8.868v6.264a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                        </svg>
                        {{ $inMeeting ? 'Meeting Active' : 'Meeting' }}
                    </button>
                    @endif
                    <span id="attachCount" class="hidden text-xs text-blue-600 font-medium ml-2"></span>
                    {{-- Send button dipisah ke pojok kanan --}}
                    @if($ticket->channel === 'email')
                    <button onclick="sendReply('reply')" class="ml-auto inline-flex items-center px-4 py-1.5 bg-red-700 text-white text-xs font-semibold rounded-lg hover:bg-red-800 transition-all duration-200">
                        Send via Email
                    </button>
                    @elseif($ticket->email_thread_id)
                    <button onclick="sendReply('reply')" class="ml-auto inline-flex items-center px-4 py-1.5 bg-red-700 text-white text-xs font-semibold rounded-lg hover:bg-red-800 transition-all duration-200">
                        Send Reply
                    </button>
                    @elseif($ticket->channel === 'imported')
                    {{-- Imported ticket: Send First Email button (hidden, shown when email init mode is active) --}}
                    <button id="btnSendInitEmail" onclick="doInitiateEmail()"
                        class="ml-auto hidden inline-flex items-center gap-1.5 px-4 py-1.5 bg-blue-600 text-white text-xs font-semibold rounded-lg hover:bg-blue-700 transition-all duration-200">
                        <i class="fas fa-paper-plane text-[10px]"></i> Send First Email
                    </button>
                    <button id="btnCancelInitEmail" onclick="hideEmailInitMode()"
                        class="hidden inline-flex items-center px-3 py-1.5 bg-gray-100 text-gray-600 text-xs font-medium rounded-lg hover:bg-gray-200 transition-all duration-200">
                        Cancel
                    </button>
                    @else
                    {{-- Ticket web biasa: Send Reply normal --}}
                    <button onclick="sendReply('reply')" class="ml-auto inline-flex items-center px-4 py-1.5 bg-red-700 text-white text-xs font-semibold rounded-lg hover:bg-red-800 transition-all duration-200">
                        Send Reply
                    </button>
                    @endif
                </div>
            </div>
            </div>{{-- /replyComposeInner --}}
        </div>
    </div>

    {{-- Right Sidebar --}}
    @php
        $mandaysStatus   = $ticket->mandays_proposal_status   ?? 'none';
        $resolutionStatus  = $ticket->resolution_days_status    ?? 'none';
        $isHelpdesk = $can('ticket.review-mandays');
        $isHead     = $can('ticket.head-mandays');
        // Propose (Customer Mandays / Resolution Days) and Review/Head are independently
        // configurable - a user who holds both a propose and a review/head permission
        // (whether via one role or several) sees BOTH the propose UI and the review UI,
        // for both Customer Mandays and Resolution Days. No mutual-exclusion override.
        $isPicCustomer   = $can('ticket.propose-mandays-customer');
        $isPicResolution = $can('ticket.propose-mandays-resolution');
        $hdCanEditActivity    = $isHelpdesk && $can('ticket.review-mandays.edit-activity');
        $hdCanEditDesc        = $isHelpdesk && $can('ticket.review-mandays.edit-description');
        $hdCanEditNotes       = $isHelpdesk && $can('ticket.review-mandays.edit-proposal-notes');
        $hdCanSaveDraft       = $isHelpdesk && $can('ticket.review-mandays.save-draft');
        $hdCanSendToCustomer  = $isHelpdesk && $can('ticket.review-mandays.send-to-customer');
        $hdCanCancel          = $isHelpdesk && $can('ticket.review-mandays.cancel');
        $hdCanCancelApproved  = $isHelpdesk && $can('ticket.review-mandays.cancel-approved');
        // Approval bertingkat Customer Mandays: siapa yang boleh bertindak diputuskan
        // CustomerMandaysApprovalService::canAct() — di sini hanya untuk menampilkan panel.
        $cmApprovalService = app(\App\Services\CustomerMandaysApprovalService::class);
        $cmLatest          = \App\Models\CustomerMandays::where('ticket_id', $ticket->ticket_id)->latestVersion()->first();
        $cmWaitingStep     = $cmLatest ? $cmApprovalService->currentStepName($cmLatest) : null;
        $isMandaysApprover = $cmLatest ? $cmApprovalService->canAct($cmLatest, (int) $user->id)['allowed'] : false;
        // Penyetuju Level 2: Approve langsung / Cancel saat Ready to Send atau Sent to Chat.
        $isMandaysFinalizer = $cmLatest ? $cmApprovalService->canFinalize($cmLatest, (int) $user->id)['allowed'] : false;
        $mandaysBadge    = [
            'none'            => ['bg-gray-100 text-gray-500',   'None'],
            'pic_draft'       => ['bg-yellow-100 text-yellow-700','Draft'],
            'pending_approval'=> ['bg-amber-100 text-amber-700', $cmLatest?->current_step_order ? 'Level ' . $cmLatest->current_step_order : 'Approval'],
            'pending_helpdesk'=> ['bg-blue-100 text-blue-700',   'Ready to Send'],
            'sent_to_chat'    => ['bg-purple-100 text-purple-700','Sent to Chat'],
            'approved'        => ['bg-green-100 text-green-700', 'Approved'],
            'rejected'        => ['bg-red-100 text-red-700',     'Rejected'],
            'canceled'        => ['bg-red-100 text-red-700',     'Canceled'],
        ];
        $resolutionBadge   = [
            'none'         => ['bg-gray-100 text-gray-500',   'None'],
            'draft'        => ['bg-yellow-100 text-yellow-700','Draft'],
            'pending_head' => ['bg-blue-100 text-blue-700',   'Pending Head'],
            'approved'     => ['bg-green-100 text-green-700', 'Approved'],
            'rejected'     => ['bg-red-100 text-red-700',     'Rejected'],
        ];
        [$mBadgeClass, $mBadgeLabel]  = $mandaysBadge[$mandaysStatus]  ?? ['bg-gray-100 text-gray-500', $mandaysStatus];
        [$iBadgeClass, $iBadgeLabel]   = $resolutionBadge[$resolutionStatus] ?? ['bg-gray-100 text-gray-500', $resolutionStatus];
        $picMandaysLabel = match($mandaysStatus) {
            'none'  => 'Propose Mandays',
            default => 'Update Proposal',
        };
        $picResolutionLabel = match($resolutionStatus) {
            'none'  => 'Propose Resolution Days',
            default => 'Update Resolution Days',
        };
        $ticketAssigned    = $ticket->ticket_lead_id !== null;
        $canTakeTicket     = $can('ticket.take') && !$ticketAssigned;
        $canAssignPic      = $can('ticket.assign-pic');
        $canAssignDelivery = $can('ticket.assign-delivery-support');
        // Ticket Lead tiket ini / Module Lead (module mana pun) → boleh assign Ticket
        // Lead & kelola member walau tanpa permission manajemen (data-driven).
        $canManageTicketTeam  = $canManageTicketTeam ?? false;
        $canAssignTicketLead  = $canAssignPic || $canManageTicketTeam;
        // Mandays buttons only visible when ticket has a PIC. Berlaku sama untuk semua
        // tipe tiket termasuk Change Request (tidak lagi khusus Ticket Lead).
        $isPicCustomerMandays   = $isPicCustomer   && $ticketAssigned;
        $isPicResolutionDays    = $isPicResolution && $ticketAssigned;
        $isHelpdeskMandays      = $isHelpdesk && $ticketAssigned;
        $isHeadMandays          = $isHead     && $ticketAssigned;
        // Tampilkan Head "View Mandays Proposal" hanya jika user tidak punya akses Helpdesk review
        // (jika punya keduanya, Helpdesk block sudah cukup - hindari duplikasi Customer Mandays di sidebar)
        $isHeadCustomerMandays  = $isHead && !$isHelpdesk && $ticketAssigned;
        $isMandaysApproverPanel  = $isMandaysApprover && $ticketAssigned;
        $isMandaysFinalizerPanel = $isMandaysFinalizer && $ticketAssigned;
        $canOpenMandaysReview    = $isHelpdeskMandays || $isMandaysApproverPanel || $isMandaysFinalizerPanel;
        $hasMandaysSection = $isPicCustomerMandays || $isPicResolutionDays || $isHelpdeskMandays || $isHeadMandays || $isHeadCustomerMandays
                           || $isMandaysApproverPanel || $isMandaysFinalizerPanel
                           || $canTakeTicket || $canAssignTicketLead || $canAssignDelivery;
    @endphp

    <div id="rightSidePanel" class="hidden xl:flex xl:flex-col w-64 gap-3 flex-shrink-0 overflow-y-auto" style="transition: width 0.25s ease, opacity 0.25s ease;">

        {{-- AI Summarize --}}
        @php $canAiSummarize = $can('ui.ticket.btn-ai-summarize'); @endphp
        @if($canAiSummarize)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex-shrink-0 p-3">
            <button type="button" onclick="openTicketSummary({{ $ticket->ticket_id }}, '{{ $ticket->ticket_number }}')"
                class="w-full flex items-center justify-center gap-2 px-3 py-2 bg-gray-50 hover:bg-gray-100 border border-gray-200 rounded-lg text-xs font-semibold text-gray-700 transition-colors">
                <svg class="w-3.5 h-3.5 text-indigo-500" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                    <path d="M10 1.5l1.6 4.2 4.4 1.3-4.4 1.3L10 12.5 8.4 8.3 4 7l4.4-1.3L10 1.5zM15.5 12l.9 2.3 2.6.7-2.6.7-.9 2.3-.9-2.3-2.6-.7 2.6-.7.9-2.3zM4.5 11l.7 1.8 2 .5-2 .5-.7 1.8-.7-1.8-2-.5 2-.5.7-1.8z" />
                </svg>
                AI Summarize
            </button>
        </div>
        @endif

        {{-- Ask AI (Research) - dua gerbang BERLAPIS, lihat migration
             add_ai_research_ticket_button_menu.php:
               1. ui.ticket.btn-ai-research - role mana yang BOLEH memakai
                  fitur ini sama sekali, admin-only secara default, diatur
                  admin lewat Control Center > Menu Access.
               2. isLeadOrMember() ATAU role privileged (lihat
                  TicketTeamAccess::isPrivilegedForAiResearch() - EC
                  Administrator + role yang bisa approve di Ticket
                  Validation) - KE TIKET MANA (cuma yang orang itu benar-benar
                  tangani; role privileged selalu lolos lintas-tiket).
                  hasRole()/hasAnyRole() dicek, bukan $user->role->role_id
                  (primary saja), supaya employee dengan banyak role tetap
                  kebagian walau role privileged-nya bukan role utamanya. --}}
        @if($can('ui.ticket.btn-ai-research') && \App\Support\TicketTeamAccess::canAccessAiResearch($user->id, $ticket, \App\Support\TicketTeamAccess::isPrivilegedForAiResearch($user)))
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex-shrink-0 p-3">
            <a href="{{ route('ticket.ai-research', $ticket->ticket_id) }}"
                class="w-full flex items-center justify-center gap-2 px-3 py-2 bg-gray-50 hover:bg-gray-100 border border-gray-200 rounded-lg text-xs font-semibold text-gray-700 transition-colors">
                <svg class="w-3.5 h-3.5 text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" />
                </svg>
                Ask AI (Research)
            </a>
        </div>
        @endif

        {{-- â"€â"€ Mandays Panel â"€â"€ --}}
        @if($hasMandaysSection)
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex-shrink-0">
            <div class="flex items-center justify-between px-4 py-3 cursor-pointer select-none"
                 onclick="toggleSidebarPanel('mandaysPanel', 'mandaysChevron')">
                <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wide">Mandays</h4>
                <i id="mandaysChevron" class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200"></i>
            </div>
            <div id="mandaysPanel" class="px-4 pb-4 pt-3 space-y-4 border-t border-gray-100">
                {{-- PIC: Customer Mandays --}}
                @if($isPicCustomerMandays)
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-xs font-semibold text-gray-500">Customer Mandays</label>
                        <span id="mandaysBadge" class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold {{ $mBadgeClass }}">{{ $mBadgeLabel }}</span>
                    </div>
                    <button onclick="openMandaysVersionList('pic')" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        {{ $picMandaysLabel }}
                    </button>
                </div>
                @endif
                {{-- PIC: Resolution Days --}}
                @if($isPicResolutionDays)
                <div class="{{ $isPicCustomerMandays ? 'pt-1 border-t border-gray-100' : '' }}">
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-xs font-semibold text-gray-500">Resolution Days</label>
                        <span id="resolutionBadge" class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold {{ $iBadgeClass }}">{{ $iBadgeLabel }}</span>
                    </div>
                    <button onclick="openResolutionDaysModal()" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        {{ $picResolutionLabel }}
                    </button>
                </div>
                @endif
                {{-- Helpdesk + approver level aktif (Management > Flow): Customer Mandays Review.
                     Approve/Reject Level 1 & 2 ada di modal Review Mandays Proposal. Penyetuju
                     Level 2 juga bisa Approve/Cancel saat Ready to Send atau Sent to Chat. --}}
                @if($canOpenMandaysReview)
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-xs font-semibold text-gray-500">Mandays Review</label>
                        @if($isMandaysApproverPanel)
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold whitespace-nowrap bg-amber-100 text-amber-700" title="{{ $cmWaitingStep }}">Your turn</span>
                        @else
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold whitespace-nowrap {{ $mBadgeClass }}">{{ $mBadgeLabel }}</span>
                        @endif
                    </div>
                    <button onclick="openMandaysVersionList('hd')" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        Review Mandays Proposal
                    </button>
                </div>
                @endif
                {{-- Delivery Support Head: Customer Mandays (view only) --}}
                @if($isHeadCustomerMandays && !$isMandaysApproverPanel && !$isMandaysFinalizerPanel)
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-xs font-semibold text-gray-500">Customer Mandays</label>
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold {{ $mBadgeClass }}">{{ $mBadgeLabel }}</span>
                    </div>
                    <button onclick="openMandaysVersionList('head')" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        View Mandays Proposal
                    </button>
                </div>
                @endif
                {{-- Delivery Support Head: Resolution Days --}}
                @if($isHeadMandays)
                <div class="pt-1 border-t border-gray-100">
                    <div class="flex items-center justify-between mb-1.5">
                        <label class="text-xs font-semibold text-gray-500">Resolution Days</label>
                        <span class="inline-block px-2 py-0.5 rounded text-[10px] font-semibold {{ $iBadgeClass }}">{{ $iBadgeLabel }}</span>
                    </div>
                    <button onclick="openHeadResolutionModal()" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        Review Resolution Days
                    </button>
                </div>
                @endif
                {{-- Take Ticket (consultant self-assign, unassigned only) --}}
                @if($canTakeTicket)
                <div>
                    <button onclick="takeTicket()" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        Take This Ticket
                    </button>
                </div>
                @endif
                {{-- Assign / Change Ticket Lead (TICKET_MANAGER_GROUP, atau Ticket Lead tiket ini / Module Lead) --}}
                @if($canAssignTicketLead)
                <div>
                    <button onclick="openAssignTicketLeadModal()" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        {{ $ticketAssigned ? 'Change Ticket Lead' : 'Assign Ticket Lead' }}
                    </button>
                </div>
                @endif
                {{-- Assign to Delivery Support --}}
                @if($canAssignDelivery)
                <div class="{{ ($isPicCustomerMandays || $isPicResolutionDays || $isHelpdeskMandays || $isHeadMandays) ? 'pt-1 border-t border-gray-100' : '' }}">
                    <button onclick="openAssignSupportModal()" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        Assign to Delivery Support
                    </button>
                </div>
                @endif
            </div>
        </div>
        @endif

        {{-- â"€â"€ Deliverable Panel â"€â"€ --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex-shrink-0">
            <div class="flex items-center justify-between px-4 py-3 cursor-pointer select-none"
                 onclick="toggleSidebarPanel('deliverablePanel', 'deliverableChevron')">
                <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wide">Deliverable</h4>
                <i id="deliverableChevron" class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200"></i>
            </div>
            <div id="deliverablePanel" class="px-4 pb-4 pt-1 border-t border-gray-100">
                <button onclick="openDeliverableModal()"
                    class="w-full flex items-center justify-center gap-2 px-3 py-2 bg-gray-50 hover:bg-gray-100 border border-gray-200 rounded-lg text-xs font-semibold text-gray-700 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                    </svg>
                    View Documents
                    <span id="delivBadgeCount" class="hidden ml-1 bg-red-600 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none"></span>
                </button>
            </div>
        </div>

        {{-- Accommodation: same shape as Deliverable. One button opens a window with the Support requests of this ticket
             and the shortcut to make a new one. Hidden only for people without the Accommodation menu. --}}
        <div id="accCard" class="bg-white rounded-xl border border-gray-200 shadow-sm flex-shrink-0" style="display:none;">
            <div class="flex items-center justify-between px-4 py-3 cursor-pointer select-none"
                 onclick="toggleSidebarPanel('accCardPanel', 'accCardChevron')">
                <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wide">Accommodation</h4>
                <i id="accCardChevron" class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200"></i>
            </div>
            <div id="accCardPanel" class="px-4 pb-4 pt-1 border-t border-gray-100">
                <button type="button" id="accCardBtn"
                    class="w-full flex items-center justify-center gap-2 px-3 py-2 bg-gray-50 hover:bg-gray-100 border border-gray-200 rounded-lg text-xs font-semibold text-gray-700 transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-2 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                    </svg>
                    View Requests
                    <span id="accCardCount" class="hidden ml-1 bg-red-600 text-white text-[9px] font-bold px-1.5 py-0.5 rounded-full leading-none"></span>
                </button>
            </div>
        </div>

        {{-- The window behind that button. Moved to <body> when opened. --}}
        <div id="accCardModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4" role="dialog" aria-modal="true" aria-labelledby="accCardModalTitle">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-7xl mx-4 flex flex-col" style="max-height:88vh;overflow:hidden;">
                <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 shrink-0">
                    <div class="min-w-0 pr-4">
                        <h3 id="accCardModalTitle" class="text-base font-bold text-gray-900">Accommodation Requests <span id="accCardModalCount" class="text-gray-400 font-semibold"></span></h3>
                        <p class="text-xs text-gray-400 mt-0.5 break-words">{{ $ticket->ticket_number }} - {{ $ticket->description }}</p>
                    </div>
                    <div class="flex items-center gap-3 shrink-0">
                        <a id="accCardModalNew" href="/accommodation?ticket={{ (int) $ticket->ticket_id }}" style="display:none;"
                            class="inline-flex items-center justify-center px-5 py-2.5 primary-gradient hover:opacity-90 text-white text-sm font-semibold rounded-lg whitespace-nowrap transition">New Request</a>
                        <button type="button" id="accCardModalClose" aria-label="Close"
                            class="w-9 h-9 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                            </svg>
                        </button>
                    </div>
                </div>
                {{-- Search and status filter: only when there are enough requests to need them. --}}
                <div id="accCardModalTools" class="acc-tools" style="display:none;">
                    <div id="accCardModalTabs" class="acc-tabs"></div>
                    <input type="search" id="accCardModalSearch" class="acc-search" placeholder="Search number, description, employee" aria-label="Search requests" autocomplete="off">
                </div>
                <div id="accCardModalBody" class="overflow-y-auto" style="flex:1 1 auto;min-height:9rem;"></div>
            </div>
        </div>
        <style>
            .acc-tools { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:.75rem; padding:.7rem 1.5rem; border-bottom:1px solid #f3f4f6; background:#fff; flex-shrink:0; }
            .acc-tabs { display:inline-flex; flex-wrap:wrap; gap:.25rem; padding:.2rem; background:#f3f4f6; border-radius:.6rem; }
            .acc-tabs button { display:inline-flex; align-items:center; gap:.35rem; padding:.3rem .7rem; border:0; border-radius:.45rem; background:transparent; font-size:12px; font-weight:600; color:#6b7280; cursor:pointer; }
            .acc-tabs button:hover { color:#111827; }
            .acc-tabs button.on { background:#fff; color:#111827; box-shadow:0 1px 2px rgba(17,24,39,.1); }
            .acc-tabs button .n { font-size:10px; font-weight:700; color:#9ca3af; }
            .acc-tabs button.on .n { color:#991b1b; }
            .acc-search { width:18rem; max-width:100%; padding:.45rem .75rem; border:1px solid #d1d5db; border-radius:.5rem; font-size:12px; color:#111827; background:#fff; }
            .acc-search:focus { outline:none; border-color:#f87171; box-shadow:0 0 0 2px #fee2e2; }
            .acc-tbl { width:100%; min-width:1040px; border-collapse:collapse; table-layout:fixed; font-size:12px; }
            .acc-tbl thead th { position:sticky; top:0; z-index:1; background:#f9fafb; padding:.6rem .6rem; text-align:left; font-size:10px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:#6b7280; border-bottom:1px solid #e5e7eb; white-space:nowrap; }
            .acc-tbl tbody td { padding:.85rem .6rem; vertical-align:top; border-bottom:1px solid #f3f4f6; color:#374151; overflow-wrap:anywhere; }
            .acc-tbl th:first-child, .acc-tbl td:first-child { padding-left:1.5rem; }
            .acc-tbl th:last-child, .acc-tbl td:last-child { padding-right:1.5rem; text-align:right; }
            .acc-tbl tbody tr { cursor:pointer; transition:background .12s; }
            .acc-tbl tbody tr:hover { background:#f9fafb; }
            .acc-tbl tbody tr:last-child td { border-bottom:0; }
            .acc-tbl .num { font-size:12px; font-weight:700; color:#991b1b; text-decoration:none; white-space:nowrap; }
            .acc-tbl .dim { color:#9ca3af; }
            .acc-tbl .desc { font-weight:600; color:#111827; font-size:12px; }
            .acc-tbl .sub { margin-top:2px; font-size:11px; line-height:1.4; color:#6b7280; }
            .acc-tbl .sub b { font-weight:600; color:#4b5563; }
            .acc-tbl .bad { color:#b91c1c; }
            .acc-tbl .who-row { font-weight:600; color:#111827; }
            .acc-tbl .trunc { overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
            /* Every cell starts with a line of the same height, so number, pill, name and button sit on one line. */
            .acc-tbl .l1 { display:flex; align-items:center; min-height:22px; line-height:1.35; }
            .acc-tbl .l1 > .trunc { min-width:0; }
            .acc-tbl .l1.end { justify-content:flex-end; }
            .acc-tbl .stop { display:flex; align-items:flex-start; gap:.55rem; }
            .acc-tbl .stop + .stop { margin-top:.5rem; padding-top:.5rem; border-top:1px dashed #e5e7eb; }
            .acc-tbl .kind { width:22px; height:22px; border-radius:.4rem; display:flex; align-items:center; justify-content:center; font-size:.65rem; flex-shrink:0; }
            .acc-tbl .route { margin-top:1px; font-size:11px; line-height:1.35; color:#4b5563; }
            .acc-tbl .route em { margin-left:.35rem; font-style:normal; color:#9ca3af; }
            .acc-tbl .open { display:inline-block; font-size:11px; font-weight:600; color:#374151; border:1px solid #e5e7eb; border-radius:.4rem; padding:.25rem .65rem; text-decoration:none; background:#fff; white-space:nowrap; }
            .acc-tbl .open:hover { background:#f3f4f6; }
            .acc-empty { padding:3.5rem 1.5rem; text-align:center; color:#9ca3af; font-size:13px; }
            .acc-empty i { display:block; margin-bottom:.6rem; font-size:1.6rem; color:#d1d5db; }
            .acc-empty strong { display:block; margin-bottom:.2rem; font-size:14px; color:#4b5563; }
        </style>
        <script>
        (function () {
            var tid = {{ (int) $ticket->ticket_id }};
            var rows = [];
            var canCreate = false;
            var view = { status: '', q: '' };
            var STATUS = {
                draft:     ['Draft',     '#f3f4f6', '#4b5563'],
                submitted: ['Submitted', '#fef3c7', '#92400e'],
                approved:  ['Approved',  '#dcfce7', '#166534'],
                rejected:  ['Rejected',  '#fee2e2', '#991b1b'],
                cancelled: ['Cancelled', '#e5e7eb', '#374151']
            };
            var EMAIL = { pending: ['Sending email', '#f3f4f6', '#4b5563'], sent: ['Email sent', '#dcfce7', '#166534'], failed: ['Email failed', '#fee2e2', '#991b1b'] };
            var KIND = { plane: ['fa-plane', '#e0f2fe', '#0369a1'], train: ['fa-train', '#fef3c7', '#b45309'], hotel: ['fa-bed', '#ede9fe', '#6d28d9'] };
            function esc(v) {
                return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
                    return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
                });
            }
            function chip(def) {
                return '<span style="display:inline-block;padding:1px 8px;border-radius:999px;font-size:10px;font-weight:600;white-space:nowrap;background:' + def[1] + ';color:' + def[2] + ';">' + esc(def[0]) + '</span>';
            }
            function pill(status) { return chip(STATUS[status] || [status, '#f3f4f6', '#4b5563']); }
            function day(ymd, withYear) {
                if (!ymd) return '-';
                return new Date(ymd + 'T00:00:00').toLocaleDateString('en-GB', withYear ? { day: '2-digit', month: 'short', year: 'numeric' } : { day: 'numeric', month: 'short' });
            }
            function stop(i) {
                var k = KIND[i.accommodation_type] || ['fa-circle', '#f3f4f6', '#4b5563'];
                var route = i.accommodation_type === 'hotel' ? '<b>' + esc(i.destination) + '</b>' : esc(i.leave_from || '-') + ' to <b>' + esc(i.destination) + '</b>';
                var when = i.start_date === i.finish_date ? day(i.start_date) : day(i.start_date) + ' to ' + day(i.finish_date);
                return '<div class="stop">'
                    + '<span class="kind" style="background:' + k[1] + ';color:' + k[2] + ';" title="' + esc(i.type_label) + '"><i class="fas ' + k[0] + '"></i></span>'
                    + '<div style="min-width:0;"><div class="l1 who-row">' + esc(i.employee_name) + '</div>'
                    + '<div class="route">' + route + ' &middot; ' + esc(when) + (i.nights ? '<em>' + i.nights + ' night' + (i.nights === 1 ? '' : 's') + '</em>' : '') + '</div>'
                    + (i.notes ? '<div class="route" style="font-style:italic;color:#6b7280;">' + esc(i.notes) + '</div>' : '')
                    + '</div></div>';
            }
            function requestRow(r) {
                var decided = { approved: 'Approved', rejected: 'Rejected', cancelled: 'Cancelled' }[r.status];
                var to = (r.to_emails || []).join(', '), cc = (r.cc_emails || []).join(', ');
                var email = r.status === 'draft' ? '<span class="dim">-</span>' : chip(EMAIL[r.email_status] || [r.email_status, '#f3f4f6', '#4b5563']);
                var reason = (r.status === 'rejected' || r.status === 'cancelled') && r.rejection_reason ? r.rejection_reason : '';
                var emailProblem = r.status === 'submitted' && r.email_status === 'failed' && r.email_error ? r.email_error : '';
                return '<tr onclick="location.href=\'/accommodation/' + r.id + '\'">'
                    + '<td><div class="l1"><a class="num" href="/accommodation/' + r.id + '" onclick="event.stopPropagation()">' + esc(r.request_number) + '</a></div></td>'
                    + '<td><div class="l1">' + pill(r.status) + '</div></td>'
                    + '<td><div class="l1 desc">' + esc(r.description) + '</div>'
                    + (to || cc ? '<div class="sub">' + (to ? '<b>To</b> ' + esc(to) : '') + (to && cc ? '<br>' : '') + (cc ? '<b>CC</b> ' + esc(cc) : '') + '</div>' : '')
                    + (r.notes ? '<div class="sub"><b>Notes</b> ' + esc(r.notes) + '</div>' : '') + '</td>'
                    + '<td>' + (r.items || []).map(stop).join('') + '</td>'
                    + '<td><div class="l1 trunc" title="' + esc(r.requester_name) + '">' + esc(r.requester_name) + '</div></td>'
                    + '<td style="white-space:nowrap;"><div class="l1">' + esc(day(r.created_date, true)) + '</div></td>'
                    + '<td>' + (decided && r.decided_by_name
                        ? '<div class="l1 who-row trunc" title="' + esc(r.decided_by_name) + '">' + esc(r.decided_by_name) + '</div><div class="sub">' + decided + (r.decided_at ? ', ' + esc(r.decided_at) : '') + '</div>'
                        : '<div class="l1"><span class="dim">-</span></div>')
                    + (reason ? '<div class="sub bad"><b class="bad">Reason</b> ' + esc(reason) + '</div>' : '')
                    + (r.status === 'approved' && r.approval_note ? '<div class="sub"><b>Note</b> ' + esc(r.approval_note) + '</div>' : '') + '</td>'
                    + '<td><div class="l1">' + email + '</div>' + (emailProblem ? '<div class="sub bad">' + esc(emailProblem) + '</div>' : '') + '</td>'
                    + '<td><div class="l1 end"><a class="open" href="/accommodation/' + r.id + '" onclick="event.stopPropagation()">Open</a></div></td>'
                    + '</tr>';
            }
            function matches(r) {
                if (view.status && r.status !== view.status) return false;
                if (!view.q) return true;
                var hay = [r.request_number, r.description, r.requester_name, r.notes, r.decided_by_name]
                    .concat((r.items || []).map(function (i) { return [i.employee_name, i.destination, i.leave_from].join(' '); })).join(' ').toLowerCase();
                return hay.indexOf(view.q) !== -1;
            }
            function render() {
                var body = document.getElementById('accCardModalBody');
                var tools = document.getElementById('accCardModalTools');
                document.getElementById('accCardModalCount').textContent = rows.length ? '(' + rows.length + ')' : '';
                if (!rows.length) {
                    tools.style.display = 'none';
                    body.innerHTML = '<div class="acc-empty"><i class="fas fa-hotel"></i><strong>No request for this ticket yet</strong>'
                        + (canCreate ? 'Choose New Request to make the first one.' : 'Requests made for this ticket will be listed here.') + '</div>';
                    return;
                }
                // Search and tabs only when the list is long enough to need them.
                tools.style.display = rows.length >= 4 ? '' : 'none';
                var counts = { '': rows.length };
                rows.forEach(function (r) { counts[r.status] = (counts[r.status] || 0) + 1; });
                document.getElementById('accCardModalTabs').innerHTML = [['', 'All']].concat(Object.keys(STATUS).map(function (k) { return [k, STATUS[k][0]]; }))
                    .filter(function (x) { return x[0] === '' || counts[x[0]]; })
                    .map(function (x) { return '<button type="button" data-status="' + x[0] + '" class="' + (view.status === x[0] ? 'on' : '') + '">' + esc(x[1]) + ' <span class="n">' + (counts[x[0]] || 0) + '</span></button>'; }).join('');
                var shown = rows.filter(matches);
                body.innerHTML = shown.length
                    ? '<table class="acc-tbl"><colgroup><col style="width:11%"><col style="width:8%"><col style="width:18%"><col style="width:19%"><col style="width:9%"><col style="width:8%"><col style="width:14%"><col style="width:7%"><col style="width:6%"></colgroup>'
                      + '<thead><tr><th>Request No</th><th>Status</th><th>Description</th><th>Employees</th><th>Requestor</th><th>Date</th><th>Decision</th><th>Email</th><th></th></tr></thead><tbody>'
                      + shown.map(requestRow).join('') + '</tbody></table>'
                    : '<div class="acc-empty"><i class="fas fa-magnifying-glass"></i><strong>Nothing matches</strong>Try another word or choose All.</div>';
            }
            function openModal() {
                var modal = document.getElementById('accCardModal');
                if (modal.parentElement !== document.body) document.body.appendChild(modal); // out of the sidebar, so nothing clips or stacks over it
                view = { status: '', q: '' };
                document.getElementById('accCardModalSearch').value = '';
                document.getElementById('accCardModalNew').style.display = canCreate ? '' : 'none';
                render();
                modal.classList.remove('hidden');
                document.getElementById('accCardModalBody').scrollTop = 0;
            }
            function closeModal() { document.getElementById('accCardModal').classList.add('hidden'); }

            document.addEventListener('DOMContentLoaded', function () {
                document.getElementById('accCardBtn').onclick = openModal;
                document.getElementById('accCardModalClose').onclick = closeModal;
                document.getElementById('accCardModal').addEventListener('click', function (e) { if (e.target === this) closeModal(); });
                document.getElementById('accCardModalTabs').addEventListener('click', function (e) {
                    var b = e.target.closest('button');
                    if (b) { view.status = b.getAttribute('data-status'); render(); }
                });
                document.getElementById('accCardModalSearch').addEventListener('input', function () { view.q = this.value.trim().toLowerCase(); render(); });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeModal(); });
                fetch('/api/accommodation-requests/by-ticket/' + tid, { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
                    .then(function (res) { return res.ok ? res.json() : null; })
                    .then(function (json) {
                        if (!json || !json.success) return;
                        rows = json.data || [];
                        canCreate = !!(json.meta && json.meta.can_create);
                        if (rows.length) {
                            var count = document.getElementById('accCardCount');
                            count.textContent = rows.length;
                            count.classList.remove('hidden');
                        }
                        document.getElementById('accCard').style.display = '';
                    })
                    .catch(function () { /* the card just stays hidden */ });
            });
        })();
        </script>

        {{-- â"€â"€ Properties Panel â"€â"€ --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex-shrink-0">
            <div class="flex items-center justify-between px-4 py-3 cursor-pointer select-none"
                 onclick="toggleSidebarPanel('propertiesPanel', 'propertiesChevron')">
                <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wide">Properties</h4>
                <div class="flex items-center gap-2">
                    @if($can('ui.ticket.edit-fields'))
                    <button onclick="event.stopPropagation(); saveAllProperties()"
                            class="inline-flex items-center px-2.5 py-1 primary-gradient text-white text-[10px] font-semibold rounded-md hover:opacity-90 transition-all duration-200">
                        Save All
                    </button>
                    @endif
                    <i id="propertiesChevron" class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200"></i>
                </div>
            </div>
            @php
                $canEditProps  = $can('ui.ticket.edit-fields');
                // Permission terpisah khusus Additional Info (Contact/Phone/Module/Client),
                // dikonfigurasi per-role via Manajemen → Roles/Permissions.
                $canEditAdditionalInfo = $can('ui.ticket.edit-additional-info');
                $ddBtnCls      = 'custom-dd-btn w-full flex items-center justify-between gap-1 px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs bg-white hover:border-gray-400 transition-all';
                $roValCls      = 'text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200 w-full block truncate';
                $statusLabels  = ['open'=>'Open','inprocess'=>'Inprocess','waiting_on_customer'=>'Waiting on Customer','waiting_on_3rd_party'=>'Waiting on 3rd Party','waiting_to_confirmation'=>'Waiting to Confirmation','hold'=>'Hold','cancelled'=>'Cancelled','closed'=>'Closed'];
            @endphp
            <div id="propertiesPanel" class="px-4 pb-4 pt-3 space-y-3 border-t border-gray-100">
                {{-- Status --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Status</label>
                    @if($canEditProps)
                    <div class="custom-dd relative w-full">
                        <button type="button" class="{{ $ddBtnCls }}">
                            <span class="custom-dd-label text-gray-700">{{ $statusLabels[$ticket->status] ?? ucfirst($ticket->status) }}</span>
                            <svg class="custom-dd-arrow w-3 h-3 text-gray-400 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" id="detailStatus" value="{{ $ticket->status }}">
                        <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:220px;min-width:190px;">
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="open">Open</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="inprocess">Inprocess</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="waiting_on_customer">Waiting on Customer</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="waiting_on_3rd_party">Waiting on 3rd Party</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="waiting_to_confirmation">Waiting to Confirmation</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="hold">Hold</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="cancelled">Cancelled</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="closed">Closed</button>
                        </div>
                    </div>
                    @else
                    <input type="hidden" id="detailStatus" value="{{ $ticket->status }}">
                    <span class="{{ $roValCls }}">{{ $statusLabels[$ticket->status] ?? ucfirst($ticket->status) }}</span>
                    @endif
                </div>
                {{-- Priority --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Priority</label>
                    @if($canEditProps)
                    <div class="custom-dd relative w-full">
                        <button type="button" class="{{ $ddBtnCls }}">
                            <span class="custom-dd-label text-gray-700">{{ $ticket->ticket_priority ?? '-' }}</span>
                            <svg class="custom-dd-arrow w-3 h-3 text-gray-400 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" id="detailPriority" value="{{ $ticket->ticket_priority }}">
                        <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:200px;min-width:130px;">
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Very High">Very High</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="High">High</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Medium">Medium</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Low">Low</button>
                        </div>
                    </div>
                    @else
                    <input type="hidden" id="detailPriority" value="{{ $ticket->ticket_priority }}">
                    <span class="{{ $roValCls }}">{{ $ticket->ticket_priority ?? '-' }}</span>
                    @endif
                </div>
                {{-- Scale --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Scale</label>
                    @if($canEditProps)
                    <div class="custom-dd relative w-full">
                        <button type="button" class="{{ $ddBtnCls }}">
                            <span class="custom-dd-label text-gray-700">{{ $ticket->scale ?? 'Simple' }}</span>
                            <svg class="custom-dd-arrow w-3 h-3 text-gray-400 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" id="detailScale" value="{{ $ticket->scale ?? 'Simple' }}">
                        <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:200px;min-width:120px;">
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Simple">Simple</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Medium">Medium</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Complex">Complex</button>
                        </div>
                    </div>
                    @else
                    <input type="hidden" id="detailScale" value="{{ $ticket->scale ?? 'Simple' }}">
                    <span class="{{ $roValCls }}">{{ $ticket->scale ?? 'Simple' }}</span>
                    @endif
                </div>
                {{-- Ticket Type --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Ticket Type</label>
                    @if($canEditProps)
                    <div class="custom-dd relative w-full">
                        <button type="button" class="{{ $ddBtnCls }}">
                            <span class="custom-dd-label text-gray-700">{{ $ticket->ticket_type ?? 'Incident' }}</span>
                            <svg class="custom-dd-arrow w-3 h-3 text-gray-400 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" id="detailType" value="{{ $ticket->ticket_type ?? 'Incident' }}">
                        <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:200px;min-width:150px;">
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Incident">Incident</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Change Request">Change Request</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Service Request">Service Request</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="EWA">EWA</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="RISE">RISE</button>
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Consult">Consult</button>
                            {{-- Internal: tiket ini TIDAK ditampilkan ke customer di Jarvies --}}
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="Internal">Internal</button>
                        </div>
                    </div>
                    @else
                    <input type="hidden" id="detailType" value="{{ $ticket->ticket_type ?? 'Incident' }}">
                    <span class="{{ $roValCls }}">{{ $ticket->ticket_type ?? 'Incident' }}</span>
                    @endif
                </div>
                {{-- Ticket Lead --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Ticket Lead</label>
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">
                        @if($ticket->ticketLead && $ticket->ticketLead->basicData)
                            {{ trim($ticket->ticketLead->basicData->first_name . ' ' . ($ticket->ticketLead->basicData->last_name ?? '')) }}
                        @else
                            <span class="text-gray-400 italic">- Unassigned -</span>
                        @endif
                    </p>
                </div>
                {{-- PIC (In Charge) --}}
                @php
                    $canEditPic = $can('ticket.assign-pic')
                        || $ticket->ticket_lead_id == $user->id
                        || $ticket->members->contains('employee_id', $user->id)
                        || ($canManageTicketTeam ?? false); // Ticket Lead tiket ini / Module Lead
                    $picOptions = [];
                    if ($ticket->ticketLead && $ticket->ticketLead->basicData) {
                        $leadName = trim(($ticket->ticketLead->basicData->first_name ?? '') . ' ' . ($ticket->ticketLead->basicData->last_name ?? ''));
                        $picOptions[] = ['name' => $leadName, 'label' => $leadName . ' (Ticket Lead)'];
                    }
                    foreach ($ticket->allMembers as $m) {
                        if ($m->pivot->is_active && $m->basicData && $m->employee_id != $ticket->ticket_lead_id) {
                            $mName = trim(($m->basicData->first_name ?? '') . ' ' . ($m->basicData->last_name ?? ''));
                            $picOptions[] = ['name' => $mName, 'label' => $mName];
                        }
                    }
                @endphp
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">PIC (In Charge)</label>
                    @if($canEditPic && count($picOptions) > 0)
                    <div class="custom-dd relative w-full" data-onchange="onPicDropdownChange">
                        <button type="button" class="custom-dd-btn w-full flex items-center justify-between gap-1 px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs bg-white hover:border-gray-400 transition-all">
                            <span class="custom-dd-label text-gray-700 truncate">{{ $ticket->pic ?? 'Helpdesk' }}</span>
                            <svg class="custom-dd-arrow w-3 h-3 text-gray-400 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" id="picSelectHidden" value="{{ $ticket->pic ?? '' }}">
                        <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:200px;">
                            @foreach($picOptions as $opt)
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50 {{ $ticket->pic === $opt['name'] ? 'bg-gray-50 font-medium text-gray-900' : '' }}" data-value="{{ $opt['name'] }}">{{ $opt['label'] }}</button>
                            @endforeach
                        </div>
                    </div>
                    @else
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">{{ $ticket->pic ?? 'Helpdesk' }}</p>
                    @endif
                </div>
                {{-- Team Members --}}
                @php
                    $canManageMembers = ($can('ui.ticket.manage-members') && (
                            !$user->hasRole(\App\Enums\RoleId::DELIVERY_SUPPORT_USER->value) // non-DS-User roles: always OK
                            || $ticket->ticket_lead_id == $user->id                          // DS User: only if they are the lead
                        ))
                        || $canManageTicketTeam; // Ticket Lead tiket ini / Module Lead (data-driven)
                    $allMemberIds = $ticket->allMembers->pluck('employee_id')->toArray();
                @endphp
                <div class="pt-3 border-t border-gray-200">
                    <label class="text-xs font-semibold text-gray-500 mb-2 block">Team Members</label>
                    @php
                        // Ticket lead sudah ditampilkan terpisah sebagai PIC - jangan tampilkan
                        // lagi row ticket_member miliknya (aktif/nonaktif) di sini, karena tombol
                        // aktifkan-kembali untuk row itu selalu gagal (PIC tidak boleh jadi member).
                        $visibleMembers = $ticket->allMembers->where('employee_id', '!=', $ticket->ticket_lead_id);
                    @endphp
                    <div id="membersList" class="space-y-1 mb-2">
                        @forelse($visibleMembers as $member)
                            @php
                                $mName    = trim(($member->basicData->first_name ?? '') . ' ' . ($member->basicData->last_name ?? ''));
                                $mActive  = (bool) $member->pivot->is_active;
                            @endphp
                            <div class="member-chip flex items-center justify-between gap-1 px-2.5 py-1.5 rounded-lg {{ $mActive ? 'bg-blue-50' : 'bg-gray-100' }}"
                                 data-id="{{ $member->employee_id }}" data-active="{{ $mActive ? '1' : '0' }}">
                                <span class="text-xs font-medium truncate {{ $mActive ? 'text-blue-700' : 'text-gray-400 line-through' }}">{{ $mName }}</span>
                                @if($canManageMembers)
                                <button type="button"
                                        onclick="toggleMemberBtn({{ $member->employee_id }}, {{ $mActive ? 'true' : 'false' }})"
                                        class="flex-shrink-0 ml-1 transition-colors {{ $mActive ? 'text-blue-300 hover:text-red-500' : 'text-gray-400 hover:text-green-500' }}"
                                        title="{{ $mActive ? 'Nonaktifkan member' : 'Aktifkan kembali member' }}">
                                    <i class="fas {{ $mActive ? 'fa-eye-slash' : 'fa-eye' }} text-[9px]"></i>
                                </button>
                                @endif
                            </div>
                        @empty
                            <p class="text-xs text-gray-400 italic" id="noMembersText">No members assigned.</p>
                        @endforelse
                    </div>
                    @if($canManageMembers)
                    <div class="flex gap-1.5">
                        <div id="addMemberDd" class="custom-dd relative flex-1 min-w-0" data-fixed="true" data-searchable="true">
                            <button type="button" class="custom-dd-btn w-full flex items-center justify-between px-2.5 py-1.5 border border-gray-300 rounded-lg text-xs bg-white primary-focus text-left">
                                <span class="custom-dd-label text-gray-500 truncate">-- Add member --</span>
                                <svg class="custom-dd-arrow w-3 h-3 text-gray-400 transition-transform duration-200 flex-shrink-0 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                            </button>
                            <input type="hidden" id="addMemberSelect" value="">
                            <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5 overflow-y-auto" style="max-height:320px;">
                                <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50 transition-colors" data-value="">-- Add member --</button>
                                @foreach($employees as $emp)
                                    @php $empInAll = in_array($emp['employee_id'], $allMemberIds); @endphp
                                    @if(!$empInAll && $emp['employee_id'] != $ticket->ticket_lead_id)
                                        <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50 transition-colors" data-value="{{ $emp['employee_id'] }}">{{ $emp['name'] }}</button>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                        <button type="button" id="addMemberBtnEl" onclick="addMemberBtn()"
                                class="px-2.5 py-1.5 bg-blue-600 text-white text-xs rounded-lg hover:bg-blue-700 transition-all flex-shrink-0"
                                title="Add member">
                            <i class="fas fa-user-plus text-[10px]"></i>
                        </button>
                    </div>
                    @endif
                </div>
                {{-- Customer --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Customer</label>
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">{{ $ticket->customer?->basicData?->name_1 ?? 'N/A' }}</p>
                </div>
                @php
                    // End Customer: wajib untuk customer yang punya anak (mis. Sinergi).
                    // Bisa diisi/diubah oleh pemegang izin "Edit End Customer".
                    $endCustomerOptions = $ticket->customer_id
                        ? \App\Models\Customer::with('basicData')->where('parent_customer_id', $ticket->customer_id)->orderBy('customer_id')->get()
                        : collect();
                    $canEditEndCustomer = $endCustomerOptions->isNotEmpty() && $can('ticket.edit-end-customer');
                @endphp
                @if($canEditEndCustomer)
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">For End Customer</label>
                    <div class="custom-dd relative w-full" data-onchange="saveEndCustomer" data-searchable="true" data-search-placeholder="Search end customer...">
                        <button type="button" class="{{ $ddBtnCls }} {{ $ticket->end_customer_id ? '' : 'border-amber-400 bg-amber-50' }}" id="endCustomerDdBtn">
                            <span class="custom-dd-label {{ $ticket->end_customer_id ? 'text-gray-700' : 'text-amber-700' }}">{{ $ticket->end_customer_id ? ($ticket->endCustomer?->basicData?->name_1 ?? 'N/A') : 'Not set, choose end customer' }}</span>
                            <svg class="custom-dd-arrow w-3 h-3 text-gray-400 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" id="detailEndCustomer" value="{{ $ticket->end_customer_id }}" data-saved="{{ $ticket->end_customer_id }}">
                        <div class="custom-dd-panel hidden absolute top-full left-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:240px;min-width:220px;">
                            @foreach($endCustomerOptions as $ec)
                            <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50" data-value="{{ $ec->customer_id }}">{{ $ec->basicData?->name_1 ?? $ec->customer_code }} ({{ $ec->customer_code }})</button>
                            @endforeach
                        </div>
                    </div>
                    @unless($ticket->end_customer_id)
                    <p class="mt-1 text-[11px] text-amber-700">This customer has end customers. Choose which one this ticket is for.</p>
                    @endunless
                </div>
                @elseif($ticket->end_customer_id)
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">For End Customer</label>
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-blue-50 rounded-lg border border-blue-200">
                        &#8627; {{ $ticket->endCustomer?->basicData?->name_1 ?? 'N/A' }}
                    </p>
                </div>
                @elseif($endCustomerOptions->isNotEmpty())
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">For End Customer</label>
                    <p class="text-xs text-amber-700 px-2.5 py-1.5 bg-amber-50 rounded-lg border border-amber-200">Not set</p>
                </div>
                @endif
                {{-- Man Days (from approved customer mandays proposal) --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Man Days</label>
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">
                        {{ $approvedMandays !== null ? \App\Support\Md::format($approvedMandays) : '-' }}
                    </p>
                </div>
                {{-- Start Date --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Start Date</label>
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">{{ $ticket->start_date ? \Carbon\Carbon::parse($ticket->start_date)->format('M d, Y') : 'Not started' }}</p>
                </div>
                {{-- Due Date --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Due Date</label>
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">{{ $ticket->end_date ? \Carbon\Carbon::parse($ticket->end_date)->format('M d, Y') : 'No due date' }}</p>
                </div>
                {{-- Delivery Support --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Delivery Support</label>
                    @if(isset($deliverySupport) && $deliverySupport)
                        <a href="/delivery/support/{{ $deliverySupport->id }}"
                           class="flex items-center gap-1.5 px-2.5 py-1.5 bg-blue-50 border border-blue-200 rounded-lg text-xs font-medium text-blue-700 hover:bg-blue-100 transition-colors">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-3.5 h-3.5 flex-shrink-0">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z" />
                            </svg>
                            <span class="truncate">{{ $deliverySupport->name }}</span>
                            @if($deliverySupport->type)
                                <span class="flex-shrink-0 px-1.5 py-0.5 bg-blue-200 text-blue-800 rounded text-[10px] font-bold">{{ $deliverySupport->type }}</span>
                            @endif
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-3 h-3 flex-shrink-0 ml-auto opacity-50">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" />
                            </svg>
                        </a>
                    @else
                        <p id="propertiesDsBadge" class="text-xs text-gray-400 italic px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">Not assigned</p>
                    @endif
                </div>
                {{-- Created --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Created</label>
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200">{{ $ticket->created_at->format('d M Y H:i') }} WIB</p>
                </div>
                {{-- Penanda tiket internal: type "Internal" tidak tampil di Jarvies --}}
                @if($ticket->isInternal())
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Visibility</label>
                    <p class="text-xs text-amber-800 px-2.5 py-1.5 bg-amber-50 rounded-lg border border-amber-200 flex items-start gap-1.5">
                        <i class="fas fa-user-slash text-xs mt-0.5"></i>
                        <span>Tiket internal - tidak ditampilkan ke customer di Jarvies.</span>
                    </p>
                </div>
                @endif
                {{-- Hide / Unhide Ticket --}}
                @if($can('ticket.hide'))
                <div class="pt-3 border-t border-gray-200">
                    @if($ticket->is_hidden)
                    <button onclick="unhideTicket()" id="btnUnhideTicket"
                        class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-green-600 text-white text-xs font-semibold rounded-lg hover:bg-green-700 transition-all duration-200">
                        <i class="fas fa-eye text-xs"></i> Tampilkan Kembali
                    </button>
                    @else
                    <button onclick="hideTicket()" id="btnHideTicket"
                        class="w-full inline-flex items-center justify-center gap-1.5 px-3 py-2 bg-orange-500 text-white text-xs font-semibold rounded-lg hover:bg-orange-600 transition-all duration-200">
                        <i class="fas fa-eye-slash text-xs"></i> Sembunyikan Tiket
                    </button>
                    @endif
                </div>
                @endif
                {{-- Admin only: Delete Ticket --}}
                @if($can('ticket.delete'))
                <div class="pt-3 border-t border-gray-200">
                    <button onclick="deleteTicket()" class="w-full inline-flex items-center justify-center px-3 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                        Delete Ticket
                    </button>
                </div>
                @endif
            </div>
        </div>

        {{-- ── Additional Info Panel ── --}}
        <div class="bg-white rounded-xl border border-gray-200 shadow-sm flex-shrink-0">
            <div class="flex items-center justify-between px-4 py-3 cursor-pointer select-none"
                 onclick="toggleSidebarPanel('additionalInfoPanel', 'additionalInfoChevron')">
                <h4 class="text-xs font-bold text-gray-900 uppercase tracking-wide">Additional Info</h4>
                <div class="flex items-center gap-2">
                    @if($canEditAdditionalInfo)
                    <button id="additionalInfoSaveBtn" onclick="event.stopPropagation(); saveAdditionalInfo()"
                            class="inline-flex items-center px-2.5 py-1 primary-gradient text-white text-[10px] font-semibold rounded-md hover:opacity-90 transition-all duration-200">
                        Save
                    </button>
                    @endif
                    <i id="additionalInfoChevron" class="fas fa-chevron-down text-gray-400 text-xs transition-transform duration-200"></i>
                </div>
            </div>
            <div id="additionalInfoPanel" class="px-4 pb-4 pt-3 space-y-3 border-t border-gray-100 min-w-0 overflow-hidden">
                {{-- Contact Name --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Contact Name</label>
                    @if($canEditAdditionalInfo)
                    <input id="additionalInfoName" type="text" value="{{ $ticket->name ?: $ticket->submitted_by_name }}"
                           placeholder="Enter contact name..."
                           class="w-full text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200 focus:outline-none focus:ring-1 focus:ring-blue-400 focus:border-blue-400">
                    @else
                    <span class="{{ $roValCls }}" title="{{ strip_tags($ticket->name ?: ($ticket->submitted_by_name ?? '-')) }}">{{ $ticket->name ?: ($ticket->submitted_by_name ?? '-') }}</span>
                    @endif
                </div>
                {{-- Phone Number --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Phone Number</label>
                    @if($canEditAdditionalInfo)
                    <input id="additionalInfoNoHp" type="text" value="{{ $ticket->no_hp }}"
                           placeholder="Enter phone number..."
                           class="w-full text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200 focus:outline-none focus:ring-1 focus:ring-blue-400 focus:border-blue-400">
                    @else
                    <span class="{{ $roValCls }}" title="{{ strip_tags($ticket->no_hp ?? '-') }}">{{ $ticket->no_hp ?? '-' }}</span>
                    @endif
                </div>
                @if($ticket->submitted_by_email)
                {{-- Contact Email (always read-only) --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Contact Email</label>
                    <p class="text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200 truncate" title="{{ $ticket->submitted_by_email }}">{{ $ticket->submitted_by_email }}</p>
                </div>
                @endif
                {{-- Module - tiket boleh menyentuh lebih dari satu (Ticket::modules());
                     module_id (scalar) tetap ada sebagai "modul utama", otomatis mengikuti
                     modul pertama di sini (lihat Ticket::syncModules()). --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Module</label>
                    @if($canEditAdditionalInfo)
                    <div class="custom-dd relative" data-fixed="true" data-multi="true" data-placeholder="Select module(s)">
                        <button type="button" class="custom-dd-btn w-full flex items-center justify-between px-2.5 py-1.5 bg-gray-50 border border-gray-200 rounded-lg text-xs hover:border-gray-300 transition-all text-left">
                            <span class="custom-dd-label text-gray-500 truncate min-w-0">Select module(s)</span>
                            <svg class="custom-dd-arrow w-3.5 h-3.5 text-gray-400 transition-transform duration-200 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                        </button>
                        <input type="hidden" name="module_ids" id="additionalInfoModuleIds" value="{{ $ticket->modules->pluck('id')->implode(',') }}">
                        <div class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1.5 bg-white rounded-xl shadow-2xl border border-gray-100 z-50 py-1.5 overflow-y-auto" style="max-height:320px;">
                            @foreach ($modules as $moduleOption)
                            <button type="button" class="custom-dd-item w-full flex items-center justify-between gap-2 px-4 py-2.5 text-sm text-gray-600 hover:bg-gray-50 transition-colors" data-value="{{ $moduleOption['id'] }}">
                                <span class="custom-dd-item-text">{{ $moduleOption['name'] }}</span>
                                <svg class="custom-dd-check w-4 h-4 text-red-500 opacity-0 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            </button>
                            @endforeach
                        </div>
                    </div>
                    @if($ticket->module)
                    <p class="text-[11px] text-gray-400 mt-1">Nilai lama (patokan): {{ $ticket->module }}</p>
                    @endif
                    @else
                    <span class="{{ $roValCls }}" title="{{ strip_tags($ticket->modules->pluck('name')->implode(', ') ?: '-') }}">{{ $ticket->modules->pluck('name')->implode(', ') ?: '-' }}</span>
                    @endif
                </div>
                {{-- Client --}}
                <div>
                    <label class="text-xs font-semibold text-gray-500 mb-1 block">Client</label>
                    @if($canEditAdditionalInfo)
                    <input id="additionalInfoClient" type="text" value="{{ $ticket->client }}"
                           placeholder="Enter client name..."
                           class="w-full text-xs text-gray-700 px-2.5 py-1.5 bg-gray-50 rounded-lg border border-gray-200 focus:outline-none focus:ring-1 focus:ring-blue-400 focus:border-blue-400">
                    @else
                    <span class="{{ $roValCls }}" title="{{ strip_tags($ticket->client ?? '-') }}">{{ $ticket->client ?? '-' }}</span>
                    @endif
                </div>
            </div>
        </div>

    </div>
</div>

{{-- ══════════════════ AI SUMMARIZE ══════════════════ --}}
@if($canAiSummarize)
<script src="https://cdn.jsdelivr.net/npm/marked@12/marked.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/dompurify@3/dist/purify.min.js"></script>

<style>
    /* Preflight Tailwind mematikan marker list dan ukuran heading. Markdown
       hasil AI butuh keduanya kembali - dibatasi ke dalam .ai-sum-body saja
       supaya tidak bocor ke halaman detail tiket. Sengaja tanpa warna: pewarnaan
       tetap lewat utility Tailwind di elemen induk, jadi dark mode global ikut. */
    .ai-sum-body ul { list-style: disc; padding-left: 1.15rem; margin: .25rem 0; }
    .ai-sum-body ol { list-style: decimal; padding-left: 1.35rem; margin: .25rem 0; }
    .ai-sum-body li { margin: .2rem 0; }
    .ai-sum-body p { margin: .35rem 0; }
    .ai-sum-body p:first-child { margin-top: 0; }
    .ai-sum-body strong { font-weight: 600; }
    .ai-sum-body code { font-family: ui-monospace, monospace; font-size: .85em; }
    /* Tautan rujukan dokumentasi luar; preflight Tailwind menanggalkan garis
       bawahnya, jadi dikembalikan di sini supaya terbaca sebagai tautan. */
    .ai-sum-body a { text-decoration: underline; text-underline-offset: 2px; word-break: break-word; }
</style>

<div id="ticketSummaryModal" class="hidden fixed inset-0 z-[10000] bg-black/50 flex items-center justify-center p-4">
    {{-- Lebar 5xl: isinya kini langkah teknis bernomor berikut TCODE, nama tabel,
         dan URL rujukan - kolom sempit membuat satu langkah pecah jadi 6-7 baris. --}}
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-5xl max-h-[90vh] flex flex-col">
        {{-- Header --}}
        <div class="flex items-start justify-between gap-3 px-5 py-4 border-b border-gray-100">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="shrink-0 w-8 h-8 rounded-lg bg-indigo-50 text-indigo-600 flex items-center justify-center">
                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 20 20" aria-hidden="true">
                        <path d="M10 1.5l1.6 4.2 4.4 1.3-4.4 1.3L10 12.5 8.4 8.3 4 7l4.4-1.3L10 1.5zM15.5 12l.9 2.3 2.6.7-2.6.7-.9 2.3-.9-2.3-2.6-.7 2.6-.7.9-2.3zM4.5 11l.7 1.8 2 .5-2 .5-.7 1.8-.7-1.8-2-.5 2-.5.7-1.8z" />
                    </svg>
                </span>
                <div class="min-w-0">
                    <h3 class="text-sm font-bold text-gray-800">AI Summarize</h3>
                    <p id="ticketSummaryTicketNo" class="text-xs text-gray-500 truncate">-</p>
                </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <span id="ticketSummaryStatus" class="text-[11px] text-gray-400"></span>
                {{-- Copy: ringkasan hanya hidup di modal ini, dan sengaja dibuat
                     ulang setiap kali isi tiket berubah (lihat AiTicketSummaryController).
                     Tanpa tombol ini satu-satunya cara membawa hasilnya ke chat,
                     email, atau work log adalah blok-seret manual melintasi tiga
                     kartu - yang justru kehilangan penanda markdown-nya. Yang
                     disalin adalah markdown MENTAH, bukan HTML yang terlihat. --}}
                <button type="button" id="ticketSummaryCopy" onclick="copyTicketSummary()" disabled
                        class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 px-2.5 py-1 text-[11px] font-semibold text-gray-600 transition-colors hover:bg-gray-50 hover:text-gray-800 disabled:cursor-not-allowed disabled:opacity-40">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                              d="M8 5H6a2 2 0 00-2 2v12a2 2 0 002 2h8a2 2 0 002-2v-2M8 5a2 2 0 002 2h2a2 2 0 002-2M8 5a2 2 0 012-2h2a2 2 0 012 2m0 0h2a2 2 0 012 2v3m2 4H10m0 0l3-3m-3 3l3 3" />
                    </svg>
                    <span id="ticketSummaryCopyLabel">Copy</span>
                </button>
                <button type="button" onclick="closeTicketSummary()" class="p-1.5 rounded-lg text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
        </div>

        {{-- Body: tiga kartu tetap, diisi sambil teksnya mengalir --}}
        <div class="overflow-y-auto px-5 py-4 space-y-3">
            <div id="ticketSummaryError" class="hidden rounded-xl bg-red-50 border border-red-100 px-4 py-3 text-sm text-red-700"></div>
            {{-- Peringatan, bukan kegagalan: ringkasan yang mentok di plafon token
                 tetap ditampilkan (sebagian besar isinya masih berguna) tapi tidak
                 disimpan, jadi warnanya amber dan terpisah dari kotak error merah. --}}
            <div id="ticketSummaryNotice" class="hidden rounded-xl bg-amber-50 border border-amber-100 px-4 py-3 text-sm text-amber-800"></div>

            @foreach ([
                ['key' => 'issue',      'label' => 'Issue',            'tone' => 'amber'],
                ['key' => 'resolution', 'label' => 'Resolution Steps', 'tone' => 'blue'],
                ['key' => 'conclusion', 'label' => 'Conclusion',       'tone' => 'emerald'],
            ] as $sec)
            <div class="rounded-xl border border-gray-100 bg-gray-50 overflow-hidden">
                <div class="px-4 py-2 border-b border-gray-100 bg-{{ $sec['tone'] }}-50">
                    <span class="text-[11px] font-bold uppercase tracking-widest text-{{ $sec['tone'] }}-700">{{ $sec['label'] }}</span>
                </div>
                <div id="ticketSummary-{{ $sec['key'] }}" class="ai-sum-body px-4 py-3 text-sm text-gray-700 leading-relaxed">
                    <span class="text-gray-300 italic">Waiting…</span>
                </div>
                @if ('resolution' === $sec['key'])
                {{-- Rujukan dokumentasi luar yang benar-benar dibuka model saat
                     menyusun langkah penyelesaian. Diisi dari event 'sources'. --}}
                <div id="ticketSummarySources" class="hidden px-4 pb-3 pt-0 border-t border-gray-100">
                    <div class="text-[10px] font-bold uppercase tracking-widest text-gray-400 mt-2.5 mb-1.5">Documentation sources</div>
                    <ul id="ticketSummarySourcesList" class="space-y-1"></ul>
                </div>
                @endif
            </div>
            @endforeach
        </div>
    </div>
</div>

<script>
(function () {
    // Judul heading di bawah adalah KONTRAK dengan system prompt di
    // App\Services\Ai\AiTicketSummaryService::systemPrompt(). Kalau di sana
    // berubah, ubah juga di sini - kalau tidak, teksnya mengalir masuk ke kartu
    // yang salah (atau tidak masuk sama sekali).
    const TICKET_SUMMARY_SECTIONS = {
        'issue': 'issue',
        'resolution steps': 'resolution',
        'conclusion': 'conclusion',

        // Alias heading Indonesia dari ringkasan versi lama. Prompt sudah lama
        // berbahasa Inggris, tapi ringkasan yang terlanjur tersimpan di cache
        // (atau sedang ditampilkan dari tab yang belum di-reload) masih memakai
        // judul lama - tanpa alias ini seluruh isinya jatuh ke satu kartu.
        'isu': 'issue',
        'cara penyelesaian': 'resolution',
        'kesimpulan': 'conclusion',
    };

    let summaryAbort = null;

    // Markdown mentah ringkasan yang sedang ditampilkan, plus rujukannya -
    // dipegang di sini supaya tombol Copy punya sesuatu untuk disalin setelah
    // stream selesai. Ringkasan sengaja TIDAK disimpan permanen (isinya wajib
    // ikut berubah setiap kali tiket berubah), jadi menyalin adalah satu-satunya
    // cara membawanya keluar dari modal ini.
    let summaryText = '';
    let summarySources = [];
    let summaryTicketNo = '';
    let summaryTicketId = null;
    let summaryCopyTimer = null;

    function el(id) { return document.getElementById(id); }

    function mdToHtml(text) {
        return DOMPurify.sanitize(marked.parse(String(text ?? '')));
    }

    /**
     * Loop parsing SSE (event:/data: frame, dipisah "\n\n") dipakai
     * ringkasan awal (openTicketSummary).
     */
    async function consumeSse(response, onEvent) {
        if (!response.ok || !response.body) {
            throw new Error('Could not reach the AI service (HTTP ' + response.status + ').');
        }

        const reader = response.body.getReader();
        const decoder = new TextDecoder();
        let buffer = '';

        while (true) {
            const { value, done } = await reader.read();
            if (done) break;

            buffer += decoder.decode(value, { stream: true });

            let boundary;
            while ((boundary = buffer.indexOf('\n\n')) !== -1) {
                const frame = buffer.slice(0, boundary);
                buffer = buffer.slice(boundary + 2);

                let eventName = 'message';
                let dataLine = '';
                frame.split('\n').forEach(line => {
                    if (line.startsWith('event:')) eventName = line.slice(6).trim();
                    if (line.startsWith('data:')) dataLine = line.slice(5).trim();
                });
                if (!dataLine) continue;

                let payload;
                try { payload = JSON.parse(dataLine); } catch { continue; }

                onEvent(eventName, payload);
            }
        }
    }

    /**
     * Pecah teks yang sedang mengalir pada heading "## ", lalu render tiap
     * bagian ke kartunya. Dipanggil ulang setiap delta: heading terakhir
     * mungkin masih setengah tertulis, dan itu tidak apa-apa - bagian yang
     * belum dikenali cukup diabaikan sampai barisnya utuh.
     */
    function renderSummary(full) {
        const buckets = { issue: '', resolution: '', conclusion: '' };
        let current = null;
        let preamble = '';

        // Di sela pencarian, model kadang menulis satu kalimat kerja ("Ada hasil
        // bagus. Mari fetch halaman berikutnya.") lalu menyambung heading TANPA
        // baris baru - jadi "…langkah.## Isu". Tanpa dipisahkan, heading itu tak
        // pernah cocok dan seluruh jawaban menumpuk di satu kartu.
        const normalized = String(full).replace(
            /([^\n])(#{1,3}\s*(?:Issue|Resolution Steps|Conclusion|Isu|Cara Penyelesaian|Kesimpulan)\b)/gi,
            '$1\n$2'
        );

        normalized.split('\n').forEach(line => {
            const heading = line.match(/^\s*#{1,3}\s*(.+?)\s*$/);
            if (heading) {
                const key = TICKET_SUMMARY_SECTIONS[heading[1].trim().toLowerCase()];
                if (key) { current = key; return; }
            }
            // Teks sebelum heading pertama ditahan dulu, JANGAN langsung
            // ditumpahkan ke kartu Isu: itu biasanya narasi kerja model di sela
            // pencarian, bukan isi ringkasan. Baru dipakai kalau sampai akhir
            // tidak ada satu pun heading yang dikenali (lihat di bawah).
            if (!current) { preamble += line + '\n'; return; }
            buckets[current] += line + '\n';
        });

        // Belum ada heading sama sekali - tampilkan apa adanya di kartu Issue
        // supaya streaming tetap terlihat bergerak, bukan diam "Waiting…".
        if (!current && preamble.trim()) {
            buckets.issue = preamble;
        }

        Object.keys(buckets).forEach(key => {
            const target = el('ticketSummary-' + key);
            const body = buckets[key].trim();
            if (body) {
                target.innerHTML = mdToHtml(body);
                // Tautan rujukan di dalam langkah penyelesaian mengarah ke luar
                // sistem - jangan menimpa halaman detail tiket yang sedang dibuka.
                target.querySelectorAll('a[href]').forEach(a => {
                    a.target = '_blank';
                    a.rel = 'noopener noreferrer';
                });
            }
        });
    }

    /**
     * Daftar rujukan dokumentasi luar. Judul & URL datang dari hasil web_search
     * di sisi server - dianggap teks asing, jadi judulnya di-set lewat
     * textContent dan hanya URL http(s) yang boleh menjadi href.
     */
    function renderSources(items) {
        const box = el('ticketSummarySources');
        const list = el('ticketSummarySourcesList');
        list.innerHTML = '';
        summarySources = (items || []).filter(item => /^https?:\/\//i.test(item.url || ''));

        (items || []).forEach(item => {
            if (!/^https?:\/\//i.test(item.url || '')) return;

            const li = document.createElement('li');
            const a = document.createElement('a');
            a.href = item.url;
            a.target = '_blank';
            a.rel = 'noopener noreferrer';
            a.className = 'text-xs text-indigo-600 hover:underline break-all';
            a.textContent = item.title || item.url;
            li.appendChild(a);
            list.appendChild(li);
        });

        box.classList.toggle('hidden', list.children.length === 0);
    }

    function resetSummary() {
        el('ticketSummaryError').classList.add('hidden');
        el('ticketSummaryError').textContent = '';
        el('ticketSummaryNotice').classList.add('hidden');
        el('ticketSummaryNotice').textContent = '';
        renderSources([]);
        summaryText = '';
        setCopyEnabled(false);
        ['issue', 'resolution', 'conclusion'].forEach(key => {
            el('ticketSummary-' + key).innerHTML = '<span class="text-gray-300 italic">Waiting…</span>';
        });
    }

    function showSummaryError(message) {
        const box = el('ticketSummaryError');
        box.textContent = message;
        box.classList.remove('hidden');
    }

    /**
     * Copy baru hidup setelah ada teks: menyalin ringkasan setengah jadi
     * menghasilkan catatan yang terpotong di tengah langkah, dan itu justru
     * paling berbahaya di bagian Resolution Steps.
     */
    function setCopyEnabled(enabled) {
        const btn = el('ticketSummaryCopy');
        if (!btn) return;
        btn.disabled = !enabled;
        if (!enabled) {
            clearTimeout(summaryCopyTimer);
            el('ticketSummaryCopyLabel').textContent = 'Copy';
        }
    }

    /** Markdown mentah + daftar rujukan, siap ditempel ke work log atau email. */
    function buildSummaryClipboardText() {
        const parts = [];

        if (summaryTicketNo) parts.push('AI Summary - Ticket ' + summaryTicketNo);
        parts.push(summaryText.trim());

        if (summarySources.length) {
            parts.push('## Documentation sources\n' + summarySources
                .map(item => '- ' + (item.title || item.url) + ' - ' + item.url)
                .join('\n'));
        }

        return parts.filter(Boolean).join('\n\n') + '\n';
    }

    window.copyTicketSummary = async function () {
        if (!summaryText.trim()) return;

        const text = buildSummaryClipboardText();
        let ok = false;

        try {
            // navigator.clipboard hanya ada di secure context (https/localhost).
            // Deployment internal sering diakses lewat http di jaringan kantor,
            // jadi jalur execCommand di bawah BUKAN sekadar dukungan browser
            // lama - di sanalah tombol ini benar-benar bekerja.
            if (navigator.clipboard && window.isSecureContext) {
                await navigator.clipboard.writeText(text);
                ok = true;
            }
        } catch (e) {
            ok = false;
        }

        if (!ok) {
            const ta = document.createElement('textarea');
            ta.value = text;
            // Di luar viewport, tapi tetap fokusable - readOnly mencegah
            // keyboard virtual muncul di perangkat sentuh.
            ta.setAttribute('readonly', '');
            ta.style.position = 'fixed';
            ta.style.top = '-1000px';
            ta.style.opacity = '0';
            document.body.appendChild(ta);
            ta.select();
            try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
            document.body.removeChild(ta);
        }

        const label = el('ticketSummaryCopyLabel');
        label.textContent = ok ? 'Copied' : 'Press Ctrl+C';
        clearTimeout(summaryCopyTimer);
        summaryCopyTimer = setTimeout(() => { label.textContent = 'Copy'; }, 1800);
    };

    window.openTicketSummary = async function (ticketId, ticketNumber) {
        if (summaryAbort) summaryAbort.abort();

        summaryTicketId = ticketId;
        summaryTicketNo = ticketNumber || ('#' + ticketId);
        el('ticketSummaryTicketNo').textContent = summaryTicketNo;
        el('ticketSummaryModal').classList.remove('hidden');
        el('ticketSummaryStatus').textContent = 'Analyzing…';
        resetSummary();

        summaryAbort = new AbortController();
        const controller = summaryAbort;

        let full = '';
        let sawError = null;

        try {
            const response = await fetch('/ticket/' + ticketId + '/ai-summary', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                    'Accept': 'text/event-stream',
                },
                signal: controller.signal,
            });

            await consumeSse(response, (eventName, payload) => {
                if (eventName === 'meta') {
                    // 'cached' = tiket belum berubah sejak ringkasan terakhir,
                    // jadi yang diputar ulang ini persis hasil sebelumnya -
                    // bukan hasil baru yang kebetulan mirip.
                    el('ticketSummaryStatus').textContent = payload.cached ? 'Saved summary' : 'Analyzing…';
                } else if (eventName === 'status') {
                    // Progres riset dokumentasi luar dari driver provider:
                    // "Searching the web…", "Reading the results…".
                    if (payload.label) el('ticketSummaryStatus').textContent = payload.label;
                } else if (eventName === 'sources') {
                    renderSources(payload.items);
                } else if (eventName === 'delta' && payload.text) {
                    full += payload.text;
                    summaryText = full;
                    renderSummary(full);
                    setCopyEnabled(true);
                } else if (eventName === 'notice') {
                    // Ringkasan mentok di plafon token: tampil, tapi tidak disimpan.
                    const box = el('ticketSummaryNotice');
                    box.textContent = payload.message || '';
                    box.classList.toggle('hidden', !payload.message);
                } else if (eventName === 'error') {
                    sawError = payload.message || 'Something went wrong.';
                } else if (eventName === 'done') {
                    el('ticketSummaryStatus').textContent = payload.cached
                        ? 'Saved summary · regenerated when the ticket changes'
                        : 'Done';
                }
            });

            if (sawError) throw new Error(sawError);

            // Model membalas tanpa satu pun heading yang dikenali: jangan biarkan
            // ketiga kartu diam bertuliskan "Menunggu…" seolah masih memuat.
            if (!full.trim()) {
                showSummaryError('The AI returned no summary at all. Please try again.');
                el('ticketSummaryStatus').textContent = '';
                setCopyEnabled(false);
            }
        } catch (e) {
            if (e.name === 'AbortError') return;
            showSummaryError(e.message);
            el('ticketSummaryStatus').textContent = '';
        } finally {
            if (summaryAbort === controller) summaryAbort = null;
        }
    };

    window.closeTicketSummary = function () {
        // Batalkan stream yang masih jalan - tanpa ini koneksi SSE-nya menggantung
        // di server sampai model selesai bicara ke modal yang sudah tertutup.
        if (summaryAbort) { summaryAbort.abort(); summaryAbort = null; }
        el('ticketSummaryModal').classList.add('hidden');
    };

    // Intentionally no backdrop-click / Escape-to-close - this modal should
    // only be dismissed via its own X button.
})();
</script>
@endif

<style>
/* Message Bubbles */
.message-bubble { max-width: 85%; }
.message-bubble.customer  { background: #eff6ff; border-radius: 12px 12px 4px 12px; }
.message-bubble.employee  { background: #f9fafb; border-radius: 12px 12px 12px 4px; }
.message-bubble.accom               { background: #ecfdf5; border: 1px solid #6ee7b7; border-radius: 12px 12px 12px 4px; }
.message-bubble.accom.mine          { background: #d1fae5; border-color: #34d399; border-radius: 12px 12px 4px 12px; }
/* The email of an accommodation request: its own tables are styled inline, so the black cell borders of customer emails do not apply. */
.acc-mail-body { word-break: break-word; }
.acc-mail-body table { max-width: 100%; }
/* Its cells carry no borders of their own (the cards are bordered on the table), so the black cell border forced on every message is switched off here. */
.message-content.acc-mail-body td, .message-content.acc-mail-body th { border: 0 !important; }
.message-content.acc-mail-body td[style*="border-top"] { border-top: 1px solid #f3f4f6 !important; }
/* The little kind pictures (plane, train, hotel) stay small and inline; the rules for pictures in messages would stretch them and open a preview on click. */
.message-bubble .message-content.acc-mail-body img[src*="images/accommodation/"] { width: 26px !important; height: 26px !important; max-width: 26px !important; max-height: 26px !important; display: inline-block !important; margin: 0 6px 0 0 !important; border-radius: 0; cursor: default; pointer-events: none; }
.message-bubble.internal-note       { background: #fef9c3; border: 1px dashed #f59e0b; border-radius: 4px 12px 12px 12px; }
.message-bubble.internal-note.mine  { background: #fef3c7; border: 1px dashed #d97706; border-radius: 12px 4px 12px 12px; }

/* Email HTML body rendering - scoped agar tidak bocor ke luar bubble */
.email-html-body { word-break: break-word; }
.email-html-body p  { margin-bottom: 0.3rem; }
.email-html-body a  { color: #2563eb; text-decoration: underline; }
.email-html-body ul, .email-html-body ol { padding-left: 1.5rem; margin-bottom: 0.4rem; }
/* Tailwind preflight me-reset list-style→none; kembalikan marker agar bullet/nomor
   dari Quill/Outlook tetap tampil di luar .ql-editor. */
.email-html-body ol { list-style-type: decimal !important; list-style-position: inside !important; }
.email-html-body ul { list-style-type: disc !important; list-style-position: inside !important; }
.email-html-body li { display: list-item !important; }
.email-html-body blockquote { border-left: 3px solid #d1d5db; padding-left: 0.75rem; color: #6b7280; margin: 0.25rem 0; }
/* !important diperlukan karena HTML email dari Outlook/Gmail sering menyertakan
   inline style="width: NNNpx" pada <img> yang akan override CSS biasa. */
.email-html-body img {
    max-width: min(100%, 420px) !important;
    max-height: 320px !important;
    width: auto !important;
    height: auto !important;
    object-fit: contain;
    border-radius: 6px;
    display: block;
    margin: 4px 0;
}
.email-html-body table { border-collapse: collapse; font-size: 12px; max-width: 100%; }
.email-html-body td, .email-html-body th { border: 1px solid #000 !important; padding: 4px 8px; }

/* Deliverable card: bubble deliverable memakai tabel key-value tanpa border kotak
   (border hitam paksaan `.email-html-body/.message-content td` di-reset). Layout jadi
   bersih & tidak terpotong; padding/nowrap diatur via inline style di server. */
.email-html-body table.deliv-card,
.message-content table.deliv-card { border: none !important; }
.email-html-body table.deliv-card td, .email-html-body table.deliv-card th,
.message-content table.deliv-card td, .message-content table.deliv-card th { border: none !important; }

/* Links di semua bubble (plain text, Quill HTML, internal note) */
.message-content a { color: #2563eb !important; text-decoration: underline !important; word-break: break-all; cursor: pointer; }
.message-content a:hover { color: #1d4ed8 !important; }

/* ─── Rich-text (Quill) di dalam bubble internal note ─────────────────────────
   Quill 1.3.7 me-render list/heading sebagai <ol>/<ul>/<hN> polos + counter CSS
   yang hanya aktif di dalam .ql-editor. Saat HTML dirender di bubble (di luar
   editor), Tailwind preflight me-reset list-style, margin, dan ukuran heading →
   format numbering/bullet/heading "hilang". Kembalikan semua di sini agar tampilan
   internal note yang terkirim sama persis dengan yang diketik di editor. */
.message-content ol, .message-content ul { padding-left: 1.5em; margin: 0.25rem 0; }
.message-content ol { list-style-type: decimal; }
.message-content ul { list-style-type: disc; }
.message-content li { display: list-item; margin: 0.1rem 0; }
.message-content p  { margin: 0.15rem 0; }
.message-content h1 { font-size: 1.5em;  font-weight: 700; margin: 0.35rem 0; }
.message-content h2 { font-size: 1.3em;  font-weight: 700; margin: 0.35rem 0; }
.message-content h3 { font-size: 1.15em; font-weight: 700; margin: 0.35rem 0; }
.message-content h4, .message-content h5, .message-content h6 { font-size: 1em; font-weight: 700; margin: 0.35rem 0; }
.message-content strong, .message-content b { font-weight: 700; }
.message-content em, .message-content i { font-style: italic; }
.message-content u { text-decoration: underline; }
.message-content s, .message-content strike { text-decoration: line-through; }
.message-content blockquote {
    border-left: 3px solid #d1d5db;
    padding-left: 0.75rem;
    color: #6b7280;
    margin: 0.25rem 0;
}
/* Quill alignment & indent (class-based, butuh CSS Quill yang tak ter-load di bubble) */
.message-content .ql-align-center  { text-align: center; }
.message-content .ql-align-right   { text-align: right; }
.message-content .ql-align-justify { text-align: justify; }
.message-content .ql-indent-1 { padding-left: 3em; }
.message-content .ql-indent-2 { padding-left: 6em; }
.message-content .ql-indent-3 { padding-left: 9em; }
.message-content .ql-indent-4 { padding-left: 12em; }
.message-content .ql-indent-5 { padding-left: 15em; }
.message-content .ql-indent-6 { padding-left: 18em; }
.message-content .ql-indent-7 { padding-left: 21em; }
.message-content .ql-indent-8 { padding-left: 24em; }
.email-html-body a  { color: #2563eb !important; text-decoration: underline !important; }
/* Links di Quill editor saat mengetik */
.ql-editor a { color: #2563eb !important; text-decoration: underline !important; cursor: pointer; }

/* Quill Editor Overrides */
.ql-toolbar.ql-snow {
    border: none !important;
    border-bottom: 1px solid #e5e7eb !important;
    padding: 4px 8px !important;
    background: #f9fafb;
    /* JANGAN override display ke flex - Quill default inline-block lebih kompatibel
       dengan picker SVG-nya. Hanya `display:flex` di .ql-formats yang mendistorsi
       polygon SVG chevron "Normal" jadi terlihat seperti dash "-". */
}
/* Rapatkan jarak antar grup format agar lebih banyak tombol muat dalam 1 baris.
   Default Quill ~15px → 6px. JANGAN ubah display .ql-formats - tetap inline-block
   bawaan Quill agar SVG chevron picker render dengan benar (sebagai panah ▼). */
.ql-toolbar.ql-snow .ql-formats {
    margin-right: 6px !important;
    margin-bottom: 0 !important;
}
.ql-toolbar.ql-snow .ql-formats:last-child { margin-right: 0 !important; }

/* Pastikan dropdown picker tetap tersembunyi sampai user benar-benar klik untuk
   expand - guard terhadap rule lain yang mungkin override display:none Quill. */
.ql-toolbar.ql-snow .ql-picker .ql-picker-options { display: none !important; }
.ql-toolbar.ql-snow .ql-picker.ql-expanded .ql-picker-options {
    display: block !important;
    position: absolute;
    top: 100%;
    z-index: 10;
    background: #fff;
    border: 1px solid #ccc;
    box-shadow: 0 2px 8px rgba(0,0,0,0.1);
}

/* Quill link tooltip ("Enter link" / "Edit") - pin ke posisi tetap di tepi kiri
   editor agar label "Link:" tidak terpotong saat Quill kalkulasi left berdasarkan
   cursor yang menghasilkan nilai negatif/kecil. max-width mencegah overflow kanan
   bila URL yang dimasukkan panjang. */
.ql-container .ql-tooltip {
    left: 8px !important;
    max-width: calc(100% - 16px);
    box-sizing: border-box;
    white-space: nowrap;
    z-index: 30;
}
.ql-container .ql-tooltip input[type="text"] {
    min-width: 200px;
}
.ql-container.ql-snow { border: none !important; font-size: 13px; }
.ql-editor { min-height: 80px; max-height: 180px; overflow-y: auto; overflow-x: auto; padding: 8px 12px; }
.ql-editor.ql-blank::before { font-style: normal; color: #9ca3af; font-size: 13px; }

/* Pasted-table block embed inside the editor - read-only, scrolls horizontally
   when wide so it never pushes the editor out of shape. */
.ql-editor .ql-table-embed { margin: 6px 0; overflow-x: auto; max-width: 100%; }
.ql-editor .ql-table-embed table { border-collapse: collapse; font-size: 12px; }
.ql-editor .ql-table-embed td, .ql-editor .ql-table-embed th {
    border: 1px solid #000 !important; padding: 4px 8px; text-align: left; vertical-align: top;
}

/* Drag handle to resize the reply editor's height */
.reply-resize-handle {
    height: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: ns-resize;
    user-select: none;
    touch-action: none;
}
.reply-resize-handle::before {
    content: '';
    width: 32px;
    height: 4px;
    border-radius: 2px;
    background: #e5e7eb;
    transition: background .15s;
}
.reply-resize-handle:hover::before,
.reply-resize-handle.is-resizing::before {
    background: #9ca3af;
}

/* Images inside editor - fit width, cap height */
.ql-editor img {
    max-width: 100%;
    max-height: 160px;
    width: auto;
    height: auto;
    object-fit: contain;
    display: inline-block;
    vertical-align: bottom;
    border-radius: 4px;
    margin: 2px 0;
    cursor: default;
}
/* Images inside message bubbles - cap both width & height so the bubble doesn't
   grow to fit huge inline screenshots. min(100%, 420px) keeps it responsive on
   narrow viewports while limiting to ~420px on wider screens.
   !important is needed because email HTML from Outlook/Gmail often inlines
   style="width:NNNpx" / "height:NNNpx" on <img> which overrides plain CSS. */
.message-bubble img {
    max-width: min(100%, 420px) !important;
    max-height: 320px !important;
    width: auto !important;
    height: auto !important;
    object-fit: contain;
    border-radius: 6px;
    display: block;
    margin: 4px 0;
    cursor: zoom-in;            /* klik gambar untuk buka preview full */
}

/* ── Image lightbox (preview full-view saat gambar diklik) ─────────────── */
#imageLightbox {
    position: fixed;
    inset: 0;
    z-index: 10000;
    display: none;
    align-items: center;
    justify-content: center;
    background: rgba(0, 0, 0, 0.85);
    padding: 24px;
    cursor: zoom-out;
}
#imageLightbox.open { display: flex; }
#imageLightbox img {
    max-width: 94vw;
    max-height: 92vh;
    object-fit: contain;
    border-radius: 8px;
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.5);
    cursor: default;
}
#imageLightbox .lightbox-close {
    position: absolute;
    top: 16px;
    right: 20px;
    width: 40px;
    height: 40px;
    display: flex;
    align-items: center;
    justify-content: center;
    color: #fff;
    background: rgba(255, 255, 255, 0.12);
    border-radius: 9999px;
    cursor: pointer;
    transition: background 0.15s;
}
#imageLightbox .lightbox-close:hover { background: rgba(255, 255, 255, 0.25); }

/* Quill Toolbar Tooltips */
.ql-toolbar button, .ql-toolbar .ql-picker { position: relative; }
.ql-toolbar button[title]:hover::after,
.ql-toolbar .ql-picker[title]:hover::after {
    content: attr(title);
    position: absolute;
    bottom: calc(100% + 5px);
    left: 50%;
    transform: translateX(-50%);
    background: #1f2937;
    color: #fff;
    font-size: 11px;
    font-weight: 500;
    padding: 3px 8px;
    border-radius: 5px;
    white-space: nowrap;
    z-index: 9999;
    pointer-events: none;
    font-family: inherit;
}

/* Opsi "hapus warna/highlight": swatch default Quill (tanpa data-value) -
   putih dengan coretan diagonal merah + tooltip. */
.ql-toolbar .ql-color-picker .ql-picker-item:not([data-value]) {
    background-color: #ffffff !important;
    background-image: linear-gradient(to top right, transparent calc(50% - 1px), #dc2626 calc(50% - 1px), #dc2626 calc(50% + 1px), transparent calc(50% + 1px));
    border: 1px solid #d1d5db;
}
.ql-toolbar .ql-background .ql-picker-item:not([data-value])::after { content: none; }
/* Quill melebarkan panel warna untuk 7 kolom (152px); highlight hanya 6 swatch
   (5 warna + hapus) → 6 × 20px + padding, supaya tidak ada kolom kosong. */
.ql-toolbar.ql-snow .ql-background.ql-picker .ql-picker-options {
    box-sizing: content-box !important;
    width: 120px !important;   /* 6 × (16px swatch + 2×2px margin) */
    min-width: 0 !important;
    padding: 3px 5px !important;
}
.ql-toolbar.ql-snow .ql-color-picker .ql-picker-item {
    box-sizing: border-box !important;
    width: 16px !important;
    height: 16px !important;
    margin: 2px !important;
}

/* Editor Body Text di modal Send & Set Status (deliverable): lebih tinggi dari editor chat. */
#sendStatusBodyEditor .ql-editor { min-height: 180px; max-height: 320px; }

/* Channel badge pada pesan */
.msg-channel-badge {
    display: inline-flex; align-items: center; gap: 3px;
    font-size: 10px; font-weight: 600; padding: 1px 6px;
    border-radius: 4px; vertical-align: middle;
}
.msg-channel-email { background: #dbeafe; color: #1d4ed8; }
.msg-channel-web   { background: #f0fdf4; color: #15803d; }

/* Status delivery indicator (WhatsApp-style) - hanya untuk reply helpdesk */
.msg-status-row {
    display: flex; justify-content: flex-end; align-items: center; gap: 8px;
    margin-top: 6px; padding-top: 4px;
    border-top: 1px solid rgba(0,0,0,0.04);
}
.msg-status {
    display: inline-flex; align-items: center; gap: 4px;
    font-size: 10px; color: #9ca3af; user-select: none; cursor: default;
    line-height: 1;
}
.msg-status.read { color: #2563eb; font-weight: 600; }
.msg-status.failed { color: #dc2626; font-weight: 600; }
.msg-status.failed svg { width: 12px; height: 12px; flex-shrink: 0; }
.msg-status.partial { color: #b45309; font-weight: 600; }
.msg-status.partial svg { width: 12px; height: 12px; flex-shrink: 0; }
.msg-status .check-pair {
    display: inline-flex; align-items: center; flex-shrink: 0;
}
.msg-status .check-pair svg { width: 12px; height: 12px; }
.msg-status .check-pair svg + svg { margin-left: -7px; }

/* Bubble reply yang emailnya GAGAL terkirim */
.message-bubble.email-failed {
    border: 1px solid #fecaca;
    background: #fff5f5;
}
.msg-failed-banner {
    display: flex; align-items: flex-start; gap: 6px;
    margin-top: 8px; padding: 8px 10px;
    background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px;
    color: #b91c1c; text-align: left;
}
.msg-failed-banner svg { width: 15px; height: 15px; flex-shrink: 0; margin-top: 1px; }
.msg-failed-title  { display: block; font-size: 11px; font-weight: 700; line-height: 1.3; }
.msg-failed-reason { display: block; font-size: 11px; color: #7f1d1d; line-height: 1.4; margin-top: 1px; }

/* Bubble reply yang emailnya terkirim SEBAGIAN (partial) - nuansa amber, bukan merah */
.message-bubble.email-partial {
    border: 1px solid #fde68a;
    background: #fffbeb;
}
.msg-warn-banner {
    display: flex; align-items: flex-start; gap: 6px;
    margin-top: 8px; padding: 8px 10px;
    background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px;
    color: #92400e; text-align: left;
}
.msg-warn-banner svg { width: 15px; height: 15px; flex-shrink: 0; margin-top: 1px; }
.msg-warn-title  { display: block; font-size: 11px; font-weight: 700; line-height: 1.3; }
.msg-warn-reason { display: block; font-size: 11px; color: #78350f; line-height: 1.4; margin-top: 1px; }

/* Input To/CC saat alamat tidak valid - flash merah singkat */
.recipient-invalid {
    background: #fef2f2 !important;
    box-shadow: 0 0 0 2px #fecaca inset;
    border-radius: 6px;
    animation: recipientShake 0.3s ease;
}
@keyframes recipientShake {
    0%,100% { transform: translateX(0); }
    25% { transform: translateX(-3px); }
    75% { transform: translateX(3px); }
}

/* SLA button next to Read/status indicator */
.sla-open-btn {
    display: inline-flex; align-items: center; gap: 3px;
    font-size: 10px; font-weight: 600;
    color: #9ca3af;
    background: #f9fafb;
    border: 1px solid #d1d5db;
    border-radius: 5px;
    padding: 2px 6px;
    cursor: pointer;
    transition: color 0.15s, border-color 0.15s, background 0.15s;
    line-height: 1;
    flex-shrink: 0;
}
.sla-open-btn:hover { color: #6b7280; border-color: #9ca3af; background: #f3f4f6; }
.sla-open-btn.has-sla { color: #16a34a; border-color: #86efac; background: #f0fdf4; }
.sla-open-btn.has-sla:hover { color: #15803d; border-color: #4ade80; background: #dcfce7; }
.sla-open-btn svg { width: 10px; height: 10px; flex-shrink: 0; }

/* Message content */
.message-content p { margin-bottom: 0.25rem; }
.message-content p:last-child { margin-bottom: 0; }
/* !important WAJIB: Tailwind preflight (`ol,ul{list-style:none}`) dan reset lain
   ikut ter-load di halaman ini; tanpa !important marker numbering/bullet Quill
   tetap hilang saat dirender di bubble (di luar .ql-editor). list-style-position
   inside agar marker tak terpotong oleh overflow bubble. */
.message-content ul, .message-content ol { padding-left: 1.5rem; margin-bottom: 0.5rem; }
.message-content ol { list-style-type: decimal !important; list-style-position: inside !important; }
.message-content ul { list-style-type: disc !important; list-style-position: inside !important; }
.message-content li { display: list-item !important; }
.message-content blockquote { border-left: 3px solid #d1d5db; padding-left: 0.75rem; color: #6b7280; }
/* Pasted tables in the thread (internal notes / web replies use .message-content
   without .email-html-body, so mirror the table border styling here). */
.message-content table { border-collapse: collapse; font-size: 12px; max-width: 100%; margin: 4px 0; }
.message-content td, .message-content th { border: 1px solid #000 !important; padding: 4px 8px; text-align: left; vertical-align: top; }
.message-content .ql-table-embed { overflow-x: auto; max-width: 100%; }

/* â"€â"€â"€ Sidebar resize handle hover glow â"€â"€â"€ */
#sidebarResizeHandle:hover,
#sidebarResizeHandle.resizing {
    background: rgba(255,255,255,0.35) !important;
    transition: background 0.15s;
}

/* â"€â"€â"€ Sidebar ticket items â"€â"€â"€ */
.sidebar-ticket-item {
    display: block;
    padding: 8px 10px 8px 12px;
    border-radius: 7px;
    transition: background 0.15s, border-color 0.15s, box-shadow 0.15s;
    text-decoration: none;
    background: rgba(255,255,255,0.92);
    border: 1px solid rgba(255,255,255,0.5);
    border-left: 3px solid transparent;
    box-shadow: 0 1px 3px rgba(0,0,0,0.08);
    overflow: hidden;
}
.sidebar-ticket-item:hover {
    background: rgba(255,255,255,1);
    border-color: rgba(255,255,255,0.8);
    border-left-color: #b91c1c;
    box-shadow: 0 2px 6px rgba(0,0,0,0.12);
}
.sidebar-ticket-item.active {
    background: rgba(255,255,255,1);
    border-color: rgba(255,255,255,0.9);
    border-left-color: #ffffff;
    box-shadow: 0 2px 8px rgba(0,0,0,0.15);
}

/* â"€â"€â"€ Ticket card badge pills (bottom row) â"€â"€â"€ */
.sb-badge {
    display: inline-flex; align-items: center;
    font-size: 9px; font-weight: 700; line-height: 1;
    padding: 2px 5px; border-radius: 4px;
    white-space: nowrap; flex-shrink: 0;
}
/* Priority */
.sb-prio-very-high { background:#ede9fe; color:#6d28d9; }
.sb-prio-high      { background:#fee2e2; color:#b91c1c; }
.sb-prio-medium    { background:#dbeafe; color:#1d4ed8; }
.sb-prio-low       { background:#dcfce7; color:#15803d; }
.sb-prio-default   { background:#f3f4f6; color:#4b5563; }
/* Ticket status */
.sb-status-open                    { background:#dbeafe; color:#1d4ed8; }
.sb-status-inprocess               { background:#fef9c3; color:#92400e; }
.sb-status-waiting_on_customer     { background:#fef3c7; color:#b45309; }
.sb-status-waiting_on_3rd_party    { background:#e0e7ff; color:#4338ca; }
.sb-status-waiting_to_confirmation { background:#ccfbf1; color:#0f766e; }
.sb-status-hold                    { background:#ffedd5; color:#c2410c; }
.sb-status-cancelled               { background:#fee2e2; color:#b91c1c; }
.sb-status-closed                  { background:#dcfce7; color:#15803d; }
.sb-status-default                 { background:#f3f4f6; color:#6b7280; }

/* â"€â"€â"€ Internal note reply button (hidden until hover on group) â"€â"€â"€ */
.note-reply-btn {
    transition: opacity 0.15s;
}

/* â"€â"€â"€ Primary theme helpers (mandays modals) â"€â"€â"€ */
.primary-focus:focus {
    outline: none;
    border-color: var(--primary-color) !important;
    box-shadow: 0 0 0 3px rgba(var(--primary-rgb), 0.15) !important;
}
.primary-text { color: var(--primary-color) !important; }

/* Hide native calendar/clock icons so our custom SVGs show cleanly */
#meetingStartDate::-webkit-calendar-picker-indicator,
#meetingEndDate::-webkit-calendar-picker-indicator,
#meetingStartHour::-webkit-calendar-picker-indicator,
#meetingEndHour::-webkit-calendar-picker-indicator {
    opacity: 0;
    position: absolute;
    width: 100%;
    height: 100%;
    cursor: pointer;
}

/* ── Meeting modal: expand sideways as recipients grow, never squeeze notes ──
   The chip list scrolls in its own area; the "add email" input row stays put
   below it so it's never scrolled out of view while the list grows. */
#meetingModalCard { transition: max-width .2s ease; }
#meetingToTagsContainer,
#meetingCcTagsContainer { max-height: 7.5rem; overflow-y: auto; transition: max-height .2s ease; }
#meetingToTagsContainer:not(:empty) + div,
#meetingCcTagsContainer:not(:empty) + div { border-top: 1px solid #f3f4f6; }
@media (min-width: 640px) {
    #meetingRecipientsCol { width: 22rem; transition: width .2s ease; }
    #meetingModalCard.meeting-wide #meetingRecipientsCol { width: 34rem; }
    #meetingModalCard.meeting-wide #meetingToTagsContainer,
    #meetingModalCard.meeting-wide #meetingCcTagsContainer { max-height: 11rem; }
}

@if(session('user_preferences.theme', 'light') === 'dark')
/* ── Dark mode: elemen ber-warna HARDCODED khusus halaman ticket ─────────────
   Override global di dashboard.blade.php hanya menjangkau utilitas Tailwind
   (`.bg-white`, `.text-gray-*`, …). Elemen di bawah distyle lewat CSS mentah /
   inline style, jadi tak tersentuh. Teks bubble memakai `text-gray-700` yang
   sudah di-terangkan global → latar bubble WAJIB digelapkan di sini, jika tidak
   jadi terang-di-atas-terang (tak terbaca). */

/* Bubble pesan */
.message-bubble.customer            { background: rgba(59,130,246,.14) !important; }
.message-bubble.employee            { background: #273244 !important; }
.message-bubble.accom               { background: rgba(16,185,129,.14) !important; border-color: #047857 !important; }
.message-bubble.accom.mine          { background: rgba(16,185,129,.2) !important; border-color: #059669 !important; }
.message-bubble.internal-note       { background: rgba(234,179,8,.14) !important; border-color: #b45309 !important; }
.message-bubble.internal-note.mine  { background: rgba(245,158,11,.18) !important; border-color: #d97706 !important; }

/* Link di dalam bubble → biru terang agar kontras di latar gelap */
.message-content a, .email-html-body a, .ql-editor a { color: #60a5fa !important; }
.message-content a:hover               { color: #93c5fd !important; }

/* Chip @mention (internal note) disisipkan Quill dengan inline color PEKAT
   (#1d4ed8 employee / #7c3aed role) - di latar gelap terlihat menyolok /
   kontras berlebih. Lembutkan ke tone pastel tema (biru/ungu) agar tetap jelas
   sebagai mention tapi menyatu. Quill menserialisasi warna ke `rgb(...)` saat
   disimpan, jadi cocokkan kedua bentuk (hex saat mengetik + rgb tersimpan). */
.message-content span[style*="rgb(29, 78, 216)"],  .message-content span[style*="#1d4ed8"],
.ql-editor span[style*="rgb(29, 78, 216)"],        .ql-editor span[style*="#1d4ed8"]   { color: #93c5fd !important; }
.message-content span[style*="rgb(124, 58, 237)"], .message-content span[style*="#7c3aed"],
.ql-editor span[style*="rgb(124, 58, 237)"],       .ql-editor span[style*="#7c3aed"]   { color: #c4b5fd !important; }

/* Border tabel HTML email (#000 → abu gelap agar tak "keras") & blockquote */
.email-html-body td, .email-html-body th,
.message-content td, .message-content th { border-color: #4b5563 !important; }
.email-html-body blockquote, .message-content blockquote { border-left-color: #4b5563 !important; color: #9ca3af !important; }

/* Deliverable card: label/colon inline #6b7280 → dicerahkan */
.deliv-card td { color: #cbd5e1 !important; }

/* ── Modal "Deliverable Documents" ───────────────────────────────────────────
   Header kolom (text-gray-500) redup di latar gelap, dan badge ber-latar pastel
   (Doc Type bg-indigo-50, Status bg-green-100/bg-orange-100) TIDAK dijangkau
   override global → teks berwarna gelapnya (text-indigo/green/orange-700) jadi
   nyaru di atas latar terang. Gelapkan latar badge + cerahkan teksnya di sini. */
#deliverableModal thead th        { color: #cbd5e1 !important; }
#deliverableModal .bg-indigo-50 {
    background-color: rgba(99,102,241,.20) !important;
    border-color: rgba(129,140,248,.40) !important;
    color: #c7d2fe !important;
}
#deliverableModal .bg-green-100 {
    background-color: rgba(34,197,94,.20) !important;
    color: #86efac !important;
}
#deliverableModal .bg-orange-100 {
    background-color: rgba(249,115,22,.20) !important;
    color: #fdba74 !important;
}
/* Placeholder em-dash "-" (text-gray-300 → terlalu redup) sedikit dinaikkan */
#deliverableModal .text-gray-300 { color: #7c8595 !important; }
/* Bulk action bar: bg-indigo-50 tak dijangkau override global → gelapkan. */
#delivBulkBar {
    background-color: rgba(99,102,241,.14) !important;
    border-color: rgba(99,102,241,.30) !important;
}

/* Baris status delivery (garis pemisah hitam samar → putih samar) */
.msg-status-row      { border-top-color: rgba(255,255,255,.08) !important; }
.msg-status          { color: #9ca3af !important; }
.msg-status.read     { color: #60a5fa !important; }
.msg-status.failed   { color: #f87171 !important; }
.msg-status.partial  { color: #fbbf24 !important; }

/* Bubble & banner email GAGAL (merah) */
.message-bubble.email-failed { background: rgba(153,27,27,.20) !important; border-color: #7f1d1d !important; }
.msg-failed-banner  { background: rgba(153,27,27,.25) !important; border-color: #7f1d1d !important; color: #fca5a5 !important; }
.msg-failed-reason  { color: #fecaca !important; }

/* Bubble & banner email SEBAGIAN (amber) */
.message-bubble.email-partial { background: rgba(245,158,11,.16) !important; border-color: #b45309 !important; }
.msg-warn-banner   { background: rgba(245,158,11,.16) !important; border-color: #b45309 !important; color: #fcd34d !important; }
.msg-warn-reason   { color: #fde68a !important; }

/* Tombol SLA kecil di baris status */
.sla-open-btn              { background: #1f2937 !important; border-color: #4b5563 !important; color: #9ca3af !important; }
.sla-open-btn:hover        { background: #374151 !important; border-color: #6b7280 !important; color: #cbd5e1 !important; }
.sla-open-btn.has-sla      { background: rgba(34,197,94,.16) !important; border-color: #15803d !important; color: #4ade80 !important; }
.sla-open-btn.has-sla:hover{ background: rgba(34,197,94,.24) !important; border-color: #22c55e !important; color: #86efac !important; }

/* Input To/CC flash saat alamat tidak valid */
.recipient-invalid { background: rgba(153,27,27,.25) !important; box-shadow: 0 0 0 2px #7f1d1d inset; }

/* Handle resize editor */
.reply-resize-handle::before { background: #4b5563 !important; }
.reply-resize-handle:hover::before,
.reply-resize-handle.is-resizing::before { background: #6b7280 !important; }

/* ── Quill editor (reply / internal note) ──────────────────────────────────
   Toolbar & ikon Quill memakai warna terang/stroke gelap bawaan → dipetakan
   ke permukaan gelap + ikon terang. */
.ql-toolbar.ql-snow { background: #1f2937 !important; border-bottom-color: #374151 !important; }
.ql-snow .ql-stroke:not(.ql-color-label)        { stroke: #cbd5e1 !important; }
.ql-snow .ql-fill:not(.ql-color-label),
.ql-snow .ql-stroke.ql-fill:not(.ql-color-label) { fill: #cbd5e1 !important; }
.ql-snow .ql-picker-label  { color: #cbd5e1 !important; }
.ql-snow .ql-picker-label .ql-stroke { stroke: #cbd5e1 !important; }
.ql-snow.ql-toolbar button:hover,
.ql-snow.ql-toolbar button.ql-active,
.ql-snow .ql-picker-label:hover,
.ql-snow .ql-picker-item:hover,
.ql-snow .ql-picker-item.ql-selected { color: #ffffff !important; }
.ql-snow.ql-toolbar button:hover .ql-stroke,
.ql-snow.ql-toolbar button.ql-active .ql-stroke,
.ql-snow .ql-picker-label:hover .ql-stroke,
.ql-snow .ql-picker-item:hover .ql-stroke,
.ql-snow .ql-picker-item.ql-selected .ql-stroke { stroke: #ffffff !important; }
.ql-snow.ql-toolbar button:hover .ql-fill,
.ql-snow.ql-toolbar button.ql-active .ql-fill { fill: #ffffff !important; }
/* Panel dropdown picker & tooltip link */
.ql-toolbar.ql-snow .ql-picker.ql-expanded .ql-picker-options { background: #1f2937 !important; border-color: #4b5563 !important; }
.ql-snow .ql-picker-options { background: #1f2937 !important; }
.ql-snow .ql-tooltip { background: #1f2937 !important; border-color: #4b5563 !important; color: #e5e7eb !important; box-shadow: 0 2px 12px rgba(0,0,0,.5) !important; }
.ql-snow .ql-tooltip input[type=text] { background: #374151 !important; border-color: #4b5563 !important; color: #f9fafb !important; }
.ql-snow .ql-tooltip a { color: #60a5fa !important; }
.ql-editor.ql-blank::before { color: #6b7280 !important; }
/* Picker warna teks/highlight: biarkan garis warna terpilih (inline style Quill)
   tampil, dan beri swatch border terang agar terlihat di panel gelap. */
.ql-snow .ql-color-picker .ql-picker-item { border: 1px solid #4b5563; }
@endif
</style>

{{-- Assign to Delivery Support Modal --}}
@if($canAssignDelivery)
<div id="assignSupportModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-lg w-full shadow-2xl max-h-[90vh] overflow-y-auto">
        <div class="px-6 py-4 border-b border-gray-200">
            <div class="flex items-center justify-between">
                <h3 class="text-lg font-bold text-gray-900">Assign to Delivery Support</h3>
                <button onclick="closeAssignSupportModal()" class="text-gray-400 hover:text-gray-600">
                    <i class="fas fa-times"></i>
                </button>
            </div>
        </div>
        <div class="p-6 space-y-4">
            <div>
                <label class="block text-sm font-semibold text-gray-700 mb-2">Select Delivery Support</label>
                <select id="deliverySupportSelect" class="w-full px-3 py-2.5 border border-gray-300 rounded-lg text-sm primary-focus">
                    <option value="">Loading...</option>
                </select>
                <p id="assignSupportHint" class="mt-1 text-xs text-gray-500">Ticket will be added as an activity under this delivery support.</p>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex justify-end gap-3">
            <button onclick="closeAssignSupportModal()" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">
                Cancel
            </button>
            <button onclick="confirmAssignSupport()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                Assign
            </button>
        </div>
    </div>
</div>

{{-- Success Confirmation Modal --}}
<div id="assignSuccessModal" class="hidden fixed inset-0 bg-black/50 z-[60] flex items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-sm w-full shadow-2xl max-h-[90vh] overflow-y-auto">
        <div class="p-6 text-center">
            <div class="w-14 h-14 bg-green-100 rounded-full flex items-center justify-center mx-auto mb-4">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-7 h-7 text-green-600">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                </svg>
            </div>
            <h3 class="text-lg font-bold text-gray-900 mb-2">Ticket Assigned!</h3>
            <p class="text-sm text-gray-600 mb-6">Ticket has been successfully assigned to delivery support. Do you want to view it?</p>
            <div class="flex gap-3">
                <button onclick="closeAssignSuccessModal()" class="flex-1 inline-flex items-center justify-center px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">
                    Stay Here
                </button>
                <button id="btnViewDeliverySupport" onclick="goToDeliverySupport()" class="flex-1 inline-flex items-center justify-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                    View Support
                </button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ===== MANDAYS MODALS ===== --}}

{{-- PIC: Customer Mandays Modal --}}
@if(isset($isPicCustomerMandays) && $isPicCustomerMandays)
<div id="picMandaysModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-5xl shadow-2xl flex flex-col max-h-[90vh]">
        <div class="flex justify-between items-center px-6 py-5 border-b border-gray-200 flex-shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Customer Mandays Proposal</h3>
                <p class="text-xs text-gray-500 mt-0.5">Version: <span id="picMandaysVersion">-</span> &nbsp;|&nbsp; Status: <span id="picMandaysStatusLabel">-</span></p>
            </div>
            <button onclick="closePicMandaysModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-6">
            {{-- Status / cancellation / rejection info banner --}}
            <div id="picRejectionInfo" class="hidden mb-4 p-3 rounded-lg text-sm"></div>

            {{-- Description & Notes fields --}}
            <div id="picDescNotesWrap" class="mb-5 grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">
                        Proposal Title <span class="text-red-400">*</span>
                    </label>
                    <textarea id="picMandaysDescription" rows="3" maxlength="255"
                        oninput="this.style.height='auto';this.style.height=this.scrollHeight+'px'"
                        placeholder="e.g. Propose Mandays 1 / Additional MD for New FM"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs primary-focus resize-y break-words"></textarea>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-600 mb-1">
                        Notes <span class="text-gray-400 font-normal">(optional)</span>
                    </label>
                    <textarea id="picMandaysNotes" rows="2" maxlength="2000"
                        placeholder="e.g. Approve by WA / Ada tambahan MD setelah meeting..."
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs primary-focus resize-none"></textarea>
                </div>
            </div>

            {{-- Matrix table --}}
            <div class="border border-gray-200 rounded-lg overflow-hidden">
                <div id="picMandaysTableWrap" class="overflow-x-auto">
                    <div id="picMandaysLoading" class="py-10 text-center">
                        <i class="fas fa-spinner fa-spin text-xl primary-text opacity-60 mb-2 block"></i>
                        <p class="text-xs text-gray-400">Loading proposal data...</p>
                    </div>
                    <table id="picMandaysTable" class="hidden w-full text-xs border-collapse">
                        <thead id="picMandaysHead"></thead>
                        <tbody id="picMandaysBody"></tbody>
                        <tfoot id="picMandaysFoot"></tfoot>
                    </table>
                </div>
                {{-- Add activity row --}}
                <div id="picAddRowWrap" class="hidden px-3 py-2.5 bg-gray-50 border-t border-gray-200 flex gap-2 items-center">
                    <svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                    <input id="picNewActivity" type="text" placeholder="New activity name (e.g. Analysis, Development, UAT)" class="flex-1 px-3 py-1.5 border border-gray-300 rounded-lg text-xs primary-focus">
                    <button onclick="picAddActivityRow()" class="px-3 py-1.5 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 whitespace-nowrap">+ Add Row</button>
                </div>
            </div>
        </div>
        <div id="picMandaysFooter" class="px-6 py-4 border-t border-gray-200 flex justify-between items-center flex-shrink-0 gap-3">
            <div class="flex items-center gap-3">
                <div class="text-xs text-gray-500">Total: <strong id="picTotalDisplay" class="primary-text">0</strong> MD</div>
                <button id="picBtnNewVersion" onclick="picStartNewVersion()" class="hidden px-4 py-2 bg-orange-500 text-white text-xs font-semibold rounded-lg hover:bg-orange-600 transition-all">
                    <svg class="w-3 h-3 inline mr-1" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                    New Version
                </button>
            </div>
            <div class="flex gap-2">
                <button id="picBtnDeleteDraft" onclick="picDeleteDraft()" class="hidden inline-flex items-center px-4 py-2 bg-white text-red-600 text-xs font-semibold rounded-lg border border-red-300 hover:bg-red-50 transition-all duration-200">Delete Draft</button>
                <button id="picBtnSaveDraft" onclick="picSaveDraft()" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-xs font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">Save Draft</button>
                <button id="picBtnSubmit" onclick="picSubmitDraft()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Submit for Approval</button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- PIC: Resolution Days Modal --}}
@if(isset($isPicResolutionDays) && $isPicResolutionDays)
<div id="picResolutionModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-2xl shadow-2xl flex flex-col max-h-[90vh]">
        <div class="flex justify-between items-center px-6 py-5 border-b border-gray-200 flex-shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Resolution Days Proposal</h3>
            </div>
            <button onclick="closePicResolutionModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-6">
            <div id="resolutionRejectionInfo" class="hidden mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700"></div>
            <div id="resolutionLoading" class="py-10 text-center">
                <i class="fas fa-spinner fa-spin text-xl primary-text opacity-60 mb-2 block"></i>
                <p class="text-xs text-gray-400">Loading resolution days data...</p>
            </div>
            <table id="resolutionTable" class="hidden w-full text-xs border-collapse">
                <thead>
                    <tr class="bg-gray-50">
                        <th class="px-3 py-2 text-left font-semibold text-gray-600 border border-gray-200">Name</th>
                        <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-16" title="Days - working days">Days</th>
                        <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-16" title="Additional Days proposed by PIC">Add.</th>
                        <th class="px-3 py-2 text-left font-semibold text-gray-600 border border-gray-200">Notes</th>
                        <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-20" title="Approved Days - base days approved by Head">Appr. Days</th>
                        <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-20" title="Approved Additional - extra days approved by Head">Appr. Add.</th>
                        <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-20" title="Total Days = Approved Days + Approved Additional">Total Days</th>
                    </tr>
                </thead>
                <tbody id="resolutionBody"></tbody>
                <tfoot>
                    <tr class="bg-gray-50 font-bold">
                        <td class="px-3 py-2 border border-gray-200 text-right text-xs">Total</td>
                        <td class="px-3 py-2 border border-gray-200 text-center" id="resFooterDays">0</td>
                        <td class="px-3 py-2 border border-gray-200 text-center" id="resFooterAdd">0</td>
                        <td class="px-3 py-2 border border-gray-200"></td>
                        <td class="px-3 py-2 border border-gray-200 text-center" id="resFooterApprovedDays">0</td>
                        <td class="px-3 py-2 border border-gray-200 text-center" id="resFooterApprAdd">0</td>
                        <td class="px-3 py-2 border border-gray-200 text-center" id="resolutionFooterTotal">0</td>
                    </tr>
                </tfoot>
            </table>
            <div class="mt-4">
                <label class="text-xs font-semibold text-gray-600">Notes for Delivery Support Head</label>
                <textarea id="resolutionNotes" rows="2" class="mt-1 w-full px-3 py-2 border border-gray-300 rounded-lg text-xs primary-focus" placeholder="Optional notes..."></textarea>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex justify-between items-center flex-shrink-0 gap-3">
            <div class="text-xs text-gray-500">Total: <strong id="resolutionTotalDisplay">0</strong> days</div>
            <div class="flex flex-col items-end gap-1">
                <p id="resolutionSubmitGateNote" class="hidden text-xs text-amber-600 text-right max-w-xs">The Customer Mandays proposal must be approved before submitting Resolution Days.</p>
                <div class="flex gap-2">
                    <button id="resolutionBtnSave" onclick="resolutionPicSaveDraft()" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-xs font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">Save</button>
                    <button id="resolutionBtnSubmit" onclick="resolutionPicSubmit()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200 disabled:opacity-50 disabled:cursor-not-allowed">Submit to Head</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endif

{{-- Assign Ticket Lead Modal (Admin / Helpdesk / Delivery Support Head, atau Ticket Lead tiket ini / Module Lead) --}}
@if($canAssignTicketLead)
<div id="assignTicketLeadModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-sm shadow-2xl flex flex-col max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center px-5 py-4 border-b border-gray-200">
            <h3 class="text-base font-bold text-gray-900">Assign Ticket Lead</h3>
            <button onclick="closeAssignTicketLeadModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="p-5 space-y-4">
            <p class="text-xs text-gray-500">Select a consultant to assign as Ticket Lead for this ticket.</p>
            <div>
                <label class="block text-xs font-semibold text-gray-600 mb-1">Consultant</label>
                <div class="relative">
                    <input id="assignTicketLeadSearch" type="text" placeholder="Search name..."
                        autocomplete="off"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs primary-focus"
                        oninput="filterAssignTicketLeadList()">
                    <div id="assignTicketLeadDropdown" class="hidden absolute z-10 mt-1 w-full bg-white border border-gray-200 rounded-lg shadow-lg max-h-48 overflow-y-auto text-xs"></div>
                </div>
                <input type="hidden" id="assignTicketLeadSelectedId">
                <div id="assignTicketLeadSelectedName" class="mt-1.5 text-xs primary-text font-semibold hidden"></div>
            </div>
        </div>
        <div class="px-5 py-4 border-t border-gray-200 flex justify-end gap-2">
            <button id="assignTicketLeadBtn" onclick="submitAssignTicketLead()" class="px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all">Assign</button>
        </div>
    </div>
</div>
@endif

{{-- ── Send Status Modal ───────────────────────────────────────────────── --}}
<div id="sendStatusModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-[60] flex items-center justify-center p-4">
    <div id="sendStatusPanel" class="bg-white rounded-xl w-full max-w-xs shadow-2xl flex flex-col max-h-[90vh] overflow-y-auto">
        <div class="flex justify-between items-center px-5 py-3.5 border-b border-gray-100">
            <div>
                <h3 class="text-sm font-bold text-gray-900">Send &amp; Set Status</h3>
                <p id="sendStatusSubtitle" class="text-[11px] text-gray-400 mt-0.5">Choose the status after the reply is sent</p>
            </div>
            <button onclick="closeSendStatusModal()" class="w-7 h-7 flex items-center justify-center rounded-lg bg-gray-100 text-gray-500 hover:bg-red-700 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        {{-- Body text email - hanya untuk pengiriman deliverable; rich text seperti chat reply.
             Tidak disimpan di database. --}}
        <div id="sendStatusBodyWrap" class="hidden px-5 pt-4">
            <label class="text-xs font-semibold text-gray-600 mb-1.5 block">Body Text <span class="font-normal text-gray-400">(optional - shown above the documents)</span></label>
            <div class="border border-gray-200 rounded-lg bg-white">
                <div id="sendStatusBodyEditor"></div>
            </div>
        </div>
        <div class="px-4 py-4 flex flex-col gap-2">
            {{-- Inprocess --}}
            <button onclick="confirmSendWithStatus('inprocess')"
                class="w-full flex items-center gap-3 px-4 py-3 rounded-xl bg-yellow-50 border border-yellow-200 hover:bg-yellow-400 hover:border-yellow-400 hover:text-white group transition-all duration-150">
                <span class="w-8 h-8 rounded-lg bg-yellow-400 group-hover:bg-yellow-100 flex items-center justify-center transition-all shrink-0">
                    <svg class="w-4 h-4 text-white group-hover:text-yellow-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </span>
                <div class="text-left">
                    <div class="text-xs font-bold text-yellow-800 group-hover:text-white">Inprocess</div>
                    <div class="text-[10px] text-yellow-600 group-hover:text-yellow-100">Helpdesk is working on it</div>
                </div>
                <svg class="ml-auto w-4 h-4 text-yellow-300 group-hover:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>

            {{-- Waiting on Customer --}}
            <button onclick="confirmSendWithStatus('waiting_on_customer')"
                class="w-full flex items-center gap-3 px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 hover:bg-amber-500 hover:border-amber-500 hover:text-white group transition-all duration-150">
                <span class="w-8 h-8 rounded-lg bg-amber-400 group-hover:bg-amber-100 flex items-center justify-center transition-all shrink-0">
                    <svg class="w-4 h-4 text-white group-hover:text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                </span>
                <div class="text-left">
                    <div class="text-xs font-bold text-amber-800 group-hover:text-white">Waiting on Customer</div>
                    <div class="text-[10px] text-amber-600 group-hover:text-amber-100">Waiting for customer's reply</div>
                </div>
                <svg class="ml-auto w-4 h-4 text-amber-300 group-hover:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>

            {{-- Waiting to Confirmation --}}
            <button onclick="confirmSendWithStatus('waiting_to_confirmation')"
                class="w-full flex items-center gap-3 px-4 py-3 rounded-xl bg-teal-50 border border-teal-200 hover:bg-teal-500 hover:border-teal-500 hover:text-white group transition-all duration-150">
                <span class="w-8 h-8 rounded-lg bg-teal-400 group-hover:bg-teal-100 flex items-center justify-center transition-all shrink-0">
                    <svg class="w-4 h-4 text-white group-hover:text-teal-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
                <div class="text-left">
                    <div class="text-xs font-bold text-teal-800 group-hover:text-white">Waiting to Confirmation</div>
                    <div class="text-[10px] text-teal-600 group-hover:text-teal-100">Waiting for customer's confirmation</div>
                </div>
                <svg class="ml-auto w-4 h-4 text-teal-300 group-hover:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>

            {{-- Waiting on 3rd Party --}}
            <button onclick="confirmSendWithStatus('waiting_on_3rd_party')"
                class="w-full flex items-center gap-3 px-4 py-3 rounded-xl bg-indigo-50 border border-indigo-200 hover:bg-indigo-500 hover:border-indigo-500 hover:text-white group transition-all duration-150">
                <span class="w-8 h-8 rounded-lg bg-indigo-400 group-hover:bg-indigo-100 flex items-center justify-center transition-all shrink-0">
                    <svg class="w-4 h-4 text-white group-hover:text-indigo-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0"/></svg>
                </span>
                <div class="text-left">
                    <div class="text-xs font-bold text-indigo-800 group-hover:text-white">Waiting on 3rd Party</div>
                    <div class="text-[10px] text-indigo-600 group-hover:text-indigo-100">Forwarded to SAP / third party</div>
                </div>
                <svg class="ml-auto w-4 h-4 text-indigo-300 group-hover:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>

            {{-- Hold --}}
            <button onclick="confirmSendWithStatus('hold')"
                class="w-full flex items-center gap-3 px-4 py-3 rounded-xl bg-orange-50 border border-orange-200 hover:bg-orange-500 hover:border-orange-500 hover:text-white group transition-all duration-150">
                <span class="w-8 h-8 rounded-lg bg-orange-400 group-hover:bg-orange-100 flex items-center justify-center transition-all shrink-0">
                    <svg class="w-4 h-4 text-white group-hover:text-orange-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
                <div class="text-left">
                    <div class="text-xs font-bold text-orange-800 group-hover:text-white">Hold</div>
                    <div class="text-[10px] text-orange-600 group-hover:text-orange-100">Ticket temporarily on hold</div>
                </div>
                <svg class="ml-auto w-4 h-4 text-orange-300 group-hover:text-white" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>
        </div>
        <div class="px-4 pb-4">
            <button onclick="closeSendStatusModal()" class="w-full py-2 text-xs text-gray-400 hover:text-gray-600 transition-all">Cancel</button>
        </div>
    </div>
</div>

{{-- ── Confirm Send Modal (review To/Cc/message/status before sending) ──── --}}
<div id="confirmSendModal" class="hidden fixed inset-0 bg-black bg-opacity-50 z-[70] flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-lg shadow-2xl flex flex-col max-h-[85vh]">
        <div class="flex justify-between items-center px-5 py-3.5 border-b border-gray-100 flex-shrink-0">
            <div>
                <h3 class="text-sm font-bold text-gray-900">Confirm Send</h3>
                <p class="text-[11px] text-gray-400 mt-0.5">Review before sending</p>
            </div>
            <button onclick="closeConfirmSendModal()" class="w-7 h-7 flex items-center justify-center rounded-lg bg-gray-100 text-gray-500 hover:bg-red-700 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="px-5 py-4 flex-1 overflow-y-auto space-y-3">
            <div>
                <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">To</span>
                <p id="confirmSendTo" class="text-xs text-gray-800 break-words">-</p>
            </div>
            <div>
                <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Cc</span>
                <p id="confirmSendCc" class="text-xs text-gray-800 break-words">-</p>
            </div>
            <div>
                <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Message</span>
                <div id="confirmSendMessage" class="text-xs text-gray-800 border border-gray-200 rounded-lg px-3 py-2 max-h-40 overflow-y-auto bg-gray-50"></div>
            </div>
            <div>
                <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Status</span>
                <span id="confirmSendStatusBadge" class="sb-badge">-</span>
            </div>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 flex-shrink-0">
            <button onclick="closeConfirmSendModal()" class="px-4 py-2 text-xs font-semibold rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50 transition-all">Cancel</button>
            <button onclick="finalizeSend()" class="px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all">Send</button>
        </div>
    </div>
</div>

{{-- Helpdesk: Customer Mandays Review Modal (juga dipakai approver Level 1/2) --}}
@if((isset($isHelpdesk) && $isHelpdesk) || !empty($isMandaysApproverPanel) || !empty($isMandaysFinalizerPanel))
<div id="hdMandaysModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-5xl shadow-2xl flex flex-col max-h-[90vh]">
        <div class="flex justify-between items-center px-6 py-5 border-b border-gray-200 flex-shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Review Mandays Proposal</h3>
                <p class="text-xs text-gray-500 mt-0.5">Status: <span id="hdMandaysStatusLabel">-</span></p>
            </div>
            <button onclick="closeHdMandaysModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-6">
            <div id="hdMandaysLoading" class="py-10 text-center">
                <i class="fas fa-spinner fa-spin text-xl primary-text opacity-60 mb-2 block"></i>
                <p class="text-xs text-gray-400">Loading proposal...</p>
            </div>
            {{-- Banner area: shown for approved / customer-rejected states --}}
            <div id="hdMandaysBanner" class="hidden mb-4 rounded-lg px-4 py-3 text-sm font-medium items-start gap-3"></div>
            <div id="hdMandaysContent" class="hidden">
                {{-- Rejection reason (shown when customer rejected) --}}
                <div id="hdRejectionReasonWrap" class="hidden mb-4 p-3 bg-red-50 border border-red-200 rounded-lg">
                    <p class="text-xs font-semibold text-red-700 mb-1">Customer Rejection Reason:</p>
                    <p id="hdRejectionReasonText" class="text-xs text-red-800"></p>
                </div>
                @if($hdCanEditDesc || $hdCanEditNotes)
                <div id="hdMetaFieldsWrap" class="hidden mb-4 space-y-3">
                    @if($hdCanEditDesc)
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Description</label>
                        <textarea id="hdDescriptionInput" rows="3" maxlength="255"
                            oninput="this.style.height='auto';this.style.height=this.scrollHeight+'px'"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-800 resize-y break-words"
                            placeholder="Proposal description..."></textarea>
                    </div>
                    @endif
                    @if($hdCanEditNotes)
                    <div>
                        <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Proposal Notes</label>
                        <textarea id="hdProposalNotesInput" rows="2" maxlength="2000"
                            class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-800 resize-none"
                            placeholder="Notes for this proposal..."></textarea>
                    </div>
                    @endif
                </div>
                @endif
                <div class="overflow-x-auto mb-4">
                    <table class="w-full text-xs border-collapse">
                        <thead id="hdMandaysHead"></thead>
                        <tbody id="hdMandaysBody"></tbody>
                        <tfoot id="hdMandaysFoot"></tfoot>
                    </table>
                </div>
                {{-- Approval bertingkat: jejak Level 1/2 + catatan keputusan --}}
                <div id="hdApprovalTrailWrap" class="hidden mb-4">
                    <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-2">Approval Trail</p>
                    <div id="hdApprovalTrail"></div>
                </div>
                {{-- Kirim ke customer (tampil langsung selama tombol Send to Customer / Revise & Resend ada):
                     dokumen dari Deliverables (opsional) + pesan untuk customer yang tampil di chat & email --}}
                <div id="hdSendPanel" class="hidden mb-4 p-3 bg-gray-50 border border-gray-200 rounded-lg">
                    <p class="text-xs font-semibold text-gray-800 mb-2">For the Customer <span class="font-normal text-gray-500">(sent with Send to Customer)</span></p>
                    <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">
                        Attach Documents <span class="normal-case font-normal text-gray-400">(optional, from Deliverables)</span>
                    </p>
                    <div id="hdDocsList" class="space-y-1 text-xs mb-3"></div>
                    <label class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">
                        Message to Customer <span class="normal-case font-normal text-gray-400">(optional, shown in the chat and email)</span>
                    </label>
                    <textarea id="hdSendMessage" rows="3" maxlength="2000"
                        class="w-full px-3 py-2 border border-gray-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-800 resize-y"
                        placeholder="For example: Attached is the CR Form for this proposal. Please review it."></textarea>
                </div>
                {{-- Reject level aktif: alasan wajib, kembali ke PIC --}}
                <div id="hdRejectConfirmWrap" class="hidden mt-4 p-3 bg-red-50 border border-red-200 rounded-lg">
                    <p class="text-xs font-semibold text-red-700 mb-2">Reject Proposal - Confirmation</p>
                    <label class="text-xs font-medium text-red-700">Reason for PIC <span class="text-gray-500 font-normal">(required, at least 5 characters)</span></label>
                    <textarea id="hdRejectNotes" rows="2" maxlength="1000" class="mt-1 w-full px-3 py-2 border border-red-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-500" placeholder="Explain why you are rejecting this proposal..."></textarea>
                    <div class="flex gap-2 mt-2 justify-end">
                        <button type="button" onclick="hdRejectAbort()" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">Back</button>
                        <button type="button" id="hdBtnRejectConfirm" onclick="hdLevelRejectConfirm()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Confirm Reject</button>
                    </div>
                </div>
                <div id="hdSentDocsWrap" class="hidden mb-4">
                    <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Documents Sent</p>
                    <ul id="hdSentDocs" class="space-y-1 text-xs"></ul>
                </div>
                {{-- Cancel confirm section (shown when clicking "Cancel Proposal") --}}
                <div id="hdCancelConfirmWrap" class="hidden mt-4 p-3 bg-red-50 border border-red-200 rounded-lg">
                    <p class="text-xs font-semibold text-red-700 mb-2">Cancel Proposal - Confirmation</p>
                    <label class="text-xs font-medium text-red-700">Reason / Notes for PIC <span class="text-gray-500 font-normal">(optional)</span></label>
                    <textarea id="hdCancelNotes" rows="2" class="mt-1 w-full px-3 py-2 border border-red-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-500" placeholder="Explain why you are canceling this proposal..."></textarea>
                    <div class="flex gap-2 mt-2 justify-end">
                        <button type="button" onclick="hdCancelAbort()" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">Back</button>
                        <button type="button" onclick="hdCancelConfirm()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Confirm Cancel</button>
                    </div>
                </div>
            </div>
        </div>
        <div id="hdMandaysFooter" class="px-6 py-4 border-t border-gray-200 flex flex-wrap gap-2 justify-between items-center flex-shrink-0">
            <div class="flex items-center gap-3">
                <div class="text-xs text-gray-500">Total: <strong id="hdTotalDisplay">0</strong> mandays</div>
                <button id="hdBtnCancel" onclick="hdShowCancelConfirm()" class="hidden px-4 py-2 bg-red-100 text-red-700 text-xs font-semibold rounded-lg hover:bg-red-200 border border-red-300">Cancel Proposal</button>
            </div>
            <div class="flex flex-wrap gap-2">
                <button id="hdBtnSaveDraft"     onclick="hdSaveDraft()"         class="hidden inline-flex items-center px-4 py-2 bg-white text-gray-700 text-xs font-semibold rounded-lg hover:bg-gray-50 border border-gray-300 transition-all duration-200">Save Draft</button>
                <button id="hdBtnSendToChat"    onclick="hdSubmitToChat()"      class="hidden inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Send to Customer</button>
                <button id="hdBtnReviseResend"  onclick="hdReviseResend()"      class="hidden inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Revise &amp; Resend</button>
                <button id="hdBtnLevelReject"   onclick="hdLevelReject()"       class="hidden inline-flex items-center px-4 py-2 bg-red-100 text-red-700 text-xs font-semibold rounded-lg hover:bg-red-200 border border-red-300">Reject</button>
                <button id="hdBtnLevelApprove"  onclick="hdLevelApprove()"      class="hidden inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Approve</button>
                <button id="hdBtnFinalApprove"  onclick="hdFinalApprove()"      class="hidden inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Approve</button>
                <button id="hdBtnNewProposal"   onclick="hdCreateNewProposal()" class="hidden inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Create New Proposal</button>
            </div>
        </div>
    </div>
</div>
@endif

{{-- ============================================================ --}}
{{-- Mandays: Version List Modal (shared: PIC / Helpdesk / Head)  --}}
{{-- ============================================================ --}}
<div id="mandaysVersionListModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-6xl shadow-2xl flex flex-col" style="max-height:90vh;">
        <div class="flex justify-between items-center px-6 py-5 border-b border-gray-200 flex-shrink-0">
            <div>
                <h3 class="text-base font-bold text-gray-900">Mandays Proposal</h3>
                <p class="text-xs text-gray-500 mt-0.5">All proposal versions submitted to customer</p>
            </div>
            <button onclick="closeMandaysVersionList()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto px-6 py-4">
            <div id="mandaysVersionListLoading" class="py-10 text-center">
                <i class="fas fa-spinner fa-spin text-xl primary-text opacity-60 mb-2 block"></i>
                <p class="text-xs text-gray-400">Loading proposal history...</p>
            </div>
            <div id="mandaysVersionListEmpty" class="hidden py-12 text-center">
                <div class="inline-flex items-center justify-center w-12 h-12 rounded-full bg-gray-100 mb-3">
                    <svg class="w-6 h-6 text-gray-300" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" /></svg>
                </div>
                <p class="text-sm font-semibold text-gray-600">No proposals yet</p>
                <p class="text-xs text-gray-400 mt-0.5">PIC has not submitted any mandays for this ticket.</p>
            </div>
            <div id="mandaysVersionListWrap" class="hidden">
                <table class="w-full text-xs border-collapse table-fixed">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="px-3 py-2.5 text-center font-semibold text-gray-500 border border-gray-200 whitespace-nowrap" style="width:64px;">Ver.</th>
                            <th class="px-3 py-2.5 text-left font-semibold text-gray-500 border border-gray-200 " style="width:32%;">Description</th>
                            <th class="px-3 py-2.5 text-left font-semibold text-gray-500 border border-gray-200 " style="width:24%;">Notes</th>
                            <th class="px-3 py-2.5 text-center font-semibold text-gray-500 border border-gray-200 " style="width:128px;">Status</th>
                            <th class="px-3 py-2.5 text-center font-semibold text-gray-500 border border-gray-200 " style="width:90px;">Total MD</th>
                            <th class="px-3 py-2.5 text-center font-semibold text-gray-500 border border-gray-200 " style="width:140px;">Last Updated</th>
                        </tr>
                    </thead>
                    <tbody id="mandaysVersionListBody"></tbody>
                </table>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex items-center justify-between flex-shrink-0 gap-3">
            <p class="text-[10px] text-gray-400 flex items-center gap-1">
                <svg class="w-3 h-3" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0 0 13.5 3h-6a2.25 2.25 0 0 0-2.25 2.25v13.5A2.25 2.25 0 0 0 7.5 21h6a2.25 2.25 0 0 0 2.25-2.25V15m3 0 3-3m0 0-3-3m3 3H9"/></svg>
                Click a row to view version detail
            </p>
            @if($isPicCustomerMandays)
            <button id="mandaysVersionBtnNewPropose" onclick="mandaysVersionNewPropose()" class="hidden inline-flex items-center gap-1.5 px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/></svg>
                New Proposal
            </button>
            @endif
        </div>
    </div>
</div>

{{-- ============================================================ --}}
{{-- Mandays: Version Detail Modal (read-only view per version)   --}}
{{-- ============================================================ --}}
<div id="mandaysVersionDetailModal" class="hidden fixed inset-0 bg-black/50 z-[60] flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-5xl shadow-2xl flex flex-col max-h-[90vh]">
        <div class="flex justify-between items-center px-6 py-5 border-b border-gray-200 flex-shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Mandays Proposal - <span id="mvdVersionLabel">Version -</span></h3>
                <p class="text-xs text-gray-500 mt-0.5">
                    Status: <span id="mvdStatusLabel" class="font-semibold">-</span>
                    &nbsp;|&nbsp; Proposed by: <span id="mvdProposedBy">-</span>
                </p>
            </div>
            <button onclick="closeMandaysVersionDetail()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-6">
            <div id="mvdLoading" class="py-10 text-center">
                <i class="fas fa-spinner fa-spin text-xl primary-text opacity-60 mb-2 block"></i>
                <p class="text-xs text-gray-400">Loading version detail...</p>
            </div>
            <div id="mvdContent" class="hidden">
                {{-- Description & Notes --}}
                <div class="mb-4 grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="bg-gray-50 rounded-lg px-4 py-3">
                        <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Description</p>
                        <p id="mvdDescription" class="text-xs text-gray-800 whitespace-pre-line break-words">-</p>
                    </div>
                    <div class="bg-gray-50 rounded-lg px-4 py-3">
                        <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Notes</p>
                        <p id="mvdNotes" class="text-xs text-gray-800 whitespace-pre-line break-words">-</p>
                    </div>
                </div>
                {{-- Cancel/rejection info if any --}}
                <div id="mvdInfoBanner" class="hidden mb-4 p-3 rounded-lg text-xs"></div>
                {{-- Matrix table (read-only) --}}
                <div class="overflow-x-auto">
                    <table class="w-full text-xs border-collapse">
                        <thead id="mvdTableHead"></thead>
                        <tbody id="mvdTableBody"></tbody>
                        <tfoot id="mvdTableFoot"></tfoot>
                    </table>
                </div>
                <div class="mt-3 text-xs text-gray-500 text-right">Total: <strong id="mvdTotal">0</strong> mandays</div>
                {{-- Approval Trail (approval bertingkat Level 1 → Level 2) --}}
                <div id="mvdTrailWrap" class="hidden mt-4">
                    <p class="text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-2">Approval Trail</p>
                    <div id="mvdTrail"></div>
                </div>
                {{-- Cancel confirm section (shown when clicking "Cancel This Version") --}}
                <div id="mvdCancelConfirmWrap" class="hidden mt-4 p-3 bg-red-50 border border-red-200 rounded-lg">
                    <p class="text-xs font-semibold text-red-700 mb-2">Cancel This Version - Confirmation</p>
                    <label class="text-xs font-medium text-red-700">Reason / Notes <span class="text-gray-500 font-normal">(optional)</span></label>
                    <textarea id="mvdCancelNotes" rows="2" class="mt-1 w-full px-3 py-2 border border-red-300 rounded-lg text-xs focus:outline-none focus:ring-2 focus:ring-red-500" placeholder="Explain why you are canceling this version..."></textarea>
                    <div class="flex gap-2 mt-2 justify-end">
                        <button type="button" onclick="mvdCancelAbort()" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-sm font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">Back</button>
                        <button type="button" onclick="mvdCancelConfirm()" class="inline-flex items-center px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">Confirm Cancel</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex justify-between items-center flex-shrink-0 gap-3">
            <button onclick="closeMandaysVersionDetail()" class="inline-flex items-center px-4 py-2 bg-white text-gray-700 text-xs font-semibold rounded-lg border border-gray-300 hover:bg-gray-50 transition-all duration-200">
                &larr; Back to List
            </button>
            {{-- Only PIC: button to open edit modal if this version is still a draft --}}
            @if($isPicCustomerMandays)
            <button id="mvdBtnEditDraft" onclick="mvdOpenEditDraft()" class="hidden inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                Edit Draft
            </button>
            @endif
            {{-- Helpdesk / approver level aktif / penyetuju Level 2: buka modal review untuk versi yang sedang berjalan --}}
            @if($canOpenMandaysReview)
            <button id="mvdBtnHdReview" onclick="mvdOpenHdReview()" class="hidden inline-flex items-center px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                Review This Version
            </button>
            @endif
            @if($isHelpdeskMandays)
            {{-- Cancel this specific version - including an older one already superseded
                 by a newer version, which is always already-approved (gated by
                 ticket.review-mandays.cancel-approved on top of the base cancel permission). --}}
            <button id="mvdBtnCancel" onclick="mvdShowCancelConfirm()" class="hidden inline-flex items-center px-4 py-2 bg-white border border-red-300 text-red-600 text-xs font-semibold rounded-lg hover:bg-red-50 transition-all duration-200">
                Cancel This Version
            </button>
            @endif
        </div>
    </div>
</div>

{{-- Delivery Support Head: Resolution Days Modal --}}
@if(isset($isHead) && $isHead)
<div id="headResolutionModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-2xl shadow-2xl flex flex-col max-h-[90vh]">
        <div class="flex justify-between items-center px-6 py-5 border-b border-gray-200 flex-shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Review Resolution Days</h3>
                <p class="text-xs text-gray-500 mt-0.5">Status: <span id="headResolutionStatusLabel">-</span></p>
            </div>
            <button onclick="closeHeadResolutionModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-6">
            <div id="headresolutionLoading" class="py-10 text-center">
                <i class="fas fa-spinner fa-spin text-xl primary-text opacity-60 mb-2 block"></i>
                <p class="text-xs text-gray-400">Loading resolution days proposal...</p>
            </div>
            <div id="headResolutionStatusBanner" class="hidden mb-4 p-3 rounded-lg text-sm"></div>
            <div id="headResolutionContent" class="hidden">
                <table class="w-full text-xs border-collapse mb-4">
                    <thead>
                        <tr class="bg-gray-50">
                            <th class="px-3 py-2 text-left font-semibold text-gray-600 border border-gray-200">Name</th>
                            <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-14" title="Days - working days">Days</th>
                            <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-16" title="Additional Days proposed by PIC">Add.</th>
                            <th class="px-3 py-2 text-left font-semibold text-gray-600 border border-gray-200">Notes</th>
                            <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-20" title="Enter approved days for each employee (out of the proposed Days)">Approved Days</th>
                            <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-20" title="Enter approved additional for each employee">Approve Add.</th>
                            <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-20" title="Total Days = Approved Days + Approved Additional">Total Days</th>
                        </tr>
                    </thead>
                    <tbody id="headresolutionBody"></tbody>
                    <tfoot>
                        <tr class="bg-gray-50 font-bold">
                            <td class="px-3 py-2 border border-gray-200 text-right text-xs">Total</td>
                            <td class="px-3 py-2 border border-gray-200 text-center" id="headFooterDays">0</td>
                            <td class="px-3 py-2 border border-gray-200 text-center" id="headFooterAdd">0</td>
                            <td class="px-3 py-2 border border-gray-200"></td>
                            <td class="px-3 py-2 border border-gray-200 text-center" id="headFooterApprovedDays">0</td>
                            <td class="px-3 py-2 border border-gray-200 text-center" id="headFooterApproveAdd">0</td>
                            <td class="px-3 py-2 border border-gray-200 text-center" id="headResolutionTotal">0</td>
                        </tr>
                    </tfoot>
                </table>
                <div id="headProposedBy" class="text-xs text-gray-500 mb-1"></div>
                <div id="headResolutionNoteWrap" class="hidden p-3 bg-gray-50 rounded-lg text-xs text-gray-600 mb-3"></div>
            </div>
        </div>
        <div id="headResolutionFooter" class="px-6 py-4 border-t border-gray-200 flex items-center justify-between flex-shrink-0">
            <p id="headResolutionFooterHint" class="text-xs text-gray-400">Edit "Approved Days" / "Approve Add." then save to approve.</p>
            <button id="headBtnApprove" onclick="headResolutionApprove()" class="inline-flex items-center gap-1.5 px-4 py-2 primary-gradient text-white text-xs font-semibold rounded-lg hover:opacity-90 transition-all duration-200 disabled:opacity-50 disabled:cursor-not-allowed">
                <svg class="w-3.5 h-3.5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                Save Approval
            </button>
        </div>
    </div>
</div>
@endif

{{-- Delivery Support Head: Customer Mandays View-Only Modal --}}
@if(isset($isHead) && $isHead)
<div id="headCustomerMandaysModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-2xl shadow-2xl flex flex-col max-h-[90vh]">
        <div class="flex justify-between items-center px-6 py-5 border-b border-gray-200 flex-shrink-0">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Customer Mandays Proposal</h3>
                <p class="text-xs text-gray-500 mt-0.5">View Only - Status: <span id="headCustMandaysStatus">-</span></p>
            </div>
            <button onclick="closeHeadCustomerMandaysModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="flex-1 overflow-y-auto p-6">
            <div id="headCustMandaysLoading" class="py-10 text-center">
                <i class="fas fa-spinner fa-spin text-xl primary-text opacity-60 mb-2 block"></i>
                <p class="text-xs text-gray-400">Loading customer proposal...</p>
            </div>
            <div id="headCustMandaysContent" class="hidden space-y-4">
                <div id="headCustMandaysEmpty" class="hidden text-center text-sm text-gray-400 py-4">No proposal submitted yet.</div>
                <div id="headCustMandaysTable" class="hidden overflow-x-auto">
                    <table class="w-full text-xs border-collapse">
                        <thead>
                            <tr class="bg-gray-50">
                                <th class="px-3 py-2 text-left font-semibold text-gray-600 border border-gray-200">Activity</th>
                                <th class="px-3 py-2 text-left font-semibold text-gray-600 border border-gray-200">Module</th>
                                <th class="px-3 py-2 text-center font-semibold text-gray-600 border border-gray-200 w-16">Mandays</th>
                            </tr>
                        </thead>
                        <tbody id="headCustMandaysBody"></tbody>
                        <tfoot>
                            <tr class="bg-gray-50 font-bold">
                                <td colspan="2" class="px-3 py-2 border border-gray-200 text-right text-xs">Total</td>
                                <td class="px-3 py-2 border border-gray-200 text-center" id="headCustMandaysTotal">0</td>
                            </tr>
                        </tfoot>
                    </table>
                    <div id="headCustMandaysNotes" class="hidden mt-3 p-3 bg-gray-50 rounded-lg text-xs text-gray-600"></div>
                </div>
            </div>
        </div>
        <div class="px-6 py-4 border-t border-gray-200 flex justify-end flex-shrink-0">
        </div>
    </div>
</div>
@endif
{{-- ===== END MANDAYS MODALS ===== --}}

{{-- ===== MEETING MODAL ===== --}}
@if($can('ticket.meeting'))
<div id="meetingModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4 overflow-y-auto">
    <div id="meetingModalCard" class="bg-white rounded-2xl shadow-2xl w-full max-w-md sm:w-auto sm:max-w-[95vw] my-auto max-h-[92vh] flex flex-col">
        {{-- Header --}}
        <div id="meetingModalHeader" class="flex items-center justify-between px-6 py-4 rounded-t-2xl">
            <div class="flex items-center gap-3">
                <div id="meetingModalIconWrap" class="w-9 h-9 rounded-full flex items-center justify-center flex-shrink-0">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.069A1 1 0 0121 8.868v6.264a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                    </svg>
                </div>
                <span id="meetingPanelTitle" class="text-base font-semibold"></span>
            </div>
            <button onclick="closeMeetingPanel()" class="text-gray-400 hover:text-gray-600 transition-colors p-1">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        {{-- Body - To/CC on the left, schedule on the right; notes span the full width below the split --}}
        <div class="flex-1 overflow-y-auto px-6 pb-2 space-y-4">
        <div class="flex flex-col sm:flex-row sm:gap-6 sm:items-start">
        {{-- Left column: recipients - this column and the modal widen sideways as chips fill --}}
        <div id="meetingRecipientsCol" class="space-y-3 w-full sm:flex-shrink-0">
            {{-- To --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1.5">To</label>
                <div id="meetingToDropZone"
                     class="flex flex-col border border-gray-300 rounded-xl bg-white cursor-text focus-within:ring-2 focus-within:ring-purple-300 transition-all"
                     onclick="document.getElementById('meetingToInput').focus()">
                    <div id="meetingToTagsContainer" class="flex flex-wrap gap-1 items-center px-2.5 pt-1.5 empty:pt-0 overflow-y-auto"></div>
                    <div class="relative flex-shrink-0 px-2.5 py-1.5">
                        <input type="text" id="meetingToInput"
                               placeholder="Add an email then press Enter…"
                               class="text-sm border-none bg-transparent outline-none w-full placeholder-gray-300 py-0.5"
                               onkeydown="handleMeetingRecipientKeydown(event,'to')"
                               onblur="handleMeetingRecipientBlur('to')"
                               onpaste="handleMeetingRecipientPaste(event,'to')">
                    </div>
                </div>
            </div>
            {{-- CC --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1.5">
                    CC <span class="text-gray-400 font-normal">(optional)</span>
                </label>
                <div id="meetingCcDropZone"
                     class="flex flex-col border border-gray-300 rounded-xl bg-white cursor-text focus-within:ring-2 focus-within:ring-purple-300 transition-all"
                     onclick="document.getElementById('meetingCcInput').focus()">
                    <div id="meetingCcTagsContainer" class="flex flex-wrap gap-1 items-center px-2.5 pt-1.5 empty:pt-0 overflow-y-auto"></div>
                    <div class="relative flex-shrink-0 px-2.5 py-1.5">
                        <input type="text" id="meetingCcInput"
                               placeholder="Add an email then press Enter…"
                               class="text-sm border-none bg-transparent outline-none w-full placeholder-gray-300 py-0.5"
                               onkeydown="handleMeetingRecipientKeydown(event,'cc')"
                               onblur="handleMeetingRecipientBlur('cc')"
                               onpaste="handleMeetingRecipientPaste(event,'cc')">
                    </div>
                </div>
                <p class="mt-1 text-xs text-gray-400">Automatically filled with the same To/CC used last time on this ticket.</p>
            </div>
        </div>
        {{-- Right column: template, schedule & link - fixed width, never squeezed --}}
        <div class="space-y-3 w-full mt-4 pt-4 border-t border-gray-100 sm:mt-0 sm:pt-0 sm:border-t-0 sm:border-l sm:border-gray-100 sm:pl-6 sm:w-[20rem] sm:flex-shrink-0">
            {{-- Meeting Template --}}
            <div>
                <label class="block text-sm font-medium text-gray-700 mb-1.5">Use Template</label>
                <div class="custom-dd relative w-full" data-onchange="onMeetingTemplateSelect" data-fixed="true">
                    <button type="button" class="custom-dd-btn w-full flex items-center justify-between gap-1 px-3 py-2.5 border border-gray-300 rounded-xl text-sm bg-white hover:border-gray-400 transition-all">
                        <span class="custom-dd-label text-gray-500">No template</span>
                        <svg class="custom-dd-arrow w-4 h-4 text-gray-400 transition-all duration-200 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <input type="hidden" id="meetingTemplateSelect" value="">
                    <div id="meetingTemplatePanel" class="custom-dd-panel hidden absolute top-full left-0 right-0 mt-1 bg-white rounded-xl shadow-2xl border border-gray-100 z-[9999] py-1.5 overflow-y-auto" style="max-height:240px;">
                        <button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">No template (clear)</button>
                    </div>
                </div>
            </div>
            {{-- Schedule + link --}}
            <div id="meetingLinkWrap">
                {{-- Time --}}
                <label id="meetingTimesLabel" class="block text-sm font-medium text-gray-700 mb-2">
                    Meeting Time
                </label>

                {{-- Start: date + time --}}
                <div id="meetingStartRow" class="mb-2">
                    <p class="text-xs text-gray-400 mb-1.5 font-medium tracking-wide uppercase">Start</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div class="relative overflow-hidden flex items-center gap-2 px-3 py-2.5 border border-gray-300 rounded-xl bg-white focus-within:ring-2 focus-within:ring-purple-300 focus-within:border-purple-400 transition-all">
                            <svg class="w-4 h-4 text-purple-400 flex-shrink-0 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <input id="meetingStartDate" type="date"
                                class="flex-1 text-sm bg-transparent focus:outline-none text-gray-700 min-w-0">
                        </div>
                        <div class="relative overflow-hidden flex items-center gap-2 px-3 py-2.5 border border-gray-300 rounded-xl bg-white focus-within:ring-2 focus-within:ring-purple-300 focus-within:border-purple-400 transition-all">
                            <svg class="w-4 h-4 text-purple-400 flex-shrink-0 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <input id="meetingStartHour" type="time"
                                class="flex-1 text-sm bg-transparent focus:outline-none text-gray-700 min-w-0">
                        </div>
                    </div>
                </div>

                {{-- End: date + time --}}
                <div class="mb-3">
                    <p class="text-xs text-gray-400 mb-1.5 font-medium tracking-wide uppercase">End</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <div class="relative overflow-hidden flex items-center gap-2 px-3 py-2.5 border border-gray-300 rounded-xl bg-white focus-within:ring-2 focus-within:ring-purple-300 focus-within:border-purple-400 transition-all">
                            <svg class="w-4 h-4 text-purple-400 flex-shrink-0 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <input id="meetingEndDate" type="date"
                                class="flex-1 text-sm bg-transparent focus:outline-none text-gray-700 min-w-0">
                        </div>
                        <div class="relative overflow-hidden flex items-center gap-2 px-3 py-2.5 border border-gray-300 rounded-xl bg-white focus-within:ring-2 focus-within:ring-purple-300 focus-within:border-purple-400 transition-all">
                            <svg class="w-4 h-4 text-purple-400 flex-shrink-0 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                            </svg>
                            <input id="meetingEndHour" type="time"
                                class="flex-1 text-sm bg-transparent focus:outline-none text-gray-700 min-w-0">
                        </div>
                    </div>
                </div>

                {{-- Link --}}
                <div id="meetingLinkSection">
                    <label class="block text-sm font-medium text-gray-700 mb-1.5">
                        Meeting Link
                        <span class="text-gray-400 font-normal">(optional)</span>
                    </label>
                    <div class="flex items-center gap-2 px-3 py-2.5 border border-gray-300 rounded-xl bg-white focus-within:ring-2 focus-within:ring-purple-300 transition-all">
                        <svg class="w-4 h-4 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1"/>
                        </svg>
                        <input id="meetingLink" type="url"
                            class="flex-1 text-sm bg-transparent focus:outline-none"
                            placeholder="https://meet.google.com/… or https://zoom.us/…">
                    </div>
                    <p class="mt-1 text-xs text-gray-400">The time and link will be emailed to the customer</p>
                </div>
            </div>
        </div>
        </div>

        {{-- Notes - full width, outside the split so it keeps a comfortable size --}}
        <div>
            <label id="meetingNotesLabel" class="block text-sm font-medium text-gray-700 mb-1.5"></label>
            <textarea id="meetingNotes" rows="5"
                class="w-full px-3 py-2.5 text-sm leading-relaxed border border-gray-300 rounded-xl resize-y min-h-[8rem] max-h-[24rem] focus:outline-none focus:ring-2 focus:ring-offset-0 transition-all bg-white"
                placeholder="News, editorial info, meeting invitation details, or other supplementary notes…"></textarea>
        </div>

        {{-- Save as template --}}
        <div class="pt-1">
            <label class="flex items-center gap-2 text-sm text-gray-600 cursor-pointer select-none">
                <input type="checkbox" id="saveAsTemplateCheckbox" class="rounded border-gray-300 text-purple-600 focus:ring-purple-400" onchange="toggleSaveTemplateFields()">
                Save as template
            </label>
            <div id="saveTemplateFields" class="hidden mt-2 space-y-2">
                <input id="templateNameInput" type="text" placeholder="Template name, e.g. Weekly Support Sync"
                    class="w-full px-3 py-2 text-sm border border-gray-300 rounded-xl focus:outline-none focus:ring-2 focus:ring-purple-300">
                <p class="text-xs text-gray-400">This template can only be used on this ticket.</p>
            </div>
        </div>
        </div>

        {{-- Footer --}}
        <div class="flex justify-end gap-3 px-6 py-4">
            <button onclick="closeMeetingPanel()"
                class="px-4 py-2 text-sm text-gray-600 bg-white border border-gray-200 rounded-xl hover:bg-gray-50 transition-all font-medium">
                Cancel
            </button>
            <button id="meetingConfirmBtn" onclick="confirmMeeting()"
                class="px-5 py-2 text-sm font-semibold text-white rounded-xl transition-all">
            </button>
        </div>
    </div>
</div>
@endif
{{-- ===== END MEETING MODAL ===== --}}

{{-- ===== CONFIRM MEETING MODAL - review sebelum undangan benar-benar dikirim ===== --}}
@if($can('ticket.meeting'))
<div id="confirmMeetingModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-xl w-full max-w-lg shadow-2xl flex flex-col max-h-[85vh]">
        <div class="flex justify-between items-center px-5 py-3.5 border-b border-gray-100 flex-shrink-0">
            <div>
                <h3 class="text-sm font-bold text-gray-900">Confirm Meeting Invitation</h3>
                <p class="text-[11px] text-gray-400 mt-0.5">Review before sending</p>
            </div>
            <button onclick="closeConfirmMeetingModal()" class="w-7 h-7 flex items-center justify-center rounded-lg bg-gray-100 text-gray-500 hover:bg-red-700 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="px-5 py-4 flex-1 overflow-y-auto space-y-3">
            <div>
                <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">To</span>
                <p id="confirmMeetingTo" class="text-xs text-gray-800 break-words">-</p>
            </div>
            <div>
                <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Cc</span>
                <p id="confirmMeetingCc" class="text-xs text-gray-800 break-words">-</p>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Start</span>
                    <p id="confirmMeetingStart" class="text-xs text-gray-800">-</p>
                </div>
                <div>
                    <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">End</span>
                    <p id="confirmMeetingEnd" class="text-xs text-gray-800">-</p>
                </div>
            </div>
            <div>
                <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Meeting Link</span>
                <p id="confirmMeetingLink" class="text-xs text-purple-600 break-all">-</p>
            </div>
            <div>
                <span class="block text-[10px] font-semibold text-gray-500 uppercase tracking-wide mb-1">Message / Notes</span>
                <div id="confirmMeetingNotes" class="text-xs text-gray-800 border border-gray-200 rounded-lg px-3 py-2 max-h-40 overflow-y-auto bg-gray-50 whitespace-pre-wrap">-</div>
            </div>
        </div>
        <div class="px-5 py-4 border-t border-gray-100 flex justify-end gap-2 flex-shrink-0">
            <button onclick="closeConfirmMeetingModal()" class="px-4 py-2 text-xs font-semibold rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50 transition-all">Edit</button>
            <button id="confirmMeetingSendBtn" onclick="finalizeMeetingSend()" class="px-4 py-2 bg-purple-500 hover:bg-purple-600 text-white text-xs font-semibold rounded-lg transition-all">Send Invitation</button>
        </div>
    </div>
</div>
@endif
{{-- ===== END CONFIRM MEETING MODAL ===== --}}

<script>
    const ticketId                    = {{ $ticket->ticket_id }};
    const userRoleIds                 = {!! json_encode($user->role_ids) !!};
    const userRole                    = userRoleIds[0] ?? 0;
    let inMeeting                     = {{ $inMeeting ? 'true' : 'false' }};
    const EC_ADMINISTRATOR_ROLE       = {{ \App\Enums\RoleId::EC_ADMINISTRATOR->value }};
    const DELIVERY_SUPPORT_USER_ROLE  = {{ \App\Enums\RoleId::DELIVERY_SUPPORT_USER->value }};
    const EC_USER_ROLE                = {{ \App\Enums\RoleId::EC_USER->value }};
    const DELIVERY_HELPDESK_ROLE      = {{ \App\Enums\RoleId::DELIVERY_HELPDESK->value }};
    const DELIVERY_RPMO_HEAD_ROLE     = {{ \App\Enums\RoleId::DELIVERY_RPMO_HEAD->value }};
    const canViewMyTicketTab          = {{ $can('room-chat.tab-my-ticket') ? 'true' : 'false' }};
    const ticketCustomerId            = {{ $ticket->customer_id ?? 'null' }};
    const currentUserId               = {{ $user->id ?? 'null' }};
    const DRAFT_KEY                   = `ticket_draft_${ticketId}_${currentUserId}`;
    const ticketChannel = @json($ticket->channel ?? 'web');
    let assignedDsId   = {{ isset($deliverySupport) && $deliverySupport ? $deliverySupport->id : 'null' }};
    const currentTicketLeadId   = {{ $ticket->ticket_lead_id ?? 'null' }};
    const currentTicketLeadName = @json($ticket->ticketLead?->basicData ? trim(($ticket->ticketLead->basicData->first_name ?? '') . ' ' . ($ticket->ticketLead->basicData->last_name ?? '')) : null);
    const assignedDsName = @json(isset($deliverySupport) && $deliverySupport ? $deliverySupport->name : null);
    const assignedDsType = @json(isset($deliverySupport) && $deliverySupport ? $deliverySupport->type : null);
    let quillEditor     = null;

    // â"€â"€ Reply-to state (WhatsApp-style internal note reply) â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
    let replyToId = null;

    function setReplyTo(msgId, senderName, msgText) {
        replyToId = msgId;
        document.getElementById('replyContextName').textContent = senderName;
        document.getElementById('replyContextText').textContent = msgText || '(no text)';
        document.getElementById('replyContextBar').classList.remove('hidden');
        quillEditor && quillEditor.focus();
    }

    function cancelReply() {
        replyToId = null;
        document.getElementById('replyContextBar').classList.add('hidden');
    }

    // ── Initiate Email Mode (untuk non-email tickets) ─────────────────────────

    let _emailInitMode = false;

    function showEmailInitMode() {
        _emailInitMode = true;
        const toRow     = document.getElementById('toRow');
        const ccRow     = document.getElementById('ccRow');
        const btnStart  = document.getElementById('btnStartEmailThread');
        const btnSend   = document.getElementById('btnSendInitEmail');
        const btnCancel = document.getElementById('btnCancelInitEmail');

        if (toRow)     toRow.style.display = '';
        if (ccRow)     ccRow.style.display = '';
        if (btnStart)  btnStart.style.display = 'none';
        if (btnSend)   btnSend.classList.remove('hidden');
        if (btnCancel) btnCancel.classList.remove('hidden');

        toEmails = [];
        renderToTags();
        quillEditor && quillEditor.focus();
    }

    function hideEmailInitMode() {
        _emailInitMode = false;
        const toRow     = document.getElementById('toRow');
        const ccRow     = document.getElementById('ccRow');
        const btnStart  = document.getElementById('btnStartEmailThread');
        const btnSend   = document.getElementById('btnSendInitEmail');
        const btnCancel = document.getElementById('btnCancelInitEmail');

        if (toRow)     toRow.style.display = 'none';
        if (ccRow)     ccRow.style.display = 'none';
        if (btnStart)  btnStart.style.display = '';
        if (btnSend)   btnSend.classList.add('hidden');
        if (btnCancel) btnCancel.classList.add('hidden');

        toEmails = [];
        renderToTags();
    }

    async function doInitiateEmail() {
        const to = toEmails[0] ?? '';
        if (!to) { showNotification('Please enter a recipient email address in the To field.', 'error'); return; }

        commitToInput();
        commitCcInput();

        const rawHtml  = quillEditor ? quillEditor.root.innerHTML : '';
        const bodyHtml = trimQuillHtml(rawHtml);

        const btn = document.getElementById('btnSendInitEmail');
        if (btn) { btn.disabled = true; btn.innerHTML = '<svg class="animate-spin h-3 w-3 inline mr-1" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> Sending...'; }

        try {
            const ccStr = ccEmails.map(e => (typeof e === 'string' ? e : e.address)).join(', ');
            const res   = await fetch(`/api/tickets/${ticketId}/initiate-email`, {
                method:  'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type':     'application/json',
                    'Accept':           'application/json',
                    'X-CSRF-TOKEN':     document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ to, cc: ccStr, body: bodyHtml }),
            });

            const json = await res.json();
            if (json.success) {
                showNotification('Email sent successfully. The chat thread is now active.', 'success');
                setTimeout(() => location.reload(), 1200);
            } else {
                showNotification(json.message ?? 'Failed to send email.', 'error');
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-paper-plane text-[10px]"></i> Send First Email'; }
            }
        } catch (err) {
            showNotification('Error: ' + err.message, 'error');
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-paper-plane text-[10px]"></i> Send First Email'; }
        }
    }

    function scrollToMessage(msgId) {
        const el = document.querySelector(`[data-msg-id="${msgId}"]`);
        if (el) {
            el.scrollIntoView({ behavior: 'smooth', block: 'center' });
            el.classList.add('ring-2', 'ring-amber-400', 'rounded-lg');
            setTimeout(() => el.classList.remove('ring-2', 'ring-amber-400', 'rounded-lg'), 2000);
        }
    }

    // â"€â"€ Right panel toggle â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
    function toggleRightPanel() {
        const panel        = document.getElementById('rightSidePanel');
        const iconCollapse = document.getElementById('rightPanelIconCollapse');
        const iconExpand   = document.getElementById('rightPanelIconExpand');
        if (!panel) return;
        const isExpanded = panel.style.width !== '0px';
        panel.style.width    = isExpanded ? '0px'   : '288px';
        panel.style.opacity  = isExpanded ? '0'     : '1';
        panel.style.overflow = isExpanded ? 'hidden' : '';
        if (iconCollapse) iconCollapse.classList.toggle('hidden', !isExpanded);
        if (iconExpand)   iconExpand.classList.toggle('hidden', isExpanded);
    }

    // â"€â"€ Compose area collapse toggle â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
    function toggleReplyBox() {
        const inner    = document.getElementById('replyComposeInner');
        const iconDown = document.getElementById('replyToggleIconDown');
        const iconUp   = document.getElementById('replyToggleIconUp');
        if (!inner) return;
        const isExpanded = inner.style.maxHeight !== '0px';
        // 2000px harus sama dengan nilai awal inline style #replyComposeInner (lihat komentar di blade)
        inner.style.maxHeight = isExpanded ? '0px'   : '2000px';
        inner.style.opacity   = isExpanded ? '0'     : '1';
        // overflow switch: hidden saat collapse (sembunyikan konten yang ter-collapse),
        // visible saat expand (agar dropdown picker Quill tidak ter-clip).
        // Saat expand, tunda set ke 'visible' sampai transisi max-height selesai (~200ms)
        // supaya konten tidak "lompat" keluar saat sedang ter-animate.
        if (isExpanded) {
            inner.style.overflow = 'hidden';
        } else {
            setTimeout(() => { inner.style.overflow = 'visible'; }, 220);
        }
        if (iconDown) iconDown.classList.toggle('hidden', isExpanded);
        if (iconUp)   iconUp.classList.toggle('hidden', !isExpanded);
    }

    // ── Reply editor resize handle (drag to enlarge/shrink) ───────────────────
    function initReplyEditorResize() {
        const handle = document.getElementById('replyResizeHandle');
        if (!handle) return;
        const MIN_H = 80;
        const MAX_H = 500;
        const STORAGE_KEY = 'replyEditorHeight';
        let dragging = false, startY = 0, startH = 0;

        const getEditorEl = () => document.querySelector('#quillEditor .ql-editor');

        function applyHeight(h) {
            h = Math.max(MIN_H, Math.min(MAX_H, Math.round(h)));
            const el = getEditorEl();
            if (el) { el.style.height = h + 'px'; el.style.maxHeight = h + 'px'; }
            return h;
        }

        const saved = parseInt(localStorage.getItem(STORAGE_KEY) || '', 10);
        if (saved) applyHeight(saved);

        function onMove(e) {
            if (!dragging) return;
            const clientY = e.touches ? e.touches[0].clientY : e.clientY;
            // Handle is above the editor: dragging up (clientY decreases) grows it.
            const h = applyHeight(startH + (startY - clientY));
            localStorage.setItem(STORAGE_KEY, h);
            e.preventDefault();
        }
        function onUp() {
            if (!dragging) return;
            dragging = false;
            handle.classList.remove('is-resizing');
            document.body.style.userSelect = '';
            document.body.style.cursor = '';
            document.removeEventListener('mousemove', onMove);
            document.removeEventListener('mouseup', onUp);
            document.removeEventListener('touchmove', onMove);
            document.removeEventListener('touchend', onUp);
        }
        function onDown(e) {
            const el = getEditorEl();
            if (!el) return;
            dragging = true;
            startY = e.touches ? e.touches[0].clientY : e.clientY;
            startH = el.getBoundingClientRect().height;
            handle.classList.add('is-resizing');
            document.body.style.userSelect = 'none';
            document.body.style.cursor = 'ns-resize';
            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup', onUp);
            document.addEventListener('touchmove', onMove, { passive: false });
            document.addEventListener('touchend', onUp);
            e.preventDefault();
        }
        handle.addEventListener('mousedown', onDown);
        handle.addEventListener('touchstart', onDown, { passive: false });
    }

    // Snapshot read-only recipient "To" tiket, dipakai untuk badge "To:" di bubble
    // chat (lihat renderRecipientBadge). Terpisah dari `toEmails` di bawah karena
    // itu adalah state MUTABLE composer reply - kalau dipakai langsung, bubble yang
    // sudah terkirim akan ikut berubah tampilannya saat user mengetik di field To.
    const ticketToEmailsInitial = @json(
        !empty($ticket->to_emails)
            ? collect($ticket->to_emails)
                ->map(fn($t) => is_array($t) ? ($t['address'] ?? '') : (string)$t)
                ->filter()
                ->values()
            : array_values(array_filter([$customerEmail ?? null]))
    );

    // ── TO state ────────────────────────────────────────────────────────────
    // Seeded dari ticket.to_emails (primary customer + recipient tambahan yang
    // sudah dipersist). Jika belum ada, fallback ke resolved customer email.
    // User dapat menambah/menghapus tag; perubahan dipersist saat reply terkirim.
    let toEmails = @json(
        !empty($ticket->to_emails)
            ? collect($ticket->to_emails)
                ->map(fn($t) => is_array($t) ? ($t['address'] ?? '') : (string)$t)
                ->filter()
                ->values()
            : array_values(array_filter([$customerEmail ?? null]))
    );

    function renderToTags() {
        const container = document.getElementById('toTagsContainer');
        if (!container) return;
        container.innerHTML = toEmails.map((email, i) =>
            `<span draggable="true"
                   data-email="${escHtmlCC(email)}"
                   data-source="to"
                   ondragstart="emailChipDragStart(event)"
                   ondragend="emailChipDragEnd(event)"
                   class="inline-flex items-center gap-1 bg-green-50 border border-green-200 text-green-700 text-[11px] rounded-full px-2 py-0.5 max-w-[220px] cursor-grab active:cursor-grabbing select-none">
                <span class="truncate pointer-events-none">${escHtmlCC(email)}</span>
                <button type="button" onclick="removeToTag(${i})" class="text-green-300 hover:text-red-500 transition-colors flex-shrink-0 leading-none ml-0.5">&times;</button>
            </span>`
        ).join('');
    }

    function removeToTag(index) {
        toEmails.splice(index, 1);
        renderToTags();
    }

    function handleToKeydown(e) {
        const suggest = document.getElementById('toSuggest');
        const isOpen  = suggest && !suggest.classList.contains('hidden');

        if (e.key === 'Escape' && isOpen) {
            e.preventDefault();
            hideEmailSuggest('to');
            return;
        }
        if (e.key === 'ArrowDown' && isOpen) { e.preventDefault(); navigateSuggest('to', 1); return; }
        if (e.key === 'ArrowUp'   && isOpen) { e.preventDefault(); navigateSuggest('to', -1); return; }
        if ((e.key === 'Enter' || e.key === ',') && isOpen && _suggestIndex >= 0) {
            e.preventDefault();
            const highlighted = suggest.querySelector('[data-suggest-idx="' + _suggestIndex + '"]');
            if (highlighted) selectEmailSuggest(highlighted.dataset.suggestEmail, 'to');
            return;
        }

        if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            commitToInput();
        } else if (e.key === 'Backspace' && e.target.value === '' && toEmails.length > 0) {
            toEmails.pop();
            renderToTags();
        }
    }

    // Regex validasi email (dipakai To & CC). Sama dengan filter_var(FILTER_VALIDATE_EMAIL)
    // di backend secara garis besar - cegah alamat rusak masuk sejak di UI.
    const RECIPIENT_EMAIL_RE = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

    /**
     * Commit isi input To/CC menjadi chip, dengan VALIDASI eksplisit:
     * - alamat valid & belum ada  → jadi chip
     * - alamat TIDAK valid         → tidak ditambah, dikembalikan ke input + notifikasi merah
     * - duplikat                   → dilewati diam-diam
     *
     * @param {'to'|'cc'} field
     * @param {boolean}   viaBlur  true = dipicu blur (jangan spam notifikasi, cukup tandai)
     */
    function commitRecipientInput(field, viaBlur = false) {
        const input = document.getElementById(field === 'to' ? 'toInput' : 'ccInput');
        if (!input) return;
        const list = field === 'to' ? toEmails : ccEmails;
        const parts = input.value.split(/[,;\s]+/).map(s => s.trim()).filter(Boolean);
        const lowerExisting = new Set(list.map(e => String(e).toLowerCase()));
        let added = false;
        const invalid = [];
        for (const email of parts) {
            if (!RECIPIENT_EMAIL_RE.test(email)) { invalid.push(email); continue; }
            if (lowerExisting.has(email.toLowerCase())) continue; // duplikat → skip
            list.push(email);
            lowerExisting.add(email.toLowerCase());
            saveEmailToHistory(email);
            added = true;
        }
        if (added) (field === 'to' ? renderToTags() : renderCcTags());

        if (invalid.length) {
            // Sisakan yang tidak valid di input agar bisa dikoreksi + tandai merah.
            input.value = invalid.join(', ');
            input.classList.add('recipient-invalid');
            setTimeout(() => input.classList.remove('recipient-invalid'), 1500);
            if (!viaBlur) {
                showNotification('Invalid email address: ' + invalid.join(', '), 'error');
            }
        } else {
            input.value = '';
        }
        hideEmailSuggest(field);
    }

    function commitToInput() { commitRecipientInput('to'); }

    function handleToBlur() {
        // Delay seluruh commit agar click pada item suggest sempat fire sebelum dropdown disembunyikan
        setTimeout(() => { commitRecipientInput('to', true); hideEmailSuggest('to'); }, 150);
    }

    function handleToPaste(e) {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text');
        const input = document.getElementById('toInput');
        if (input) { input.value = text; commitToInput(); }
    }

    // â"€â"€ CC state â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
    let ccEmails = @json(
        collect($ticket->cc_emails ?? [])
            ->map(fn($c) => is_array($c) ? ($c['address'] ?? '') : (string)$c)
            ->filter()
            ->values()
    );

    function renderCcTags() {
        const container = document.getElementById('ccTagsContainer');
        if (!container) return;
        container.innerHTML = ccEmails.map((email, i) =>
            `<span draggable="true"
                   data-email="${escHtmlCC(email)}"
                   data-source="cc"
                   ondragstart="emailChipDragStart(event)"
                   ondragend="emailChipDragEnd(event)"
                   class="inline-flex items-center gap-1 bg-blue-50 border border-blue-200 text-blue-700 text-[11px] rounded-full px-2 py-0.5 max-w-[200px] cursor-grab active:cursor-grabbing select-none">
                <span class="truncate pointer-events-none">${escHtmlCC(email)}</span>
                <button type="button" onclick="removeCcTag(${i})" class="text-blue-300 hover:text-red-500 transition-colors flex-shrink-0 leading-none ml-0.5">&times;</button>
            </span>`
        ).join('');
    }

    function removeCcTag(index) {
        ccEmails.splice(index, 1);
        renderCcTags();
    }

    function handleCcKeydown(e) {
        const suggest = document.getElementById('ccSuggest');
        const isOpen  = suggest && !suggest.classList.contains('hidden');

        if (e.key === 'Escape' && isOpen) {
            e.preventDefault();
            hideEmailSuggest('cc');
            return;
        }
        if (e.key === 'ArrowDown' && isOpen) { e.preventDefault(); navigateSuggest('cc', 1); return; }
        if (e.key === 'ArrowUp'   && isOpen) { e.preventDefault(); navigateSuggest('cc', -1); return; }
        if ((e.key === 'Enter' || e.key === ',') && isOpen && _suggestIndex >= 0) {
            e.preventDefault();
            const highlighted = suggest.querySelector('[data-suggest-idx="' + _suggestIndex + '"]');
            if (highlighted) selectEmailSuggest(highlighted.dataset.suggestEmail, 'cc');
            return;
        }

        if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            commitCcInput();
        } else if (e.key === 'Backspace' && e.target.value === '' && ccEmails.length > 0) {
            ccEmails.pop();
            renderCcTags();
        }
    }

    function commitCcInput() { commitRecipientInput('cc'); }

    function handleCcBlur() {
        setTimeout(() => { commitRecipientInput('cc', true); hideEmailSuggest('cc'); }, 150);
    }

    function handleCcPaste(e) {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text');
        const input = document.getElementById('ccInput');
        if (input) { input.value = text; commitCcInput(); }
    }

    function escHtmlCC(str) {
        return String(str || '').replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // ── Email chip drag & drop ──────────────────────────────────────────────
    let _chipDragEmail  = null;
    let _chipDragSource = null; // 'to' | 'cc'

    function emailChipDragStart(e) {
        const chip      = e.currentTarget;
        _chipDragEmail  = chip.dataset.email;
        _chipDragSource = chip.dataset.source;
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', _chipDragEmail);
        requestAnimationFrame(() => chip.classList.add('opacity-40'));
    }

    function emailChipDragEnd(e) {
        e.target.classList.remove('opacity-40');
        _cleanChipDropHighlights();
    }

    function emailChipDragOver(e) {
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
    }

    function emailChipDragEnter(e, target) {
        e.preventDefault();
        const zone = document.getElementById(target === 'to' ? 'toDropZone' : 'ccDropZone');
        if (!zone) return;
        // Skip highlight when dragging over its own zone
        if (target === _chipDragSource) return;
        zone.classList.add('ring-2',
                           target === 'to' ? 'ring-green-400' : 'ring-blue-400',
                           target === 'to' ? 'bg-green-50' : 'bg-blue-50');
    }

    function emailChipDragLeave(e, target) {
        const zone = document.getElementById(target === 'to' ? 'toDropZone' : 'ccDropZone');
        // Only remove highlight when truly leaving the zone (not moving to a child element)
        if (zone && !zone.contains(e.relatedTarget)) {
            zone.classList.remove('ring-2', 'ring-green-400', 'ring-blue-400', 'bg-green-50', 'bg-blue-50');
        }
    }

    function emailChipDrop(e, target) {
        e.preventDefault();
        const email  = _chipDragEmail;
        const source = _chipDragSource;

        _cleanChipDropHighlights();

        if (!email || target === source) return;

        const lower = email.toLowerCase();

        if (target === 'to') {
            ccEmails = ccEmails.filter(c => String(c).toLowerCase() !== lower);
            if (!toEmails.some(t => String(t).toLowerCase() === lower)) toEmails.push(email);
        } else {
            toEmails = toEmails.filter(t => String(t).toLowerCase() !== lower);
            if (!ccEmails.some(c => String(c).toLowerCase() === lower)) ccEmails.push(email);
        }

        saveEmailToHistory(email);
        renderToTags();
        renderCcTags();

        _chipDragEmail  = null;
        _chipDragSource = null;
    }

    function _cleanChipDropHighlights() {
        ['toDropZone', 'ccDropZone'].forEach(id => {
            document.getElementById(id)?.classList.remove(
                'ring-2', 'ring-green-400', 'ring-blue-400', 'bg-green-50', 'bg-blue-50'
            );
        });
    }

    // ── Email suggest (localStorage history) ───────────────────────────────
    const EMAIL_HISTORY_KEY = 'ec_email_history';
    const EMAIL_HISTORY_MAX = 100;
    let _suggestIndex = -1;

    function loadEmailHistory() {
        try { return JSON.parse(localStorage.getItem(EMAIL_HISTORY_KEY) || '[]'); }
        catch { return []; }
    }

    function saveEmailToHistory(email) {
        if (!email || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) return;
        let history = loadEmailHistory();
        const lower = email.toLowerCase();
        // Hapus duplikat, tambah ke depan (most recent first)
        history = history.filter(e => e.toLowerCase() !== lower);
        history.unshift(email);
        if (history.length > EMAIL_HISTORY_MAX) history.length = EMAIL_HISTORY_MAX;
        localStorage.setItem(EMAIL_HISTORY_KEY, JSON.stringify(history));
    }

    function showEmailSuggest(e, field) {
        const q   = e.target.value.trim().toLowerCase();
        const key = field === 'to' ? 'toSuggest' : 'ccSuggest';
        const dropdown = document.getElementById(key);
        if (!dropdown) return;

        if (!q) { hideEmailSuggest(field); return; }

        const existingSet = new Set(
            (field === 'to' ? toEmails : ccEmails).map(x => String(x).toLowerCase())
        );

        const matches = loadEmailHistory()
            .filter(email => email.toLowerCase().includes(q) && !existingSet.has(email.toLowerCase()))
            .slice(0, 6);

        if (!matches.length) { hideEmailSuggest(field); return; }

        _suggestIndex = -1;
        dropdown.innerHTML = matches.map((email, i) =>
            `<div data-suggest-email="${escHtmlCC(email)}"
                  data-suggest-idx="${i}"
                  onmousedown="event.preventDefault()"
                  onclick="selectEmailSuggest(this.dataset.suggestEmail,'${field}')"
                  class="px-3 py-1.5 text-xs cursor-pointer hover:bg-gray-50 truncate text-gray-700">
                ${escHtmlCC(email)}
            </div>`
        ).join('');
        dropdown.classList.remove('hidden');
    }

    function hideEmailSuggest(field) {
        document.getElementById(field === 'to' ? 'toSuggest' : 'ccSuggest')
            ?.classList.add('hidden');
        _suggestIndex = -1;
    }

    function selectEmailSuggest(email, field) {
        if (!email) return;
        const lower = email.toLowerCase();
        if (field === 'to') {
            if (!toEmails.some(t => String(t).toLowerCase() === lower)) {
                toEmails.push(email);
                renderToTags();
            }
            const inp = document.getElementById('toInput');
            if (inp) { inp.value = ''; inp.focus(); }
        } else {
            if (!ccEmails.some(c => String(c).toLowerCase() === lower)) {
                ccEmails.push(email);
                renderCcTags();
            }
            const inp = document.getElementById('ccInput');
            if (inp) { inp.value = ''; inp.focus(); }
        }
        saveEmailToHistory(email);
        hideEmailSuggest(field);
    }

    function navigateSuggest(field, dir) {
        const dropdown = document.getElementById(field === 'to' ? 'toSuggest' : 'ccSuggest');
        if (!dropdown) return;
        const items = dropdown.querySelectorAll('[data-suggest-idx]');
        if (!items.length) return;

        _suggestIndex = Math.max(-1, Math.min(items.length - 1, _suggestIndex + dir));

        items.forEach((item, i) => {
            const active = i === _suggestIndex;
            item.classList.toggle('bg-blue-50', active);
            item.classList.toggle('text-blue-700', active);
            item.classList.toggle('hover:bg-gray-50', !active);
        });

        // Scroll item ke dalam view
        if (_suggestIndex >= 0) items[_suggestIndex].scrollIntoView({ block: 'nearest' });
    }

    // Ekstrak alamat email dari raw CC value - dukung string, {address,name}, atau JSON string.
    function normalizeCcEntry(c) {
        if (!c) return '';
        if (typeof c === 'string') return c.trim().toLowerCase();
        if (typeof c === 'object' && c.address) return String(c.address).trim().toLowerCase();
        return '';
    }

    // Merge CC dari message baru customer ke state ccEmails (dedup, skip email customer
    // itu sendiri & helpdesk sender). Panggil setelah polling deteksi message baru.
    function mergeCustomerCcFromMessages(newMessages) {
        if (!Array.isArray(newMessages) || newMessages.length === 0) return;
        const customerEmail = @json(strtolower($ticket->customer?->email ?? ''));
        const senderSelf    = @json(strtolower(config('services.microsoft_graph.sender_email') ?? ''));
        const excludeSet    = new Set([customerEmail, senderSelf].filter(Boolean));
        const existingSet   = new Set(ccEmails.map(e => String(e).toLowerCase()));
        let changed = false;
        for (const msg of newMessages) {
            if (msg.sender_type !== 'customer') continue;
            let raw = msg.cc_emails;
            if (typeof raw === 'string' && raw) {
                try { raw = JSON.parse(raw); } catch (_) { raw = []; }
            }
            if (!Array.isArray(raw)) continue;
            for (const c of raw) {
                const addr = normalizeCcEntry(c);
                if (!addr) continue;
                if (excludeSet.has(addr)) continue;
                if (existingSet.has(addr)) continue;
                ccEmails.push(addr);
                existingSet.add(addr);
                changed = true;
            }
        }
        if (changed) renderCcTags();
    }

    // â"€â"€ @mention state â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
    let pendingMentions   = [];   // [{ type:'employee'|'role', id, display }] - main compose editor
    let editNotePendingMentions = []; // same shape - edit internal note modal editor
    let mentionQuery      = null; // null = not in mention mode
    let mentionStartIndex = -1;   // character index where '@' was typed
    let mentionFetchTimer = null;
    // Editor yang sedang aktif ber-mention (composer utama atau modal edit note) -
    // detectMention/insertMention/renderMentionDropdown beroperasi atas instance ini
    // alih-alih hardcode quillEditor, supaya dropdown @mention yang sama bisa dipakai
    // oleh editor manapun yang sedang difokus.
    let activeMentionQuill   = null;   // di-set null s/d salah satu editor terinisialisasi
    let activeMentionEditorElId = 'quillEditor';
    let activeMentionPending = null;   // reference ke pendingMentions atau editNotePendingMentions
    // Cache untuk menghilangkan delay: roles disimpan penuh (server balikan semua saat q kosong),
    // employee di-cache per query. Bila sebuah query hasilnya "lengkap" (< limit server),
    // query yang lebih spesifik cukup difilter di client → instan tanpa network.
    const MENTION_EMP_LIMIT = 20;
    let mentionAllRoles     = null;        // [{id, name}] - semua role
    const mentionEmpCache   = new Map();   // q(lowercase) → { employees:[], complete:bool }
    let mentionReqSeq       = 0;           // guard hasil fetch basi
    const MENTION_COLORS  = ['#1d4ed8', '#7c3aed'];

    function toggleSidebarPanel(panelId, chevronId) {
        const panel   = document.getElementById(panelId);
        const chevron = document.getElementById(chevronId);
        const hidden  = panel.classList.toggle('hidden');
        if (chevron) chevron.style.transform = hidden ? 'rotate(180deg)' : '';
    }
    let allSidebarTickets  = [];
    let sidebarView        = 'all';
    let sidebarLoadSeq     = 0;
    let deliverySupportList = [];
    // Set berisi ID pesan yang sudah dirender ke DOM.
    // Digunakan agar polling tidak me-render ulang pesan lama &rarr; gambar tidak flicker.
    let renderedMessageIds = new Set();
    const messageCache = new Map();

    // ── Paste-table support (Quill 1.3.7) ─────────────────────────────────────
    // Quill tidak mengenal <table> secara native, jadi tabel yang di-paste dari
    // Excel/Word/Google Sheets biasanya hancur jadi teks. Kita daftarkan sebuah
    // block-embed blot yang menyimpan tabel sebagai satu blok <table> HTML BERSIH
    // (read-only di dalam editor). Karena yang tersimpan adalah <table> semantik
    // standar, tampil rapi di thread maupun di email customer, dan lolos HTMLPurifier.
    let _tableEmbedRegistered = false;
    function registerTableEmbedBlot() {
        if (_tableEmbedRegistered || !window.Quill) return;
        const BlockEmbed = Quill.import('blots/block/embed');
        class TableEmbedBlot extends BlockEmbed {
            static create(value) {
                const node = super.create();
                node.setAttribute('contenteditable', 'false');
                node.innerHTML = value || '';
                return node;
            }
            static value(node) {
                return node.innerHTML;
            }
        }
        TableEmbedBlot.blotName  = 'tableEmbed';
        TableEmbedBlot.tagName   = 'div';
        TableEmbedBlot.className = 'ql-table-embed';
        Quill.register(TableEmbedBlot, true);
        _tableEmbedRegistered = true;
    }

    // Bersihkan tabel yang di-paste: buang atribut/junk (class, mso-*, dll) TAPI
    // pertahankan colspan/rowspan + subset style aman (warna, alignment, border, lebar)
    // agar tampilannya menyerupai sumber yang dicopy. Subset ini sama dengan yang
    // di-whitelist HTMLPurifier di server, jadi tetap utuh setelah dikirim.
    const _keepTableStyle = [
        'background-color', 'background', 'color', 'text-align', 'vertical-align',
        'font-weight', 'font-style', 'border', 'border-color', 'border-width',
        'border-style', 'width', 'height', 'padding',
    ];
    function cleanPastedTable(tableEl) {
        const clone   = tableEl.cloneNode(true);
        const keepAttr = { colspan: true, rowspan: true };
        const process = (el) => {
            if (!el.attributes) return;
            const styleVal = el.getAttribute('style');
            Array.from(el.attributes).forEach(a => {
                const n = a.name.toLowerCase();
                if (n === 'style') return; // difilter di bawah
                if (!keepAttr[n]) el.removeAttribute(a.name);
            });
            if (styleVal) {
                const filtered = styleVal.split(';')
                    .map(s => s.trim()).filter(Boolean)
                    .filter(decl => _keepTableStyle.includes(decl.split(':')[0].trim().toLowerCase()));
                if (filtered.length) el.setAttribute('style', filtered.join('; '));
                else el.removeAttribute('style');
            }
        };
        process(clone);
        clone.querySelectorAll('*').forEach(process);
        return clone.outerHTML;
    }

    // Pasang clipboard matcher: setiap <table> yang di-paste diganti dengan block embed.
    function addTablePasteMatcher(quill) {
        if (!quill || !quill.clipboard) return;
        const Delta = Quill.import('delta');
        quill.clipboard.addMatcher('TABLE', function (node) {
            return new Delta()
                .insert({ tableEmbed: cleanPastedTable(node) })
                .insert('\n');
        });
    }

    document.addEventListener('DOMContentLoaded', function() {
        if (typeof initCustomDropdowns === 'function') initCustomDropdowns();
        // Daftarkan blot tabel custom (read-only block) agar tabel yang di-paste dari
        // Excel/Word/Google Sheets tetap utuh sebagai <table> HTML bersih.
        registerTableEmbedBlot();
        // Initialize Quill
        quillEditor = new Quill('#quillEditor', {
            theme: 'snow',
            placeholder: 'Type your reply here...',
            modules: {
                toolbar: {
                    container: [
                        ['bold', 'italic', 'underline', 'strike'],
                        [{ 'color': ['#dc2626', '#ea580c', '#16a34a', '#2563eb', '#7c3aed', '#6b7280', false] }],
                        [{ 'background': ['#fff59d', '#ffcc80', '#a5d6a7', '#90caf9', '#f48fb1', false] }],
                        ['blockquote'],
                        [{ 'list': 'ordered'}, { 'list': 'bullet' }],
                        [{ 'align': ['', 'center', 'right'] }],
                        [{ 'header': [1, 2, 3, false] }],
                        ['link', 'image'],
                        ['clean']
                    ],
                    handlers: {
                        image: function () {
                            const input = document.createElement('input');
                            input.setAttribute('type', 'file');
                            input.setAttribute('accept', 'image/*');
                            input.click();
                            input.onchange = () => {
                                const file = input.files[0];
                                if (!file) return;
                                if (file.size > 25 * 1024 * 1024) {
                                    showNotification('Image too large (max 25 MB)', 'error');
                                    return;
                                }
                                const reader = new FileReader();
                                reader.onload = (e) => {
                                    const range = quillEditor.getSelection(true);
                                    quillEditor.insertEmbed(range.index, 'image', e.target.result, 'user');
                                    quillEditor.setSelection(range.index + 1, 0);
                                };
                                reader.readAsDataURL(file);
                            };
                        }
                    }
                },
                keyboard: {
                    bindings: {
                        // Hapus seluruh chip @mention sekaligus saat backspace mengenai
                        // teks berwarna mention, alih-alih menghapus 1 karakter dan
                        // menyisakan potongan teks yang masih berwarna biru/ungu.
                        mentionBackspace: {
                            key: 'Backspace',
                            handler: function (range, context) {
                                if (range.length > 0) return true;
                                const idx = range.index;
                                if (idx === 0) return true;
                                const fmt = this.quill.getFormat(idx - 1, 1);
                                if (!MENTION_COLORS.includes(fmt.color)) return true;
                                let start = idx - 1;
                                while (start > 0 && MENTION_COLORS.includes(this.quill.getFormat(start - 1, 1).color)) {
                                    start--;
                                }
                                this.quill.deleteText(start, idx - start, 'user');
                                this.quill.setSelection(start, 0, 'user');
                                return false;
                            }
                        }
                    }
                }
            }
        });

        // Saat teks disalin dari bubble lain (mis. internal note kuning) lalu ditempel,
        // browser ikut menyalin background bubble. Buang background agar warna latar
        // bubble asal tidak terbawa. Warna teks (color) dari platform lain juga dibuang
        // (kecuali warna chip @mention) - sumber seperti Word/web/Slack sering membawa
        // abu-abu, sehingga teks hasil paste terlihat pudar di input chat.
        quillEditor.clipboard.addMatcher(Node.ELEMENT_NODE, function (node, delta) {
            delta.ops.forEach(op => {
                if (op.attributes) {
                    delete op.attributes.background;
                    if (!MENTION_COLORS.includes(op.attributes.color)) {
                        delete op.attributes.color;
                    }
                }
            });
            return delta;
        });

        // Paste tabel (Excel/Word/Google Sheets) → simpan sebagai block embed <table> bersih
        addTablePasteMatcher(quillEditor);

        // Handle image paste (Ctrl+V) - compress & resize before inserting
        quillEditor.root.addEventListener('paste', function (e) {
            const items = (e.clipboardData || e.originalEvent.clipboardData).items;
            for (const item of items) {
                if (item.type.indexOf('image') === 0) {
                    e.preventDefault();
                    const file = item.getAsFile();
                    if (!file) continue;
                    const reader = new FileReader();
                    reader.onload = (ev) => {
                        const img = new Image();
                        img.onload = () => {
                            const MAX_W = 1024, MAX_H = 1024, QUALITY = 0.75;
                            let w = img.width, h = img.height;
                            if (w > MAX_W || h > MAX_H) {
                                const ratio = Math.min(MAX_W / w, MAX_H / h);
                                w = Math.round(w * ratio);
                                h = Math.round(h * ratio);
                            }
                            const canvas = document.createElement('canvas');
                            canvas.width = w; canvas.height = h;
                            canvas.getContext('2d').drawImage(img, 0, 0, w, h);
                            const dataUrl = canvas.toDataURL('image/jpeg', QUALITY);
                            const range = quillEditor.getSelection(true);
                            quillEditor.insertEmbed(range ? range.index : 0, 'image', dataUrl, 'user');
                            if (range) quillEditor.setSelection(range.index + 1, 0);
                        };
                        img.src = ev.target.result;
                    };
                    reader.readAsDataURL(file);
                }
            }
        });

        // Tambah tooltip title pada tombol toolbar Quill
        const toolbar = document.querySelector('.ql-toolbar');
        if (toolbar) {
            const map = {
                'ql-bold': 'Bold', 'ql-italic': 'Italic',
                'ql-underline': 'Underline', 'ql-strike': 'Strikethrough',
                'ql-blockquote': 'Blockquote', 'ql-link': 'Link',
                'ql-clean': 'Clear Formatting',
            };
            Object.entries(map).forEach(([cls, label]) => {
                const btn = toolbar.querySelector('.' + cls);
                if (btn) btn.setAttribute('title', label);
            });
            toolbar.querySelectorAll('.ql-list').forEach(btn => {
                btn.setAttribute('title', btn.value === 'ordered' ? 'Numbered List' : 'Bullet List');
            });
            const header = toolbar.querySelector('.ql-header');
            if (header) header.setAttribute('title', 'Heading');
            const alignPickerChat = toolbar.querySelector('.ql-align');
            if (alignPickerChat) {
                alignPickerChat.setAttribute('title', 'Paragraph Alignment');
                const alignLbl = { '': 'Align Left', 'center': 'Align Center', 'right': 'Align Right' };
                alignPickerChat.querySelectorAll('.ql-picker-item').forEach(item => {
                    item.setAttribute('title', alignLbl[item.getAttribute('data-value') || ''] || 'Align');
                });
            }
            const colorPicker = toolbar.querySelector('.ql-color');
            if (colorPicker) colorPicker.setAttribute('title', 'Text Color');
            const bgPicker = toolbar.querySelector('.ql-background');
            if (bgPicker) bgPicker.setAttribute('title', 'Highlight');
            // Tooltip per swatch; swatch tanpa data-value = hapus warna.
            [[colorPicker, 'Text color', 'Remove text color'], [bgPicker, 'Highlight', 'Remove highlight']].forEach(([picker, label, removeLabel]) => {
                if (!picker) return;
                picker.querySelectorAll('.ql-picker-item').forEach(item => {
                    item.setAttribute('title', item.hasAttribute('data-value') ? label : removeLabel);
                });
            });

            // Inject attachment button into toolbar
            const attachGroup = document.createElement('span');
            attachGroup.className = 'ql-formats';
            attachGroup.innerHTML = `
                <button type="button" id="attachBtn" title="Attach File"
                        onclick="document.getElementById('attachInput').click()"
                        style="width:auto;padding:2px 7px;display:inline-flex;align-items:center;gap:4px;border-radius:3px;">
                    <i class="fas fa-paperclip" style="font-size:12px;color:#555"></i>
                    <span style="font-size:11px;font-weight:500;color:#444;line-height:1.5">Attachment</span>
                </button>`;
            toolbar.appendChild(attachGroup);
        }

        initReplyEditorResize();

        // â"€â"€ @mention: detect @ in quill text-change â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
        activeMentionQuill = quillEditor;
        activeMentionEditorElId = 'quillEditor';
        activeMentionPending = pendingMentions;
        quillEditor.on('text-change', function (delta, oldDelta, source) {
            handleMentionTextChange(quillEditor, 'quillEditor', pendingMentions, source);
        });

        // â"€â"€ Auto-link: detect URL saat user ketik spasi/enter setelah URL â"€â"€â"€â"€â"€â"€
        // Ketika user mengetik spasi atau Enter setelah URL, format teks sebagai hyperlink biru.
        // Gunakan posisi dari delta.ops (bukan getSelection) agar lebih reliable.
        // setTimeout untuk menghindari masalah re-entrancy Quill.
        quillEditor.on('text-change', function (delta, oldDelta, source) {
            if (source === 'user') clearMentionFormatIfNeeded(quillEditor);
        });

        // "#NNNNNNNN" → langsung terblok biru seperti chip @mention saat diketik
        quillEditor.on('text-change', function (delta, oldDelta, source) {
            autoFormatTicketRef(quillEditor, delta, source);
        });

        quillEditor.on('text-change', function(delta, _old, source) {
            // Hanya proses input dari user (bukan format API call)
            if (source !== 'user' || !delta || !delta.ops) return;

            // Cek apakah karakter terakhir yang diinsert adalah spasi atau enter
            const lastOp = delta.ops[delta.ops.length - 1];
            if (!lastOp || typeof lastOp.insert !== 'string') return;
            const inserted = lastOp.insert;
            if (inserted !== ' ' && inserted !== '\n') return;

            // Hitung posisi insert dari delta.ops (lebih reliable dari getSelection di text-change)
            let insertPos = 0;
            for (const op of delta.ops) {
                if (typeof op.retain === 'number') { insertPos = op.retain; break; }
            }

            // Teks sebelum karakter yang baru diinsert
            const textBefore = quillEditor.getText(0, insertPos);
            // Cari awal kata terakhir (pemisah: spasi atau newline)
            const lastBreak = Math.max(textBefore.lastIndexOf(' '), textBefore.lastIndexOf('\n'));
            const lastWord  = textBefore.slice(lastBreak + 1);

            if (!lastWord || !/^https?:\/\/\S{4,}$/.test(lastWord)) return;

            const urlStart = lastBreak + 1;

            // Defer agar tidak konflik dengan cycle update Quill saat ini
            setTimeout(function() {
                const fmt = quillEditor.getFormat(urlStart, lastWord.length);
                if (fmt.link) return; // sudah ada link - skip
                quillEditor.formatText(urlStart, lastWord.length, { link: lastWord }, 'api');
                // Lepas format link dari spasi/enter yang menjadi pemisah
                quillEditor.formatText(urlStart + lastWord.length, inserted.length, { link: false }, 'api');
            }, 0);
        });

        // ── Draft restore ────────────────────────────────────────────────────────
        const savedDraft = localStorage.getItem(DRAFT_KEY);
        if (savedDraft) {
            try { quillEditor.setContents(JSON.parse(savedDraft), 'api'); }
            catch { localStorage.removeItem(DRAFT_KEY); }
        }

        // ── Draft auto-save (debounce 1 s) ───────────────────────────────────
        let _draftTimer;
        quillEditor.on('text-change', function(delta, old, source) {
            if (source !== 'user') return;
            clearTimeout(_draftTimer);
            _draftTimer = setTimeout(function() {
                const hasText = quillEditor.getText().trim().length > 0;
                if (hasText) {
                    try { localStorage.setItem(DRAFT_KEY, JSON.stringify(quillEditor.getContents())); } catch {}
                } else {
                    localStorage.removeItem(DRAFT_KEY);
                }
            }, 1000);
        });

        renderToTags();
        renderCcTags();
        loadMessages().then(scrollToMessageFromHash);
        (function () {
            // Ingat tab terakhir (All/My) supaya tidak reset saat pindah ticket
            let saved = null;
            try { saved = sessionStorage.getItem('sbTicketsView:{{ session('user.id') }}'); } catch (_) {}
            const hasAll = !!document.getElementById('sidebarTabAll');
            const hasMy  = !!document.getElementById('sidebarTabMy');
            let view = canViewMyTicketTab ? 'my' : 'all';
            if (saved === 'all' && hasAll) view = 'all';
            else if (saved === 'my' && hasMy) view = 'my';
            switchSidebarView(view);
        })();
        markMessagesRead();
        startMessagePolling();

        // Warm-up cache mention (roles + 20 employee teratas) agar '@' pertama instan.
        // Tidak me-render apa pun - hanya mengisi cache. Ditunda sedikit agar tidak
        // bersaing dengan request awal loadMessages.
        setTimeout(() => { try { fetchMentionables(''); } catch (_) {} }, 400);
    });

    // Jika dibuka dari notifikasi mention (#msg-123), scroll ke bubble pesan tsb
    function scrollToMessageFromHash() {
        const match = /^#msg-(\d+)$/.exec(window.location.hash);
        if (match) scrollToMessage(match[1]);
    }

    // Cegah format mention (warna+bold) "bocor" ke teks lanjutan - dipakai oleh
    // composer utama & modal edit internal note (dipanggil dari text-change, source
    // 'user' saja). Chip mention diberi warna+bold lalu diikuti spasi netral sebagai
    // pemisah; jika spasi pemisah itu dihapus/hilang, kursor menempel tepat di belakang
    // teks berwarna sehingga Quill melanjutkan format tsb saat mengetik lagi.
    // NOTE: JANGAN panggil ini dari 'selection-change' - quill.format() pada selection
    // kosong yang formatnya BERBEDA dari ambient bisa menyisipkan Cursor blot (embed
    // placeholder internal Quill) ke dalam dokumen, yang bikin detectMention() (yang
    // berhenti begitu ketemu op non-string / embed) langsung gagal mendeteksi '@'.
    function clearMentionFormatIfNeeded(quill) {
        const sel = quill.getSelection();
        if (!sel || sel.length !== 0) return;
        const fmt = quill.getFormat(sel.index);
        if (MENTION_COLORS.includes(fmt.color)) {
            quill.format('color', false);
            if (fmt.bold) quill.format('bold', false);
        }
    }

    // ── Auto-format ref tiket "#NNNNNNNN" di editor ──────────────────────────────
    // Saat user mengetik spasi/enter tepat setelah "#" + 6-10 digit, token itu
    // diberi warna+bold IDENTIK dengan chip @mention employee (#1d4ed8) supaya
    // langsung "terblok biru" seperti tag username. Reuse warna mention berarti:
    // dark-mode CSS ikut mencerahkan, dan binding Backspace menghapusnya sekaligus.
    // Ini murni kosmetik di editor - hyperlink asli tetap dibuat saat render lewat
    // linkifyTicketRefsHtml, jadi note lama / yang belum sempat ter-spasi tetap jalan.
    // Pola sama persis dengan auto-link URL di composer.
    function autoFormatTicketRef(quill, delta, source) {
        if (source !== 'user' || !delta || !delta.ops) return;
        const lastOp = delta.ops[delta.ops.length - 1];
        if (!lastOp || typeof lastOp.insert !== 'string') return;
        const sep = lastOp.insert;
        if (sep !== ' ' && sep !== '\n') return;

        let insertPos = 0;
        for (const op of delta.ops) {
            if (typeof op.retain === 'number') { insertPos = op.retain; break; }
        }

        const textBefore = quill.getText(0, insertPos);
        // "#" harus di awal ATAU tidak menempel huruf/angka/"/"/"&" (bukan bagian kata/URL)
        const m = /(?:^|[^\w/&#])(#\d{6,10})$/.exec(textBefore);
        if (!m) return;

        const refLen   = m[1].length;
        const refStart = insertPos - refLen;

        setTimeout(function () {
            const fmt = quill.getFormat(refStart, refLen);
            if (fmt.color === MENTION_COLORS[0] && fmt.bold) return; // sudah diformat
            quill.formatText(refStart, refLen, { color: MENTION_COLORS[0], bold: true }, 'api');
            // Spasi/enter pemisah jangan ikut berwarna
            quill.formatText(refStart + refLen, sep.length, { color: false, bold: false }, 'api');
        }, 0);
    }

    // ==================== @MENTION AUTOCOMPLETE ====================
    // Handler bersama dipakai oleh SEMUA editor Quill yang mendukung @mention
    // (composer utama & modal edit internal note). Menandai editor pemanggil sebagai
    // "aktif" dulu supaya detectMention/insertMention/dropdown beroperasi atas
    // instance & pending-list yang benar, baru jalankan deteksi @ seperti biasa.
    function handleMentionTextChange(quillInstance, editorElId, pendingList, source) {
        if (source !== 'user') return;

        activeMentionQuill      = quillInstance;
        activeMentionEditorElId = editorElId;
        activeMentionPending    = pendingList;

        const selection = quillInstance.getSelection();
        if (!selection) return;

        const m = detectMention(selection.index);
        if (!m) { closeMentionDropdown(); return; }

        mentionQuery      = m.query;
        mentionStartIndex = m.startIndex;

        showMentions(m.query);
    }

    // Deteksi mention berbasis INDEX DOKUMEN (bukan getText, yang mengabaikan embed
    // gambar/tabel sehingga index meleset). Jalan mundur dari cursor mengumpulkan
    // teks sampai ketemu '@'. Berhenti bila kena spasi/newline/embed → bukan mention.
    // Return { startIndex, query } dalam koordinat dokumen Quill, atau null.
    function detectMention(cursorPos) {
        if (!cursorPos || cursorPos <= 0) return null;
        const contents = activeMentionQuill.getContents(0, cursorPos);
        let docIndex = cursorPos;
        let query = '';
        const ops = contents.ops || [];
        for (let i = ops.length - 1; i >= 0; i--) {
            const op = ops[i];
            if (typeof op.insert !== 'string') return null; // embed sebelum '@' → batal
            const s = op.insert;
            for (let j = s.length - 1; j >= 0; j--) {
                docIndex--;
                const ch = s[j];
                if (ch === '@') return { startIndex: docIndex, query };
                if (ch === ' ' || ch === '\n' || ch === '\t') return null;
                query = ch + query;
            }
        }
        return null;
    }

    // Gabungkan employees + roles jadi item dropdown
    function buildMentionItems(employees, roles) {
        const items = [];
        (employees || []).forEach(e => items.push({ type: 'employee', id: e.id, display: e.display_name, sub: e.role_name }));
        (roles     || []).forEach(r => items.push({ type: 'role',     id: r.id, display: '@' + r.name, sub: 'All in role' }));
        return items;
    }

    // Filter roles dari cache lokal (semua role sudah di-cache) - instan.
    function filterRoles(q) {
        if (!mentionAllRoles) return [];
        const ql = (q || '').toLowerCase();
        return ql ? mentionAllRoles.filter(r => (r.name || '').toLowerCase().includes(ql)) : mentionAllRoles.slice();
    }

    // Coba dapatkan employees dari cache lokal: exact hit, atau filter dari hasil
    // prefix yang sudah "lengkap". Return array bila bisa lokal, null bila harus fetch.
    function localEmployees(q) {
        const ql = (q || '').toLowerCase();
        if (mentionEmpCache.has(ql)) return mentionEmpCache.get(ql).employees;
        for (let i = ql.length - 1; i >= 0; i--) {
            const pref = ql.slice(0, i);
            const c = mentionEmpCache.get(pref);
            if (c && c.complete) {
                return c.employees.filter(e => (e.display_name || '').toLowerCase().includes(ql));
            }
        }
        return null;
    }

    // Entry point: tampilkan dropdown mention untuk query q.
    // Instan bila bisa dilayani dari cache; jika tidak, fetch (debounce pendek).
    function showMentions(q) {
        const roles    = filterRoles(q);
        const localEmp = localEmployees(q);
        if (localEmp !== null) {
            renderMentionDropdown(buildMentionItems(localEmp, roles));
            return;
        }
        // Belum ada di cache → fetch. Debounce pendek agar responsif tapi tidak spam.
        clearTimeout(mentionFetchTimer);
        mentionFetchTimer = setTimeout(() => fetchMentionables(q), 120);
    }

    function fetchMentionables(q) {
        const seq = ++mentionReqSeq;
        return fetch(`/api/employees/mentionable?q=${encodeURIComponent(q)}`, {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        })
        .then(r => r.json())
        .then(data => {
            if (!data.success) return;
            // Cache semua role sekali (server balikan semua saat q kosong)
            if (mentionAllRoles === null || q === '') {
                mentionAllRoles = (data.roles || []).map(r => ({ id: r.id, name: r.name }));
            }
            const employees = data.employees || [];
            mentionEmpCache.set((q || '').toLowerCase(), {
                employees,
                complete: employees.length < MENTION_EMP_LIMIT,
            });
            if (seq !== mentionReqSeq) return;       // hasil basi - jangan render
            if (mentionStartIndex < 0) return;       // warm-up / mention sudah ditutup - jangan render
            renderMentionDropdown(buildMentionItems(employees, filterRoles(q)));
        })
        .catch(() => { if (seq === mentionReqSeq) closeMentionDropdown(); });
    }

    function renderMentionDropdown(items) {
        const list     = document.getElementById('mentionList');
        const dropdown = document.getElementById('mentionDropdown');
        if (!list || !dropdown) return;

        if (!items.length) { closeMentionDropdown(); return; }

        list.innerHTML = items.map((item, idx) => `
            <div class="mention-item flex items-center gap-2 px-3 py-2 hover:bg-red-50 cursor-pointer transition-colors"
                 data-idx="${idx}" data-type="${item.type}" data-id="${item.id}" data-display="${escHtml(item.display)}">
                <div class="w-6 h-6 rounded-full flex items-center justify-center shrink-0 text-[10px] font-bold
                    ${item.type === 'role' ? 'bg-purple-100 text-purple-700' : 'bg-blue-100 text-blue-700'}">
                    ${item.type === 'role' ? '<i class="fas fa-users" style="font-size:9px"></i>' : item.display.charAt(0).toUpperCase()}
                </div>
                <div class="min-w-0">
                    <div class="text-xs font-semibold text-gray-800 truncate">${escHtml(item.display)}</div>
                </div>
            </div>`
        ).join('');

        // mousedown (not click) to avoid quill losing focus before we handle it
        list.querySelectorAll('.mention-item').forEach(el => {
            el.addEventListener('mousedown', function (e) {
                e.preventDefault();
                insertMention(this.dataset.type, parseInt(this.dataset.id), this.dataset.display);
            });
        });

        // Anchor tepat DI ATAS posisi '@' yang sedang diketik (bukan selebar editor).
        const editorEl = document.getElementById(activeMentionEditorElId);
        if (editorEl) {
            const rect      = editorEl.getBoundingClientRect();
            const anchorIdx = mentionStartIndex >= 0
                ? mentionStartIndex
                : (activeMentionQuill.getSelection()?.index ?? 0);
            let caretLeft = rect.left, caretTop = rect.top;
            try {
                const b = activeMentionQuill.getBounds(anchorIdx);
                caretLeft = rect.left + b.left;
                caretTop  = rect.top + b.top;
            } catch (_) {}

            const DD_WIDTH = 260;
            // Jaga agar tidak keluar tepi kanan viewport
            const maxLeft = window.innerWidth - DD_WIDTH - 8;
            dropdown.style.left   = Math.max(8, Math.min(caretLeft, maxLeft)) + 'px';
            dropdown.style.width  = DD_WIDTH + 'px';
            // Muncul tepat di atas baris caret
            dropdown.style.bottom    = (window.innerHeight - caretTop + 4) + 'px';
            dropdown.style.top       = 'auto';
            dropdown.style.maxHeight = Math.min(220, caretTop - 8) + 'px';
        }
        dropdown.classList.remove('hidden');
    }

    function insertMention(type, id, display) {
        // Capture to local vars before any API call can reset the globals via text-change
        const startIdx   = mentionStartIndex;
        const savedQuery = mentionQuery;

        if (startIdx < 0) return;

        const replaceLen = 1 + (savedQuery?.length ?? 0); // '@' + typed query
        const quill      = activeMentionQuill;
        const pending     = activeMentionPending || pendingMentions;

        // Delete the '@...' text
        quill.deleteText(startIdx, replaceLen);

        // Insert a leading space if the character immediately before the '@' wasn't whitespace.
        // Pakai getContents (bukan getText) agar embed gambar/tabel sebelum '@' dianggap
        // batas dan tidak salah hitung.
        let needsLeadSpace = false;
        if (startIdx > 0) {
            const prevOp = quill.getContents(startIdx - 1, 1).ops[0];
            needsLeadSpace = !!prevOp && typeof prevOp.insert === 'string' && !/\s$/.test(prevOp.insert);
        }
        if (needsLeadSpace) {
            quill.insertText(startIdx, ' ', { color: false, bold: false });
        }

        const chipPos = needsLeadSpace ? startIdx + 1 : startIdx;
        // Role sudah membawa '@' di display-nya (mis. "@Delivery Support User") -
        // jangan tambah '@' lagi agar tidak jadi "@@...".
        const chip    = display.startsWith('@') ? display : `@${display}`;

        // Insert chip with colour + bold, then trailing space with plain formatting
        quill.insertText(chipPos, chip, {
            color: type === 'role' ? '#7c3aed' : '#1d4ed8',
            bold: true,
        });
        quill.insertText(chipPos + chip.length, ' ', { color: false, bold: false });
        quill.setSelection(chipPos + chip.length + 1);

        // Track for payload
        const already = pending.find(m => m.type === type && m.id === id);
        if (!already) pending.push({ type, id, display });

        closeMentionDropdown();
    }

    // Ambil HANYA mention yang chip-nya masih ada di editor saat ini.
    // pendingList bertambah setiap kali user memilih nama dari dropdown, tetapi
    // tidak berkurang saat chip dihapus (Backspace, salah pilih lalu ganti orang,
    // dsb). Tanpa penyaringan ini orang yang chip-nya sudah dihapus tetap ikut
    // terkirim dan menerima notifikasi "mentioned you" (kasus tiket #26110345:
    // salah pilih "Rizqi Akbar Romadhoni", dihapus, lalu pilih "Muhamad Rizqi
    // Alhuda" - keduanya ternotifikasi). Chip dikenali dari run teks berwarna
    // mention, dan teksnya harus SAMA PERSIS dengan "@Nama" (bukan sekadar
    // mengandung), supaya "@Rizqi" tidak dianggap ada di dalam "@Rizqi Akbar".
    function collectActiveMentions(quill, pendingList) {
        if (!quill || !pendingList || !pendingList.length) return [];
        const runs = [];
        let current = null;
        for (const op of (quill.getContents().ops || [])) {
            const color = op.attributes && op.attributes.color;
            if (typeof op.insert === 'string' && MENTION_COLORS.includes(color)) {
                if (current && current.color === color) {
                    current.text += op.insert;
                } else {
                    current = { color, text: op.insert };
                    runs.push(current);
                }
            } else {
                current = null;
            }
        }
        const norm = s => (s || '').replace(/\s+/g, ' ').trim().toLowerCase();
        const chipTexts = new Set(runs.map(r => norm(r.text)));
        const seen = new Set();
        return pendingList.filter(m => {
            const key = m.type + ':' + m.id;
            if (seen.has(key)) return false;
            const chip = m.display.startsWith('@') ? m.display : `@${m.display}`;
            if (!chipTexts.has(norm(chip))) return false;
            seen.add(key);
            return true;
        });
    }

    function closeMentionDropdown() {
        document.getElementById('mentionDropdown')?.classList.add('hidden');
        mentionQuery = null;
        mentionStartIndex = -1;
    }

    // Close on Escape
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { closeMentionDropdown(); closeRecipientPopover(); }
    });

    // ==================== IMAGE LIGHTBOX (preview full-view) ====================
    // Klik gambar apa pun di thread pesan (inline image email atau thumbnail
    // attachment) untuk membukanya dalam preview full-view. Overlay dibuat sekali
    // dan di-append ke <body> agar tidak terpotong oleh ancestor overflow/transform.
    (function initImageLightbox() {
        let overlay = document.getElementById('imageLightbox');
        if (!overlay) {
            overlay = document.createElement('div');
            overlay.id = 'imageLightbox';
            overlay.innerHTML =
                '<button type="button" class="lightbox-close" aria-label="Close preview">' +
                '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>' +
                '</button>' +
                '<img id="imageLightboxImg" src="" alt="">';
            document.body.appendChild(overlay);
        }
        const lightboxImg = overlay.querySelector('#imageLightboxImg');

        window.openImageLightbox = function (src, alt) {
            if (!src) return;
            lightboxImg.src = src;
            lightboxImg.alt = alt || '';
            overlay.classList.add('open');
            document.body.style.overflow = 'hidden'; // cegah scroll di belakang
        };
        window.closeImageLightbox = function () {
            overlay.classList.remove('open');
            document.body.style.overflow = '';
            lightboxImg.src = '';
        };

        // Hanya tombol close (X) yang menutup - tidak ada klik-di-luar atau Escape.
        overlay.querySelector('.lightbox-close').addEventListener('click', function () {
            window.closeImageLightbox();
        });

        // Event delegation: tangkap klik gambar di dalam thread pesan.
        const thread = document.getElementById('messagesThread');
        if (thread) {
            thread.addEventListener('click', function (e) {
                const img = e.target.closest('img');
                if (!img) return;
                if (!img.closest('.message-content') && !img.closest('.message-bubble')) return;
                e.preventDefault();  // cegah navigasi <a> pembungkus (buka tab baru)
                window.openImageLightbox(img.currentSrc || img.getAttribute('src'), img.getAttribute('alt'));
            });
        }
    })();

    // ==================== AUTO POLLING: reload pesan & cek email baru ====================
    async function messagePollTick() {
        // Jika tiket dari email, proses inbox dulu
        if (ticketChannel === 'email') {
            try {
                await fetch('/api/email/process-inbox', {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                    },
                    credentials: 'same-origin'
                });
            } catch (_) {}
        }
        // Selalu reload pesan (bisa ada balasan dari agent lain juga)
        await loadMessages();
    }

    function startMessagePolling() {
        // Skip kerja polling selagi tab di-background/minimize - untuk tiket email,
        // tick ini manggil Microsoft Graph (bukan cuma DB lokal) tiap 15 detik; kalau
        // staff buka banyak tab tiket, biaya itu berlipat tanpa ada yang melihat
        // hasilnya. Begitu tab aktif lagi, sinkron ulang segera (bukan nunggu interval
        // berikutnya) supaya pesan tidak basi. Pola sama seperti startEmailPolling()
        // di staging/index.blade.php.
        setInterval(() => { if (!document.hidden) messagePollTick(); }, 15000); // setiap 15 detik
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden) messagePollTick();
        });
    }

    // ==================== MESSAGES ====================
    async function loadMessages() {
        const thread  = document.getElementById('messagesThread');
        const loading = document.getElementById('messagesLoading');

        if (!thread) {
            console.error('[loadMessages] ERROR: #messagesThread tidak ditemukan di DOM');
            return;
        }

        try {
            const response = await fetch(`/api/tickets/${ticketId}/messages`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });

            if (!response.ok) {
                console.error('[loadMessages] Response tidak OK:', response.status);
                if (loading) loading.classList.add('hidden');
                return;
            }

            const data = await response.json();
            if (loading) loading.classList.add('hidden');

            // Tidak ada pesan dari server
            if (!data.success || !data.data || data.data.length === 0) {
                // Hanya tampilkan fallback jika memang belum ada apapun di thread
                if (renderedMessageIds.size === 0) {
                    thread.innerHTML = createFallbackMessage();
                }
                return;
            }

            const messages    = data.data;
            const isFirstLoad = renderedMessageIds.size === 0;

            // Filter hanya pesan yang belum pernah dirender
            const newMessages = messages.filter(msg => !renderedMessageIds.has(msg.id));

            // Rekonsiliasi status "Tidak terkirim" untuk bubble yang SUDAH dirender.
            // Poll bersifat append-only (bubble lama tidak dirender ulang), sehingga NDR
            // yang datang setelah reply terkirim tidak akan terlihat tanpa refresh manual.
            // Update ini surgical: hanya menambah banner/indikator, tidak menyentuh isi
            // pesan/gambar (menghindari flicker inline image).
            reconcileMessageStatuses(messages);

            if (newMessages.length === 0) {
                // Tidak ada pesan baru - DOM tidak disentuh, gambar tidak hilang
                return;
            }

            if (isFirstLoad) {
                // Load pertama: render semua sekaligus (innerHTML sekali, bukan per-pesan)
                thread.innerHTML = messages.map(msg => createMessageBubble(msg)).join('');
                messages.forEach(msg => renderedMessageIds.add(msg.id));

                // Jika ada ?msg= dari notifikasi, scroll & highlight ke pesan tersebut
                const targetMsgId = new URLSearchParams(window.location.search).get('msg');
                if (targetMsgId) {
                    setTimeout(() => scrollToMessage(parseInt(targetMsgId, 10)), 300);
                }
            } else {
                // Poll berikutnya: hanya append pesan baru di bawah, pesan lama tidak disentuh
                newMessages.forEach(msg => {
                    thread.insertAdjacentHTML('beforeend', createMessageBubble(msg));
                    renderedMessageIds.add(msg.id);
                });

                // Bunyi + OS notif jika ada pesan baru dari orang lain (bukan diri sendiri)
                const incomingMessages = newMessages.filter(msg => msg.sender_id !== currentUserId);
                if (incomingMessages.length > 0) {
                    var _chatFn = window.playChatSound || window.playNotifSound;
                    if (typeof _chatFn === 'function') _chatFn();
                    // OS notification hanya saat tab background/minimize
                    if (document.hidden && 'Notification' in window && Notification.permission === 'granted') {
                        const latest = incomingMessages[incomingMessages.length - 1];
                        const isNote = latest.message_type === 'internal_note';
                        const senderLabel = latest.sender_name || (isNote ? 'Someone' : 'Customer');
                        const title = isNote
                            ? senderLabel + ' added an internal note'
                            : senderLabel + ' replied to ticket ' + ({!! $ticket->ticket_number ? json_encode($ticket->ticket_number) : 'null' !!} || '');
                        const body  = latest.message_text
                            ? latest.message_text.substring(0, 100)
                            : (latest.subject || '');
                        const n = new Notification(title, {
                            body: body,
                            icon: '/images/logo_nobg.png',
                            tag:  'ticket-msg-' + latest.id,
                        });
                        n.onclick = function () { window.focus(); n.close(); };
                    }
                }
            }

            // Auto-populate CC input saat ada reply customer baru yang bawa CC -
            // helpdesk tidak perlu mengetik ulang. Helpdesk tetap bisa hapus tag.
            mergeCustomerCcFromMessages(newMessages);

            thread.scrollTop = thread.scrollHeight;

        } catch (error) {
            console.error('[loadMessages] EXCEPTION:', error.name, error.message);
            if (loading) loading.classList.add('hidden');
            // Hanya tampilkan fallback jika thread masih kosong
            if (renderedMessageIds.size === 0) {
                thread.innerHTML = createFallbackMessage();
            }
        }
    }

    // Rekonsiliasi bubble yang sudah dirender saat status email berubah jadi 'failed'
    // (merah) atau 'partial' (amber) - mis. NDR/bounce datang setelah reply terkirim.
    // Poll bersifat append-only (bubble lama tidak dirender ulang), jadi tanpa ini banner
    // baru terlihat setelah refresh. Surgical: hanya menambah/menukar banner + indikator
    // status; isi pesan & gambar tidak disentuh.
    function reconcileMessageStatuses(messages) {
        messages.forEach(msg => {
            const status = msg.email_status;
            if (status !== 'failed' && status !== 'partial') return;
            const wrap = document.querySelector(`[data-msg-id="${msg.id}"]`);
            if (!wrap) return;
            const bubble = wrap.querySelector('.message-bubble');
            if (!bubble) return;

            // Sudah ditandai dengan status yang sama → tidak perlu diapa-apakan.
            const already = (status === 'failed'  && bubble.classList.contains('email-failed'))
                         || (status === 'partial' && bubble.classList.contains('email-partial'));
            if (already) return;

            // Bersihkan penanda lama (menangani transisi partial → failed saat NDR menyusul).
            bubble.classList.remove('email-failed', 'email-partial');
            bubble.querySelectorAll('.msg-failed-banner, .msg-warn-banner').forEach(el => el.remove());
            bubble.querySelectorAll('.msg-status.failed, .msg-status.partial').forEach(el => el.remove());

            bubble.classList.add(status === 'failed' ? 'email-failed' : 'email-partial');
            const banner    = deliveryBannerHtml(msg);
            const statusRow = bubble.querySelector('.msg-status-row');
            if (statusRow) {
                statusRow.insertAdjacentHTML('beforebegin', banner);
                statusRow.querySelectorAll('.msg-status').forEach(el => el.remove()); // ganti indikator lama
                statusRow.insertAdjacentHTML('afterbegin', statusIndicator(msg));
            } else {
                bubble.insertAdjacentHTML('beforeend', banner);
            }
        });
    }

    // â"€â"€ Render attachment list (gambar inline, file sebagai link download) â"€â"€â"€â"€â"€â"€
    // bodyHasInlineImages: true jika message_html sudah me-render inline image di
    //   dalam body (email setelah CID replacement, ATAU internal note yang
    //   inline image-nya sudah jadi <img src="/storage/..."> lewat InlineImageService).
    //   Bila true, jangan tampilkan inline image lagi sebagai thumbnail (cegah double).
    function renderAttachments(attachments, bodyHasInlineImages = false) {
        if (!attachments || attachments.length === 0) return '';

        // Pisahkan inline images dan file biasa
        // Jika body sudah punya inline image: abaikan is_inline (sudah ada di message_html)
        const inlineImgs = bodyHasInlineImages
            ? []
            : attachments.filter(a => a.is_inline && a.url && a.mime_type?.startsWith('image/'));
        // Bila body sudah punya inline image: juga exclude is_inline=true dari files (sudah ada di HTML body)
        const files = bodyHasInlineImages
            ? attachments.filter(a => !a.is_inline)
            : attachments.filter(a => !inlineImgs.includes(a));

        let html = '';

        if (inlineImgs.length > 0) {
            html += `<div class="mt-2 flex flex-wrap gap-2">`;
            inlineImgs.forEach(img => {
                html += `<a href="${img.url}" target="_blank" title="${escHtml(img.file_name)}">
                    <img src="${img.url}" alt="${escHtml(img.file_name)}"
                         class="max-h-48 max-w-xs rounded-lg border border-gray-200 cursor-zoom-in hover:opacity-90 transition-opacity"
                         onerror="this.style.display='none'">
                </a>`;
            });
            html += `</div>`;
        }

        if (files.length > 0) {
            html += `<div class="mt-2 space-y-1">`;
            files.forEach(file => {
                const icon   = attachmentIcon(file.attachment_type, file.mime_type);
                const size   = formatFileSize(file.file_size);
                const isImg  = file.mime_type?.startsWith('image/');
                // Link cloud (referenceAttachment OneDrive/SharePoint): buka di tab baru,
                // bukan diunduh (file ada di drive pengirim, tak bisa kita proxy).
                const isLink = file.attachment_type === 'link';
                // Tanpa URL jangan render tautan: href="null" membuat browser
                // mengunduh halaman 404 ("File wasn't available on site").
                const actions = !file.url
                    ? `<span class="text-xs text-gray-400" title="This file cannot be retrieved">File unavailable</span>`
                    : isLink
                    ? `<a href="${file.url}" target="_blank" rel="noopener" class="text-xs text-blue-500 hover:underline">Open</a>`
                    : `${isImg ? `<a href="${file.url}" target="_blank" class="text-xs text-blue-500 hover:underline">View</a>` : ''}
                       <a href="${file.url}" download="${escHtml(file.file_name)}" class="text-xs text-blue-500 hover:underline">Download</a>`;
                html += `<div class="flex items-center gap-2 bg-white border border-gray-200 rounded-lg px-3 py-2 max-w-xs">
                    ${icon}
                    <div class="flex-1 min-w-0">
                        <p class="text-xs font-medium text-gray-700 truncate">${escHtml(file.file_name)}</p>
                        ${size ? `<p class="text-[10px] text-gray-400">${size}</p>` : (isLink ? `<p class="text-[10px] text-gray-400">Cloud link</p>` : '')}
                    </div>
                    <div class="flex gap-1 flex-shrink-0">
                        ${actions}
                    </div>
                </div>`;
            });
            html += `</div>`;
        }

        return html;
    }

    // SVG icons (not emoji) - production server kadang tidak set Content-Type charset=utf-8
    // sehingga emoji UTF-8 ter-render mojibake (e.g. "ÖŸ"). SVG aman dari masalah charset
    // dan font emoji OS yang berbeda-beda.
    function attachmentIcon(type, mime, sizeClass = 'w-5 h-5') {
        const cls = `${sizeClass} flex-shrink-0`;
        if (type === 'link') return `<svg xmlns="http://www.w3.org/2000/svg" class="${cls} text-sky-500" fill="currentColor" viewBox="0 0 20 20"><path d="M5.5 13a3.5 3.5 0 01-.369-6.98 4 4 0 117.753-1.977A4.5 4.5 0 1113.5 13H5.5z"/></svg>`;
        if (type === 'email' || mime === 'message/rfc822') return `<svg xmlns="http://www.w3.org/2000/svg" class="${cls} text-indigo-500" fill="currentColor" viewBox="0 0 20 20"><path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z"/><path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z"/></svg>`;
        if (mime?.startsWith('image/')) return `<svg xmlns="http://www.w3.org/2000/svg" class="${cls} text-purple-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4 3a2 2 0 00-2 2v10a2 2 0 002 2h12a2 2 0 002-2V5a2 2 0 00-2-2H4zm12 12H4l4-8 3 6 2-4 3 6z" clip-rule="evenodd"/></svg>`;
        if (type === 'pdf')             return `<svg xmlns="http://www.w3.org/2000/svg" class="${cls} text-red-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/></svg>`;
        if (type === 'document')        return `<svg xmlns="http://www.w3.org/2000/svg" class="${cls} text-blue-500" fill="currentColor" viewBox="0 0 20 20"><path d="M9 2a2 2 0 00-2 2v8a2 2 0 002 2h6a2 2 0 002-2V6.414A2 2 0 0016.414 5L14 2.586A2 2 0 0012.586 2H9z"/><path d="M3 8a2 2 0 012-2v10h8a2 2 0 01-2 2H5a2 2 0 01-2-2V8z"/></svg>`;
        if (type === 'spreadsheet')     return `<svg xmlns="http://www.w3.org/2000/svg" class="${cls} text-green-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M3 4a1 1 0 011-1h12a1 1 0 011 1v12a1 1 0 01-1 1H4a1 1 0 01-1-1V4zm10 1H7v3h6V5zm-6 4v3h2V9H7zm0 4v2h2v-2H7zm4 0v2h2v-2h-2zm0-1v-3h2v3h-2z" clip-rule="evenodd"/></svg>`;
        if (type === 'archive')         return `<svg xmlns="http://www.w3.org/2000/svg" class="${cls} text-amber-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4 4a2 2 0 012-2h8a2 2 0 012 2v12a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm5 1a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1zm0 3a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1zm0 3a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1zm0 3a1 1 0 011-1h.01a1 1 0 110 2H10a1 1 0 01-1-1z" clip-rule="evenodd"/></svg>`;
        return `<svg xmlns="http://www.w3.org/2000/svg" class="${cls} text-gray-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8 4a3 3 0 00-3 3v4a5 5 0 0010 0V7a1 1 0 112 0v4a7 7 0 11-14 0V7a5 5 0 0110 0v4a3 3 0 11-6 0V7a1 1 0 012 0v4a1 1 0 102 0V7a3 3 0 00-3-3z" clip-rule="evenodd"/></svg>`;
    }

    function formatFileSize(bytes) {
        if (!bytes) return '';
        if (bytes < 1024)       return bytes + ' B';
        if (bytes < 1048576)    return (bytes / 1024).toFixed(1) + ' KB';
        return (bytes / 1048576).toFixed(1) + ' MB';
    }

    function escHtml(str) {
        if (!str) return '';
        return str.replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // â"€â"€ Linkify: buat URL plain text jadi <a> yang bisa diklik â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
    // Inline style dipakai langsung agar tidak kalah oleh CSS cascade (Tailwind, dsb).
    const _linkStyle = 'color:#2563eb;text-decoration:underline;word-break:break-all;';

    // linkifyHtml: aman untuk HTML yang sudah ada - tidak menyentuh attribute di
    // dalam tag (mis. src="http://..."). Pecah di SEMUA tag (bukan hanya <a>) agar
    // URL di dalam atribut tidak di-linkify (yang bikin HTML rusak, mis. <img src>
    // berubah jadi <img src="<a href=...>URL</a>"> dan di-render sebagai text).
    function linkifyHtml(html) {
        if (!html) return html;
        // Split by complete HTML tag (opening/closing/self-closing). Text nodes berada
        // di index genap, tag di index ganjil - hanya text node yang di-linkify.
        const parts = html.split(/(<[^>]*>)/g);
        return parts.map((part, i) => {
            if (i % 2 === 1) return part; // tag - jangan diubah
            return part.replace(
                /(https?:\/\/[^\s<>"'()[\]{}]+)/gi,
                `<a href="$1" target="_blank" rel="noopener noreferrer" style="${_linkStyle}">$1</a>`
            );
        }).join('');
    }

    // linkifyText: untuk plain text - escape HTML dulu (XSS safe) lalu linkify.
    function linkifyText(text) {
        if (!text) return '';
        const esc = text
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
        return esc.replace(
            /(https?:\/\/[^\s<>"]+)/gi,
            `<a href="$1" target="_blank" rel="noopener noreferrer" style="${_linkStyle}">$1</a>`
        );
    }

    // ── Ref nomor tiket "#NNNNNNNN" di internal note → hyperlink ────────────────
    // Sinkron: dijalankan saat string HTML bubble dibangun (sama jalur & mekanisme
    // dengan linkifyHtml untuk URL). "#26070128" → <a href="/ticket/ref/26070128">;
    // di server route itu me-resolve ke tiket-nya lalu redirect, atau tampilkan
    // halaman "tiket tidak ditemukan" bila nomornya tidak ada.
    //
    // Hanya text node yang disentuh (pecah di semua tag). "#" cocok bila di awal string
    // ATAU tidak menempel huruf/angka/underscore (bagian kata/ID), "/" (fragment URL
    // mis. .../#12345), atau "&"/"#" (entity HTML) - karakter pembatas itu (pre) di-emit
    // ulang apa adanya. Spasi opsional setelah "#" ("tiket # 26070128") dinormalisasi
    // jadi "#26070128" pada teks link.
    function linkifyTicketRefsHtml(html) {
        if (!html) return html;
        return html.split(/(<[^>]*>)/g).map((part, i) => {
            if (i % 2 === 1) return part; // tag utuh - jangan disentuh
            return part.replace(
                /(^|[^\w/&#])#[ \t]?(\d{6,10})(?!\d)/g,
                (m, pre, num) => `${pre}<a href="/ticket/ref/${num}" target="_blank" rel="noopener noreferrer" style="${_linkStyle}" title="Open ticket #${num}">#${num}</a>`
            );
        }).join('');
    }

    // Untuk internal note: ref tiket DULU (menghasilkan href relatif), baru URL absolut.
    function linkifyNoteHtml(html) {
        return linkifyHtml(linkifyTicketRefsHtml(html));
    }

    // Lapisan kedua XSS: HTML pesan (email masuk, catatan, balasan) disaring lagi di browser
    // sebelum dimasukkan ke innerHTML. Server sudah menyaring data baru, tetapi pesan lama
    // dan jalur yang terlewat tetap terlindungi di sini. Script, event handler, javascript:,
    // iframe dan form dibuang oleh DOMPurify; atribut id/name dibuang agar tidak menimpa
    // elemen halaman; class dibuang kecuali kelas yang sengaja dipakai pesan buatan sistem
    // (email tidak boleh membawa kelas Tailwind seperti "fixed inset-0" untuk menimpa UI).
    const SAFE_MSG_CLASSES = new Set(['deliv-card']);
    function safeMsgHtml(html) {
        if (!html) return html;
        if (typeof DOMPurify === 'undefined') return escHtml(String(html)); // gagal aman bila library tidak termuat
        const frag = DOMPurify.sanitize(String(html), {
            FORBID_TAGS: ['style', 'form', 'input', 'button', 'textarea', 'select', 'iframe'],
            FORBID_ATTR: ['id', 'name'],
            ADD_ATTR: ['target'],
            RETURN_DOM_FRAGMENT: true,
        });
        frag.querySelectorAll('[class]').forEach(function (el) {
            const keep = (el.getAttribute('class') || '').split(/\s+/).filter(function (c) { return SAFE_MSG_CLASSES.has(c); });
            if (keep.length) el.setAttribute('class', keep.join(' ')); else el.removeAttribute('class');
        });
        const holder = document.createElement('div');
        holder.appendChild(frag);
        return holder.innerHTML;
    }

    // Ganti sisa referensi cid: yang tidak ter-replace backend dengan placeholder
    function sanitizeEmailHtml(html) {
        if (!html) return html;
        return html.replace(/<img\b([^>]*)\bsrc\s*=\s*["']cid:[^"']*["']([^>]*)>/gi,
            '<span class="inline-flex items-center gap-1.5 text-xs text-gray-400 bg-gray-50 border border-gray-200 rounded px-2 py-1">' +
            '<i class="fas fa-image" style="font-size:10px"></i> Image unavailable</span>'
        );
    }

    // â"€â"€ Pilih konten pesan: HTML dari email atau plain text dari web â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
    function messageContent(msg) {
        // Email dengan HTML body &rarr; render HTML + linkify URL plain text yang tidak terbungkus <a>
        if (msg.channel === 'email' && msg.message_html) {
            const bodyClass = msg.message_type === 'internal_note' ? 'acc-mail-body' : 'email-html-body';
            return `<div class="message-content text-sm text-gray-700 ${bodyClass}">${linkifyHtml(sanitizeEmailHtml(safeMsgHtml(msg.message_html)))}</div>`;
        }

        // Internal note: render Quill HTML (contains @mention chips with color formatting)
        // Fall back to plain text with mention highlighting if no html
        if (msg.message_type === 'internal_note') {
            if (msg.message_html) {
                return `<div class="message-content text-sm text-gray-700">${linkifyNoteHtml(safeMsgHtml(msg.message_html))}</div>`;
            }
            if (!msg.message_body) return '';
            const highlighted = msg.message_body.replace(/@([\w.]+(?:\s[\w.]+)*)/g, (match) =>
                `<span class="inline-flex items-center px-1.5 py-0.5 bg-blue-100 text-blue-700 rounded text-xs font-semibold">${escHtml(match)}</span>`
            );
            return `<div class="message-content text-sm text-gray-700">${linkifyTicketRefsHtml(linkifyText(highlighted))}</div>`;
        }

        // Employee reply dengan message_html &rarr; render HTML + linkify URL plain text
        if (msg.sender_type === 'employee' && msg.message_html) {
            return `<div class="message-content text-sm text-gray-700 email-html-body">${linkifyHtml(sanitizeEmailHtml(safeMsgHtml(msg.message_html)))}</div>`;
        }

        // Web reply atau customer message &rarr; escape + linkify (XSS safe)
        if (!msg.message_body) return '';
        return `<div class="message-content text-sm text-gray-700 whitespace-pre-wrap">${linkifyText(msg.message_body)}</div>`;
    }

    // Status delivery icon: single check (sent) dan double check (delivered/read)
    const ICON_CHECK_SINGLE = `<span class="check-pair"><svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"/></svg></span>`;
    const ICON_CHECK_DOUBLE = `<span class="check-pair"><svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"/></svg><svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd"/></svg></span>`;

    /**
     * Status indikator delivery untuk reply helpdesk &rarr; customer.
     * - Sent (&#10003; abu-abu)            : pesan tersimpan ke DB (default web)
     * - Sent via email (&#10003;&#10003; abu-abu) : email berhasil dikirim ke inbox customer
     * - Read (&#10003;&#10003; biru)              : customer sudah baca pesan di Jarvies
     *
     * Tidak ditampilkan untuk: pesan customer (sender_type='customer'),
     * internal note, atau system message - indikator hanya relevan saat
     * helpdesk perlu tahu apakah pesannya sampai dan dibaca customer.
     */
    const ICON_WARNING = `<svg viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>`;

    function statusIndicator(msg) {
        if (msg.sender_type !== 'employee') return '';
        if (msg.message_type === 'internal_note') return '';

        // Email GAGAL total → indikator merah. Banner alasan penuh dirender di dalam bubble.
        if (msg.email_status === 'failed') {
            const reason = (msg.email_error || 'Email could not be delivered to the customer.').replace(/"/g, '&quot;');
            return `<div class="msg-status failed" title="${reason}">${ICON_WARNING}<span>Not delivered</span></div>`;
        }

        // Email terkirim SEBAGIAN (sebagian penerima gagal) → indikator amber.
        if (msg.email_status === 'partial') {
            const reason = (msg.email_error || 'Some recipients did not receive the email.').replace(/"/g, '&quot;');
            return `<div class="msg-status partial" title="${reason}">${ICON_WARNING}<span>Partially delivered</span></div>`;
        }

        // Format read_at sebagai tooltip "Read at 06 May 2026, 14:25 (WIB)"
        let readAtTip = '';
        if (msg.read_at) {
            try {
                const t = new Date(msg.read_at).toLocaleString('en-GB', {
                    timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric',
                    hour: '2-digit', minute: '2-digit', hour12: false
                }) + ' (WIB)';
                readAtTip = `Read at ${t}`;
            } catch (e) { readAtTip = 'Read by customer'; }
        } else {
            readAtTip = 'Read by customer';
        }

        if (msg.is_read_by_customer) {
            return `<div class="msg-status read" title="${readAtTip}">${ICON_CHECK_DOUBLE}<span>Read</span></div>`;
        }

        if (msg.channel === 'email' && msg.email_message_id) {
            return `<div class="msg-status" title="Delivered to customer email">${ICON_CHECK_DOUBLE}<span>Sent via email</span></div>`;
        }

        return `<div class="msg-status" title="Saved to ticket">${ICON_CHECK_SINGLE}<span>Sent</span></div>`;
    }

    // Banner alasan di dalam bubble: merah untuk gagal total, amber untuk terkirim sebagian.
    // Mengembalikan '' jika status normal. Dipakai createMessageBubble & reconcileMessageStatuses.
    function deliveryBannerHtml(msg) {
        if (msg.email_status !== 'failed' && msg.email_status !== 'partial') return '';
        const partial = msg.email_status === 'partial';
        const cls   = partial ? 'msg-warn-banner'  : 'msg-failed-banner';
        const tcls  = partial ? 'msg-warn-title'   : 'msg-failed-title';
        const rcls  = partial ? 'msg-warn-reason'  : 'msg-failed-reason';
        const title = partial ? 'Email partially delivered' : 'Email not delivered to customer';
        const reason = escHtml(msg.email_error || (partial
            ? 'Some recipients did not receive the email.'
            : 'There was a problem with the email server. Please try resending.'));
        return `<div class="${cls}">${ICON_WARNING}<div>`
            + `<span class="${tcls}">${title}</span>`
            + `<span class="${rcls}">${reason}</span></div></div>`;
    }

    const SLA_ICON = `<svg fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>`;

    function slaMsgBtn(msg) {
        const hasSla = !!(msg.sla_message && msg.sla_message.trim());
        const tip    = hasSla ? escHtml(msg.sla_message) : 'Add SLA message';
        return `<button class="sla-open-btn${hasSla ? ' has-sla' : ''}"
                        title="${tip}"
                        onclick="openSlaModal(${msg.id}, this)"
                        data-sla-val="${escHtml(msg.sla_message || '')}">
                    ${SLA_ICON}Note
                </button>`;
    }

    let _slaCurrentMsgId   = null;
    let _slaCurrentTrigger = null;

    function openSlaModal(messageId, triggerBtn) {
        _slaCurrentMsgId   = messageId;
        _slaCurrentTrigger = triggerBtn;
        const existing = triggerBtn.dataset.slaVal || '';
        document.getElementById('slaMsgTextarea').value = existing;
        document.getElementById('slaMsgModal').classList.remove('hidden');
        document.getElementById('slaMsgTextarea').focus();
    }

    function closeSlaModal() {
        document.getElementById('slaMsgModal').classList.add('hidden');
        _slaCurrentMsgId   = null;
        _slaCurrentTrigger = null;
    }

    async function submitSlaMessage() {
        if (!_slaCurrentMsgId) return;
        const val = document.getElementById('slaMsgTextarea').value.trim();
        const btn = document.getElementById('slaSaveBtn');
        btn.disabled = true;
        btn.textContent = 'Saving...';
        try {
            const res = await fetch(`/api/tickets/${ticketId}/messages/${_slaCurrentMsgId}/sla-message`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                body: JSON.stringify({ sla_message: val })
            });
            if (res.ok && _slaCurrentTrigger) {
                _slaCurrentTrigger.dataset.slaVal = val;
                _slaCurrentTrigger.classList.toggle('has-sla', val.length > 0);
                _slaCurrentTrigger.title = val.length > 0 ? val : 'Add SLA message';
            }
            closeSlaModal();
        } catch (err) {
            console.error('Failed to save SLA message', err);
        } finally {
            btn.disabled = false;
            btn.textContent = 'Save';
        }
    }

    // ── To/Cc recipient badge (bubble chat) ─────────────────────────────────────
    // Tampilkan maksimal 2 nama + tombol "+N lainnya" yang membuka popover kecil
    // berisi daftar lengkap (scrollable). Dipakai untuk badge "To:" dan "Cc:" -
    // dibuat lewat popover (bukan expand inline) supaya bubble tetap ringkas walau
    // penerima CC-nya banyak (puluhan).
    function renderRecipientBadge(kind, label, list, msgId, alignEnd) {
        if (!list || list.length === 0) return '';

        const recip = item => typeof item === 'string'
            ? { addr: item, name: item }
            : { addr: item.address || '', name: item.name || item.address || '' };

        const VISIBLE = 2;
        const extra   = list.length - VISIBLE;
        const popId   = `recipPop-${kind}-${msgId}`;
        const chip    = item => {
            const { addr, name } = recip(item);
            return `<span class="truncate max-w-[160px]" title="${escHtml(addr)}">${escHtml(name)}</span>`;
        };
        const iconSvg = kind === 'to'
            ? `<svg style="width:9px;height:9px;flex-shrink:0" viewBox="0 0 20 20" fill="currentColor"><path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z"/><path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z"/></svg>`
            : `<svg style="width:9px;height:9px;flex-shrink:0" viewBox="0 0 20 20" fill="currentColor"><path d="M9 6a3 3 0 11-6 0 3 3 0 016 0zM17 6a3 3 0 11-6 0 3 3 0 016 0zM12.93 17c.046-.327.07-.66.07-1a6.97 6.97 0 00-1.5-4.33A5 5 0 0119 16v1h-6.07zM6 11a5 5 0 015 5v1H1v-1a5 5 0 015-5z"/></svg>`;

        const popoverList = list.map(item => {
            const { addr, name } = recip(item);
            return `<div class="truncate px-2 py-1 rounded hover:bg-gray-50" title="${escHtml(addr)}">${escHtml(name)}</div>`;
        }).join('');

        return `<span class="inline-flex flex-wrap ${alignEnd ? 'justify-end' : ''} items-center gap-x-1 gap-y-0.5 max-w-full text-[10px] text-gray-400 mt-0.5">
            <span class="inline-flex items-center gap-1 flex-shrink-0">
                ${iconSvg}
                <span class="font-medium text-gray-500">${label}:</span>
            </span>
            ${list.slice(0, VISIBLE).map(chip).join('<span>,</span>')}
            ${extra > 0 ? `
                <span>,</span>
                <button type="button" class="text-blue-500 hover:text-blue-700 font-medium hover:underline flex-shrink-0"
                    onclick="toggleRecipientPopover(event, '${popId}')">+${extra} lainnya</button>
                <div id="${popId}" class="hidden fixed z-[9999] bg-white border border-gray-200 rounded-lg shadow-xl py-1.5 min-w-[160px] max-w-[280px] max-h-[220px] overflow-y-auto text-[11px] text-gray-700 text-left">
                    <div class="font-semibold text-gray-400 uppercase tracking-wide text-[9px] px-2 pb-1">${label} &middot; ${list.length}</div>
                    ${popoverList}
                </div>
            ` : ''}
        </span>`;
    }

    let openRecipientPopoverId = null;
    function closeRecipientPopover() {
        if (!openRecipientPopoverId) return;
        document.getElementById(openRecipientPopoverId)?.classList.add('hidden');
        openRecipientPopoverId = null;
    }
    function toggleRecipientPopover(event, popId) {
        event.stopPropagation();
        const el = document.getElementById(popId);
        if (!el) return;

        const wasOpen = popId === openRecipientPopoverId;
        closeRecipientPopover();
        if (wasOpen) return;

        // Posisikan fixed relatif ke tombol pemicu agar tidak terpotong overflow bubble
        const rect = event.currentTarget.getBoundingClientRect();
        el.style.left = Math.min(rect.left, window.innerWidth - 290) + 'px';
        const spaceBelow = window.innerHeight - rect.bottom;
        if (spaceBelow < 230 && rect.top > 230) {
            el.style.bottom = (window.innerHeight - rect.top + 4) + 'px';
            el.style.top    = 'auto';
        } else {
            el.style.top    = (rect.bottom + 4) + 'px';
            el.style.bottom = 'auto';
        }
        el.classList.remove('hidden');
        openRecipientPopoverId = popId;
    }
    document.addEventListener('click', function (e) {
        if (openRecipientPopoverId && !e.target.closest(`#${openRecipientPopoverId}`)) closeRecipientPopover();
    });

    function createMessageBubble(msg) {
        messageCache.set(msg.id, msg);
        // Meeting events - kartu khusus di tengah chat
        if (msg.message_type === 'meeting_started' || msg.message_type === 'meeting_ended') {
            const isStart  = msg.message_type === 'meeting_started';
            const cardBg   = isStart ? 'bg-purple-50 border-purple-200' : 'bg-green-50 border-green-200';
            const iconClr  = isStart ? 'text-purple-500' : 'text-green-500';
            const titleClr = isStart ? 'text-purple-800' : 'text-green-800';
            const byClr    = isStart ? 'text-purple-600' : 'text-green-600';
            const title    = isStart ? 'Meeting Dimulai' : 'Meeting Selesai';
            const badge    = isStart
                ? `<span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-purple-100 text-purple-700">SLA Dijeda</span>`
                : `<span class="text-[10px] font-semibold px-1.5 py-0.5 rounded bg-green-100 text-green-700">SLA Dilanjutkan</span>`;
            const date = new Date(msg.created_at).toLocaleString('en-GB', {
                timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric',
                hour: '2-digit', minute: '2-digit', hour12: false
            }) + ' (WIB)';
            const byLine = msg.sender_name
                ? `<p class="text-[11px] ${byClr} mt-0.5">oleh ${escHtml(msg.sender_name)}</p>` : '';

            // Parse metadata dari message body
            let notesText = msg.message_body || '';
            let linkHtml  = '';
            let scheduleHtml = '';

            // Extract MeetingStart / MeetingEnd
            const fmtMeetingTime = (iso) => {
                try {
                    return new Date(iso).toLocaleString('id-ID', {
                        timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric',
                        hour: '2-digit', minute: '2-digit', hour12: false
                    }) + ' WIB';
                } catch { return iso; }
            };
            const startMatch = notesText.match(/(?:^|\n)MeetingStart:\s*(\S+)/i);
            const endMatch   = notesText.match(/(?:^|\n)MeetingEnd:\s*(\S+)/i);
            if (startMatch || endMatch) {
                const startStr = startMatch ? fmtMeetingTime(startMatch[1]) : '-';
                const endStr   = endMatch   ? fmtMeetingTime(endMatch[1])   : '-';
                scheduleHtml = `<div class="mt-2 text-xs text-gray-600 space-y-0.5">
                    <div class="flex items-center gap-1.5">
                        <svg class="w-3 h-3 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span><span class="text-gray-400">Mulai:</span> ${startStr}</span>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <svg class="w-3 h-3 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span><span class="text-gray-400">Selesai:</span> ${endStr}</span>
                    </div>
                </div>`;
                notesText = notesText
                    .replace(/(?:^|\n)MeetingStart:\s*\S+/i, '')
                    .replace(/(?:^|\n)MeetingEnd:\s*\S+/i, '')
                    .trim();
            }

            // Extract link
            const linkMatch = notesText.match(/(?:^|\n)Link:\s*(https?:\/\/\S+)/i);
            if (linkMatch) {
                const url = linkMatch[1];
                linkHtml  = `<a href="${url}" target="_blank" rel="noopener noreferrer"
                    class="inline-flex items-center gap-1.5 mt-2 px-3 py-1.5 text-xs font-semibold rounded-lg bg-purple-700 text-white hover:bg-purple-800 transition-colors">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.069A1 1 0 0121 8.868v6.264a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>
                    Join Meeting
                </a>`;
                notesText = notesText.replace(/(?:^|\n)Link:\s*https?:\/\/\S+/i, '').trim();
            }
            const notesLine = notesText && notesText !== 'Meeting dimulai' && notesText !== 'Meeting selesai' && notesText !== 'Jadwal meeting dibuat'
                ? `<p class="text-xs text-gray-600 mt-1.5 whitespace-pre-wrap">${escHtml(notesText)}</p>` : '';
            return `<div class="flex justify-center my-3 px-4">
                <div class="flex items-start gap-2.5 px-4 py-3 rounded-xl border ${cardBg} w-full max-w-md">
                    <svg class="w-4 h-4 mt-0.5 flex-shrink-0 ${iconClr}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.069A1 1 0 0121 8.868v6.264a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                    </svg>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center justify-between gap-2 flex-wrap">
                            <div class="flex items-center gap-1.5">
                                <span class="text-xs font-semibold ${titleClr}">${title}</span>
                                ${badge}
                            </div>
                            <span class="text-[10px] text-gray-400 flex-shrink-0">${date}</span>
                        </div>
                        ${byLine}
                        ${scheduleHtml}
                        ${notesLine}
                        ${linkHtml}
                    </div>
                </div>
            </div>`;
        }

        // System messages (status changes, audit log) &rarr; centered pill, no bubble.
        // Real system messages are never email-channel - they're web/null from server-side events.
        // CC email replies from unregistered senders get stored as sender_type='system' by
        // processInbox(), but they are real human messages and must render as chat bubbles.
        const isSystem = (msg.sender_type === 'system' && msg.channel !== 'email')
                      || /^Status change to "/i.test(msg.message_body || msg.message || '');
        if (isSystem) {
            const date = new Date(msg.created_at).toLocaleString('en-GB', {
                timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric',
                hour: '2-digit', minute: '2-digit', hour12: false
            }) + ' (WIB)';
            return `<div class="flex justify-center my-2">
                <span class="text-xs text-gray-500 bg-gray-100 border border-gray-200 px-3 py-1.5 rounded-full" title="${date}">${escHtml(msg.message_body || msg.message || '')}</span>
            </div>`;
        }

        const isEmployee     = msg.sender_type === 'employee';
        // An internal entry that is an email (such as an accommodation email) is drawn as an email bubble, with a
        // "Staff only" mark, not as a yellow note: it has recipients and the email as it was sent.
        const isStaffEmail   = msg.message_type === 'internal_note' && msg.channel === 'email';
        const isInternalNote = msg.message_type === 'internal_note' && !isStaffEmail;
        const mineStaffEmail = isStaffEmail && !!msg.sender_id && !!currentUserId && String(msg.sender_id) === String(currentUserId);
        const alignRight     = isStaffEmail ? mineStaffEmail : (msg.sender_type === 'employee');
        const senderName     = msg.sender_name || (isEmployee ? 'Employee' : 'Customer');
        const initials       = senderName.substring(0, 1).toUpperCase();
        const date           = new Date(msg.created_at).toLocaleString('en-GB', {
            timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric',
            hour: '2-digit', minute: '2-digit', hour12: false
        }) + ' (WIB)';

        const channelBadge = msg.channel === 'email'
            ? `<span class="msg-channel-badge msg-channel-email"><svg style="width:9px;height:9px;display:inline" viewBox="0 0 20 20" fill="currentColor"><path d="M2.003 5.884L10 9.882l7.997-3.998A2 2 0 0016 4H4a2 2 0 00-1.997 1.884z"/><path d="M18 8.118l-8 4-8-4V14a2 2 0 002 2h12a2 2 0 002-2V8.118z"/></svg> Email</span>`
            : `<span class="msg-channel-badge msg-channel-web"><svg style="width:9px;height:9px;display:inline" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zM4.332 8.027a6.012 6.012 0 011.912-2.706C6.512 5.73 6.974 6 7.5 6A1.5 1.5 0 019 7.5V8a2 2 0 004 0 2 2 0 011.523-1.943A5.977 5.977 0 0116 10c0 .34-.028.675-.083 1H15a2 2 0 00-2 2v2.197A5.973 5.973 0 0110 16v-2a2 2 0 00-2-2 2 2 0 01-2-2 2 2 0 00-1.668-1.973z" clip-rule="evenodd"/></svg> Web</span>`;

        // To/Cc badge - hanya tampil untuk pesan email. Ringkas (2 nama + "+N lainnya"),
        // sisanya dibuka lewat popover (lihat renderRecipientBadge) alih-alih expand inline,
        // supaya bubble tidak melebar/terpecah saat CC-nya banyak (puluhan penerima).
        // Normalisasi cc_emails: API mungkin kembalikan array atau JSON string (data lama).
        const rawCc  = msg.cc_emails;
        const ccList = Array.isArray(rawCc) ? rawCc
                     : (typeof rawCc === 'string' && rawCc ? ((() => { try { return JSON.parse(rawCc); } catch(e) { return []; } })()) : []);
        // To PER-PESAN: API menurunkannya dari `email_recipients` pesan itu sendiri (minus CC),
        // dengan fallback ke ticket.to_emails untuk pesan lama. Pakai ini - BUKAN snapshot
        // ticket global - supaya badge "To" mencerminkan penerima aktual pesan tsb (mis. saat
        // helpdesk mengganti alamat To sebelum kirim), bukan To composer saat halaman dibuka.
        const rawTo  = msg.to_emails;
        const toList = Array.isArray(rawTo) ? rawTo
                     : (typeof rawTo === 'string' && rawTo ? ((() => { try { return JSON.parse(rawTo); } catch(e) { return []; } })()) : []);
        const toBadge = msg.channel === 'email'
            ? renderRecipientBadge('to', 'To', (toList.length ? toList : ticketToEmailsInitial), msg.id, alignRight)
            : '';
        const ccBadge = renderRecipientBadge('cc', 'Cc', ccList, msg.id, alignRight);

        // Body sudah me-render inline image bila: email dengan HTML body, ATAU
        // internal note dengan message_html (inline image-nya jadi <img src="/storage/...">).
        // Keduanya tidak boleh menampilkan ulang inline image sebagai thumbnail (cegah double).
        const bodyHasInlineImages = !!msg.message_html
            && (msg.channel === 'email' || msg.message_type === 'internal_note');
        const attachmentsHtml = renderAttachments(msg.attachments, bodyHasInlineImages);

        if (isInternalNote) {
            const isMine = msg.sender_id && currentUserId && String(msg.sender_id) === String(currentUserId);
            const avatarBgNote = isMine ? 'bg-amber-400' : 'bg-amber-200';
            const avatarTextNote = isMine ? 'text-white' : 'text-amber-800';
            const bubbleExtra = isMine ? 'mine' : '';
            const noteBadge = `<span class="inline-flex items-center gap-1 text-[10px] bg-amber-200 text-amber-800 px-1.5 py-0.5 rounded font-semibold leading-none"><svg class="w-2.5 h-2.5" fill="currentColor" viewBox="0 0 20 20" xmlns="http://www.w3.org/2000/svg"><path d="M17.414 2.586a2 2 0 00-2.828 0L7 10.172V13h2.828l7.586-7.586a2 2 0 000-2.828z"/><path fill-rule="evenodd" d="M2 6a2 2 0 012-2h4a1 1 0 010 2H4v10h10v-4a1 1 0 112 0v4a2 2 0 01-2 2H4a2 2 0 01-2-2V6z" clip-rule="evenodd"/></svg>Internal Note</span>`;

            // Soft-deleted placeholder
            if (msg.is_deleted) {
                const delText = isMine ? 'You deleted this note' : 'Internal note deleted';
                const delBubble = `<div class="message-bubble internal-note ${bubbleExtra} p-3 inline-block text-left italic text-gray-400 text-sm flex items-center gap-1.5">
                    <svg class="w-3.5 h-3.5 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    ${delText}
                </div>`;
                if (isMine) {
                    return `<div class="flex gap-3 flex-row-reverse" data-msg-id="${msg.id}">
                        <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 ${avatarBgNote} ${avatarTextNote} text-xs font-bold">${initials}</div>
                        <div class="text-right">
                            <div class="flex items-center gap-2 justify-end mb-1">
                                ${noteBadge}<span class="text-sm font-semibold text-gray-900">${senderName}</span><span class="text-xs text-gray-400">${date}</span>
                            </div>${delBubble}
                        </div>
                    </div>`;
                } else {
                    return `<div class="flex gap-3" data-msg-id="${msg.id}">
                        <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 ${avatarBgNote} ${avatarTextNote} text-xs font-bold">${initials}</div>
                        <div>
                            <div class="flex items-center gap-2 mb-1">
                                <span class="text-sm font-semibold text-gray-900">${senderName}</span>${noteBadge}<span class="text-xs text-gray-400">${date}</span>
                            </div>${delBubble}
                        </div>
                    </div>`;
                }
            }

            // Edit window: 10 minutes from creation
            const msgCreatedAt      = new Date(msg.created_at).getTime();
            const msElapsed         = Date.now() - msgCreatedAt;
            const editWindowMs      = 10 * 60 * 1000;
            const withinEditWindow  = isMine && msElapsed < editWindowMs;
            if (withinEditWindow) {
                const msLeft = editWindowMs - msElapsed;
                setTimeout(() => {
                    document.querySelectorAll(`[data-note-edit-id="${msg.id}"]`).forEach(el => el.remove());
                }, msLeft);
            }
            const editBtns = withinEditWindow ? `
                <button data-note-edit-id="${msg.id}" onclick="openEditNoteModal(${msg.id})" class="note-reply-btn opacity-0 group-hover:opacity-100 transition-opacity text-amber-600 hover:text-amber-800 text-[10px] font-semibold flex items-center gap-0.5 px-1.5 py-0.5 rounded hover:bg-amber-100 flex-shrink-0" title="Edit note">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                </button>
                <button data-note-edit-id="${msg.id}" onclick="confirmDeleteNote(${msg.id})" class="note-reply-btn opacity-0 group-hover:opacity-100 transition-opacity text-red-400 hover:text-red-600 text-[10px] font-semibold flex items-center gap-0.5 px-1.5 py-0.5 rounded hover:bg-red-50 flex-shrink-0" title="Delete note">
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>` : '';
            const editedLabel = msg.edited_at ? `<span class="text-[10px] text-gray-400 italic">(edited)</span>` : '';

            // Quoted context if this is a reply to another note
            const replyQuote = msg.reply_to_preview
                ? `<div class="mb-2 border-l-[3px] border-amber-400 pl-2 py-0.5 bg-amber-50 rounded-r text-xs cursor-pointer" onclick="scrollToMessage(${msg.reply_to_preview.id})">
                    <span class="font-semibold text-amber-700 block truncate">${escHtml(msg.reply_to_preview.sender_name || '')}</span>
                    <span class="text-gray-500 block truncate">${escHtml(msg.reply_to_preview.text || '')}</span>
                  </div>`
                : '';

            const replyBtn = `<button onclick="setReplyTo(${msg.id}, '${escHtml(senderName).replace(/'/g,"\\'")}', '${escHtml((msg.message_body || '')).replace(/'/g, "\\'").substring(0, 80)}')"
                class="note-reply-btn opacity-0 group-hover:opacity-100 transition-opacity text-amber-600 hover:text-amber-800 text-[10px] font-semibold flex items-center gap-0.5 px-1.5 py-0.5 rounded hover:bg-amber-100 flex-shrink-0" title="Reply to this note">
                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/></svg>
                Reply
            </button>`;

            if (isMine) {
                return `
                <div class="flex gap-3 flex-row-reverse group" data-msg-id="${msg.id}">
                    <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 ${avatarBgNote} ${avatarTextNote} text-xs font-bold">${initials}</div>
                    <div class="text-right">
                        <div class="flex items-center gap-2 justify-end mb-1">
                            ${editBtns}
                            ${replyBtn}
                            ${noteBadge}
                            <span class="text-sm font-semibold text-gray-900">${senderName}</span>
                            <span class="text-xs text-gray-400">${date}</span>
                            ${editedLabel}
                        </div>
                        <div class="message-bubble internal-note ${bubbleExtra} p-3 inline-block text-left">
                            ${replyQuote}
                            ${messageContent(msg)}
                            ${attachmentsHtml}
                            <div class="msg-status-row">${slaMsgBtn(msg)}</div>
                        </div>
                    </div>
                </div>`;
            } else {
                return `
                <div class="flex gap-3 group" data-msg-id="${msg.id}">
                    <div class="w-8 h-8 rounded-full flex items-center justify-center flex-shrink-0 ${avatarBgNote} ${avatarTextNote} text-xs font-bold">${initials}</div>
                    <div>
                        <div class="flex items-center gap-2 mb-1">
                            <span class="text-sm font-semibold text-gray-900">${senderName}</span>
                            ${noteBadge}
                            <span class="text-xs text-gray-400">${date}</span>
                            ${editedLabel}
                            ${replyBtn}
                        </div>
                        <div class="message-bubble internal-note ${bubbleExtra} p-3 inline-block text-left">
                            ${replyQuote}
                            ${messageContent(msg)}
                            ${attachmentsHtml}
                            <div class="msg-status-row">${slaMsgBtn(msg)}</div>
                        </div>
                    </div>
                </div>`;
            }
        }

        // An accommodation email has its own colour, so it is never mixed up with a customer's email, and it sits
        // on the right only when the person looking sent it (like a note), otherwise on the left.
        const avatarBg    = isStaffEmail ? (mineStaffEmail ? 'bg-emerald-600' : 'bg-emerald-400') : (isEmployee ? 'bg-blue-500' : 'bg-gray-400');
        const bubbleClass = isStaffEmail ? ('accom' + (mineStaffEmail ? ' mine' : '')) : (isEmployee ? 'employee' : 'customer');

        // Status delivery indicator (hanya untuk reply helpdesk &rarr; customer)
        const statusHtml    = statusIndicator(msg);
        const statusSection = `<div class="msg-status-row">${statusHtml}${slaMsgBtn(msg)}</div>`;

        // Banner alasan bila email GAGAL total (merah) atau terkirim SEBAGIAN (amber).
        const deliveryBanner = (isEmployee ? deliveryBannerHtml(msg) : '');

        return `
            <div class="flex gap-3 ${alignRight ? 'flex-row-reverse' : ''}" data-msg-id="${msg.id}">
                <div class="w-8 h-8 ${avatarBg} rounded-full flex items-center justify-center flex-shrink-0 text-white text-xs font-bold">${initials}</div>
                <div class="max-w-[85%] ${alignRight ? 'text-right' : ''}">
                    <div class="flex flex-col mb-1 ${alignRight ? 'items-end' : ''}">
                        <div class="flex items-center gap-2 ${alignRight ? 'justify-end' : ''}">
                            <span class="text-sm font-semibold text-gray-900">${senderName}</span>
                            ${channelBadge}${isStaffEmail ? '<span class="inline-flex items-center gap-1 text-[10px] bg-emerald-200 text-emerald-800 px-1.5 py-0.5 rounded font-semibold leading-none">Accommodation</span><span class="inline-flex items-center gap-1 text-[10px] bg-amber-200 text-amber-800 px-1.5 py-0.5 rounded font-semibold leading-none" title="Customers do not see this email">Staff only</span>' : ''}
                            <span class="text-xs text-gray-400">${date}</span>
                        </div>
                        ${toBadge}${ccBadge}
                    </div>
                    <div class="message-bubble ${bubbleClass}${msg.email_status === 'failed' ? ' email-failed' : msg.email_status === 'partial' ? ' email-partial' : ''} p-3 inline-block text-left">
                        ${messageContent(msg)}
                        ${attachmentsHtml}
                        ${deliveryBanner}
                        ${statusSection}
                    </div>
                </div>
            </div>`;
    }

    function createFallbackMessage() {
        const customerName = @json($ticket->customer?->basicData?->name_1 ?? 'Customer');
        const description = @json($ticket->description ?? 'No description');
        const date = @json($ticket->created_at->format('d M Y H:i') . ' WIB');
        return `
            <div class="flex gap-3">
                <div class="w-8 h-8 bg-gray-400 rounded-full flex items-center justify-center flex-shrink-0 text-white text-xs font-bold">${customerName.substring(0, 1)}</div>
                <div>
                    <div class="flex items-center gap-2 mb-1">
                        <span class="text-sm font-semibold text-gray-900">${customerName}</span>
                        <span class="text-[10px] bg-gray-200 text-gray-600 px-1.5 py-0.5 rounded font-semibold">Initial</span>
                        <span class="text-xs text-gray-400">${date}</span>
                    </div>
                    <div class="message-bubble customer p-3 inline-block">
                        <div class="message-content text-sm text-gray-700">${description}</div>
                    </div>
                </div>
            </div>`;
    }

    // ==================== ATTACHMENT HANDLING (COMPOSE) ====================
    let selectedFiles = []; // File[] yang dipilih user untuk dikirim bersama reply

    document.getElementById('attachInput').addEventListener('change', function () {
        const maxSize = 25 * 1024 * 1024; // 25 MB per file
        Array.from(this.files).forEach(file => {
            if (file.size > maxSize) {
                showNotification(`${file.name} is too large (max 25 MB)`, 'error');
                return;
            }
            // Hindari duplikat berdasarkan nama + ukuran
            if (!selectedFiles.find(f => f.name === file.name && f.size === file.size)) {
                selectedFiles.push(file);
            }
        });
        // Reset value agar file yang sama bisa dipilih ulang setelah dihapus
        this.value = '';
        renderAttachmentPreview();
    });

    function renderAttachmentPreview() {
        const preview = document.getElementById('attachmentPreview');
        const countEl = document.getElementById('attachCount');

        if (selectedFiles.length === 0) {
            preview.style.display = 'none';
            countEl.classList.add('hidden');
            return;
        }

        preview.style.display = 'flex';
        countEl.classList.remove('hidden');
        countEl.textContent = selectedFiles.length + (selectedFiles.length === 1 ? ' file' : ' files');

        preview.innerHTML = selectedFiles.map((file, idx) => {
            const size = formatFileSize(file.size);
            const fileType = file.type.startsWith('image/')        ? 'image'
                           : file.type === 'application/pdf'       ? 'pdf'
                           : /\.(doc|docx)$/i.test(file.name)      ? 'document'
                           : /\.(xls|xlsx|csv)$/i.test(file.name)  ? 'spreadsheet'
                           : /\.(zip|rar)$/i.test(file.name)       ? 'archive' : 'generic';
            const icon = attachmentIcon(fileType, file.type, 'w-4 h-4');
            return `<div class="flex items-center gap-1.5 bg-gray-100 border border-gray-200 rounded-lg px-2.5 py-1.5" style="max-width:200px">
                ${icon}
                <div class="flex-1 min-w-0">
                    <p class="text-xs font-medium text-gray-700 truncate" title="${escHtml(file.name)}">${escHtml(file.name)}</p>
                    ${size ? `<p class="text-[10px] text-gray-400">${size}</p>` : ''}
                </div>
                <button type="button" onclick="removeAttachment(${idx})" title="Remove"
                        class="flex-shrink-0 w-4 h-4 flex items-center justify-center text-gray-400 hover:text-red-500 transition-colors text-xs leading-none">&#10005;</button>
            </div>`;
        }).join('');
    }

    function removeAttachment(idx) {
        selectedFiles.splice(idx, 1);
        renderAttachmentPreview();
    }

    function resetAttachments() {
        selectedFiles = [];
        document.getElementById('attachInput').value = '';
        renderAttachmentPreview();
    }

    // ==================== SEND REPLY ====================

    /**
     * Hapus <p><br></p> dan <p></p> yang kosong di awal dan akhir HTML Quill.
     * Quill menambahkan empty paragraphs saat user menekan Enter tanpa mengetik,
     * menyebabkan whitespace besar di atas/bawah pesan yang ditampilkan.
     */
    function trimQuillHtml(html) {
        // Ulangi penghapusan sampai tidak ada lagi empty paragraph di tepi
        let prev;
        do {
            prev = html;
            html = html
                .replace(/^(\s*<p[^>]*>\s*(<br\s*\/?>)?\s*<\/p>\s*)+/i, '')
                .replace(/(\s*<p[^>]*>\s*(<br\s*\/?>)?\s*<\/p>\s*)+$/i, '');
        } while (html !== prev);
        // Quill menandai alignment lewat class (ql-align-*) yang tidak ada CSS-nya di
        // email → ubah ke inline style agar rata kanan/tengah ikut sampai ke customer.
        return html.trim()
            .replace(/\sclass="ql-align-(center|right|justify)"/g, ' style="text-align:$1"');
    }

    // ── Send Status Modal ─────────────────────────────────────────────────────
    let _pendingSendType = null;
    // Modal status dipakai dua konteks: 'reply' (kirim balasan) & 'deliverable'
    // (kirim dokumen deliverable ke customer). Mode menentukan aksi setelah status dipilih.
    let _statusModalMode      = 'reply';
    let _pendingDeliverableId = null;

    function setStatusModalSubtitle(text) {
        const el = document.getElementById('sendStatusSubtitle');
        if (el) el.textContent = text;
    }

    // Kolom Body Text (rich text) hanya muncul saat mengirim deliverable; modal juga
    // dilebarkan agar nyaman mengetik. Editor Quill dibuat lazy saat pertama dibutuhkan.
    let deliverableBodyQuill = null;

    function ensureDeliverableBodyQuill() {
        if (deliverableBodyQuill || !window.Quill) return deliverableBodyQuill;
        deliverableBodyQuill = new Quill('#sendStatusBodyEditor', {
            theme: 'snow',
            placeholder: 'Type the message that appears above the documents...',
            modules: {
                toolbar: [
                    ['bold', 'italic', 'underline', 'strike'],
                    [{ 'list': 'ordered' }, { 'list': 'bullet' }],
                    [{ 'align': ['', 'center', 'right'] }],
                    [{ 'header': [1, 2, 3, false] }],
                    ['link', 'clean'],
                ],
            },
        });
        // Tooltip picker rata paragraf (kiri / tengah / kanan).
        const alignPicker = document.querySelector('#sendStatusBodyWrap .ql-align');
        if (alignPicker) alignPicker.setAttribute('title', 'Paragraph Alignment');
        const alignLabels = { '': 'Align Left', 'center': 'Align Center', 'right': 'Align Right' };
        document.querySelectorAll('#sendStatusBodyWrap .ql-align .ql-picker-item').forEach(item => {
            item.setAttribute('title', alignLabels[item.getAttribute('data-value') || ''] || 'Align');
        });
        return deliverableBodyQuill;
    }

    function setStatusModalBodyText(show) {
        const wrap  = document.getElementById('sendStatusBodyWrap');
        const panel = document.getElementById('sendStatusPanel');
        if (wrap)  wrap.classList.toggle('hidden', !show);
        if (panel) {
            panel.classList.toggle('max-w-xs', !show);
            panel.classList.toggle('max-w-2xl', show);
        }
        if (show) {
            const q = ensureDeliverableBodyQuill();
            if (q) q.setContents([]);
        }
    }

    // HTML body text, atau '' bila editor kosong.
    function readDeliverableBodyHtml() {
        // Baca langsung dari elemen editor (bukan dari state instance) agar selalu
        // memakai apa yang benar-benar diketik user di modal.
        const root = document.querySelector('#sendStatusBodyEditor .ql-editor');
        if (!root || (root.textContent || '').trim() === '' && !root.querySelector('img')) return '';
        // Quill menandai alignment lewat class (ql-align-*) yang tidak ada CSS-nya di
        // bubble/email → ubah ke inline style agar rata kanan/tengah tetap terlihat.
        return trimQuillHtml(root.innerHTML)
            .replace(/\sclass="ql-align-(center|right|justify)"/g, ' style="text-align:$1"');
    }

    function openSendStatusModal(messageType) {
        _statusModalMode = 'reply';
        _pendingSendType = messageType;
        setStatusModalBodyText(false);
        setStatusModalSubtitle('Choose the status after the reply is sent');
        // Reset ke default inprocess setiap kali modal dibuka
        const defaultRadio = document.querySelector('input[name="sendStatus"][value="inprocess"]');
        if (defaultRadio) defaultRadio.checked = true;
        document.getElementById('sendStatusModal').classList.remove('hidden');
    }

    // Buka modal status untuk pengiriman dokumen deliverable. Helpdesk WAJIB memilih
    // status tiket dulu; dokumen baru dikirim setelah status dipilih (lihat confirmSendWithStatus).
    function openDeliverableStatusModal(id) {
        _statusModalMode      = 'deliverable';
        _pendingDeliverableId = id;
        setStatusModalSubtitle('Choose the ticket status before the documents are sent');
        setStatusModalBodyText(true);
        document.getElementById('sendStatusModal').classList.remove('hidden');
    }

    // Bulk send: status dipilih sekali, lalu dipakai untuk semua dokumen terpilih.
    function openDeliverableBulkStatusModal() {
        _statusModalMode = 'deliverable-bulk';
        setStatusModalSubtitle('Choose the ticket status before the documents are sent');
        setStatusModalBodyText(true);
        document.getElementById('sendStatusModal').classList.remove('hidden');
    }

    function closeSendStatusModal() {
        document.getElementById('sendStatusModal').classList.add('hidden');
        _pendingSendType      = null;
        _pendingDeliverableId = null;
        _statusModalMode      = 'reply';
    }

    // Kirim deliverable yang menunggu konfirmasi ({mode, ids, status, bodyText}).
    let _pendingDeliverableSend = null;

    // Pratinjau isi yang akan dikirim: body text di atas, lalu Doc Type + File per dokumen.
    function deliverablePreviewHtml(ids, bodyHtml) {
        const docs = ids.map(id => deliverableData.find(d => d.id === id)).filter(Boolean);
        const list = docs.map(d => `<div class="mt-2"><span class="text-gray-500">Doc Type:</span> <strong>${escHtmlD(d.doc_type)}</strong><br>`
            + `<span class="text-gray-500">File:</span> ${escHtmlD(d.file_name || '-')}</div>`).join('');
        return '<strong>Deliverable Document</strong>'
            + (bodyHtml ? `<div class="mt-1.5">${bodyHtml}</div>` : '')
            + list;
    }

    function confirmSendWithStatus(chosenStatus) {
        const status = chosenStatus || 'inprocess';
        if (_statusModalMode === 'deliverable' || _statusModalMode === 'deliverable-bulk') {
            // Body text dibaca sebelum modal ditutup; hanya diteruskan ke request, tidak disimpan.
            const bodyText = readDeliverableBodyHtml();
            const ids = _statusModalMode === 'deliverable' ? [_pendingDeliverableId] : [..._selectedDelivIds];
            _pendingDeliverableSend = { mode: _statusModalMode, ids, status, bodyText };
            document.getElementById('sendStatusModal').classList.add('hidden');
            // Konfirmasi dulu (To/Cc, isi, status) supaya user sadar chat akan terkirim ke customer.
            openConfirmSendModal(status, { messageHtml: deliverablePreviewHtml(ids, bodyText) });
            return;
        }
        document.getElementById('sendStatusModal').classList.add('hidden');
        openConfirmSendModal(status);
    }

    // Intentionally no backdrop-click-to-close - only the X button closes this modal.

    // ── Confirm Send Modal ────────────────────────────────────────────────────
    let _pendingChosenStatus = null;

    function openConfirmSendModal(chosenStatus, opts) {
        _pendingChosenStatus = chosenStatus;

        // Pastikan input TO/CC yang belum ter-commit ikut ditampilkan.
        commitToInput();
        commitCcInput();

        const statusLabels = {
            'open':                    'Open',
            'inprocess':               'Inprocess',
            'waiting_on_customer':     'Waiting on Customer',
            'waiting_on_3rd_party':    'Waiting on 3rd Party',
            'waiting_to_confirmation': 'Waiting to Confirmation',
            'hold':                    'Hold',
            'cancelled':               'Cancelled',
            'closed':                  'Closed',
        };

        document.getElementById('confirmSendTo').textContent = toEmails.length ? toEmails.join(', ') : '-';
        document.getElementById('confirmSendCc').textContent = ccEmails.length ? ccEmails.join(', ') : '-';
        document.getElementById('confirmSendMessage').innerHTML = (opts && opts.messageHtml)
            || trimQuillHtml(quillEditor.root.innerHTML)
            || '<span class="text-gray-400">(empty)</span>';

        const badge = document.getElementById('confirmSendStatusBadge');
        badge.className = `sb-badge sb-status-${chosenStatus}`;
        badge.textContent = statusLabels[chosenStatus] || chosenStatus;

        document.getElementById('confirmSendModal').classList.remove('hidden');
    }

    // Cancel/X pada konfirmasi → kembali ke modal "Send & Set Status" (reply maupun
    // deliverable). State (mode, tipe kirim, body text di editor) sengaja dipertahankan;
    // modal status yang menutup dirinya sendiri lewat X-nya.
    function closeConfirmSendModal() {
        document.getElementById('confirmSendModal').classList.add('hidden');
        _pendingDeliverableSend = null;
        _pendingChosenStatus    = null;
        document.getElementById('sendStatusModal').classList.remove('hidden');
    }

    async function finalizeSend() {
        document.getElementById('confirmSendModal').classList.add('hidden');
        if (_pendingDeliverableSend) {
            const p = _pendingDeliverableSend;
            _pendingDeliverableSend  = null;
            _pendingDeliverableId    = null;
            _statusModalMode         = 'reply';
            _pendingChosenStatus     = null;
            if (p.mode === 'deliverable') await _doSendDeliverable(p.ids[0], p.status, p.bodyText);
            else                          await _doBulkSendDeliverables(p.status, p.bodyText);
            return;
        }
        await _doSendReply(_pendingSendType, _pendingChosenStatus);
        _pendingSendType = null;
        _pendingChosenStatus = null;
    }

    // Intentionally no backdrop-click-to-close - only the X button closes this modal.

    async function sendReply(messageType) {
        const rawHtml      = quillEditor.root.innerHTML;
        const htmlContent  = trimQuillHtml(rawHtml);
        const plainContent = quillEditor.getText().trim();
        const hasFiles     = selectedFiles.length > 0;

        // Perlu minimal teks atau file lampiran
        if (!plainContent && !hasFiles) {
            showNotification('Type a message or attach a file', 'error');
            return;
        }

        // Untuk reply employee → tampilkan modal pilih status dulu
        // Kecuali tiket sudah closed/cancelled - langsung kirim tanpa mengubah status
        if (messageType === 'reply') {
            const currentStatus = document.getElementById('detailStatus')?.value;
            if (currentStatus === 'closed' || currentStatus === 'cancelled') {
                await _doSendReply(messageType, null);
                return;
            }
            openSendStatusModal(messageType);
            return;
        }

        // Internal note langsung kirim tanpa modal
        await _doSendReply(messageType, null);
    }

    function updateStatusUI(newStatus) {
        if (!newStatus) return;
        const statusLabels = {
            'open':                    'Open',
            'inprocess':               'Inprocess',
            'waiting_on_customer':     'Waiting on Customer',
            'waiting_on_3rd_party':    'Waiting on 3rd Party',
            'waiting_to_confirmation': 'Waiting to Confirmation',
            'hold':                    'Hold',
            'cancelled':               'Cancelled',
            'closed':                  'Closed',
        };
        const statusColors = {
            'open':                    ['bg-blue-100',  'text-blue-700'],
            'inprocess':               ['bg-yellow-100','text-yellow-700'],
            'waiting_on_customer':     ['bg-amber-100', 'text-amber-700'],
            'waiting_on_3rd_party':    ['bg-indigo-100','text-indigo-700'],
            'waiting_to_confirmation': ['bg-teal-100',  'text-teal-700'],
            'hold':                    ['bg-orange-100','text-orange-700'],
            'cancelled':               ['bg-gray-100',  'text-gray-500'],
            'closed':                  ['bg-green-100', 'text-green-700'],
        };
        const allColorClasses = ['bg-blue-100','text-blue-700','bg-yellow-100','text-yellow-700','bg-amber-100','text-amber-700','bg-indigo-100','text-indigo-700','bg-teal-100','text-teal-700','bg-orange-100','text-orange-700','bg-gray-100','text-gray-500','bg-green-100','text-green-700','bg-gray-100','text-gray-600'];
        const label = statusLabels[newStatus] || newStatus;

        // Right panel: hidden input + dropdown label
        const detailInput = document.getElementById('detailStatus');
        if (detailInput) detailInput.value = newStatus;
        const propertiesPanel = document.getElementById('propertiesPanel');
        if (propertiesPanel) {
            const ddLabel = propertiesPanel.querySelector('.custom-dd-label');
            if (ddLabel) ddLabel.textContent = label;
        }

        // Top header badge
        const topBadge = document.getElementById('ticketStatusBadge');
        if (topBadge) {
            topBadge.classList.remove(...allColorClasses);
            topBadge.classList.add(...(statusColors[newStatus] || ['bg-gray-100','text-gray-600']));
            topBadge.textContent = label;
        }

        // Sidebar: mutate in-memory array then re-render (no API call)
        const sidebarTicket = allSidebarTickets.find(t => t.ticket_id === ticketId);
        if (sidebarTicket) {
            sidebarTicket.status = newStatus;
            filterSidebarTickets();
        }
    }

    async function _doSendReply(messageType, chosenStatus) {
        // Disable tombol kirim selama proses agar tidak double-submit
        const sendBtn = document.querySelector('button[onclick="sendReply(\'reply\')"]');
        const noteBtn = document.querySelector('button[onclick="sendReply(\'internal_note\')"]');
        if (sendBtn) { sendBtn.disabled = true; sendBtn.classList.add('opacity-60'); }
        if (noteBtn) { noteBtn.disabled = true; noteBtn.classList.add('opacity-60'); }

        const rawHtml      = quillEditor.root.innerHTML;
        const htmlContent  = trimQuillHtml(rawHtml);
        const hasFiles     = selectedFiles.length > 0;

        try {
            let requestBody;
            const headers = {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
            };

            // Collect mention IDs for internal notes - hanya yang chip-nya masih ada di editor
            const activeMentions = messageType === 'internal_note'
                ? collectActiveMentions(quillEditor, pendingMentions)
                : [];
            const mentionedEmployeeIds = activeMentions.filter(m => m.type === 'employee').map(m => m.id);
            const mentionedRoleIds     = activeMentions.filter(m => m.type === 'role').map(m => m.id);

            // Pastikan input TO yang belum ter-commit (user mengetik tanpa Enter) ikut terkirim.
            commitToInput();
            commitCcInput();

            const hasInlineImages = /<img[^>]+src=["']data:/i.test(htmlContent);
            if (hasFiles || hasInlineImages) {
                const formData = new FormData();
                formData.append('message_body', htmlContent);
                formData.append('message_type', messageType);
                formData.append('to_emails', JSON.stringify(toEmails));
                formData.append('cc_emails', JSON.stringify(ccEmails));
                selectedFiles.forEach(file => formData.append('attachments[]', file));
                mentionedEmployeeIds.forEach(id => formData.append('mentioned_employee_ids[]', id));
                mentionedRoleIds.forEach(id => formData.append('mentioned_role_ids[]', id));
                if (replyToId && messageType === 'internal_note') formData.append('reply_to_id', replyToId);
                if (chosenStatus) formData.append('ticket_status', chosenStatus);
                requestBody = formData;
            } else {
                headers['Content-Type'] = 'application/json';
                requestBody = JSON.stringify({
                    message_body: htmlContent,
                    message_type: messageType,
                    to_emails: toEmails,
                    cc_emails: ccEmails,
                    mentioned_employee_ids: mentionedEmployeeIds,
                    mentioned_role_ids: mentionedRoleIds,
                    ...(replyToId && messageType === 'internal_note' ? { reply_to_id: replyToId } : {}),
                    ...(chosenStatus ? { ticket_status: chosenStatus } : {}),
                });
            }

            const response = await fetch(`/api/tickets/${ticketId}/messages`, {
                method: 'POST',
                headers,
                credentials: 'same-origin',
                body: requestBody
            });

            const data = await response.json();

            if (data.success) {
                quillEditor.setContents([]);
                localStorage.removeItem(DRAFT_KEY);
                resetAttachments();
                pendingMentions = []; // reset mentions
                cancelReply();        // clear reply context
                if (chosenStatus) updateStatusUI(chosenStatus);
                // Refresh the thread in the background: the editor is already cleared and the toast shows at once, so the sender
                // no longer waits for a second round trip before the button is usable again.
                const threadRefresh = loadMessages();
                if (data.email_failed) {
                    // Pesan tersimpan, tapi email TIDAK terkirim ke customer.
                    showNotification(data.email_error || 'Message saved, but the email could not be delivered to the customer.', 'error');
                } else {
                    showNotification(messageType === 'internal_note' ? 'Internal note added' : 'Reply sent', 'success');
                }
                threadRefresh.catch(e => console.warn('[sendReply] thread refresh failed:', e));
            } else {
                console.warn('[sendReply] API error:', data.message, data.errors);
                showNotification(data.message || 'Failed to send message', 'error');
            }
        } catch (error) {
            console.error('[sendReply] EXCEPTION:', error.name, error.message);
            showNotification('Error: ' + error.message, 'error');
        } finally {
            if (sendBtn) { sendBtn.disabled = false; sendBtn.classList.remove('opacity-60'); }
            if (noteBtn) { noteBtn.disabled = false; noteBtn.classList.remove('opacity-60'); }
        }
    }

    async function markMessagesRead() {
        try {
            await fetch(`/api/tickets/${ticketId}/messages/mark-all-read`, {
                method: 'PUT',
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                credentials: 'same-origin'
            });
        } catch (e) {}
    }

    // ==================== SIDEBAR TICKETS ====================
    function switchSidebarView(view) {
        sidebarView = view;
        try { sessionStorage.setItem('sbTicketsView:{{ session('user.id') }}', view); } catch (_) {}
        const tabAll = document.getElementById('sidebarTabAll');
        const tabMy  = document.getElementById('sidebarTabMy');
        if (tabAll && tabMy) {
            tabAll.style.background = view === 'all' ? 'rgba(255,255,255,0.2)' : '';
            tabAll.classList.toggle('opacity-60', view !== 'all');
            tabMy.style.background  = view === 'my'  ? 'rgba(255,255,255,0.2)' : '';
            tabMy.classList.toggle('opacity-60', view !== 'my');
        }
        loadSidebarTickets();
    }

    // Cache daftar sidebar (memori + sessionStorage) supaya pindah tab / pindah ticket
    // langsung tampil dari cache, lalu disegarkan di belakang layar (stale-while-revalidate).
    const sidebarCache = {};
    const SIDEBAR_CACHE_PREFIX = 'sbTickets:{{ session('user.id') }}:';
    function sidebarCacheGet(key) {
        if (sidebarCache[key]) return sidebarCache[key];
        try {
            const raw = sessionStorage.getItem(SIDEBAR_CACHE_PREFIX + key);
            if (raw) return (sidebarCache[key] = JSON.parse(raw));
        } catch (_) {}
        return null;
    }
    function sidebarCacheSet(key, data) {
        sidebarCache[key] = data;
        try { sessionStorage.setItem(SIDEBAR_CACHE_PREFIX + key, JSON.stringify(data)); } catch (_) {}
    }

    async function loadSidebarTickets() {
        const loadingEl = document.getElementById('sidebarLoading');
        try {
            const endpoint = (userRole === EC_USER_ROLE || sidebarView === 'my') ? '/api/tickets/my' : '/api/tickets';

            // sidebar=1 -> server hanya kirim kolom ringan (tanpa stats/SLA/progress), max 300 baris
            const q = (document.getElementById('sidebarTicketSearch')?.value || '').trim();
            const params = new URLSearchParams({ sidebar: '1' });
            if (q) params.set('q', q);
            const reqSeq = ++sidebarLoadSeq;
            const cacheKey = endpoint + '?' + params.toString();

            const cached = sidebarCacheGet(cacheKey);
            if (cached) {
                allSidebarTickets = cached;
                renderSidebarTickets(cached);
                loadingEl.classList.add('hidden');
            } else {
                document.getElementById('sidebarTicketList').innerHTML = '';
                loadingEl.classList.remove('hidden');
            }

            const response = await fetch(cacheKey, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin'
            });
            const data = await response.json();
            if (reqSeq !== sidebarLoadSeq) return; // ada request lebih baru, abaikan hasil lama

            loadingEl.classList.add('hidden');

            if (data.success) {
                sidebarCacheSet(cacheKey, data.data);
                // Hindari re-render (kedip) kalau isi sama dengan cache
                if (!cached || JSON.stringify(cached) !== JSON.stringify(data.data)) {
                    allSidebarTickets = data.data;
                    renderSidebarTickets(allSidebarTickets);
                }
            }
        } catch (error) {
            document.getElementById('sidebarLoading').classList.add('hidden');
        }
    }

    function renderSidebarTickets(tickets) {
        const list = document.getElementById('sidebarTicketList');

        // Priority badge class mapping
        const prioBadge = {
            'Very High': 'sb-prio-very-high',
            'High':      'sb-prio-high',
            'Medium':    'sb-prio-medium',
            'Low':       'sb-prio-low',
        };
        // Status label + badge class mapping
        const statusMap = {
            'open':                    ['Open',                    'sb-status-open'],
            'inprocess':               ['Inprocess',               'sb-status-inprocess'],
            'waiting_on_customer':     ['Waiting Customer',        'sb-status-waiting_on_customer'],
            'waiting_on_3rd_party':    ['Waiting 3rd Party',       'sb-status-waiting_on_3rd_party'],
            'waiting_to_confirmation': ['Waiting Confirmation',    'sb-status-waiting_to_confirmation'],
            'hold':                    ['Hold',                    'sb-status-hold'],
            'cancelled':               ['Cancelled',               'sb-status-cancelled'],
            'closed':                  ['Closed',                  'sb-status-closed'],
        };

        list.innerHTML = tickets.map(t => {
            const isActive   = t.ticket_id === ticketId;
            const custName   = t.customer?.customer_name || 'Unknown';
            const tickNum    = t.ticket_number || '';
            const desc       = t.description || 'No description';
            const lastActivity = new Date(t.last_message_at || t.created_at);
            const timeAgo    = formatTimeAgo(lastActivity);
            const timeTitle  = lastActivity.toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false });

            // Line 1 heading: "26040024 - AptaWorks"
            const heading = tickNum ? `${tickNum} - ${custName}` : custName;

            // Priority badge
            const prioKey   = t.ticket_priority || 'Medium';
            const prioCls   = prioBadge[prioKey] || 'sb-prio-default';

            // Ticket status badge
            const sRaw    = (t.status || 'open').toLowerCase();
            const [sLabel, sCls] = statusMap[sRaw] || ['Unknown', 'sb-status-default'];

            return `
                <a href="/ticket/${t.ticket_id}" onclick="sidebarTicketNavigating(this)" class="sidebar-ticket-item ${isActive ? 'active' : ''}" title="${heading}">
                    <div class="flex items-start justify-between gap-1 mb-0.5">
                        <span class="text-[11px] font-bold text-gray-800 truncate leading-tight">${heading}</span>
                        <span class="text-[9px] text-gray-400 flex-shrink-0 mt-0.5" title="${timeTitle}">${timeAgo}</span>
                    </div>
                    <p class="text-[10px] text-gray-500 truncate mb-1.5 leading-snug">${desc}</p>
                    <div class="flex items-center gap-1 flex-wrap">
                        <span class="sb-badge ${prioCls}">${prioKey}</span>
                        <span class="sb-badge ${sCls}">S: ${sLabel}</span>
                    </div>
                </a>`;
        }).join('');
    }

    // Feedback instan saat ticket diklik: tandai aktif + redupkan sisanya sampai halaman baru terbuka
    function sidebarTicketNavigating(el) {
        document.querySelectorAll('#sidebarTicketList .sidebar-ticket-item').forEach(a => a.classList.remove('active'));
        el.classList.add('active');
        document.getElementById('sidebarTicketList').style.opacity = '0.6';
        document.body.style.cursor = 'progress';
    }

    window.addEventListener('pageshow', () => {
        const l = document.getElementById('sidebarTicketList');
        if (l) l.style.opacity = '';
        document.body.style.cursor = '';
    });

    let sidebarSearchTimer = null;
    function filterSidebarTickets() {
        clearTimeout(sidebarSearchTimer);
        sidebarSearchTimer = setTimeout(loadSidebarTickets, 300);
    }

    // ==================== SIDEBAR RESIZE ====================
    (function () {
        const STORAGE_KEY = 'sidebar_width';
        const MIN_W = 210;
        const MAX_W = 520;
        const DEFAULT_W = 256; // w-64 = 16rem = 256px

        const sidebar     = document.getElementById('sidebar');
        const mainContent = document.getElementById('mainContent');

        // Restore saved width on page load
        const savedW = parseInt(localStorage.getItem(STORAGE_KEY), 10);
        if (savedW && savedW >= MIN_W && savedW <= MAX_W) {
            applySidebarWidth(savedW);
        }

        function applySidebarWidth(w) {
            sidebar.style.width     = w + 'px';
            mainContent.style.marginLeft = w + 'px';
        }

        window.sidebarResizeStart = function (e) {
            e.preventDefault();
            const handle = document.getElementById('sidebarResizeHandle');
            handle.classList.add('resizing');
            // Prevent text selection while dragging
            document.body.style.userSelect = 'none';
            document.body.style.cursor     = 'col-resize';

            const startX    = e.clientX;
            const startW    = sidebar.offsetWidth;

            function onMove(ev) {
                const delta = ev.clientX - startX;
                const newW  = Math.min(MAX_W, Math.max(MIN_W, startW + delta));
                applySidebarWidth(newW);
            }

            function onUp() {
                handle.classList.remove('resizing');
                document.body.style.userSelect = '';
                document.body.style.cursor     = '';
                // Save final width
                localStorage.setItem(STORAGE_KEY, sidebar.offsetWidth);
                document.removeEventListener('mousemove', onMove);
                document.removeEventListener('mouseup',  onUp);
            }

            document.addEventListener('mousemove', onMove);
            document.addEventListener('mouseup',  onUp);
        };

        // Patch toggleSidebar so it respects saved width on expand
        const _origToggle = window.toggleSidebar;
        window.toggleSidebar = function () {
            _origToggle && _origToggle();
            // After toggle, re-apply inline style so resize override stays consistent
            // isCollapsed is defined in dashboard.blade.php
            if (typeof isCollapsed !== 'undefined') {
                if (isCollapsed) {
                    sidebar.style.width          = '80px';
                    mainContent.style.marginLeft = '80px';
                } else {
                    const w = parseInt(localStorage.getItem(STORAGE_KEY), 10) || DEFAULT_W;
                    applySidebarWidth(Math.min(MAX_W, Math.max(MIN_W, w)));
                }
            }
        };
    })();

    // ==================== TEAM MEMBERS ====================
    const allEmployees  = @json($employees);
    const canManageMembers = {{ $canManageMembers ? 'true' : 'false' }};
    const ticketLeadId   = {{ $ticket->ticket_lead_id ?? 'null' }};
    const ticketLeadName = @json($ticket->ticketLead && $ticket->ticketLead->basicData ? trim(($ticket->ticketLead->basicData->first_name ?? '') . ' ' . ($ticket->ticketLead->basicData->last_name ?? '')) : null);

    function escHtmlMember(str) {
        const d = document.createElement('div');
        d.textContent = str ?? '';
        return d.innerHTML;
    }

    function renderMembers(members) {
        const list = document.getElementById('membersList');
        if (!list) return;

        // All member IDs (active + inactive) - excluded from "add" dropdown
        const allMemberIds = new Set(members.map(m => m.employee_id));

        // Ticket lead sudah ditampilkan terpisah sebagai PIC - jangan tampilkan lagi
        // row ticket_member miliknya di sini (tombol aktifkan-kembali untuk row itu
        // selalu gagal karena PIC tidak boleh jadi member).
        const visibleMembers = members.filter(m => m.employee_id != ticketLeadId);

        if (visibleMembers.length === 0) {
            list.innerHTML = '<p class="text-xs text-gray-400 italic" id="noMembersText">No members assigned.</p>';
        } else {
            list.innerHTML = visibleMembers.map(m => {
                const isActive = m.is_active;
                const chipBg   = isActive ? 'bg-blue-50' : 'bg-gray-100';
                const nameCls  = isActive ? 'text-xs text-blue-700 font-medium truncate' : 'text-xs text-gray-400 font-medium truncate line-through';
                const toggleIcon   = isActive ? 'fa-eye-slash' : 'fa-eye';
                const toggleTitle  = isActive ? 'Deactivate member' : 'Reactivate member';
                const toggleColor  = isActive ? 'text-blue-300 hover:text-red-500' : 'text-gray-400 hover:text-green-500';
                const manageBtn = canManageMembers
                    ? `<button type="button" onclick="toggleMemberBtn(${m.employee_id}, ${isActive})"
                            title="${toggleTitle}"
                            class="${toggleColor} transition-colors flex-shrink-0 ml-1">
                            <i class="fas ${toggleIcon} text-[9px]"></i></button>`
                    : '';
                return `<div class="member-chip flex items-center justify-between gap-1 px-2.5 py-1.5 ${chipBg} rounded-lg" data-id="${m.employee_id}">
                    <span class="${nameCls}">${escHtmlMember(m.name)}</span>
                    ${manageBtn}
                </div>`;
            }).join('');
        }

        // Rebuild custom-dd panel items: exclude ALL member records (active + inactive).
        // Inactive members can be reactivated via toggle button directly.
        const ddPanel = document.querySelector('#addMemberDd .custom-dd-panel');
        const hidden  = document.getElementById('addMemberSelect');
        if (ddPanel) {
            const searchWrap = ddPanel.querySelector('.custom-dd-search-wrap');
            const emptyEl    = ddPanel.querySelector('.custom-dd-empty');

            const escAttr = (s) => String(s).replace(/"/g, '&quot;');
            const escTxt  = (s) => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
            const itemCls = 'custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50 transition-colors';
            let itemsHtml = `<button type="button" class="${itemCls}" data-value="">-- Add member --</button>`;
            allEmployees.forEach(emp => {
                if (!allMemberIds.has(emp.employee_id) && emp.employee_id != ticketLeadId) {
                    itemsHtml += `<button type="button" class="${itemCls}" data-value="${escAttr(emp.employee_id)}">${escTxt(emp.name)}</button>`;
                }
            });

            ddPanel.innerHTML = '';
            if (searchWrap) ddPanel.appendChild(searchWrap);
            ddPanel.insertAdjacentHTML('beforeend', itemsHtml);
            if (emptyEl) ddPanel.appendChild(emptyEl);

            if (hidden) hidden.value = '';
            const label = document.querySelector('#addMemberDd .custom-dd-label');
            if (label) {
                label.textContent = '-- Add member --';
                label.className   = 'custom-dd-label text-gray-500 truncate';
            }
        }

        rebuildPicDropdown(members);
    }

    // PIC (In Charge) dropdown options harus ikut berubah begitu member
    // dinonaktifkan/diaktifkan-kembali - tanpa ini opsi PIC jadi basi sampai
    // halaman di-refresh manual (member yang sudah di-remove masih bisa dipilih
    // jadi PIC, dan member yang baru direaktivasi belum muncul sbg opsi).
    function rebuildPicDropdown(members) {
        const picPanel = document.querySelector('[data-onchange="onPicDropdownChange"] .custom-dd-panel');
        if (!picPanel) return;

        // Panel bisa sudah auto-inject search bar (kalau opsi > 7 saat init) -
        // pertahankan node itu, jangan sampai innerHTML replace bikin referensi
        // panel._ddSearch/_ddEmpty jadi stale.
        const searchWrap = picPanel.querySelector('.custom-dd-search-wrap');
        const emptyEl    = picPanel.querySelector('.custom-dd-empty');

        const currentPic = document.getElementById('picSelectHidden')?.value || '';
        const escAttr = (s) => String(s).replace(/"/g, '&quot;');
        const escTxt  = (s) => String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const itemCls = (name) => `custom-dd-item w-full text-left px-3 py-2 text-xs text-gray-600 hover:bg-gray-50 ${currentPic === name ? 'bg-gray-50 font-medium text-gray-900' : ''}`;

        let itemsHtml = '';
        if (ticketLeadName) {
            itemsHtml += `<button type="button" class="${itemCls(ticketLeadName)}" data-value="${escAttr(ticketLeadName)}">${escTxt(ticketLeadName)} (Ticket Lead)</button>`;
        }
        members.filter(m => m.is_active).forEach(m => {
            itemsHtml += `<button type="button" class="${itemCls(m.name)}" data-value="${escAttr(m.name)}">${escTxt(m.name)}</button>`;
        });

        picPanel.innerHTML = '';
        if (searchWrap) picPanel.appendChild(searchWrap);
        picPanel.insertAdjacentHTML('beforeend', itemsHtml);
        if (emptyEl) picPanel.appendChild(emptyEl);
    }

    async function addMemberBtn() {
        const hidden = document.getElementById('addMemberSelect');
        const empId  = hidden?.value;
        if (!empId) { showNotification('Please select a member to add.', 'error'); return; }

        const btn = document.getElementById('addMemberBtnEl');
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin text-[10px]"></i>'; }

        try {
            const res  = await fetch(`/api/tickets/${ticketId}/members`, {
                method: 'POST',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ employee_id: parseInt(empId) }),
            });
            const data = await res.json();
            if (!data.success) { showNotification(data.message || 'Failed to add member.', 'error'); return; }
            renderMembers(data.data);
            showNotification('Member added successfully.', 'success');
        } catch {
            showNotification('Error adding member.', 'error');
        } finally {
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-user-plus text-[10px]"></i>'; }
        }
    }

    async function toggleMemberBtn(employeeId, isActive) {
        const method = 'POST';
        const url    = isActive
            ? `/api/tickets/${ticketId}/members/${employeeId}/remove`
            : `/api/tickets/${ticketId}/members`;
        const body   = isActive ? null : JSON.stringify({ employee_id: employeeId });

        try {
            const res  = await fetch(url, {
                method,
                headers: getHeaders(),
                credentials: 'same-origin',
                ...(body ? { body } : {}),
            });
            let data;
            try { data = await res.json(); } catch { showNotification(`Server error (HTTP ${res.status})`, 'error'); return; }
            if (!data.success) { showNotification(data.message || 'Failed to update member.', 'error'); return; }
            renderMembers(data.data);
            showNotification(isActive ? 'Member deactivated.' : 'Member reactivated.', 'success');
        } catch (err) {
            showNotification('Network error: ' + (err?.message || 'unknown'), 'error');
        }
    }

    // ==================== MEETING ====================
    const MEETING_ICON_SVG = `<svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 10l4.553-2.069A1 1 0 0121 8.868v6.264a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z"/></svg>`;

    // ── Meeting To/CC chip input - sama gaya visual dengan kolom To/CC composer
    // reply biasa, tapi state terpisah (meetingToEmails/meetingCcEmails) karena
    // daftar undangan meeting bisa diedit tanpa mengubah To/CC reply yang sedang diketik.
    let meetingToEmails = [];
    let meetingCcEmails = [];

    function renderMeetingRecipientTags(field) {
        const list      = field === 'to' ? meetingToEmails : meetingCcEmails;
        const container = document.getElementById(field === 'to' ? 'meetingToTagsContainer' : 'meetingCcTagsContainer');
        if (!container) return;
        const isTo    = field === 'to';
        const pillCls = isTo
            ? 'bg-green-50 border-green-200 text-green-700'
            : 'bg-blue-50 border-blue-200 text-blue-700';
        const closeCls = isTo ? 'text-green-300' : 'text-blue-300';
        container.innerHTML = list.map((email, i) => `
            <span class="inline-flex items-center gap-1 border ${pillCls} text-[11px] rounded-full px-2 py-0.5 max-w-[220px] select-none">
                <span class="truncate">${escHtmlCC(email)}</span>
                <button type="button" onclick="removeMeetingRecipientTag('${field}',${i})" class="${closeCls} hover:text-red-500 transition-colors flex-shrink-0 leading-none ml-0.5">&times;</button>
            </span>`
        ).join('');
        adjustMeetingModalWidth();
    }

    // Grow the modal sideways once the recipient list gets long, so the left
    // column (schedule + notes) keeps its width instead of being squeezed.
    function adjustMeetingModalWidth() {
        const card = document.getElementById('meetingModalCard');
        if (!card) return;
        const total = meetingToEmails.length + meetingCcEmails.length;
        card.classList.toggle('meeting-wide', total > 6);
    }

    function renderMeetingToTags() { renderMeetingRecipientTags('to'); }
    function renderMeetingCcTags()  { renderMeetingRecipientTags('cc'); }

    function removeMeetingRecipientTag(field, index) {
        (field === 'to' ? meetingToEmails : meetingCcEmails).splice(index, 1);
        renderMeetingRecipientTags(field);
    }

    function commitMeetingRecipientInput(field) {
        const input = document.getElementById(field === 'to' ? 'meetingToInput' : 'meetingCcInput');
        if (!input) return;
        const list          = field === 'to' ? meetingToEmails : meetingCcEmails;
        const parts         = input.value.split(/[,;\s]+/).map(s => s.trim()).filter(Boolean);
        const lowerExisting = new Set(list.map(e => String(e).toLowerCase()));
        const invalid       = [];
        let added = false;
        for (const email of parts) {
            if (!RECIPIENT_EMAIL_RE.test(email)) { invalid.push(email); continue; }
            if (lowerExisting.has(email.toLowerCase())) continue;
            list.push(email);
            lowerExisting.add(email.toLowerCase());
            saveEmailToHistory(email);
            added = true;
        }
        if (added) renderMeetingRecipientTags(field);

        if (invalid.length) {
            input.value = invalid.join(', ');
            input.classList.add('recipient-invalid');
            setTimeout(() => input.classList.remove('recipient-invalid'), 1500);
        } else {
            input.value = '';
        }
    }

    function handleMeetingRecipientKeydown(e, field) {
        if (e.key === 'Enter' || e.key === ',') {
            e.preventDefault();
            commitMeetingRecipientInput(field);
        } else if (e.key === 'Backspace' && e.target.value === '') {
            const list = field === 'to' ? meetingToEmails : meetingCcEmails;
            if (list.length > 0) { list.pop(); renderMeetingRecipientTags(field); }
        }
    }

    function handleMeetingRecipientBlur(field) {
        setTimeout(() => commitMeetingRecipientInput(field), 150);
    }

    function handleMeetingRecipientPaste(e, field) {
        e.preventDefault();
        const text  = (e.clipboardData || window.clipboardData).getData('text');
        const input = document.getElementById(field === 'to' ? 'meetingToInput' : 'meetingCcInput');
        if (input) { input.value = text; commitMeetingRecipientInput(field); }
    }

    function openMeetingPanel() {
        const modal      = document.getElementById('meetingModal');
        const notesArea  = document.getElementById('meetingNotes');
        const linkInput  = document.getElementById('meetingLink');
        if (!modal) return;

        notesArea.value = '';
        if (linkInput) linkInput.value = '';

        // Prefill To/CC dengan daftar yang terakhir dipakai pada tiket ini (state
        // toEmails/ccEmails yang sama dengan dipakai composer reply biasa), supaya
        // undangan meeting konsisten dengan penerima sebelumnya.
        const normalizeEmails = (list) => (Array.isArray(list) ? list : [])
            .map(e => (typeof e === 'string' ? e : e?.address))
            .filter(Boolean);
        meetingToEmails = normalizeEmails(typeof toEmails !== 'undefined' ? toEmails : []);
        meetingCcEmails = normalizeEmails(typeof ccEmails !== 'undefined' ? ccEmails : []);
        const meetingToInputEl = document.getElementById('meetingToInput');
        const meetingCcInputEl = document.getElementById('meetingCcInput');
        if (meetingToInputEl) meetingToInputEl.value = '';
        if (meetingCcInputEl) meetingCcInputEl.value = '';
        renderMeetingToTags();
        renderMeetingCcTags();

        // Reset pilihan template & form "simpan sebagai template" setiap kali modal dibuka
        setCustomDropdownValue('meetingTemplateSelect', '');
        const saveTplCheckbox = document.getElementById('saveAsTemplateCheckbox');
        if (saveTplCheckbox) saveTplCheckbox.checked = false;
        const templateNameInput = document.getElementById('templateNameInput');
        if (templateNameInput) templateNameInput.value = '';
        toggleSaveTemplateFields();
        loadMeetingTemplates();

        // Always "Schedule Meeting" mode - no manual End Meeting needed
        const header     = document.getElementById('meetingModalHeader');
        const iconWrap   = document.getElementById('meetingModalIconWrap');
        const titleEl    = document.getElementById('meetingPanelTitle');
        const notesLbl   = document.getElementById('meetingNotesLabel');
        const confirmBtn = document.getElementById('meetingConfirmBtn');
        const linkWrap   = document.getElementById('meetingLinkWrap');
        const startRow   = document.getElementById('meetingStartRow');
        const linkSec    = document.getElementById('meetingLinkSection');
        const timesLbl   = document.getElementById('meetingTimesLabel');

        if (header)     { header.classList.add('bg-purple-50'); header.classList.remove('bg-red-50'); }
        if (iconWrap)   { iconWrap.classList.add('bg-purple-100', 'text-purple-600'); iconWrap.classList.remove('bg-red-100', 'text-red-600'); }
        if (titleEl)    titleEl.textContent = 'Schedule Meeting';
        if (notesLbl)   notesLbl.textContent = 'Notes (optional)';
        if (confirmBtn) { confirmBtn.textContent = 'Schedule Meeting'; confirmBtn.className = confirmBtn.className.replace(/bg-\S+/g, ''); confirmBtn.classList.add('px-5', 'py-2', 'text-sm', 'font-semibold', 'text-white', 'rounded-xl', 'transition-all', 'bg-purple-500', 'hover:bg-purple-600'); }
        if (linkWrap)   linkWrap.classList.remove('hidden');
        if (startRow)   startRow.classList.remove('hidden');
        if (linkSec)    linkSec.classList.remove('hidden');
        if (timesLbl)   timesLbl.textContent = 'Meeting Time';

        // Pre-fill: start = sekarang, end = +1 jam
        const pad = (n) => String(n).padStart(2, '0');
        const toDateStr = (d) => `${d.getFullYear()}-${pad(d.getMonth()+1)}-${pad(d.getDate())}`;
        const toTimeStr = (d) => `${pad(d.getHours())}:${pad(d.getMinutes())}`;
        const now = new Date();
        const end = new Date(now.getTime() + 60 * 60 * 1000);
        const sdEl = document.getElementById('meetingStartDate');
        const shEl = document.getElementById('meetingStartHour');
        const edEl = document.getElementById('meetingEndDate');
        const ehEl = document.getElementById('meetingEndHour');
        if (sdEl) sdEl.value = toDateStr(now);
        if (shEl) shEl.value = toTimeStr(now);
        if (edEl) edEl.value = toDateStr(end);
        if (ehEl) ehEl.value = toTimeStr(end);

        modal.classList.remove('hidden');
        setTimeout(() => linkInput?.focus(), 50);
    }

    function closeMeetingPanel() {
        const modal = document.getElementById('meetingModal');
        if (modal) modal.classList.add('hidden');
    }

    // ==================== MEETING TEMPLATES ====================
    let _meetingTemplates = [];

    async function loadMeetingTemplates() {
        const panel = document.getElementById('meetingTemplatePanel');
        if (!panel) return;

        try {
            const res  = await fetch(`/api/tickets/${ticketId}/meeting-templates`, { headers: getHeaders(), credentials: 'same-origin' });
            const data = await res.json();
            _meetingTemplates = data.success ? (data.data || []) : [];
        } catch {
            _meetingTemplates = [];
        }

        // Catatan: item.textContent dipakai apa adanya oleh custom-dropdown.js sebagai
        // label tombol setelah dipilih - jangan sisipkan teks tambahan (mis. "oleh X")
        // di dalam .custom-dd-item, taruh di attribute `title` (tooltip) saja.
        const escapeHtml = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({ '&':'&amp;', '<':'&lt;', '>':'&gt;', '"':'&quot;', "'":'&#39;' }[c]));
        const renderItem = (t) => `
            <div class="custom-dd-item w-full flex items-center justify-between gap-2 px-3 py-2 text-sm text-gray-600 hover:bg-gray-50 cursor-pointer" data-value="${t.id}" title="${t.created_by_name ? 'Created by ' + escapeHtml(t.created_by_name) : ''}">
                <span class="truncate">${escapeHtml(t.name)}</span>
                ${t.is_owner ? `<button type="button" onclick="event.stopPropagation(); deleteMeetingTemplate(${t.id})" class="text-gray-300 hover:text-red-500 flex-shrink-0 p-0.5" title="Delete template">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>` : ''}
            </div>`;

        let html = `<button type="button" class="custom-dd-item w-full text-left px-3 py-2 text-sm text-gray-600 hover:bg-gray-50" data-value="">No template (clear)</button>`;
        html += _meetingTemplates.map(renderItem).join('');
        panel.innerHTML = html;
    }

    function onMeetingTemplateSelect() {
        const val = document.getElementById('meetingTemplateSelect')?.value;
        const linkInput = document.getElementById('meetingLink');
        const notesArea = document.getElementById('meetingNotes');
        if (!val) {
            if (linkInput) linkInput.value = '';
            if (notesArea) notesArea.value = '';
            return;
        }
        const tpl = _meetingTemplates.find(t => String(t.id) === String(val));
        if (!tpl) return;
        if (linkInput) linkInput.value = tpl.meeting_link || '';
        if (notesArea)  notesArea.value = tpl.notes || '';
    }

    function toggleSaveTemplateFields() {
        const checked = !!document.getElementById('saveAsTemplateCheckbox')?.checked;
        const fields  = document.getElementById('saveTemplateFields');
        if (fields) fields.classList.toggle('hidden', !checked);
    }

    async function saveMeetingTemplateIfRequested(link, notes) {
        const checkbox = document.getElementById('saveAsTemplateCheckbox');
        if (!checkbox?.checked) return;

        const name = document.getElementById('templateNameInput')?.value?.trim();
        if (!name) return;

        try {
            const res = await fetch(`/api/tickets/${ticketId}/meeting-templates`, {
                method: 'POST',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ name, meeting_link: link, notes }),
            });
            const data = await res.json();
            if (data.success) {
                showNotification('Template "' + name + '" saved.', 'success');
            } else {
                showNotification(data.message || 'Failed to save template', 'error');
            }
        } catch {
            showNotification('Meeting sent, but the template failed to save (network)', 'error');
        }
    }

    async function deleteMeetingTemplate(id) {
        if (!await showConfirm('Delete this template?', 'Delete Template', 'danger')) return;
        try {
            const res  = await fetch(`/api/tickets/${ticketId}/meeting-templates/${id}/delete`, { method: 'POST', headers: getHeaders(), credentials: 'same-origin' });
            const data = await res.json();
            if (data.success) {
                loadMeetingTemplates();
            } else {
                showNotification(data.message || 'Failed to delete template', 'error');
            }
        } catch {
            showNotification('A network error occurred', 'error');
        }
    }

    // Payload meeting yang sedang direview di confirmMeetingModal - diisi oleh
    // confirmMeeting(), dipakai ulang oleh finalizeMeetingSend() supaya tidak perlu
    // membaca ulang form (yang sudah tersembunyi saat modal review terbuka).
    let _pendingMeetingPayload = null;

    function confirmMeeting() {
        const notes     = document.getElementById('meetingNotes')?.value?.trim() || null;
        const link      = document.getElementById('meetingLink')?.value?.trim() || null;
        const startDate = document.getElementById('meetingStartDate')?.value || null;
        const startH    = document.getElementById('meetingStartHour')?.value || null;
        const endDate   = document.getElementById('meetingEndDate')?.value || null;
        const endH      = document.getElementById('meetingEndHour')?.value || null;
        const startTime = startDate && startH ? `${startDate}T${startH}` : null;
        const endTime   = endDate   && endH   ? `${endDate}T${endH}`     : null;

        if (!startTime || !endTime) {
            showNotification('Meeting start and end time are required', 'error');
            return;
        }
        if (new Date(endTime) <= new Date(startTime)) {
            showNotification('Meeting end time must be after the start time', 'error');
            return;
        }

        // Commit sisa teks yang belum di-Enter di kolom To/CC sebelum direview
        commitMeetingRecipientInput('to');
        commitMeetingRecipientInput('cc');

        if (!meetingToEmails.length && !meetingCcEmails.length) {
            showNotification('Add at least one recipient (To or CC) before sending the invitation', 'error');
            return;
        }

        _pendingMeetingPayload = {
            notes, meeting_link: link, meeting_start_time: startTime, meeting_end_time: endTime,
            to_emails: meetingToEmails.slice(), cc_emails: meetingCcEmails.slice(),
        };

        openConfirmMeetingModal(_pendingMeetingPayload);
    }

    function openConfirmMeetingModal(payload) {
        const fmt = (iso) => {
            if (!iso) return '-';
            const d = new Date(iso);
            return isNaN(d) ? iso : d.toLocaleString('en-US', { dateStyle: 'medium', timeStyle: 'short' });
        };

        document.getElementById('confirmMeetingTo').textContent    = payload.to_emails.length ? payload.to_emails.join(', ') : '-';
        document.getElementById('confirmMeetingCc').textContent    = payload.cc_emails.length ? payload.cc_emails.join(', ') : '-';
        document.getElementById('confirmMeetingStart').textContent = fmt(payload.meeting_start_time);
        document.getElementById('confirmMeetingEnd').textContent   = fmt(payload.meeting_end_time);
        document.getElementById('confirmMeetingLink').textContent  = payload.meeting_link || '-';
        document.getElementById('confirmMeetingNotes').textContent = payload.notes || '(no notes)';

        document.getElementById('confirmMeetingModal').classList.remove('hidden');
    }

    function closeConfirmMeetingModal() {
        document.getElementById('confirmMeetingModal').classList.add('hidden');
    }

    // Intentionally no backdrop-click-to-close - only the X button closes this modal.

    async function finalizeMeetingSend() {
        const payload = _pendingMeetingPayload;
        if (!payload) return;

        const sendBtn = document.getElementById('confirmMeetingSendBtn');
        const btn     = document.getElementById('meetingConfirmBtn');
        if (sendBtn) { sendBtn.disabled = true; sendBtn.textContent = 'Sending…'; }

        try {
            const res  = await fetch(`/api/tickets/${ticketId}/sla/meeting/start`, {
                method: 'POST',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const data = await res.json();

            if (data.success) {
                closeConfirmMeetingModal();
                closeMeetingPanel();
                showNotification(data.message, 'success');
                await saveMeetingTemplateIfRequested(payload.meeting_link, payload.notes);
                try { await loadMessages(); } catch (_) {}
            } else {
                showNotification(data.message || 'Failed', 'error');
            }
        } catch {
            showNotification('A network error occurred', 'error');
        } finally {
            if (sendBtn) { sendBtn.disabled = false; sendBtn.textContent = 'Send Invitation'; }
            if (btn)     { btn.disabled = false; }
            _pendingMeetingPayload = null;
        }
    }

    // ==================== ADMIN ACTIONS ====================
    function getHeaders() {
        return {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
        };
    }

    // End Customer disimpan langsung saat dipilih (izin terpisah dari Save All).
    async function saveEndCustomer() {
        const input = document.getElementById('detailEndCustomer');
        if (!input || !input.value || input.value === input.dataset.saved) return;
        try {
            const res  = await fetch(`/api/tickets/${ticketId}/end-customer`, {
                method: 'POST',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ end_customer_id: Number(input.value) }),
            });
            const json = await res.json();
            if (!res.ok || !json.success) throw new Error(json.message || 'Failed to update end customer.');
            input.dataset.saved = input.value;
            const btn = document.getElementById('endCustomerDdBtn');
            btn?.classList.remove('border-amber-400', 'bg-amber-50');
            input.closest('div.custom-dd')?.parentElement?.querySelector('p.text-amber-700')?.remove();
            showNotification('End customer updated.', 'success');
        } catch (e) {
            showNotification(e.message, 'error');
            if (typeof setCustomDropdownValue === 'function') setCustomDropdownValue('detailEndCustomer', input.dataset.saved || '');
        }
    }

    async function saveAllProperties() {
        const status   = document.getElementById('detailStatus').value;
        const priority = document.getElementById('detailPriority').value;
        const scale    = document.getElementById('detailScale').value;
        const type     = document.getElementById('detailType').value;
        try {
            const [statusRes, updateRes] = await Promise.all([
                fetch(`/api/tickets/${ticketId}/update-status`, {
                    method: 'PUT',
                    headers: getHeaders(),
                    credentials: 'same-origin',
                    body: JSON.stringify({ status }),
                }),
                fetch(`/api/tickets/${ticketId}`, {
                    method: 'PUT',
                    headers: getHeaders(),
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        ticket_priority: priority,
                        scale: scale || null,
                        ticket_type: type || null,
                    }),
                }),
            ]);

            const result = await updateRes.json();
            if (result.success) {
                showNotification('All properties saved!', 'success');
                setTimeout(() => location.reload(), 800);
            } else {
                showNotification(result.message || 'Failed to save', 'error');
            }
        } catch (error) {
            showNotification('Error: ' + error.message, 'error');
        }
    }

    async function takeTicket() {
        const btn = document.querySelector('button[onclick="takeTicket()"]');
        if (btn) { btn.disabled = true; btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Taking...'; }
        try {
            const response = await fetch(`/api/tickets/${ticketId}`, {
                method: 'PUT',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ ticket_lead_id: {{ $user->id ?? 'null' }} }),
            });
            const result = await response.json();
            if (result.success) {
                showNotification('Ticket taken! You are now the Ticket Lead.', 'success');
                setTimeout(() => location.reload(), 800);
            } else {
                showNotification(result.message || 'Failed to take ticket.', 'error');
                if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-hand-paper text-xs"></i> Take This Ticket'; }
            }
        } catch (error) {
            showNotification('Error: ' + error.message, 'error');
            if (btn) { btn.disabled = false; btn.innerHTML = '<i class="fas fa-hand-paper text-xs"></i> Take This Ticket'; }
        }
    }

    // ==================== PIC (IN CHARGE) ====================
    function onPicDropdownChange() {
        const val = document.getElementById('picSelectHidden')?.value;
        if (val) updatePic(val);
    }

    async function updatePic(picName) {
        try {
            const res = await fetch(`/api/tickets/${ticketId}/pic`, {
                method: 'PATCH',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ pic: picName }),
            });
            const result = await res.json();
            if (result.success) {
                showNotification('PIC updated', 'success');
            } else {
                showNotification(result.message || 'Failed to update PIC', 'error');
            }
        } catch (e) {
            showNotification('Error: ' + e.message, 'error');
        }
    }

    // ==================== ADDITIONAL INFO SAVE ====================
    async function saveAdditionalInfo() {
        const btn = document.getElementById('additionalInfoSaveBtn');
        btn.disabled = true;
        btn.textContent = 'Saving…';
        try {
            // POST alias (/update) dipakai karena server memblokir method PUT/DELETE
            const res = await fetch(`/api/tickets/${ticketId}/update`, {
                method: 'POST',
                headers: { ...getHeaders(), 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({
                    name:       document.getElementById('additionalInfoName').value.trim()   || null,
                    no_hp:      document.getElementById('additionalInfoNoHp').value.trim()   || null,
                    module_ids: (document.getElementById('additionalInfoModuleIds').value || '').split(',').filter(Boolean).map(Number),
                    client:     document.getElementById('additionalInfoClient').value.trim() || null,
                }),
            });
            const json = await res.json();
            if (!json.success) throw new Error(json.message || 'Failed to save');
            showNotification('Additional info saved', 'success');
        } catch (e) {
            showNotification(e.message || 'Error saving additional info', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Save';
        }
    }

    // ==================== ASSIGN TICKET LEAD MODAL ====================
    let assignTicketLeadList = [];

    async function openAssignTicketLeadModal() {
        document.getElementById('assignTicketLeadModal').classList.remove('hidden');
        document.getElementById('assignTicketLeadModal').classList.add('flex');
        document.getElementById('assignTicketLeadDropdown').classList.add('hidden');

        // Pre-fill dengan Ticket Lead saat ini
        if (currentTicketLeadId && currentTicketLeadName) {
            document.getElementById('assignTicketLeadSearch').value = currentTicketLeadName;
            document.getElementById('assignTicketLeadSelectedId').value = currentTicketLeadId;
            const label = document.getElementById('assignTicketLeadSelectedName');
            label.textContent = '✓ ' + currentTicketLeadName + ' selected';
            label.classList.remove('hidden');
        } else {
            document.getElementById('assignTicketLeadSearch').value = '';
            document.getElementById('assignTicketLeadSelectedId').value = '';
            document.getElementById('assignTicketLeadSelectedName').classList.add('hidden');
        }

        if (assignTicketLeadList.length === 0) {
            try {
                const res  = await fetch(`/api/tickets/available-ticket-leads?ticket_id=${ticketId}`, { headers: getHeaders(), credentials: 'same-origin' });
                const data = await res.json();
                assignTicketLeadList = data.data || [];
            } catch (e) {
                showNotification('Failed to load consultant list', 'error');
            }
        }
        // Defer agar render terjadi setelah event bubble click selesai
        setTimeout(() => renderAssignTicketLeadDropdown(assignTicketLeadList), 0);
    }

    function closeAssignTicketLeadModal() {
        document.getElementById('assignTicketLeadModal').classList.add('hidden');
        document.getElementById('assignTicketLeadModal').classList.remove('flex');
    }

    function filterAssignTicketLeadList() {
        const q = document.getElementById('assignTicketLeadSearch').value.trim().toLowerCase();
        const filtered = q ? assignTicketLeadList.filter(p => p.name.toLowerCase().includes(q)) : assignTicketLeadList;
        renderAssignTicketLeadDropdown(filtered);
        document.getElementById('assignTicketLeadDropdown').classList.remove('hidden');
        document.getElementById('assignTicketLeadSelectedId').value = '';
        document.getElementById('assignTicketLeadSelectedName').classList.add('hidden');
    }

    function renderAssignTicketLeadDropdown(list) {
        const dd = document.getElementById('assignTicketLeadDropdown');
        if (!list.length) {
            dd.innerHTML = '<div class="px-3 py-2 text-gray-400 italic">No consultant found</div>';
        } else {
            dd.innerHTML = list.map(p =>
                `<div class="px-3 py-2 hover:bg-red-50 cursor-pointer text-gray-700" onclick="selectAssignTicketLead(${p.employee_id}, '${p.name.replace(/'/g, "\\'")}')">${p.name}</div>`
            ).join('');
        }
        dd.classList.remove('hidden');
    }

    function selectAssignTicketLead(id, name) {
        document.getElementById('assignTicketLeadSelectedId').value = id;
        document.getElementById('assignTicketLeadSearch').value = name;
        document.getElementById('assignTicketLeadDropdown').classList.add('hidden');
        const label = document.getElementById('assignTicketLeadSelectedName');
        label.textContent = '✓ ' + name + ' selected';
        label.classList.remove('hidden');
    }

    async function submitAssignTicketLead() {
        const empId = document.getElementById('assignTicketLeadSelectedId').value;
        if (!empId) { showNotification('Please select a consultant', 'warning'); return; }

        const btn = document.getElementById('assignTicketLeadBtn');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin text-xs"></i> Assigning...';

        try {
            const res    = await fetch(`/api/tickets/${ticketId}/assign-ticket-lead`, {
                method: 'POST',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ ticket_lead_id: empId }),
            });
            const result = await res.json();
            if (result.success) {
                showNotification('Ticket Lead assigned successfully!', 'success');
                closeAssignTicketLeadModal();
                setTimeout(() => location.reload(), 800);
            } else {
                showNotification(result.message || 'Failed to assign Ticket Lead', 'error');
                btn.disabled = false;
                btn.innerHTML = 'Assign';
            }
        } catch (e) {
            showNotification('Error: ' + e.message, 'error');
            btn.disabled = false;
            btn.innerHTML = 'Assign';
        }
    }

    // Close dropdown on outside click (kecuali klik di dalam modal atau di search field)
    document.addEventListener('click', function(e) {
        const dd    = document.getElementById('assignTicketLeadDropdown');
        const modal = document.getElementById('assignTicketLeadModal');
        if (!dd || dd.classList.contains('hidden')) return;
        if (dd.contains(e.target)) return;
        if (e.target.id === 'assignTicketLeadSearch') return;
        if (modal && modal.querySelector('.bg-white')?.contains(e.target)) return;
        dd.classList.add('hidden');
    });

    async function hideTicket() {
        if (!await showConfirm('Hide this ticket? It will no longer appear in the main list.', 'Hide Ticket', 'danger')) return;
        try {
            const res = await fetch(`/api/tickets/${ticketId}/hide`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (data.success) {
                showNotification('Ticket hidden successfully.', 'success');
                setTimeout(() => window.location.reload(), 800);
            } else {
                showNotification(data.message || 'Failed to hide the ticket.', 'error');
            }
        } catch (e) {
            showNotification('An error occurred. Please try again.', 'error');
        }
    }

    async function unhideTicket() {
        if (!await showConfirm('Unhide this ticket? It will appear in the main list again.', 'Unhide Ticket', 'primary')) return;
        try {
            const res = await fetch(`/api/tickets/${ticketId}/unhide`, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                credentials: 'same-origin'
            });
            const data = await res.json();
            if (data.success) {
                showNotification('Ticket unhidden successfully.', 'success');
                setTimeout(() => window.location.reload(), 800);
            } else {
                showNotification(data.message || 'Failed to unhide the ticket.', 'error');
            }
        } catch (e) {
            showNotification('An error occurred. Please try again.', 'error');
        }
    }

    async function deleteTicket() {
        if (!await showConfirm('Are you sure you want to delete this ticket?', 'Delete Ticket', 'danger')) return;
        try {
            const response = await fetch(`/api/tickets/${ticketId}/delete`, {
                method: 'POST',
                headers: {
                    'Accept': 'application/json', 'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || ''
                },
                credentials: 'same-origin'
            });
            const result = await response.json();
            if (result.success) {
                showNotification('Ticket deleted!', 'success');
                setTimeout(() => window.location.href = '/ticket', 500);
            } else {
                showNotification(result.message || 'Failed to delete', 'error');
            }
        } catch (error) {
            showNotification('Error: ' + error.message, 'error');
        }
    }

    // ==================== HELPERS ====================
    function formatTimeAgo(date) {
        const tz = 'Asia/Jakarta';
        const now = new Date();
        const toDay = (d) => new Date(d.toLocaleDateString('en-CA', { timeZone: tz }));
        const todayDate  = toDay(now);
        const targetDate = toDay(date);
        const diffDays = Math.round((todayDate - targetDate) / 86400000);

        if (diffDays === 0) {
            return date.toLocaleTimeString('id-ID', { timeZone: tz, hour: '2-digit', minute: '2-digit', hour12: false });
        }
        if (diffDays === 1) return 'Yest';
        if (diffDays < 7) {
            return date.toLocaleDateString('en-GB', { timeZone: tz, weekday: 'short' });
        }
        if (date.getFullYear() === now.getFullYear()) {
            return date.toLocaleDateString('en-GB', { timeZone: tz, day: '2-digit', month: 'short' });
        }
        return date.toLocaleDateString('en-GB', { timeZone: tz, day: '2-digit', month: 'short', year: 'numeric' });
    }

    // showNotification() is provided globally by the dashboard layout (toast system)

    // ==================== ASSIGN TO DELIVERY SUPPORT ====================
    async function openAssignSupportModal() {
        const modal = document.getElementById('assignSupportModal');
        if (modal) {
            modal.classList.remove('hidden');
            // Load existing delivery supports
            await loadDeliverySupports();
        }
    }

    function closeAssignSupportModal() {
        const modal = document.getElementById('assignSupportModal');
        if (modal) {
            modal.classList.add('hidden');
        }
    }

    function populateDeliverySupportSelect(select) {
        select.innerHTML = '<option value="">-- Select Delivery Support --</option>';
        deliverySupportList.forEach(support => {
            const option = document.createElement('option');
            option.value = support.id;
            option.textContent = `${support.name} (${support.client_name || 'Unknown Client'})${support.type ? ', ' + support.type : ''}`;
            select.appendChild(option);
        });
        if (assignedDsId) {
            const match = [...select.options].find(o => Number(o.value) === assignedDsId);
            if (match) select.value = match.value;
        }
    }

    async function loadDeliverySupports() {
        const select = document.getElementById('deliverySupportSelect');
        if (!select) return;

        select.innerHTML = '<option value="">Loading...</option>';

        try {
            const url = ticketCustomerId
                ? `/api/delivery/support/search?client_id=${ticketCustomerId}`
                : '/api/delivery/support/search';

            const response = await fetch(url, {
                headers: getHeaders(),
                credentials: 'same-origin'
            });

            const data = await response.json();

            if (data.success && data.data) {
                deliverySupportList = data.data;
                if (data.data.length === 0) {
                    select.innerHTML = '<option value="">No delivery support found for this customer</option>';
                    return;
                }
                populateDeliverySupportSelect(select);
            } else {
                select.innerHTML = '<option value="">Failed to load</option>';
            }
        } catch (error) {
            select.innerHTML = '<option value="">Error loading data</option>';
        }
    }

    async function confirmAssignSupport() {
        await assignToExistingSupport();
    }

    async function assignToExistingSupport() {
        const supportId = document.getElementById('deliverySupportSelect').value;

        if (!supportId) {
            showNotification('Please select a delivery support', 'error');
            return;
        }

        try {
            const response = await fetch(`/api/tickets/${ticketId}/assign-to-support`, {
                method: 'POST',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ support_id: supportId })
            });

            const data = await response.json();

            if (data.success) {
                showNotification('Ticket assigned to delivery support successfully!', 'success');
                assignedDsId = Number(supportId);
                closeAssignSupportModal();
                if (data.data?.support_name) updateDsBadges(data.data.support_id || supportId, data.data.support_name, data.data.support_type ?? null);
                showAssignSuccessModal(`/delivery/support/${supportId}`);
            } else {
                showNotification(data.message || 'Failed to assign ticket', 'error');
            }
        } catch (error) {
            console.error('Error assigning ticket:', error);
            showNotification('Error: ' + error.message, 'error');
        }
    }

    // ==================== ASSIGN SUCCESS MODAL ====================

    function updateDsBadges(dsId, dsName, dsType = null) {
        const typeHtml = dsType ? ` <span style="opacity:.7">(${dsType})</span>` : '';
        const svgPath = `M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z`;
        const svgIcon = `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-3 h-3"><path stroke-linecap="round" stroke-linejoin="round" d="${svgPath}" /></svg>`;

        // 1. Top headbar badge - sisipkan ke baris badge (stack di bawah nomor+deskripsi)
        const existing = document.getElementById('headbarTopDsBadge');
        if (existing) existing.remove();
        const badgeRow = document.getElementById('headbarBadgeRow')
            || document.querySelector('.text-xs.text-gray-500');
        if (badgeRow) {
            const badge = document.createElement('span');
            badge.id = 'headbarTopDsBadge';
            badge.className = 'inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-xs font-semibold bg-blue-100 text-blue-700 align-middle';
            badge.innerHTML = `${svgIcon}DS: ${dsName}${typeHtml}`;
            // Taruh badge DS di depan (sebelum badge manager/admin bila ada)
            badgeRow.insertBefore(badge, badgeRow.firstChild);
        }

        // 2. Properties panel
        const propBadge = document.getElementById('propertiesDsBadge');
        if (propBadge && dsId) {
            const svgIcon = `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-3.5 h-3.5 flex-shrink-0"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 21v-7.5a.75.75 0 0 1 .75-.75h3a.75.75 0 0 1 .75.75V21m-4.5 0H2.36m11.14 0H18m0 0h3.64m-1.39 0V9.349M3.75 21V9.349m0 0a3.001 3.001 0 0 0 3.75-.615A2.993 2.993 0 0 0 9.75 9.75c.896 0 1.7-.393 2.25-1.016a2.993 2.993 0 0 0 2.25 1.016c.896 0 1.7-.393 2.25-1.015a3.001 3.001 0 0 0 3.75.614m-16.5 0a3.004 3.004 0 0 1-.621-4.72l1.189-1.19A1.5 1.5 0 0 1 5.378 3h13.243a1.5 1.5 0 0 1 1.06.44l1.19 1.189a3 3 0 0 1-.621 4.72M6.75 18h3.75a.75.75 0 0 0 .75-.75V13.5a.75.75 0 0 0-.75-.75H6.75a.75.75 0 0 0-.75.75v3.75c0 .414.336.75.75.75Z" /></svg>`;
            const extIcon = `<svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-3 h-3 flex-shrink-0 ml-auto opacity-50"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 6H5.25A2.25 2.25 0 0 0 3 8.25v10.5A2.25 2.25 0 0 0 5.25 21h10.5A2.25 2.25 0 0 0 18 18.75V10.5m-10.5 6L21 3m0 0h-5.25M21 3v5.25" /></svg>`;
            const link = document.createElement('a');
            link.href = `/delivery/support/${dsId}`;
            link.className = 'flex items-center gap-1.5 px-2.5 py-1.5 bg-blue-50 border border-blue-200 rounded-lg text-xs font-medium text-blue-700 hover:bg-blue-100 transition-colors';
            const typeBadge = dsType ? `<span class="flex-shrink-0 px-1.5 py-0.5 bg-blue-200 text-blue-800 rounded text-[10px] font-bold">${dsType}</span>` : '';
            link.innerHTML = `${svgIcon}<span class="truncate">${dsName}</span>${typeBadge}${extIcon}`;
            propBadge.replaceWith(link);
        }
    }

    let assignSuccessRedirectUrl = '';

    function showAssignSuccessModal(url) {
        assignSuccessRedirectUrl = url;
        document.getElementById('assignSuccessModal').classList.remove('hidden');
    }

    function closeAssignSuccessModal() {
        document.getElementById('assignSuccessModal').classList.add('hidden');
        assignSuccessRedirectUrl = '';
    }

    function goToDeliverySupport() {
        if (assignSuccessRedirectUrl) {
            window.location.href = assignSuccessRedirectUrl;
        }
    }


    // ==================== MANDAYS - SHARED ====================
    let picMandaysModules  = [];
    let picDraftData       = null;
    let picReadOnly        = false;
    let resolutionPicData    = null;
    let resolutionPicPeople  = [];
    let resolutionPicReadOnly= false;

    // Version list state
    let mandaysHistoryData      = [];
    let mandaysVersionListRole  = 'pic'; // 'pic' | 'hd' | 'head'
    let mandaysCurrentVersionId = null;  // for detail modal

    const MANDAYS_API = (path) => `/api/tickets/${ticketId}/mandays/${path}`;

    // ==================== MANDAYS VERSION LIST MODAL ====================

    async function openMandaysVersionList(role) {
        mandaysVersionListRole = role || 'pic';
        document.getElementById('mandaysVersionListModal').classList.remove('hidden');
        document.getElementById('mandaysVersionListModal').classList.add('flex');
        await loadMandaysVersionList();
    }

    function closeMandaysVersionList() {
        document.getElementById('mandaysVersionListModal').classList.add('hidden');
        document.getElementById('mandaysVersionListModal').classList.remove('flex');
    }

    async function loadMandaysVersionList() {
        document.getElementById('mandaysVersionListLoading').classList.remove('hidden');
        document.getElementById('mandaysVersionListEmpty').classList.add('hidden');
        document.getElementById('mandaysVersionListWrap').classList.add('hidden');

        try {
            const res  = await fetch(MANDAYS_API('history'), { headers: getHeaders(), credentials: 'same-origin' });
            const data = await res.json();
            mandaysHistoryData = data.data || [];
            const ticketStatus = data.ticket_mandays_status || 'none';

            // Show "New Propose" button only for PIC when latest version is approved, canceled, or no version yet
            const btnNew = document.getElementById('mandaysVersionBtnNewPropose');
            if (btnNew) {
                const latestStatus = mandaysHistoryData.length > 0
                    ? mandaysHistoryData[mandaysHistoryData.length - 1].status
                    : null;
                const canNew = !latestStatus
                    || latestStatus === 'approved'
                    || latestStatus === 'rejected'
                    || latestStatus === 'canceled';
                btnNew.classList.toggle('hidden', !canNew);
            }

            if (mandaysHistoryData.length === 0) {
                document.getElementById('mandaysVersionListEmpty').classList.remove('hidden');
            } else {
                renderMandaysVersionList(mandaysHistoryData);
                document.getElementById('mandaysVersionListWrap').classList.remove('hidden');
            }
        } catch (e) {
            console.error(e);
            showNotification('Failed to load mandays history', 'error');
        } finally {
            document.getElementById('mandaysVersionListLoading').classList.add('hidden');
        }
    }

    const MANDAYS_STATUS_LABELS = {
        draft:            'Draft',
        pending_approval: 'Waiting Approval',
        pending_helpdesk: 'Ready to Send',
        sent_to_chat:     'Waiting Customer',
        approved:         'Approved',
        rejected:         'Rejected',
        canceled:         'Canceled',
    };
    const MANDAYS_STATUS_BADGE = {
        draft:            'bg-yellow-100 text-yellow-700',
        pending_approval: 'bg-amber-100 text-amber-700',
        rejected:         'bg-red-100 text-red-700',
        pending_helpdesk: 'bg-blue-100 text-blue-700',
        sent_to_chat:     'bg-purple-100 text-purple-700',
        approved:         'bg-green-100 text-green-700',
        canceled:         'bg-red-100 text-red-700',
    };

    function renderMandaysVersionList(versions) {
        const tbody = document.getElementById('mandaysVersionListBody');
        let html = '';
        versions.forEach(v => {
            const badgeClass  = MANDAYS_STATUS_BADGE[v.status]  || 'bg-gray-100 text-gray-600';
            const statusLabel = MANDAYS_STATUS_LABELS[v.status] || v.status;
            const desc = v.description
                ? `<span class="whitespace-pre-line break-words">${escHtml(v.description)}</span>`
                : '<span class="text-gray-300">-</span>';
            const note = v.proposal_notes
                ? `<span class="text-gray-500 whitespace-pre-line break-words">${escHtml(v.proposal_notes)}</span>`
                : '<span class="text-gray-300">-</span>';
            const lastUpdate = v.last_update
                ? new Date(v.last_update).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day:'2-digit', month:'2-digit', year:'numeric', hour:'2-digit', minute:'2-digit', hour12: false })
                : '-';
            html += `<tr class="hover:bg-gray-50 cursor-pointer transition-colors" onclick="openMandaysVersionDetail(${v.id})">
                <td class="px-3 py-2.5 border border-gray-100 text-center font-bold text-gray-700 whitespace-nowrap">v${v.version}</td>
                <td class="px-3 py-2.5 border border-gray-100 text-gray-800 align-top break-words">${desc}</td>
                <td class="px-3 py-2.5 border border-gray-100 align-top break-words">${note}</td>
                <td class="px-3 py-2.5 border border-gray-100 text-center whitespace-nowrap">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold ${badgeClass}">${statusLabel}</span>
                </td>
                <td class="px-3 py-2.5 border border-gray-100 text-center font-semibold text-gray-700 whitespace-nowrap">${formatMd(v.total_mandays)}</td>
                <td class="px-3 py-2.5 border border-gray-100 text-center text-gray-500 whitespace-nowrap">${lastUpdate}</td>
            </tr>`;
        });
        tbody.innerHTML = html;
    }

    async function mandaysVersionNewPropose() {
        closeMandaysVersionList();

        // Reset state untuk versi baru
        picDraftData = null;
        picReadOnly  = false;
        picDirty     = false;

        // Buka modal & tampilkan loading
        const modal = document.getElementById('picMandaysModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        document.getElementById('picMandaysLoading').classList.remove('hidden');
        document.getElementById('picMandaysTable').classList.add('hidden');
        document.getElementById('picAddRowWrap').classList.add('hidden');

        // Reset header & fields
        document.getElementById('picMandaysVersion').textContent      = 'New';
        document.getElementById('picMandaysStatusLabel').textContent  = 'Draft';
        document.getElementById('picMandaysDescription').value        = '';
        document.getElementById('picMandaysNotes').value              = '';
        document.getElementById('picRejectionInfo').classList.add('hidden');
        document.getElementById('picBtnNewVersion').classList.add('hidden');
        document.getElementById('picBtnSaveDraft').classList.remove('hidden');
        document.getElementById('picBtnSubmit').classList.remove('hidden');
        const descWrap = document.getElementById('picDescNotesWrap');
        if (descWrap) descWrap.querySelectorAll('input,textarea').forEach(el => {
            el.removeAttribute('readonly');
            el.classList.remove('bg-gray-50', 'cursor-not-allowed');
        });

        try {
            // Load modules dari kualifikasi employee
            const modRes  = await fetch(MANDAYS_API('modules'), { headers: getHeaders(), credentials: 'same-origin' });
            const modData = await modRes.json();
            picMandaysModules = (modData.data || []).map(m => m.name ?? m);
            picRenderMatrix({});
        } catch (e) {
            console.error(e);
            showNotification('Failed to load modules', 'error');
        } finally {
            document.getElementById('picMandaysLoading').classList.add('hidden');
        }
    }

    function escHtml(str) {
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // ==================== MANDAYS VERSION DETAIL MODAL ====================

    async function openMandaysVersionDetail(mandaysId) {
        mandaysCurrentVersionId = mandaysId;
        document.getElementById('mandaysVersionDetailModal').classList.remove('hidden');
        document.getElementById('mandaysVersionDetailModal').classList.add('flex');
        document.getElementById('mvdLoading').classList.remove('hidden');
        document.getElementById('mvdContent').classList.add('hidden');
        document.getElementById('mvdCancelConfirmWrap')?.classList.add('hidden');

        try {
            const res  = await fetch(MANDAYS_API(`version/${mandaysId}`), { headers: getHeaders(), credentials: 'same-origin' });
            const data = await res.json();
            if (!data.success) { showNotification('Failed to load version detail', 'error'); return; }
            renderMandaysVersionDetail(data.data);
        } catch (e) {
            console.error(e);
            showNotification('Error loading version detail', 'error');
        } finally {
            document.getElementById('mvdLoading').classList.add('hidden');
        }
    }

    function closeMandaysVersionDetail() {
        document.getElementById('mandaysVersionDetailModal').classList.add('hidden');
        document.getElementById('mandaysVersionDetailModal').classList.remove('flex');
        mandaysCurrentVersionId = null;
    }

    function renderMandaysVersionDetail(p) {
        document.getElementById('mvdVersionLabel').textContent = 'Version ' + p.version;
        document.getElementById('mvdStatusLabel').textContent  = (p.status === 'pending_approval' && p.current_step_name)
            ? 'Waiting ' + p.current_step_name
            : (MANDAYS_STATUS_LABELS[p.status] || p.status);
        document.getElementById('mvdProposedBy').textContent   = p.proposed_by_name || '-';
        document.getElementById('mvdDescription').textContent  = p.description || '-';
        document.getElementById('mvdNotes').textContent        = p.proposal_notes || '-';

        // Info banner (cancel/rejection)
        const banner = document.getElementById('mvdInfoBanner');
        if (p.status === 'canceled' && p.cancel_notes) {
            banner.className = 'mb-4 p-3 rounded-lg text-xs bg-gray-100 border border-gray-300 text-gray-700';
            banner.innerHTML = '<strong>Canceled by Helpdesk:</strong> ' + escHtml(p.cancel_notes) + (p.canceled_by_name ? ' - ' + escHtml(p.canceled_by_name) : '');
            banner.classList.remove('hidden');
        } else if (p.status === 'rejected') {
            const rej = (p.approvals || []).find(a => a.status === 'rejected');
            banner.className = 'mb-4 p-3 rounded-lg text-xs bg-red-50 border border-red-200 text-red-700';
            banner.innerHTML = '<strong>Rejected at ' + escHtml(rej?.step_name || 'approval') + ':</strong> ' + escHtml(rej?.notes || '')
                + (rej?.acted_by_name ? ' (' + escHtml(rej.acted_by_name) + ')' : '')
                + '<br><span class="text-red-600">Create a new version to revise it.</span>';
            banner.classList.remove('hidden');
        } else if (p.rejection_reason) {
            banner.className = 'mb-4 p-3 rounded-lg text-xs bg-red-50 border border-red-200 text-red-700';
            banner.innerHTML = '<strong>Customer Rejection:</strong> ' + escHtml(p.rejection_reason);
            banner.classList.remove('hidden');
        } else {
            banner.classList.add('hidden');
        }

        // Approval Trail
        const trailHtml = cmTrailHtml(p.approvals);
        document.getElementById('mvdTrail').innerHTML = trailHtml;
        document.getElementById('mvdTrailWrap').classList.toggle('hidden', !trailHtml);

        // Build matrix
        const detailMap = {};
        const modules   = [];
        (p.details || []).forEach(d => {
            const act = d.activity || 'General';
            if (!detailMap[act]) detailMap[act] = {};
            detailMap[act][d.module] = d.mandays;
            if (!modules.includes(d.module)) modules.push(d.module);
        });

        let headHtml = '<tr class="bg-gray-50"><th class="px-2 py-2 text-left text-xs font-semibold text-gray-600 border border-gray-200">Activity</th>';
        modules.forEach(m => { headHtml += `<th class="px-2 py-2 text-center text-xs font-semibold text-gray-600 border border-gray-200 whitespace-nowrap">${escHtml(m)}</th>`; });
        headHtml += '</tr>';
        document.getElementById('mvdTableHead').innerHTML = headHtml;

        let bodyHtml = '';
        Object.entries(detailMap).forEach(([act, modMap]) => {
            bodyHtml += `<tr><td class="px-2 py-1.5 border border-gray-200 text-xs font-medium text-gray-700 whitespace-nowrap">${escHtml(act)}</td>`;
            modules.forEach(m => {
                const val = modMap[m] ?? '';
                bodyHtml += `<td class="px-2 py-1.5 border border-gray-200 text-xs text-center bg-gray-50">${val !== '' ? val : '-'}</td>`;
            });
            bodyHtml += '</tr>';
        });
        document.getElementById('mvdTableBody').innerHTML = bodyHtml;

        // Footer
        let footHtml = '<tr class="bg-gray-50 font-bold"><td class="px-2 py-1.5 border border-gray-200 text-xs">Total</td>';
        modules.forEach(m => {
            const colTotal = Object.values(detailMap).reduce((s, row) => s + (parseFloat(row[m]) || 0), 0);
            footHtml += `<td class="px-2 py-1.5 border border-gray-200 text-xs text-center">${colTotal > 0 ? formatMd(colTotal) : '-'}</td>`;
        });
        footHtml += '</tr>';
        document.getElementById('mvdTableFoot').innerHTML = footHtml;
        document.getElementById('mvdTotal').textContent  = p.total_mandays;

        // Action buttons
        const btnEdit = document.getElementById('mvdBtnEditDraft');
        if (btnEdit) btnEdit.classList.toggle('hidden', p.status !== 'draft');

        const btnHd = document.getElementById('mvdBtnHdReview');
        if (btnHd) btnHd.classList.toggle('hidden', !['pending_approval', 'pending_helpdesk', 'sent_to_chat'].includes(p.status));

        // Cancel this specific version - a non-latest (superseded) version is always
        // already 'approved', so both cases need the same permission check here.
        const btnCancel = document.getElementById('mvdBtnCancel');
        if (btnCancel) {
            const cancelableStatuses = ['pending_approval', 'pending_helpdesk', 'sent_to_chat', 'approved'];
            const needsApprovedPerm  = p.status === 'approved';
            const canCancel = HD_CAN_CANCEL && cancelableStatuses.includes(p.status) && (!needsApprovedPerm || HD_CAN_CANCEL_APPROVED);
            btnCancel.classList.toggle('hidden', !canCancel);
        }

        document.getElementById('mvdContent').classList.remove('hidden');
    }

    function mvdShowCancelConfirm() {
        const wrap = document.getElementById('mvdCancelConfirmWrap');
        if (!wrap) return;
        document.getElementById('mvdCancelNotes').value = '';
        wrap.classList.remove('hidden');
        wrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    function mvdCancelAbort() {
        document.getElementById('mvdCancelConfirmWrap')?.classList.add('hidden');
    }

    async function mvdCancelConfirm() {
        if (!mandaysCurrentVersionId) return;
        const notes = document.getElementById('mvdCancelNotes')?.value.trim() || null;

        try {
            const res = await fetch(MANDAYS_API('hd-draft/cancel'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify({ mandays_id: mandaysCurrentVersionId, cancel_notes: notes }),
            });
            const data = await res.json();
            if (data.success) {
                showNotification('Proposal version canceled.', 'success');
                closeMandaysVersionDetail();
                await loadMandaysVersionList();
            } else {
                showNotification(data.message || 'Failed to cancel', 'error');
            }
        } catch (e) {
            showNotification('Error: ' + e.message, 'error');
        }
    }

    function mvdOpenEditDraft() {
        // Close detail, open PIC modal (loads current draft)
        closeMandaysVersionDetail();
        closeMandaysVersionList();
        document.getElementById('picMandaysModal').classList.remove('hidden');
        document.getElementById('picMandaysModal').classList.add('flex');
        picLoadDraft();
    }

    function mvdOpenHdReview() {
        closeMandaysVersionDetail();
        closeMandaysVersionList();
        openHdMandaysModal();
    }

    // ==================== PIC: CUSTOMER MANDAYS ====================
    async function openPicMandaysModal() {
        document.getElementById('picMandaysModal').classList.remove('hidden');
        document.getElementById('picMandaysModal').classList.add('flex');
        await picLoadDraft();
    }
    function closePicMandaysModal() {
        document.getElementById('picMandaysModal').classList.add('hidden');
        document.getElementById('picMandaysModal').classList.remove('flex');
    }

    async function picLoadDraft() {
        picDirty = false;
        document.getElementById('picMandaysLoading').classList.remove('hidden');
        document.getElementById('picMandaysTable').classList.add('hidden');
        document.getElementById('picAddRowWrap').classList.add('hidden');
        document.getElementById('picRejectionInfo').classList.add('hidden');

        try {
            // Load modules & draft in parallel
            const [modRes, draftRes] = await Promise.all([
                fetch(MANDAYS_API('modules'), { headers: getHeaders(), credentials: 'same-origin' }),
                fetch(MANDAYS_API('pic-draft'), { headers: getHeaders(), credentials: 'same-origin' }),
            ]);
            const modData   = await modRes.json();
            const draftData = await draftRes.json();

            picDraftData      = draftData.data;
            const status      = draftData.ticket_mandays_status || 'none';
            // Read-only when submitted/reviewed by helpdesk (PIC can't edit after submission unless canceled)
            picReadOnly = ['pending_approval', 'pending_helpdesk', 'sent_to_chat', 'approved', 'rejected', 'canceled'].includes(status);

            const picStatusLabels = {
                none: 'None', pic_draft: 'Draft',
                pending_approval: picDraftData?.current_step_name ? 'Waiting ' + picDraftData.current_step_name : 'Waiting Approval',
                pending_helpdesk: 'Approved internally, waiting for Helpdesk to send',
                sent_to_chat: 'Sent to Customer', approved: 'Approved', rejected: 'Rejected',
                canceled: 'Canceled by Helpdesk'
            };
            document.getElementById('picMandaysVersion').textContent      = picDraftData?.version ?? 'New';
            document.getElementById('picMandaysStatusLabel').textContent  = picStatusLabels[status] || status;
            // Show "New Version" when proposal is canceled, approved, or sent back (customer rejected)
            const canStartNew = picDraftData && (status === 'canceled' || status === 'approved' || status === 'rejected' || (status === 'pending_helpdesk' && picDraftData?.rejection_reason));
            document.getElementById('picBtnNewVersion').classList.toggle('hidden', !canStartNew);

            const picInfoEl = document.getElementById('picRejectionInfo');
            if (status === 'canceled') {
                picInfoEl.className = 'mb-4 p-3 rounded-lg text-sm bg-gray-100 border border-gray-300 text-gray-700';
                const cancelNotes = picDraftData?.cancel_notes;
                const canceledByName = picDraftData?.canceled_by_name;
                let cancelHtml = '<p class="font-semibold text-gray-800 mb-1">Proposal Canceled by Helpdesk</p>';
                if (cancelNotes) {
                    cancelHtml += '<p class="text-xs text-gray-600">' + cancelNotes.replace(/</g,'&lt;').replace(/>/g,'&gt;') + '</p>';
                } else {
                    cancelHtml += '<p class="text-xs text-gray-500 italic">No reason provided.</p>';
                }
                if (canceledByName) {
                    cancelHtml += '<p class="text-xs text-gray-500 mt-1">- ' + canceledByName.replace(/</g,'&lt;').replace(/>/g,'&gt;') + '</p>';
                }
                picInfoEl.innerHTML = cancelHtml;
                picInfoEl.classList.remove('hidden');
            } else if (status === 'rejected') {
                const rej = (picDraftData?.approvals || []).find(a => a.status === 'rejected');
                picInfoEl.className = 'mb-4 p-3 rounded-lg text-sm bg-red-50 border border-red-200 text-red-700';
                picInfoEl.innerHTML = '<p class="font-semibold mb-1">Rejected at ' + escHtml(rej?.step_name || 'approval') + '</p>'
                    + '<p class="text-xs">' + escHtml(rej?.notes || '') + '</p>'
                    + (rej?.acted_by_name ? '<p class="text-xs text-red-600 mt-1">' + escHtml(rej.acted_by_name) + '</p>' : '')
                    + '<p class="text-xs mt-2">Select New Version to revise the proposal and submit it again.</p>';
                picInfoEl.classList.remove('hidden');
            } else if (status === 'pending_approval') {
                picInfoEl.className = 'mb-4 p-3 rounded-lg text-sm bg-amber-50 border border-amber-200 text-amber-800';
                picInfoEl.innerHTML = '<p class="font-semibold mb-1">Waiting for approval</p>' + cmTrailHtml(picDraftData?.approvals);
                picInfoEl.classList.remove('hidden');
            } else if (picDraftData?.rejection_reason) {
                picInfoEl.className = 'mb-4 p-3 rounded-lg text-sm bg-red-50 border border-red-200 text-red-700';
                picInfoEl.innerHTML = '<p class="font-semibold mb-1">Customer Rejection</p><p class="text-xs">' + picDraftData.rejection_reason.replace(/</g,'&lt;').replace(/>/g,'&gt;') + '</p>';
                picInfoEl.classList.remove('hidden');
            } else {
                picInfoEl.classList.add('hidden');
            }

            // Populate description & notes fields
            const descInput  = document.getElementById('picMandaysDescription');
            const notesInput = document.getElementById('picMandaysNotes');
            if (descInput)  { descInput.value  = picDraftData?.description    || ''; descInput.readOnly  = picReadOnly; descInput.style.height='auto'; descInput.style.height=descInput.scrollHeight+'px'; }
            if (notesInput) { notesInput.value = picDraftData?.proposal_notes || ''; notesInput.readOnly = picReadOnly; }
            const descWrap = document.getElementById('picDescNotesWrap');
            if (descWrap) descWrap.querySelectorAll('input,textarea').forEach(el => {
                el.classList.toggle('bg-gray-50', picReadOnly);
                el.classList.toggle('cursor-not-allowed', picReadOnly);
            });

            // Build valueMap from existing details
            const valueMap = {};
            (picDraftData?.details || []).forEach(d => {
                const act = d.activity || 'General';
                if (!valueMap[act]) valueMap[act] = {};
                valueMap[act][d.module] = d.mandays;
            });
            // If no activities, start with empty table

            // Kolom hanya dari qualification member ticket
            // Jika belum diisi di master data, PIC tambah manual via "+ Column"
            picMandaysModules = (modData.data || []).map(m => m.name ?? m);

            picRenderMatrix(valueMap);
        } catch (e) {
            console.error(e);
            showNotification('Failed to load mandays data', 'error');
        } finally {
            document.getElementById('picMandaysLoading').classList.add('hidden');
        }
    }

    function picRenderMatrix(valueMap) {
        const modules = picMandaysModules;
        const activities = Object.keys(valueMap);

        // Header
        let headHtml = '<tr class="bg-gray-50">';
        headHtml += '<th class="px-2 py-2 text-left text-xs font-semibold text-gray-600 border border-gray-200">Activity</th>';
        modules.forEach(m => {
            // Nama modul masuk lewat atribut data-* yang di-escape (bukan string di dalam onclick),
            // supaya tanda kutip / apostrof di nama tidak merusak tombol hapus kolom.
            const removeBtn = !picReadOnly
                ? `<button data-mod="${escHtml(m)}" onclick="picRemoveModuleCol(this.dataset.mod)" class="ml-1 text-red-300 hover:text-red-600 font-bold leading-none" title="Remove column">&times;</button>`
                : '';
            headHtml += `<th class="px-2 py-2 text-center text-xs font-semibold text-gray-600 border border-gray-200 whitespace-nowrap">${escHtml(m)}${removeBtn}</th>`;
        });
        headHtml += '</tr>';
        document.getElementById('picMandaysHead').innerHTML = headHtml;

        // Body
        let bodyHtml = '';
        if (activities.length === 0 && !picReadOnly) {
            const colspan = modules.length + 1;
            bodyHtml = `<tr><td colspan="${colspan}" class="px-3 py-4 text-center text-xs text-gray-400 italic border border-gray-200">
                No activities yet. Type an activity name then click <strong>Add Row</strong> below.
            </td></tr>`;
        }
        activities.forEach(act => {
            // Activity dibaca kembali lewat dataset (nilai asli), jadi cukup di-escape untuk HTML.
            // Tombol hapus memakai data-act, bukan string di dalam onclick: nama dengan apostrof
            // (mis. "Customer's request") sebelumnya membuat onclick error dan baris tak bisa dihapus.
            const actEsc = escHtml(act);
            const removeRowBtn = !picReadOnly
                ? `<button data-act="${actEsc}" onclick="picRemoveActivityRow(this.dataset.act)" class="ml-1 text-red-300 hover:text-red-600 font-bold leading-none" title="Remove row">&times;</button>`
                : '';
            bodyHtml += `<tr data-activity="${actEsc}">`;
            bodyHtml += `<td class="px-2 py-1.5 border border-gray-200 text-xs font-medium text-gray-700 whitespace-nowrap">${actEsc}${removeRowBtn}</td>`;
            modules.forEach(m => {
                const val = valueMap[act]?.[m] || '';
                bodyHtml += `<td class="border border-gray-200 p-0">
                    <input type="number" min="0" step="0.5"
                        class="pic-cell w-full px-2 py-1.5 text-xs text-center focus:outline-none focus:bg-gray-100 ${picReadOnly ? 'bg-gray-50 cursor-not-allowed' : 'bg-white'}"
                        data-activity="${actEsc}" data-module="${escHtml(m)}" value="${val}"
                        ${picReadOnly ? 'readonly' : ''} oninput="picDirty=true; picUpdateTotal()">
                    </td>`;
            });
            bodyHtml += '</tr>';
        });
        document.getElementById('picMandaysBody').innerHTML = bodyHtml;

        // Footer total
        let footHtml = '<tr class="bg-gray-50 font-bold"><td class="px-2 py-1.5 border border-gray-200 text-xs">Total</td>';
        modules.forEach(m => {
            footHtml += `<td id="picColTotal_${m}" class="px-2 py-1.5 border border-gray-200 text-xs text-center">0</td>`;
        });
        footHtml += '</tr>';
        document.getElementById('picMandaysFoot').innerHTML = footHtml;

        document.getElementById('picMandaysTable').classList.remove('hidden');
        // Show editing controls only when PIC can still edit (draft state)
        document.getElementById('picAddRowWrap').classList.toggle('hidden', picReadOnly);
        document.getElementById('picBtnSaveDraft').classList.toggle('hidden', picReadOnly);
        document.getElementById('picBtnSubmit').classList.toggle('hidden', picReadOnly);
        // Delete only makes sense for an already-saved draft (not a brand-new unsaved version)
        document.getElementById('picBtnDeleteDraft').classList.toggle('hidden', picReadOnly || !picDraftData || picDraftData?.status !== 'draft');

        picUpdateTotal();
    }

    function picUpdateTotal() {
        let grand = 0;
        const colTotals = {};
        document.querySelectorAll('.pic-cell').forEach(inp => {
            const v = parseFloat(inp.value) || 0;
            const m = inp.dataset.module;
            colTotals[m] = (colTotals[m] || 0) + v;
            grand += v;
        });
        document.getElementById('picTotalDisplay').textContent = formatMd(grand);
        Object.entries(colTotals).forEach(([m, t]) => {
            const el = document.getElementById(`picColTotal_${m}`);
            if (el) el.textContent = formatMd(t);
        });
    }

    function picAddActivityRow() {
        const name = document.getElementById('picNewActivity').value.trim();
        if (!name) { showNotification('Enter an activity name', 'warning'); return; }
        document.getElementById('picNewActivity').value = '';
        const currentMap = picGetCurrentValueMap();
        if (currentMap[name]) { showNotification('Activity already exists', 'warning'); return; }
        currentMap[name] = {};
        picDirty = true;
        picRenderMatrix(currentMap);
    }

    function picRemoveActivityRow(act) {
        const currentMap = picGetCurrentValueMap();
        delete currentMap[act];
        picDirty = true;
        picRenderMatrix(currentMap);
    }

    function picAddModuleCol() {
        const input = document.getElementById('picNewModule');
        const name = input.value.trim();
        if (!name) { showNotification('Enter a module name', 'warning'); return; }
        if (picMandaysModules.includes(name)) { showNotification('Module already exists', 'warning'); return; }
        input.value = '';
        picMandaysModules.push(name);
        picDirty = true;
        picRenderMatrix(picGetCurrentValueMap());
    }

    function picRemoveModuleCol(mod) {
        picMandaysModules = picMandaysModules.filter(m => m !== mod);
        if (picMandaysModules.length === 0) { showNotification('At least one module is required', 'warning'); picMandaysModules.push(mod); return; }
        picDirty = true;
        picRenderMatrix(picGetCurrentValueMap());
    }

    function picGetCurrentValueMap() {
        const map = {};
        document.querySelectorAll('.pic-cell').forEach(inp => {
            const act = inp.dataset.activity;
            const m   = inp.dataset.module;
            if (!map[act]) map[act] = {};
            map[act][m] = parseFloat(inp.value) || 0;
        });
        return map;
    }

    function picGetPayload() {
        const details = [];
        document.querySelectorAll('.pic-cell').forEach(inp => {
            const v = parseFloat(inp.value) || 0;
            if (v > 0) {
                details.push({ activity: inp.dataset.activity, module: inp.dataset.module, mandays: v });
            }
        });
        return {
            details,
            description:    (document.getElementById('picMandaysDescription')?.value || '').trim() || null,
            proposal_notes: (document.getElementById('picMandaysNotes')?.value || '').trim() || null,
        };
    }

    async function picSaveDraft() {
        const payload = picGetPayload();
        const desc = (document.getElementById('picMandaysDescription')?.value || '').trim();
        if (!desc) {
            showNotification('Proposal Title wajib diisi.', 'warning');
            document.getElementById('picMandaysDescription')?.focus();
            return;
        }
        if (payload.details.length === 0) {
            showNotification('Enter at least one mandays value before saving.', 'warning');
            return;
        }
        const btn = document.getElementById('picBtnSaveDraft');
        btn.disabled = true; btn.textContent = 'Saving...';
        try {
            const res = await fetch(MANDAYS_API('pic-draft'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const data = await picReadJson(res);
            if (data.success) {
                showNotification('Draft saved!', 'success');
                picDirty = false;
                picMandaysUpdateSidebarBadge(data.ticket_mandays_status);
                picDraftData = data.data;
                document.getElementById('picMandaysVersion').textContent     = picDraftData?.version ?? '-';
                document.getElementById('picMandaysStatusLabel').textContent = 'Draft';
                // Draft baru saja tersimpan: tombol Delete Draft harus muncul sekarang, bukan baru
                // setelah modal dibuka ulang (sebelumnya hanya dievaluasi saat tabel digambar).
                document.getElementById('picBtnDeleteDraft').classList.toggle('hidden', picReadOnly || picDraftData?.status !== 'draft');
            } else {
                showNotification(data.message || 'Failed to save', 'error');
            }
        } catch(e) { showNotification('Error: ' + e.message, 'error'); }
        finally { btn.disabled = false; btn.textContent = 'Save Draft'; }
    }

    function picStartNewVersion() {
        if (picDirty) { showNotification('Please save the draft before starting a new version', 'warning'); return; }
        // Snapshot data from cancelled/approved version to pre-fill
        const prevData = picDraftData;
        const valueMap = {};
        if (prevData?.details?.length) {
            prevData.details.forEach(d => {
                const act = d.activity || 'General';
                if (!valueMap[act]) valueMap[act] = {};
                valueMap[act][d.module] = d.mandays;
            });
        }
        picDraftData = null;
        picReadOnly  = false;
        picDirty     = false;
        document.getElementById('picMandaysVersion').textContent     = 'New';
        document.getElementById('picMandaysStatusLabel').textContent = 'Draft';
        const descInput  = document.getElementById('picMandaysDescription');
        const notesInput = document.getElementById('picMandaysNotes');
        // Pre-fill from previous version instead of clearing
        if (descInput)  { descInput.value  = prevData?.description    || '';  descInput.removeAttribute('readonly');  descInput.classList.remove('bg-gray-50','cursor-not-allowed'); }
        if (notesInput) { notesInput.value = prevData?.proposal_notes || ''; notesInput.removeAttribute('readonly'); notesInput.classList.remove('bg-gray-50','cursor-not-allowed'); }
        document.getElementById('picRejectionInfo').classList.add('hidden');
        document.getElementById('picBtnNewVersion').classList.add('hidden');
        picRenderMatrix(valueMap);
    }

    async function picSubmitDraft() {
        if (picDirty) { showNotification('Please save draft before submitting', 'warning'); return; }
        if (!picDraftData) { showNotification('Save draft first', 'warning'); return; }
        const btn = document.getElementById('picBtnSubmit');
        btn.disabled = true; btn.textContent = 'Submitting...';
        try {
            const res = await fetch(MANDAYS_API('pic-draft/submit'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
            });
            const data = await res.json();
            if (data.success) {
                showNotification(data.message || 'Proposal submitted for approval.', 'success');
                picMandaysUpdateSidebarBadge(data.ticket_mandays_status);
                closePicMandaysModal();
            } else {
                showNotification(data.message || 'Failed', 'error');
            }
        } catch(e) { showNotification('Error: ' + e.message, 'error'); }
        finally { btn.disabled = false; btn.textContent = 'Submit for Approval'; }
    }

    // Baca respons API modal Propose Mandays. Bila server mengirim sesuatu yang bukan JSON
    // (halaman error, output PHP liar, respons proxy), tampilkan status HTTP dan cuplikan body
    // alih-alih pesan JSON.parse yang tidak menjelaskan apa-apa; body penuh ada di console.
    async function picReadJson(res) {
        const text = await res.text();
        try {
            return JSON.parse(text);
        } catch (e) {
            console.error('Respons bukan JSON', { status: res.status, url: res.url, body: text });
            const snippet = text.replace(/\s+/g, ' ').trim().slice(0, 140);
            throw new Error(`Server mengirim respons yang tidak terbaca (HTTP ${res.status}): ${snippet || '(kosong)'}`);
        }
    }

    async function picDeleteDraft() {
        if (!picDraftData || picDraftData.status !== 'draft') return;
        if (!await showConfirm('Delete this draft? This cannot be undone.', 'Delete Draft', 'danger')) return;
        const btn = document.getElementById('picBtnDeleteDraft');
        btn.disabled = true; btn.textContent = 'Deleting...';
        try {
            // POST (bukan DELETE): WAF production memblokir method DELETE.
            const res = await fetch(MANDAYS_API('pic-draft/delete'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
            });
            const data = await picReadJson(res);
            if (data.success) {
                showNotification('Draft deleted.', 'success');
                picMandaysUpdateSidebarBadge(data.ticket_mandays_status);
                closePicMandaysModal();
            } else {
                showNotification(data.message || 'Failed to delete', 'error');
            }
        } catch(e) { showNotification('Error: ' + e.message, 'error'); }
        finally { btn.disabled = false; btn.textContent = 'Delete Draft'; }
    }

    function picMandaysUpdateSidebarBadge(status) {
        const badges = {
            'none':             ['bg-gray-100 text-gray-500',   'None'],
            'pic_draft':        ['bg-yellow-100 text-yellow-700','Draft'],
            'pending_approval': ['bg-amber-100 text-amber-700', 'Waiting Approval'],
            'pending_helpdesk': ['bg-blue-100 text-blue-700',   'Ready to Send'],
            'sent_to_chat':     ['bg-purple-100 text-purple-700','Sent to Chat'],
            'approved':         ['bg-green-100 text-green-700', 'Approved'],
            'rejected':         ['bg-red-100 text-red-700',     'Rejected'],
            'canceled':         ['bg-red-100 text-red-700',     'Canceled'],
        };
        const el = document.getElementById('mandaysBadge');
        if (el && badges[status]) {
            el.className = `inline-block px-2 py-0.5 rounded text-[10px] font-semibold ${badges[status][0]}`;
            el.textContent = badges[status][1];
        }
    }


    // ==================== PIC: RESOLUTION DAYS ====================
    async function openResolutionDaysModal() {
        document.getElementById('picResolutionModal').classList.remove('hidden');
        document.getElementById('picResolutionModal').classList.add('flex');
        await resolutionPicLoad();
    }
    function closePicResolutionModal() {
        document.getElementById('picResolutionModal').classList.add('hidden');
        document.getElementById('picResolutionModal').classList.remove('flex');
    }

    async function resolutionPicLoad() {
        document.getElementById('resolutionLoading').classList.remove('hidden');
        document.getElementById('resolutionTable').classList.add('hidden');
        document.getElementById('resolutionRejectionInfo').classList.add('hidden');

        try {
            const res    = await fetch(MANDAYS_API('resolution'), { headers: getHeaders(), credentials: 'same-origin' });
            const data   = await res.json();
            if (!data.success) {
                showNotification(data.message || 'Failed to load resolution days', 'error');
                return;
            }
            resolutionPicData    = data.data;
            resolutionPicPeople  = data.people || [];
            const status       = data.resolution_days_status || 'none';
            const customerMandaysStatus = data.customer_mandays_status || 'none';

            resolutionPicReadOnly = false; // consultant can always edit

            // On Change Request tickets only: submitting to Head requires the Customer
            // Mandays proposal to already be approved by Helpdesk - drafting/saving
            // Resolution Days itself stays unrestricted. Other ticket types keep the
            // original unrestricted submit flow.
            const isChangeRequestTicket = document.getElementById('detailType')?.value === 'Change Request';
            const submitBtn = document.getElementById('resolutionBtnSubmit');
            const gateNote  = document.getElementById('resolutionSubmitGateNote');
            const canSubmit = !isChangeRequestTicket || customerMandaysStatus === 'approved';
            submitBtn.disabled = !canSubmit;
            gateNote.classList.toggle('hidden', canSubmit);

            document.getElementById('resolutionNotes').value = resolutionPicData?.notes || '';
            document.getElementById('resolutionNotes').readOnly = false;
            document.getElementById('resolutionNotes').classList.remove('bg-gray-50');

            // Show info banner based on status
            const infoEl = document.getElementById('resolutionRejectionInfo');
            if (status === 'approved') {
                infoEl.className = 'mb-4 p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-700';
                infoEl.innerHTML = '<p class="font-semibold mb-1">Proposal Approved by Delivery Support Head</p>'
                    + (resolutionPicData?.approved_by_head ? '<p>Approved by: ' + resolutionPicData.approved_by_head + '</p>' : '')
                    + '<p class="mt-1 text-green-600">You can still update the resolution days and re-submit to Delivery Support Head.</p>';
                infoEl.classList.remove('hidden');
            } else if (status === 'pending_head') {
                infoEl.className = 'mb-4 p-3 bg-blue-50 border border-blue-200 rounded-lg text-sm text-blue-600';
                infoEl.innerHTML = '<p class="font-semibold">Submitted - awaiting Delivery Support Head review. You can still update and re-submit.</p>';
                infoEl.classList.remove('hidden');
            } else if (status === 'rejected' && resolutionPicData?.rejection_reason) {
                infoEl.className = 'mb-4 p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700';
                infoEl.innerHTML = '<p class="font-semibold mb-1">Revision Required by Delivery Support Head</p>'
                    + '<p>' + resolutionPicData.rejection_reason + '</p>';
                infoEl.classList.remove('hidden');
            }

            // Build valueMap from existing details only - start from 0 if none
            const valueMap = {};
            (resolutionPicData?.details || []).forEach(d => {
                valueMap[d.employee_id] = {
                    mandays:             (valueMap[d.employee_id]?.mandays || 0) + d.mandays,
                    approved_mandays:    (valueMap[d.employee_id]?.approved_mandays || 0) + (d.approved_mandays || 0),
                    additional_mandays:  (valueMap[d.employee_id]?.additional_mandays || 0) + (d.additional_mandays || 0),
                    approved_additional: (valueMap[d.employee_id]?.approved_additional || 0) + (d.approved_additional || 0),
                    notes:               d.notes || valueMap[d.employee_id]?.notes || '',
                };
            });

            resolutionPicRenderRows(valueMap, status);
        } catch(e) {
            console.error(e);
            showNotification('Failed to load resolution days', 'error');
        } finally {
            document.getElementById('resolutionLoading').classList.add('hidden');
        }
    }

    function resolutionPicRenderRows(valueMap, status) {
        let html = '';
        resolutionPicPeople.forEach(person => {
            const existing = valueMap[person.employee_id] || {};
            const md  = existing.mandays || 0;
            const add = existing.additional_mandays || 0;
            const apprDays = existing.approved_mandays || 0;
            const appAdd = existing.approved_additional || 0;
            // Inputs always show what was proposed (md/add), unchanged - so the consultant
            // can see exactly what they asked for. But while the proposal is still approved
            // as-is (not yet re-edited), the Total shown reflects what Head actually approved
            // (approved_mandays + approved_additional), not the raw proposed amount - so the
            // consultant can see what was NOT approved. Once they start typing a revision,
            // resolutionUpdateRowTotal() takes over and previews the new draft instead.
            const totalMd = status === 'approved' ? (apprDays + appAdd) : (md + appAdd);
            const mdVal  = md  > 0 ? md  : '';
            const addVal = add > 0 ? add : '';
            const apprDaysDisplay = apprDays > 0 ? formatMd(apprDays) : '-';
            const apprAddDisplay = appAdd > 0 ? formatMd(appAdd) : '-';
            html += `<tr>
                <td class="px-3 py-2 border border-gray-200 font-medium text-gray-700">${person.name}</td>
                <td class="border border-gray-200 p-0">
                    <input type="number" min="0" step="0.5"
                        class="internal-md-cell w-full px-2 py-1.5 text-xs text-center focus:outline-none focus:bg-gray-100 bg-white"
                        data-employee="${person.employee_id}" value="${mdVal}"
                        oninput="resolutionUpdateRowTotal(this)">
                </td>
                <td class="border border-gray-200 p-0">
                    <input type="number" min="0" step="0.5"
                        class="internal-add-cell w-full px-2 py-1.5 text-xs text-center focus:outline-none focus:bg-gray-100 bg-white"
                        data-employee="${person.employee_id}" value="${addVal}"
                        oninput="resolutionUpdateRowTotal(this)">
                </td>
                <td class="border border-gray-200 p-0">
                    <input type="text"
                        class="internal-note-cell w-full px-2 py-1.5 text-xs focus:outline-none focus:bg-gray-100 bg-white"
                        data-employee="${person.employee_id}" value="${existing.notes || ''}"
                        placeholder="notes..."
                        oninput="internalClearNoteHighlight(this)">
                </td>
                <td class="px-2 py-1.5 border border-gray-200 text-xs text-center bg-gray-50 text-gray-500" data-emp-apprdays="${person.employee_id}">${apprDaysDisplay}</td>
                <td class="px-2 py-1.5 border border-gray-200 text-xs text-center bg-gray-50 text-gray-500" data-emp-appr="${person.employee_id}">${apprAddDisplay}</td>
                <td class="px-2 py-1.5 border border-gray-200 text-xs text-center font-semibold bg-gray-50" data-emp-total="${person.employee_id}">${totalMd > 0 ? formatMd(totalMd) : '-'}</td>
            </tr>`;
        });
        document.getElementById('resolutionBody').innerHTML = html;
        document.getElementById('resolutionTable').classList.remove('hidden');
        internalUpdateTotal();
    }

    function resolutionUpdateRowTotal(inp) {
        const row = inp.closest('tr');
        const mdVal  = parseFloat(row.querySelector('.internal-md-cell')?.value)  || 0;
        const addVal = parseFloat(row.querySelector('.internal-add-cell')?.value) || 0;
        // For PIC view, approved_additional comes from existing data (not editable here)
        const empId = inp.dataset.employee;
        const existingApproved = (resolutionPicData?.details || []).find(d => d.employee_id == empId)?.approved_additional || 0;
        const totalMd = mdVal + existingApproved;
        const totalCell = row.querySelector(`[data-emp-total="${empId}"]`);
        if (totalCell) totalCell.textContent = totalMd > 0 ? formatMd(totalMd) : '-';
        internalUpdateTotal();
    }

    function internalUpdateTotal() {
        let total = 0;
        document.querySelectorAll('[data-emp-total]').forEach(cell => {
            const v = parseFloat(cell.textContent) || 0;
            total += v;
        });
        document.getElementById('resolutionTotalDisplay').textContent = formatMd(total);
        const footer = document.getElementById('resolutionFooterTotal');
        if (footer) footer.textContent = formatMd(total);

        let days = 0, add = 0, apprDays = 0, apprAdd = 0;
        document.querySelectorAll('.internal-md-cell').forEach(inp => { days += parseFloat(inp.value) || 0; });
        document.querySelectorAll('.internal-add-cell').forEach(inp => { add += parseFloat(inp.value) || 0; });
        document.querySelectorAll('[data-emp-apprdays]').forEach(cell => { apprDays += parseFloat(cell.textContent) || 0; });
        document.querySelectorAll('[data-emp-appr]').forEach(cell => { apprAdd += parseFloat(cell.textContent) || 0; });
        document.getElementById('resFooterDays').textContent        = formatMd(days);
        document.getElementById('resFooterAdd').textContent         = formatMd(add);
        document.getElementById('resFooterApprovedDays').textContent = formatMd(apprDays);
        document.getElementById('resFooterApprAdd').textContent     = formatMd(apprAdd);
    }

    function resolutionPicGetPayload() {
        const details = [];
        document.querySelectorAll('.internal-md-cell').forEach(inp => {
            const row   = inp.closest('tr');
            const empId = parseInt(inp.dataset.employee);
            const md    = parseFloat(inp.value) || 0;
            const add   = parseFloat(row.querySelector('.internal-add-cell')?.value) || 0;
            const notes = row.querySelector('.internal-note-cell')?.value || '';
            if (md > 0 || add > 0) {
                details.push({ employee_id: empId, mandays: md, additional_mandays: add, notes });
            }
        });
        return { details, notes: document.getElementById('resolutionNotes').value };
    }

    // Hapus highlight merah pada notes cell saat user mulai mengetik
    function internalClearNoteHighlight(el) {
        if (el.value.trim()) {
            el.classList.remove('ring-2', 'ring-red-400', 'bg-red-50');
        }
    }

    // Validasi: jika Additional MD diisi maka Notes wajib diisi
    // Mengembalikan array nama employee yang melanggar aturan (kosong = valid)
    function resolutionPicValidate() {
        const errors = [];
        document.querySelectorAll('.internal-add-cell').forEach(inp => {
            const row    = inp.closest('tr');
            const add    = parseFloat(inp.value) || 0;
            const noteEl = row.querySelector('.internal-note-cell');
            const notes  = noteEl?.value?.trim() || '';

            if (add > 0 && !notes) {
                const name = row.querySelector('td:first-child')?.textContent?.trim() || 'Employee';
                errors.push(name);
                // Tandai field notes dengan warna merah
                noteEl?.classList.add('ring-2', 'ring-red-400', 'bg-red-50');
                noteEl?.scrollIntoView({ behavior: 'smooth', block: 'center' });
            } else {
                noteEl?.classList.remove('ring-2', 'ring-red-400', 'bg-red-50');
            }
        });
        return errors;
    }

    async function resolutionPicSaveDraft() {
        const validationErrors = resolutionPicValidate();
        if (validationErrors.length) {
            showNotification(
                'Notes are required if Additional Days is filled: ' + validationErrors.join(', '),
                'error', 6000
            );
            return;
        }
        const btn = document.getElementById('resolutionBtnSave');
        btn.disabled = true; btn.textContent = 'Saving...';
        try {
            const res = await fetch(MANDAYS_API('resolution'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify(resolutionPicGetPayload()),
            });
            const data = await res.json();
            if (data.success) {
                if (data.data_changed === false) {
                    showNotification('No changes detected - approval status unchanged.', 'info');
                } else {
                    showNotification('Draft saved. Submit to Head Support for approval.', 'success');
                }
                resolutionUpdateSidebarBadge(data.resolution_days_status);
                resolutionPicData = data.data;
            } else {
                showNotification(data.message || 'Failed', 'error');
            }
        } catch(e) { showNotification('Error: ' + e.message, 'error'); }
        finally { btn.disabled = false; btn.textContent = 'Save'; }
    }

    async function resolutionPicSubmit() {
        // Validasi sebelum submit
        const validationErrors = resolutionPicValidate();
        if (validationErrors.length) {
            showNotification(
                    'Notes are required if Additional Days is filled: ' + validationErrors.join(', '),
                    'error', 6000
            );
            return;
        }
        // Save first then submit
        const btn = document.getElementById('resolutionBtnSubmit');
        btn.disabled = true; btn.textContent = 'Submitting...';
        try {
            // Save
            const saveRes = await fetch(MANDAYS_API('resolution'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify(resolutionPicGetPayload()),
            });
            const saveData = await saveRes.json();
            if (!saveData.success) { showNotification(saveData.message || 'Save failed', 'error'); return; }

            // Submit
            const subRes = await fetch(MANDAYS_API('resolution/submit'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
            });
            const subData = await subRes.json();
            if (subData.success) {
                showNotification('Submitted to Delivery Support Head!', 'success');
                resolutionUpdateSidebarBadge(subData.resolution_days_status);
                closePicResolutionModal();
            } else {
                showNotification(subData.message || 'Submit failed', 'error');
            }
        } catch(e) { showNotification('Error: ' + e.message, 'error'); }
        finally { btn.disabled = false; btn.textContent = 'Submit to Head'; }
    }

    function resolutionUpdateSidebarBadge(status) {
        const badges = {
            'none':        ['bg-gray-100 text-gray-500',   'None'],
            'draft':       ['bg-yellow-100 text-yellow-700','Draft'],
            'pending_head':['bg-blue-100 text-blue-700',   'Pending Head'],
            'approved':    ['bg-green-100 text-green-700', 'Approved'],
            'rejected':    ['bg-red-100 text-red-700',     'Rejected'],
        };
        const el = document.getElementById('resolutionBadge');
        if (el && badges[status]) {
            el.className = `inline-block px-2 py-0.5 rounded text-[10px] font-semibold ${badges[status][0]}`;
            el.textContent = badges[status][1];
        }
    }


    // ==================== HELPDESK: CUSTOMER MANDAYS REVIEW ====================
    const HD_CAN_EDIT_ACTIVITY   = {{ ($hdCanEditActivity   ?? false) ? 'true' : 'false' }};
    const HD_CAN_EDIT_DESC       = {{ ($hdCanEditDesc       ?? false) ? 'true' : 'false' }};
    const HD_CAN_EDIT_NOTES      = {{ ($hdCanEditNotes      ?? false) ? 'true' : 'false' }};
    const HD_CAN_SAVE_DRAFT      = {{ ($hdCanSaveDraft      ?? false) ? 'true' : 'false' }};
    const HD_CAN_SEND_TO_CUSTOMER= {{ ($hdCanSendToCustomer ?? false) ? 'true' : 'false' }};
    const HD_CAN_CANCEL          = {{ ($hdCanCancel         ?? false) ? 'true' : 'false' }};
    const HD_CAN_CANCEL_APPROVED = {{ ($hdCanCancelApproved ?? false) ? 'true' : 'false' }};

    async function openHdMandaysModal() {
        const modal = document.getElementById('hdMandaysModal');
        if (!modal) { console.warn('[hdMandays] modal element not found'); return; }
        modal.classList.remove('hidden'); modal.classList.add('flex');
        document.getElementById('hdMandaysLoading').classList.remove('hidden');
        document.getElementById('hdMandaysContent').classList.add('hidden');
        document.getElementById('hdMandaysBanner').classList.add('hidden');
        document.getElementById('hdCancelConfirmWrap')?.classList.add('hidden');

        try {
            const [modRes, draftRes] = await Promise.all([
                fetch(MANDAYS_API('modules'), { headers: getHeaders(), credentials: 'same-origin' }),
                fetch(MANDAYS_API('hd-draft'), { headers: getHeaders(), credentials: 'same-origin' }),
            ]);
            if (!modRes.ok || !draftRes.ok) {
                throw new Error(`API error: modules=${modRes.status} hd-draft=${draftRes.status}`);
            }
            const modData   = await modRes.json();
            const draftData = await draftRes.json();
            const modules   = (modData.data || []).map(m => m.name ?? m);
            const proposal  = draftData.data;
            const status    = draftData.ticket_mandays_status || 'none';

            // Human-readable status label
            const statusLabels = {
                none: 'None', pic_draft: 'PIC Draft', pending_approval: 'Waiting Internal Approval',
                pending_helpdesk: 'Ready to Send', sent_to_chat: 'Awaiting Customer Response',
                approved: 'Approved', rejected: 'Rejected', canceled: 'Canceled'
            };
            document.getElementById('hdMandaysStatusLabel').textContent = statusLabels[status] || status;

            if (!proposal) {
                document.getElementById('hdMandaysContent').innerHTML = '<p class="text-sm text-gray-400 text-center py-4">No proposal found.</p>';
                document.getElementById('hdMandaysContent').classList.remove('hidden');
                return; // finally will still run
            }

            // ---- State-specific banner & UI ----
            const banner = document.getElementById('hdMandaysBanner');
            const rejWrap = document.getElementById('hdRejectionReasonWrap');

            banner.className = 'hidden mb-4 rounded-lg px-4 py-3 text-sm font-medium items-start gap-3';
            rejWrap.classList.add('hidden');

            const isCustomerRejected = status === 'pending_helpdesk' && !!proposal.rejection_reason;
            const isPicSubmitted     = status === 'pending_helpdesk' && !proposal.rejection_reason;
            const isSentToChat       = status === 'sent_to_chat';
            const isApproved         = status === 'approved';
            const isCanceled         = status === 'canceled';
            // Approval bertingkat: hanya approver level aktif (dicek server) yang boleh bertindak.
            const isInApproval       = status === 'pending_approval';
            const canActLevel        = isInApproval && !!draftData.can_act;
            // Level 2 saat gilirannya: Approve = final, plus Send to Customer (seperti Helpdesk dulu).
            const isLastLevelTurn    = canActLevel && !!draftData.is_last_level;
            hdLastLevelTurn          = isLastLevelTurn;
            const canFinalize        = !!draftData.can_finalize;
            if (isInApproval && proposal.current_step_name) {
                document.getElementById('hdMandaysStatusLabel').textContent = 'Waiting ' + proposal.current_step_name;
            }

            if (isCanceled) {
                let cancelHtml = `<span class="text-gray-600 text-base mt-0.5">&#10005;</span>
                    <div><p class="font-semibold text-gray-800">Proposal Canceled by Helpdesk</p>`;
                if (proposal.cancel_notes) {
                    cancelHtml += `<p class="text-xs font-normal text-gray-600 mt-0.5">${proposal.cancel_notes.replace(/</g,'&lt;').replace(/>/g,'&gt;')}</p>`;
                }
                if (proposal.canceled_by_name) {
                    cancelHtml += `<p class="text-xs font-normal text-gray-500 mt-0.5">- ${proposal.canceled_by_name.replace(/</g,'&lt;').replace(/>/g,'&gt;')}</p>`;
                }
                cancelHtml += '</div>';
                banner.innerHTML = cancelHtml;
                banner.classList.remove('hidden');
                banner.classList.add('flex', 'bg-gray-100', 'border', 'border-gray-300', 'text-gray-700');
            } else if (isApproved) {
                const ts = proposal.customer_response_at
                    ? new Date(proposal.customer_response_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit', hour12: false }) + ' WIB'
                    : '';
                banner.innerHTML = `<span class="text-green-700 text-base mt-0.5">&#10003;</span>
                    <div><p class="font-semibold text-green-800">Approved by Customer</p>
                    ${ts ? `<p class="text-xs font-normal text-green-700 mt-0.5">${ts}</p>` : ''}</div>`;
                banner.classList.remove('hidden');
                banner.classList.add('flex', 'bg-green-50', 'border', 'border-green-200', 'text-green-800');
            } else if (isCustomerRejected) {
                const ts = proposal.customer_response_at
                    ? new Date(proposal.customer_response_at).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit', hour12: false }) + ' WIB'
                    : '';
                banner.innerHTML = `<span class="text-red-700 text-base mt-0.5">&#10005;</span>
                    <div><p class="font-semibold text-red-800">Rejected by Customer</p>
                    ${ts ? `<p class="text-xs font-normal text-red-700 mt-0.5">${ts}</p>` : ''}</div>`;
                banner.classList.remove('hidden');
                banner.classList.add('flex', 'bg-red-50', 'border', 'border-red-200', 'text-red-800');
                document.getElementById('hdRejectionReasonText').textContent = proposal.rejection_reason;
                rejWrap.classList.remove('hidden');
            }

            // Build table
            const valueMap = {};
            const activities = [];
            (proposal.details || []).forEach(d => {
                const act = d.activity || 'General';
                if (!activities.includes(act)) activities.push(act);
                if (!valueMap[act]) valueMap[act] = {};
                valueMap[act][d.module] = d.mandays;
            });
            const mods = modules.length > 0 ? modules : [...new Set((proposal.details||[]).map(d=>d.module))];

            let headHtml = '<tr class="bg-gray-50"><th class="px-2 py-2 text-left text-xs font-semibold border border-gray-200">Activity</th>';
            mods.forEach(m => headHtml += `<th class="px-2 py-2 text-center text-xs font-semibold border border-gray-200">${m}</th>`);
            headHtml += '</tr>';
            document.getElementById('hdMandaysHead').innerHTML = headHtml;

            // Table is editable only when Helpdesk can still make changes
            // Approver level aktif juga boleh mengubah angka MD sebelum approve.
            const isEditable = isPicSubmitted || isCustomerRejected || canActLevel;

            // Approval Trail + catatan keputusan
            const trailHtml = cmTrailHtml(proposal.approvals);
            document.getElementById('hdApprovalTrail').innerHTML = trailHtml;
            document.getElementById('hdApprovalTrailWrap').classList.toggle('hidden', !trailHtml);
            hdSendAbort();
            hdRejectAbort();

            // Populate description/notes edit fields if editable & permitted
            // (saat approval internal hanya angka MD yang boleh diubah)
            const metaWrap = document.getElementById('hdMetaFieldsWrap');
            if (metaWrap) {
                if (isEditable && !isInApproval) {
                    metaWrap.classList.remove('hidden');
                    const descEl = document.getElementById('hdDescriptionInput');
                    if (descEl) { descEl.value = proposal.description || ''; descEl.style.height='auto'; descEl.style.height=descEl.scrollHeight+'px'; }
                    const notesEl = document.getElementById('hdProposalNotesInput');
                    if (notesEl) notesEl.value = proposal.proposal_notes || '';
                } else {
                    metaWrap.classList.add('hidden');
                }
            }

            const escAttr = s => String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
            let bodyHtml = '';
            activities.forEach(act => {
                const actCell = (isEditable && HD_CAN_EDIT_ACTIVITY)
                    ? `<input type="text" class="hd-activity-input w-full px-2 py-1.5 text-xs border-0 focus:outline-none focus:bg-gray-50 bg-white font-medium" value="${escAttr(act)}" placeholder="Activity...">`
                    : `<span class="px-2 py-1.5 block text-xs font-medium">${escAttr(act)}</span>`;
                bodyHtml += `<tr><td class="border border-gray-200 p-0">${actCell}</td>`;
                mods.forEach(m => {
                    const val = valueMap[act]?.[m] || '';
                    bodyHtml += `<td class="border border-gray-200 p-0">
                        <input type="number" min="0" step="0.5" class="hd-cell w-full px-2 py-1.5 text-xs text-center focus:outline-none ${isEditable?'focus:bg-gray-100 bg-white':'bg-gray-50 cursor-not-allowed'}"
                        data-activity="${escAttr(act)}" data-module="${escAttr(m)}" value="${val}" ${isEditable?'':'readonly'} oninput="hdUpdateTotal()">
                    </td>`;
                });
                bodyHtml += '</tr>';
            });
            document.getElementById('hdMandaysBody').innerHTML = bodyHtml;

            let footHtml = '<tr class="bg-gray-50 font-bold"><td class="px-2 py-1.5 border border-gray-200 text-xs text-right">Total</td>';
            mods.forEach(m => footHtml += `<td id="hdColTotal_${m}" class="px-2 py-1.5 border border-gray-200 text-xs text-center">0</td>`);
            footHtml += '</tr>';
            document.getElementById('hdMandaysFoot').innerHTML = footHtml;

            // Show/hide buttons per state
            ['hdBtnSaveDraft','hdBtnSendToChat','hdBtnReviseResend','hdBtnLevelApprove','hdBtnLevelReject','hdBtnFinalApprove','hdBtnCancel','hdBtnNewProposal'].forEach(id => {
                document.getElementById(id)?.classList.add('hidden');
            });
            if (isInApproval) {
                const step = proposal.current_step_name || 'approval';
                if (canActLevel) {
                    document.getElementById('hdBtnLevelApprove').classList.remove('hidden');
                    document.getElementById('hdBtnLevelReject').classList.remove('hidden');
                    if (isLastLevelTurn) document.getElementById('hdBtnSendToChat')?.classList.remove('hidden');
                    const hint = isLastLevelTurn
                        ? 'You can adjust the mandays, then send it to the customer with documents from Deliverables, or approve it directly without waiting for the customer. Reject asks for the reason.'
                        : 'You can adjust the mandays, then approve. Reject asks for the reason.';
                    banner.innerHTML = `<i class="fas fa-user-check text-amber-600 text-sm mt-0.5 flex-shrink-0"></i>
                        <div><p class="font-semibold text-amber-800">Waiting ${escHtml(step)}: your decision</p>
                        <p class="text-xs font-normal text-amber-700 mt-0.5">${hint}</p></div>`;
                } else {
                    banner.innerHTML = `<i class="fas fa-hourglass-half text-amber-600 text-sm mt-0.5 flex-shrink-0"></i>
                        <div><p class="font-semibold text-amber-800">Waiting ${escHtml(step)}</p>
                        <p class="text-xs font-normal text-amber-700 mt-0.5">${escHtml(draftData.can_act_reason || 'Another approver must decide this level.')}</p></div>`;
                }
                banner.classList.remove('hidden');
                banner.classList.add('flex', 'bg-amber-50', 'border', 'border-amber-200', 'text-amber-800');
                if (HD_CAN_CANCEL) document.getElementById('hdBtnCancel')?.classList.remove('hidden');
            } else if (isPicSubmitted) {
                if (HD_CAN_SAVE_DRAFT)       document.getElementById('hdBtnSaveDraft')?.classList.remove('hidden');
                if (HD_CAN_SEND_TO_CUSTOMER) document.getElementById('hdBtnSendToChat')?.classList.remove('hidden');
                // Penyetuju Level 2 boleh Approve langsung / Cancel (seperti Helpdesk sebelum approval bertingkat).
                if (canFinalize)             document.getElementById('hdBtnFinalApprove')?.classList.remove('hidden');
                if (HD_CAN_CANCEL || canFinalize) document.getElementById('hdBtnCancel')?.classList.remove('hidden');
                banner.innerHTML = `<i class="fas fa-info-circle text-blue-500 text-sm mt-0.5 flex-shrink-0"></i>
                    <div><p class="font-semibold text-blue-800">Ready to Send</p>
                    <p class="text-xs font-normal text-blue-700 mt-0.5">This proposal passed both approval levels. Check it, then send it to the customer. It becomes Approved when the customer approves it, or when the Level 2 approver approves it directly.</p></div>`;
                banner.classList.remove('hidden');
                banner.classList.add('flex', 'bg-blue-50', 'border', 'border-blue-200', 'text-blue-800');
            } else if (isCustomerRejected) {
                if (HD_CAN_SAVE_DRAFT)       document.getElementById('hdBtnSaveDraft')?.classList.remove('hidden');
                if (HD_CAN_SEND_TO_CUSTOMER) document.getElementById('hdBtnReviseResend')?.classList.remove('hidden');
                if (HD_CAN_CANCEL || canFinalize) document.getElementById('hdBtnCancel')?.classList.remove('hidden');
            } else if (isSentToChat) {
                if (canFinalize)                  document.getElementById('hdBtnFinalApprove')?.classList.remove('hidden');
                if (HD_CAN_CANCEL || canFinalize) document.getElementById('hdBtnCancel')?.classList.remove('hidden');
            } else if (isCanceled) {
                document.getElementById('hdBtnNewProposal')?.classList.remove('hidden');
            }
            // approved: no buttons

            // Panel untuk customer (dokumen + pesan) tampil langsung saat bisa kirim;
            // selain itu tampilkan dokumen yang sudah terkirim pada versi ini.
            hdPrevDocs = proposal.documents || [];
            const canSendNow = ['hdBtnSendToChat', 'hdBtnReviseResend'].some(id => !document.getElementById(id)?.classList.contains('hidden'));
            hdRenderSentDocs(canSendNow ? [] : hdPrevDocs);
            if (canSendNow) hdOpenSendPanel();

            document.getElementById('hdMandaysContent').classList.remove('hidden');
            hdUpdateTotal();
        } catch(e) {
            console.error('[hdMandays] error:', e);
            showNotification('Failed to load proposal: ' + e.message, 'error');
        } finally {
            const loadingEl = document.getElementById('hdMandaysLoading');
            if (loadingEl) loadingEl.classList.add('hidden');
        }
    }

    function closeHdMandaysModal() {
        const modal = document.getElementById('hdMandaysModal');
        if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
        // Reset cancel confirm section
        document.getElementById('hdCancelConfirmWrap')?.classList.add('hidden');
        const hdCancelNotes = document.getElementById('hdCancelNotes');
        if (hdCancelNotes) hdCancelNotes.value = '';
        hdSendAbort();
        hdRejectAbort();
    }

    function hdUpdateTotal() {
        let grand = 0;
        const colTotals = {};
        document.querySelectorAll('.hd-cell').forEach(inp => {
            const v = parseFloat(inp.value) || 0;
            colTotals[inp.dataset.module] = (colTotals[inp.dataset.module] || 0) + v;
            grand += v;
        });
        Object.entries(colTotals).forEach(([m, t]) => {
            const el = document.getElementById(`hdColTotal_${m}`);
            if (el) el.textContent = formatMd(t);
        });
        const totalEl = document.getElementById('hdTotalDisplay');
        if (totalEl) totalEl.textContent = formatMd(grand);
    }

    async function hdSaveAndAction(endpoint, method = 'POST', extraBody = {}) {
        // Save edits first (only if cells exist and are editable)
        const details = [];
        document.querySelectorAll('.hd-cell:not([readonly])').forEach(inp => {
            const v = parseFloat(inp.value) || 0;
            if (v > 0) {
                const row = inp.closest('tr');
                const actInput = row?.querySelector('.hd-activity-input');
                const act = actInput ? (actInput.value.trim() || inp.dataset.activity) : inp.dataset.activity;
                details.push({ activity: act, module: inp.dataset.module, mandays: v });
            }
        });
        if (details.length > 0) {
            const savePayload = { details };
            if (HD_CAN_EDIT_DESC) {
                const descEl = document.getElementById('hdDescriptionInput');
                if (descEl) savePayload.description = descEl.value.trim();
            }
            if (HD_CAN_EDIT_NOTES) {
                const notesEl = document.getElementById('hdProposalNotesInput');
                if (notesEl) savePayload.proposal_notes = notesEl.value.trim();
            }
            await fetch(MANDAYS_API('hd-draft'), {
                method: 'PUT', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify(savePayload),
            });
        }
        const res = await fetch(MANDAYS_API(endpoint), {
            method, headers: getHeaders(), credentials: 'same-origin',
            body: JSON.stringify(extraBody),
        });
        return res.json();
    }

    async function hdSaveDraft() {
        const btn = document.getElementById('hdBtnSaveDraft');
        if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }
        try {
            const details = [];
            document.querySelectorAll('.hd-cell:not([readonly])').forEach(inp => {
                const v = parseFloat(inp.value) || 0;
                if (v > 0) {
                    const row = inp.closest('tr');
                    const actInput = row?.querySelector('.hd-activity-input');
                    const act = actInput ? (actInput.value.trim() || inp.dataset.activity) : inp.dataset.activity;
                    details.push({ activity: act, module: inp.dataset.module, mandays: v });
                }
            });
            if (details.length === 0) {
                showNotification('Please fill in at least one mandays value.', 'warning');
                return;
            }
            const payload = { details };
            if (HD_CAN_EDIT_DESC) {
                const descEl = document.getElementById('hdDescriptionInput');
                if (descEl) payload.description = descEl.value.trim();
            }
            if (HD_CAN_EDIT_NOTES) {
                const notesEl = document.getElementById('hdProposalNotesInput');
                if (notesEl) payload.proposal_notes = notesEl.value.trim();
            }
            const res = await fetch(MANDAYS_API('hd-draft'), {
                method: 'PUT', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify(payload),
            });
            const data = await res.json();
            if (data.success) {
                showNotification('Draft saved. Team members can now view the updated proposal.', 'success');
            } else {
                showNotification(data.message || 'Failed to save draft.', 'error');
            }
        } catch(e) {
            showNotification('Error: ' + e.message, 'error');
        } finally {
            if (btn) { btn.disabled = false; btn.textContent = 'Save Draft'; }
        }
    }

    function hdEmailSentMsg(data, defaultMsg) {
        if (data.email_warning) return null;
        const to = data.email_to ? ` → ${data.email_to}` : '';
        return (data.message || defaultMsg) + to;
    }
    // true saat penyetuju Level 2 membuka proposal di gilirannya (diisi saat modal dimuat).
    let hdLastLevelTurn = false;

    /** Daftar Deliverables ticket (yang punya file) sebagai pilihan dokumen untuk customer. */
    async function hdLoadDocs(previous) {
        const list = document.getElementById('hdDocsList');
        if (!list) return;
        list.innerHTML = '<p class="text-gray-400">Loading documents...</p>';
        const preselected = new Set((previous || []).map(d => d.ticket_deliverable_id).filter(Boolean));
        // Batas waktu supaya tidak "Loading..." selamanya bila server sedang sibuk.
        const ctrl  = new AbortController();
        const timer = setTimeout(() => ctrl.abort(), 20000);
        try {
            const res  = await fetch(`/api/tickets/${ticketId}/deliverables`, { headers: getHeaders(), credentials: 'same-origin', signal: ctrl.signal });
            if (!res.ok) throw new Error('HTTP ' + res.status);
            const data = await res.json();
            const docs = (data.data || []).filter(d => d.file_name);
            if (!docs.length) {
                list.innerHTML = '<p class="text-gray-400">No documents with a file in Deliverables yet. Upload them in the Deliverables section first if you want to include them.</p>';
                return;
            }
            list.innerHTML = docs.map(d => `
                <label class="flex items-start gap-2 cursor-pointer">
                    <input type="checkbox" class="hd-doc-cb mt-0.5" value="${d.id}" ${preselected.has(d.id) ? 'checked' : ''}>
                    <span><strong>${escHtml(d.doc_type)}</strong>: ${escHtml(d.file_name)}
                        <span class="text-gray-400">(${escHtml(d.status || '')})</span></span>
                </label>`).join('');
        } catch (e) {
            console.error('[hdMandays] load deliverables failed:', e);
            list.innerHTML = `<p class="text-red-600">${e.name === 'AbortError' ? 'Loading documents took too long.' : 'Failed to load documents.'}
                <button type="button" onclick="hdLoadDocs(hdPrevDocs)" class="ml-1 underline font-semibold">Retry</button></p>`;
        } finally {
            clearTimeout(timer);
        }
    }

    function hdSelectedDocIds() {
        return [...document.querySelectorAll('.hd-doc-cb:checked')].map(cb => parseInt(cb.value, 10));
    }

    function hdRenderSentDocs(docs) {
        const wrap = document.getElementById('hdSentDocsWrap');
        const list = document.getElementById('hdSentDocs');
        if (!wrap || !list) return;
        wrap.classList.toggle('hidden', !docs.length);
        list.innerHTML = docs.map(d => {
            const name = escHtml(d.file_name || '-');
            const file = d.file_url ? `<a href="${escHtml(d.file_url)}" target="_blank" rel="noopener" class="text-blue-600 hover:underline">${name}</a>` : name;
            return `<li><strong>${escHtml(d.doc_type)}</strong>: ${file}</li>`;
        }).join('');
    }

    // Dokumen yang terkirim pada versi ini (dipilih ulang otomatis saat Revise & Resend).
    let hdPrevDocs = [];
    /** Tampilkan panel untuk customer: pilih dokumen Deliverables + tulis pesan. */
    function hdOpenSendPanel() {
        document.getElementById('hdSendMessage').value = '';
        document.getElementById('hdSendPanel').classList.remove('hidden');
        hdLoadDocs(hdPrevDocs);
    }
    function hdSendAbort() {
        document.getElementById('hdSendPanel')?.classList.add('hidden');
        const msg = document.getElementById('hdSendMessage');
        if (msg) msg.value = '';
    }
    function hdSubmitToChat() { return hdSendConfirm('send'); }
    function hdReviseResend() { return hdSendConfirm('resend'); }

    /** Kirim proposal + dokumen tercentang + pesan ke customer (chat & email). */
    async function hdSendConfirm(mode) {
        let details = null;
        if (hdLastLevelTurn) {
            details = hdCollectDetails();
            if (details.length === 0) { showNotification('Total mandays must be greater than 0.', 'warning'); return; }
            if (!await showConfirm('Approve Level 2 and send this proposal to the customer?', 'Send to Customer', 'primary')) return;
        }
        const payload = {
            deliverable_ids: hdSelectedDocIds(),
            message: document.getElementById('hdSendMessage').value.trim() || null,
        };
        const btn = document.getElementById(mode === 'resend' ? 'hdBtnReviseResend' : 'hdBtnSendToChat');
        const label = btn.textContent;
        btn.disabled = true; btn.textContent = 'Sending...';
        try {
            // Level 2: angka ikut dikirim dan disimpan bersama persetujuan level ini.
            const data = hdLastLevelTurn
                ? await (await fetch(MANDAYS_API('hd-draft/submit-chat'), {
                    method: 'POST', headers: getHeaders(), credentials: 'same-origin',
                    body: JSON.stringify({ details, ...payload }),
                })).json()
                : await hdSaveAndAction('hd-draft/submit-chat', 'POST', payload);
            if (data.success) {
                if (data.email_warning) {
                    showNotification('Status updated. Warning: ' + data.email_warning, 'warning');
                } else {
                    showNotification(hdEmailSentMsg(data, mode === 'resend' ? 'Revised proposal sent to customer!' : 'Sent to customer via email!'), 'success');
                }
                const reload = hdLastLevelTurn;
                closeHdMandaysModal();
                if (reload) setTimeout(() => location.reload(), 800);
            } else {
                showNotification(data.message || (data.errors ? Object.values(data.errors)[0][0] : 'Failed to send.'), 'error');
            }
        } catch(e) {
            showNotification('Error: ' + e.message, 'error');
        } finally {
            btn.disabled = false; btn.textContent = label;
        }
    }
    // ==================== CUSTOMER MANDAYS: APPROVAL BERTINGKAT ====================
    // Penyetuju Level 2 bertindak seperti Helpdesk sebelum approval bertingkat:
    // Approve (final) atau Send to Customer saat gilirannya.

    /** HTML jejak approval (Level 1 → Level 2) untuk modal detail versi & modal approval. */
    function cmTrailHtml(approvals) {
        if (!approvals || !approvals.length) return '';
        const dot = { approved: 'bg-green-500', rejected: 'bg-red-500', skipped: 'bg-gray-300', waiting: 'bg-amber-400' };
        const word = { approved: 'Approved', rejected: 'Rejected', skipped: 'Skipped', waiting: 'Waiting' };
        const fmt = iso => iso ? new Date(iso).toLocaleString('id-ID', { timeZone: 'Asia/Jakarta', day:'2-digit', month:'short', year:'numeric', hour:'2-digit', minute:'2-digit', hour12: false }) + ' WIB' : '';
        return '<ol class="space-y-2">' + approvals.map(a => `
            <li class="flex items-start gap-3 text-xs">
                <span class="mt-1 w-2.5 h-2.5 rounded-full flex-shrink-0 ${dot[a.status] || 'bg-gray-300'}"></span>
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-gray-800">Level ${a.order_seq}: ${escHtml(a.step_name)}
                        <span class="font-normal text-gray-500">(${word[a.status] || escHtml(a.status)})</span></p>
                    <p class="text-gray-500">${a.acted_by_name ? escHtml(a.acted_by_name) + (a.acted_at ? ' &middot; ' + fmt(a.acted_at) : '') : 'Approver: ' + escHtml(a.approver_label)}</p>
                    ${a.notes ? `<p class="mt-0.5 text-gray-700 whitespace-pre-line break-words">${escHtml(a.notes)}</p>` : ''}
                </div>
            </li>`).join('') + '</ol>';
    }

    /** Approve level aktif dari modal Review Mandays Proposal (angka boleh diubah). */
    async function hdLevelApprove() {
        const details = hdCollectDetails();
        if (details.length === 0) { showNotification('Total mandays must be greater than 0.', 'warning'); return; }
        // Level 2: Approve langsung final, tanpa menunggu customer.
        if (hdLastLevelTurn && !await showConfirm('Approve this proposal now? It becomes Approved without waiting for the customer, and the ticket mandays are set to this total.', 'Approve', 'primary')) return;
        const btn = document.getElementById('hdBtnLevelApprove');
        btn.disabled = true; btn.textContent = 'Approving...';
        try {
            const res = await fetch(MANDAYS_API('approval/approve'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify({ details }),
            });
            const data = await res.json();
            if (data.success) {
                showNotification(data.message || 'Approved.', 'success');
                closeHdMandaysModal();
                setTimeout(() => location.reload(), 800);
            } else {
                showNotification(data.message || 'Failed to approve.', 'error');
            }
        } catch (e) {
            showNotification('Error: ' + e.message, 'error');
        } finally {
            btn.disabled = false; btn.textContent = 'Approve';
        }
    }

    /** Reject level aktif: buka panel alasan (wajib), proposal kembali ke PIC. */
    function hdLevelReject() {
        const wrap = document.getElementById('hdRejectConfirmWrap');
        wrap.classList.remove('hidden');
        document.getElementById('hdRejectNotes').focus();
        wrap.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }
    function hdRejectAbort() {
        document.getElementById('hdRejectConfirmWrap')?.classList.add('hidden');
        const el = document.getElementById('hdRejectNotes');
        if (el) el.value = '';
    }
    async function hdLevelRejectConfirm() {
        const notesEl = document.getElementById('hdRejectNotes');
        const notes = notesEl.value.trim();
        if (notes.length < 5) {
            showNotification('Please write the reason for rejecting (at least 5 characters).', 'warning');
            notesEl.focus();
            return;
        }
        if (!await showConfirm('Reject this proposal? It goes back to the PIC, who must submit a new version.', 'Reject', 'danger')) return;
        const btn = document.getElementById('hdBtnRejectConfirm');
        btn.disabled = true; btn.textContent = 'Rejecting...';
        try {
            const res = await fetch(MANDAYS_API('approval/reject'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify({ notes }),
            });
            const data = await res.json();
            if (data.success) {
                showNotification(data.message || 'Rejected.', 'success');
                closeHdMandaysModal();
                setTimeout(() => location.reload(), 800);
            } else {
                showNotification(data.message || (data.errors?.notes?.[0]) || 'Failed to reject.', 'error');
            }
        } catch (e) {
            showNotification('Error: ' + e.message, 'error');
        } finally {
            btn.disabled = false; btn.textContent = 'Confirm Reject';
        }
    }

    /** Penyetuju Level 2: approve langsung proposal Ready to Send / Sent to Chat (tanpa menunggu customer). */
    async function hdFinalApprove() {
        if (!await showConfirm('Approve this proposal now? It becomes Approved without waiting for the customer, and the ticket mandays are set to this total.', 'Approve', 'primary')) return;
        const btn = document.getElementById('hdBtnFinalApprove');
        btn.disabled = true; btn.textContent = 'Approving...';
        try {
            const res = await fetch(MANDAYS_API('approval/final-approve'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
            });
            const data = await res.json();
            if (data.success) {
                showNotification(data.message || 'Customer mandays approved.', 'success');
                closeHdMandaysModal();
                setTimeout(() => location.reload(), 800);
            } else {
                showNotification(data.message || 'Failed to approve.', 'error');
            }
        } catch (e) {
            showNotification('Error: ' + e.message, 'error');
        } finally {
            btn.disabled = false; btn.textContent = 'Approve';
        }
    }

    /** Baca angka dari grid modal review (sama seperti hdSaveAndAction). */
    function hdCollectDetails() {
        const details = [];
        document.querySelectorAll('.hd-cell:not([readonly])').forEach(inp => {
            const v = parseFloat(inp.value) || 0;
            if (v > 0) {
                const row = inp.closest('tr');
                const actInput = row?.querySelector('.hd-activity-input');
                const act = actInput ? (actInput.value.trim() || inp.dataset.activity) : inp.dataset.activity;
                details.push({ activity: act, module: inp.dataset.module, mandays: v });
            }
        });
        return details;
    }

    function hdShowCancelConfirm() {
        // Hide action buttons and show cancel confirmation form
        ['hdBtnSaveDraft','hdBtnSendToChat','hdBtnReviseResend','hdBtnLevelApprove','hdBtnLevelReject','hdBtnFinalApprove','hdBtnCancel','hdBtnNewProposal'].forEach(id => {
            document.getElementById(id)?.classList.add('hidden');
        });
        document.getElementById('hdCancelConfirmWrap').classList.remove('hidden');
        document.getElementById('hdCancelNotes').value = '';
        document.getElementById('hdCancelNotes').focus();
    }
    function hdCancelAbort() {
        document.getElementById('hdCancelConfirmWrap').classList.add('hidden');
        // Restore buttons by re-running the open modal state (reload)
        openHdMandaysModal();
    }
    async function hdCancelConfirm() {
        const cancelNotes = document.getElementById('hdCancelNotes').value.trim();
        const confirmBtn  = document.querySelector('#hdCancelConfirmWrap button:last-child');
        if (confirmBtn) { confirmBtn.disabled = true; confirmBtn.textContent = 'Canceling...'; }
        try {
            const res = await fetch(MANDAYS_API('hd-draft/cancel'), {
                method: 'POST',
                headers: getHeaders(),
                credentials: 'same-origin',
                body: JSON.stringify({ cancel_notes: cancelNotes }),
            });
            const data = await res.json();
            if (data.success) {
                showNotification('Proposal canceled.', 'success');
                closeHdMandaysModal();
            } else {
                showNotification(data.message || 'Failed to cancel.', 'error');
                if (confirmBtn) { confirmBtn.disabled = false; confirmBtn.textContent = 'Confirm Cancel'; }
            }
        } catch(e) {
            showNotification('Error: ' + e.message, 'error');
            if (confirmBtn) { confirmBtn.disabled = false; confirmBtn.textContent = 'Confirm Cancel'; }
        }
    }
    async function hdCreateNewProposal() {
        showNotification('Ask the PIC to submit a new draft.', 'info');
        closeHdMandaysModal();
    }


    // ==================== HEAD OF SUPPORT: RESOLUTION DAYS ====================
    async function openHeadResolutionModal() {
        const modal = document.getElementById('headResolutionModal');
        if (!modal) return;
        modal.classList.remove('hidden'); modal.classList.add('flex');
        document.getElementById('headresolutionLoading').classList.remove('hidden');
        document.getElementById('headResolutionContent').classList.add('hidden');
        document.getElementById('headResolutionStatusBanner').classList.add('hidden');

        try {
            const res  = await fetch(MANDAYS_API('resolution'), { headers: getHeaders(), credentials: 'same-origin' });
            const data = await res.json();
            const proposal = data.data;
            const status   = data.resolution_days_status || 'none';

            const headStatusLabels = {
                'none':         'None',
                'draft':        'Draft',
                'pending_head': 'Pending Review',
                'approved':     'Approved',
                'rejected':     'Needs Revision',
            };
            document.getElementById('headResolutionStatusLabel').textContent = headStatusLabels[status] || status;

            if (!proposal) {
                document.getElementById('headResolutionContent').innerHTML = '<p class="text-sm text-gray-400 text-center py-4">No proposal submitted yet.</p>';
                document.getElementById('headResolutionContent').classList.remove('hidden');
                document.getElementById('headBtnApprove').classList.add('hidden');
                return;
            }

            // Build per-employee map (sum across modules)
            const empMap = {};
            (proposal.details || []).forEach(d => {
                const eid = d.employee_id;
                if (!empMap[eid]) empMap[eid] = { name: d.employee_name || '-', mandays: 0, approved_mandays: 0, additional_mandays: 0, approved_additional: 0, notes: '' };
                empMap[eid].mandays            += parseFloat(d.mandays || 0);
                empMap[eid].approved_mandays   += parseFloat(d.approved_mandays || 0);
                empMap[eid].additional_mandays += parseFloat(d.additional_mandays || 0);
                empMap[eid].approved_additional+= parseFloat(d.approved_additional || 0);
                if (d.notes) empMap[eid].notes = d.notes;
            });

            // Approved Days + Approved Additional both editable by head of support
            let bodyHtml = '';
            let grandTotal = 0;
            let daysTotal = 0, addTotal = 0;
            Object.entries(empMap).forEach(([eid, emp]) => {
                const currentApprDays = emp.approved_mandays;
                const currentApprAdd  = emp.approved_additional;
                const rowTotal = currentApprDays + currentApprAdd;
                grandTotal += rowTotal;
                daysTotal += emp.mandays;
                addTotal  += emp.additional_mandays;
                bodyHtml += `<tr>
                    <td class="px-3 py-2 border border-gray-200 text-xs font-medium">${emp.name}</td>
                    <td class="px-3 py-2 border border-gray-200 text-xs text-center">${emp.mandays > 0 ? formatMd(emp.mandays) : '-'}</td>
                    <td class="px-3 py-2 border border-gray-200 text-xs text-center">${emp.additional_mandays > 0 ? formatMd(emp.additional_mandays) : '-'}</td>
                    <td class="px-3 py-2 border border-gray-200 text-xs text-gray-500">${emp.notes || ''}</td>
                    <td class="border border-gray-200 p-0">
                        <input type="number" min="0" step="0.5"
                            class="head-approve-days w-full px-2 py-1.5 text-xs text-center focus:outline-none focus:bg-gray-100 bg-white"
                            data-employee="${eid}"
                            data-mandays="${emp.mandays}"
                            value="${currentApprDays > 0 ? currentApprDays : ''}"
                            oninput="headUpdateRowTotal(this)">
                    </td>
                    <td class="border border-gray-200 p-0">
                        <input type="number" min="0" step="0.5"
                            class="head-approve-add w-full px-2 py-1.5 text-xs text-center focus:outline-none focus:bg-gray-100 bg-white"
                            data-employee="${eid}"
                            value="${currentApprAdd > 0 ? currentApprAdd : ''}"
                            oninput="headUpdateRowTotal(this)">
                    </td>
                    <td class="px-2 py-1.5 border border-gray-200 text-xs text-center font-semibold bg-gray-50" data-head-total="${eid}">${rowTotal > 0 ? formatMd(rowTotal) : '-'}</td>
                </tr>`;
            });
            document.getElementById('headresolutionBody').innerHTML = bodyHtml;
            document.getElementById('headResolutionTotal').textContent = formatMd(grandTotal);
            document.getElementById('headFooterDays').textContent = formatMd(daysTotal);
            document.getElementById('headFooterAdd').textContent  = formatMd(addTotal);
            headRecalcApprovedFooter();

            if (proposal.proposed_by) {
                document.getElementById('headProposedBy').textContent = 'Proposed by: ' + proposal.proposed_by;
            }
            if (proposal.notes) {
                const nw = document.getElementById('headResolutionNoteWrap');
                nw.textContent = 'Notes: ' + proposal.notes;
                nw.classList.remove('hidden');
            }

            // Status info banner
            const bannerEl = document.getElementById('headResolutionStatusBanner');
            if (status === 'approved') {
                bannerEl.className = 'mb-4 p-3 bg-green-50 border border-green-200 rounded-lg text-sm text-green-700';
                bannerEl.innerHTML = '<p class="font-semibold">Saved - Proposal Approved</p>'
                    + (proposal.approved_by_head ? '<p class="text-xs mt-0.5">Approved by: ' + proposal.approved_by_head + '</p>' : '');
                bannerEl.classList.remove('hidden');
            } else if (status === 'draft') {
                bannerEl.className = 'mb-4 p-3 bg-yellow-50 border border-yellow-200 rounded-lg text-sm text-yellow-700';
                bannerEl.innerHTML = '<p class="font-semibold">Draft - PIC has not submitted yet.</p>';
                bannerEl.classList.remove('hidden');
            } else if (status === 'rejected') {
                bannerEl.className = 'mb-4 p-3 bg-orange-50 border border-orange-200 rounded-lg text-sm text-orange-700';
                bannerEl.innerHTML = '<p class="font-semibold">Needs Revision - PIC is revising.</p>';
                bannerEl.classList.remove('hidden');
            }

            // Always show Save button when proposal exists (editable at any status)
            const headApproveBtn = document.getElementById('headBtnApprove');
            headApproveBtn.classList.remove('hidden');

            // On Change Request tickets only: Head can only approve once the Customer
            // Mandays proposal has been approved (by the customer via chat, or directly
            // by Helpdesk).
            const isChangeRequestTicket = document.getElementById('detailType')?.value === 'Change Request';
            const hintEl = document.getElementById('headResolutionFooterHint');
            if (isChangeRequestTicket && data.customer_mandays_status !== 'approved') {
                headApproveBtn.disabled = true;
                hintEl.textContent = 'Customer Mandays proposal must be approved before Resolution Days can be approved.';
                hintEl.className = 'text-xs text-amber-600';
            } else {
                headApproveBtn.disabled = false;
                hintEl.textContent = 'Edit "Approved Days" / "Approve Add." then save to approve.';
                hintEl.className = 'text-xs text-gray-400';
            }

            document.getElementById('headResolutionContent').classList.remove('hidden');
        } catch(e) {
            console.error(e);
            showNotification('Failed to load internal proposal', 'error');
        } finally {
            document.getElementById('headresolutionLoading').classList.add('hidden');
        }
    }

    function closeHeadResolutionModal() {
        const modal = document.getElementById('headResolutionModal');
        if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
    }

    function headUpdateRowTotal(inp) {
        if (inp.classList.contains('head-approve-days') && inp.value.trim() !== '') {
            inp.classList.remove('ring-2', 'ring-red-500', 'bg-red-50');
        }
        const row      = inp.closest('tr');
        const apprDays = parseFloat(row.querySelector('.head-approve-days')?.value) || 0;
        const apprAdd  = parseFloat(row.querySelector('.head-approve-add')?.value) || 0;
        const total    = apprDays + apprAdd;
        const empId    = inp.dataset.employee;
        const cell     = row.querySelector(`[data-head-total="${empId}"]`);
        if (cell) cell.textContent = total > 0 ? formatMd(total) : '-';
        // Update grand total
        let grand = 0;
        document.querySelectorAll('[data-head-total]').forEach(c => grand += parseFloat(c.textContent) || 0);
        document.getElementById('headResolutionTotal').textContent = formatMd(grand);
        headRecalcApprovedFooter();
    }

    function headRecalcApprovedFooter() {
        let daysApproved = 0, addApproved = 0;
        document.querySelectorAll('.head-approve-days').forEach(inp => { daysApproved += parseFloat(inp.value) || 0; });
        document.querySelectorAll('.head-approve-add').forEach(inp => { addApproved += parseFloat(inp.value) || 0; });
        document.getElementById('headFooterApprovedDays').textContent = formatMd(daysApproved);
        document.getElementById('headFooterApproveAdd').textContent   = formatMd(addApproved);
    }

    async function headResolutionApprove(confirmNegative = false) {
        // Approved Days is a required judgment call per employee - a blank field silently
        // became 0 before this check existed, so a Head could approve without actually
        // reviewing someone's days. Block the save and flag every empty field instead -
        // except rows where the PIC never proposed any Days for that employee (Days
        // column shows "-"/0), since there's nothing there to make a judgment call on.
        const emptyDaysInputs = Array.from(document.querySelectorAll('.head-approve-days'))
            .filter(inp => inp.value.trim() === '' && parseFloat(inp.dataset.mandays) > 0);
        document.querySelectorAll('.head-approve-days').forEach(inp => inp.classList.remove('ring-2', 'ring-red-500', 'bg-red-50'));
        if (emptyDaysInputs.length > 0) {
            emptyDaysInputs.forEach(inp => inp.classList.add('ring-2', 'ring-red-500', 'bg-red-50'));
            showNotification('Approved Days must be filled for every employee before saving.', 'error');
            emptyDaysInputs[0].focus();
            return;
        }

        const btn = document.getElementById('headBtnApprove');
        btn.disabled = true; btn.textContent = 'Saving...';
        try {
            const approvedDetails = [];
            document.querySelectorAll('.head-approve-days').forEach(inp => {
                const row = inp.closest('tr');
                approvedDetails.push({
                    employee_id:         parseInt(inp.dataset.employee),
                    approved_mandays:    parseFloat(inp.value) || 0,
                    approved_additional: parseFloat(row.querySelector('.head-approve-add')?.value) || 0,
                });
            });

            const res  = await fetch(MANDAYS_API('resolution/approve'), {
                method: 'POST', headers: getHeaders(), credentials: 'same-origin',
                body: JSON.stringify({ approved_details: approvedDetails, confirm_negative: confirmNegative }),
            });
            const data = await res.json();
            if (data.success) {
                showNotification('Resolution days saved!', 'success');
                resolutionUpdateSidebarBadge?.(data.resolution_days_status);
                closeHeadResolutionModal();
                setTimeout(() => location.reload(), 800);
                return;
            }
            if (data.requires_confirmation) {
                const lines = (data.warnings || []).map(w => `- ${w.employee_name}: remaining would be ${w.remaining} MD`);
                const proceed = await showConfirm(`Some employees will go negative if you approve these numbers:\n\n${lines.join('\n')}\n\nApprove anyway?`, 'Approve Anyway?', 'danger');
                if (proceed) {
                    await headResolutionApprove(true);
                } else {
                    showNotification('Approval cancelled.', 'info');
                }
                return;
            }
            showNotification(data.message || 'Failed', 'error');
        } catch(e) { showNotification('Error: '+e.message,'error'); }
        finally { btn.disabled = false; btn.textContent = 'Save'; }
    }

    // ==================== HEAD OF SUPPORT: CUSTOMER MANDAYS VIEW ====================
    async function openHeadCustomerMandaysModal() {
        const modal = document.getElementById('headCustomerMandaysModal');
        if (!modal) return;
        modal.classList.remove('hidden'); modal.classList.add('flex');
        document.getElementById('headCustMandaysLoading').classList.remove('hidden');
        document.getElementById('headCustMandaysContent').classList.add('hidden');

        try {
            const res  = await fetch(MANDAYS_API('hd-draft'), { headers: getHeaders(), credentials: 'same-origin' });
            const data = await res.json();
            const proposal = data.data;
            const status   = data.ticket_mandays_status || 'none';

            const statusLabels = {
                'none': 'None', 'pic_draft': 'Draft', 'pending_approval': 'Waiting Approval',
                'pending_helpdesk': 'Ready to Send', 'sent_to_chat': 'Sent to Customer',
                'approved': 'Approved', 'rejected': 'Rejected', 'canceled': 'Canceled',
            };
            document.getElementById('headCustMandaysStatus').textContent = statusLabels[status] || status;

            if (!proposal || !proposal.details || proposal.details.length === 0) {
                document.getElementById('headCustMandaysEmpty').classList.remove('hidden');
                document.getElementById('headCustMandaysTable').classList.add('hidden');
            } else {
                let bodyHtml = '';
                let total = 0;
                (proposal.details || []).forEach(d => {
                    total += parseFloat(d.mandays || 0);
                    bodyHtml += `<tr>
                        <td class="px-3 py-2 border border-gray-200 text-xs">${d.activity || '-'}</td>
                        <td class="px-3 py-2 border border-gray-200 text-xs">${d.module || '-'}</td>
                        <td class="px-3 py-2 border border-gray-200 text-xs text-center font-semibold">${formatMd(parseFloat(d.mandays || 0))}</td>
                    </tr>`;
                });
                document.getElementById('headCustMandaysBody').innerHTML = bodyHtml;
                document.getElementById('headCustMandaysTotal').textContent = formatMd(total);

                if (proposal.notes) {
                    const nw = document.getElementById('headCustMandaysNotes');
                    nw.textContent = 'Notes: ' + proposal.notes;
                    nw.classList.remove('hidden');
                }
                document.getElementById('headCustMandaysTable').classList.remove('hidden');
            }
            document.getElementById('headCustMandaysContent').classList.remove('hidden');
        } catch(e) {
            console.error(e);
            showNotification('Failed to load customer mandays', 'error');
        } finally {
            document.getElementById('headCustMandaysLoading').classList.add('hidden');
        }
    }

    function closeHeadCustomerMandaysModal() {
        const modal = document.getElementById('headCustomerMandaysModal');
        if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
    }


    // ==================== CUSTOMER CREDENTIAL MODAL ====================
    @if($canViewCredential ?? false)
    // Prioritas end_customer_id (anak) di atas customer_id (induk) - ticket bisa
    // ditujukan ke anak perusahaan spesifik dalam grup, dan credential-nya berbeda
    // per entitas walau induknya sama.
    const _credentialCustomerId = {{ $ticket->end_customer_id ?? $ticket->customer_id ?? 'null' }};

    async function openCredentialModal() {
        if (!_credentialCustomerId) return;

        document.getElementById('credentialModalContent').innerHTML =
            '<div class="flex items-center justify-center py-10">' +
            '<svg class="animate-spin h-6 w-6 text-gray-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">' +
            '<circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>' +
            '<path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>' +
            '</svg></div>';

        document.getElementById('credentialModal').classList.remove('hidden');
        document.getElementById('credentialModal').classList.add('flex');

        try {
            const res  = await fetch(`/api/customers/${_credentialCustomerId}/credential`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            const data = await res.json();

            const area = document.getElementById('credentialModalContent');
            if (data.success && data.credential && data.credential.notes) {
                const escaped = data.credential.notes
                    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                    .replace(/(https?:\/\/[^\s]+)/g,
                        '<a href="$1" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline break-all">$1</a>');
                area.innerHTML = `<div class="whitespace-pre-wrap text-sm text-gray-800 leading-relaxed">${escaped}</div>`;
                if (data.credential.updated_by) {
                    const d = data.credential.updated_at ? new Date(data.credential.updated_at).toLocaleString('en-GB', { timeZone: 'Asia/Jakarta', day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit', hour12: false }) : '';
                    area.innerHTML += `<p class="mt-4 text-xs text-gray-400">Last saved by ${data.credential.updated_by}${d ? ' - ' + d : ''}</p>`;
                }
            } else {
                area.innerHTML = '<p class="text-sm text-gray-400 italic py-4 text-center">No credential recorded</p>';
            }
        } catch (err) {
            document.getElementById('credentialModalContent').innerHTML =
                '<p class="text-sm text-red-600 py-4 text-center">Failed to load credential</p>';
        }
    }

    function closeCredentialModal() {
        document.getElementById('credentialModal').classList.add('hidden');
        document.getElementById('credentialModal').classList.remove('flex');
    }

    // Intentionally no Escape-to-close - only the X/Close button closes this modal.
    @endif

    // ==================== INTERNAL NOTE EDIT / DELETE ====================
    let editNoteQuill = null;
    let editNoteId    = null;
    let editNoteRemovedAttachmentIds = [];

    function openEditNoteModal(msgId) {
        const msg = messageCache.get(msgId);
        if (!msg) return;

        editNoteId = msgId;
        editNoteRemovedAttachmentIds = [];
        editNotePendingMentions = []; // reset - hanya mention BARU yang ditambahkan selama sesi edit ini

        // Lazy-init Quill editor for the edit modal
        if (!editNoteQuill) {
            editNoteQuill = new Quill('#editNoteEditorContainer', {
                theme: 'snow',
                modules: {
                    toolbar: [
                        ['bold', 'italic', 'underline'],
                        ['blockquote'],
                        [{ list: 'ordered' }, { list: 'bullet' }],
                        ['clean']
                    ],
                    keyboard: {
                        bindings: {
                            mentionBackspace: {
                                key: 'Backspace',
                                handler: function (range, context) {
                                    if (range.length > 0) return true;
                                    const idx = range.index;
                                    if (idx === 0) return true;
                                    const fmt = this.quill.getFormat(idx - 1, 1);
                                    if (!MENTION_COLORS.includes(fmt.color)) return true;
                                    let start = idx - 1;
                                    while (start > 0 && MENTION_COLORS.includes(this.quill.getFormat(start - 1, 1).color)) {
                                        start--;
                                    }
                                    this.quill.deleteText(start, idx - start, 'user');
                                    this.quill.setSelection(start, 0, 'user');
                                    return false;
                                }
                            }
                        }
                    }
                }
            });
            // Pertahankan tabel yang di-paste di editor edit internal note juga
            addTablePasteMatcher(editNoteQuill);

            // â"€â"€ @mention: sama seperti composer utama, pakai dropdown #mentionDropdown
            // bersama (hanya satu editor aktif dalam satu waktu - modal ini modal overlay). â"€â"€
            editNoteQuill.on('text-change', function (delta, oldDelta, source) {
                handleMentionTextChange(editNoteQuill, 'editNoteEditorContainer', editNotePendingMentions, source);
            });
            editNoteQuill.on('text-change', function (delta, oldDelta, source) {
                if (source === 'user') clearMentionFormatIfNeeded(editNoteQuill);
            });
            editNoteQuill.on('text-change', function (delta, oldDelta, source) {
                autoFormatTicketRef(editNoteQuill, delta, source);
            });
        }

        // Pre-fill content
        if (msg.message_html) {
            editNoteQuill.clipboard.dangerouslyPasteHTML(msg.message_html);
        } else {
            editNoteQuill.setText(msg.message_body || '');
        }

        // Render existing attachments - HANYA file non-inline. Inline image tidak
        // ditampilkan sebagai baris removable karena byte-nya direferensikan langsung
        // oleh <img src="/storage/..."> di dalam editor body. Menghapusnya lewat daftar
        // ini akan meng-orphan URL di body → gambar 404 setelah cache browser hilang.
        // Inline image dikelola lewat isi editor (hapus <img> dari body untuk membuang).
        const attContainer = document.getElementById('editNoteExistingAtts');
        attContainer.innerHTML = '';
        (msg.attachments || []).filter(att => !att.is_inline).forEach(att => {
            const row = document.createElement('div');
            row.className = 'flex items-center gap-2 text-xs text-gray-700 py-1';
            row.dataset.attId = att.id;
            row.innerHTML = `<svg class="w-3.5 h-3.5 text-gray-400 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/></svg>
                <span class="truncate max-w-xs">${escHtml(att.file_name)}</span>
                <button type="button" onclick="removeEditNoteAtt(${att.id}, this.closest('[data-att-id]'))" class="ml-auto text-red-400 hover:text-red-600 flex-shrink-0" title="Remove attachment">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>`;
            attContainer.appendChild(row);
        });

        // Clear new files input
        document.getElementById('editNoteNewFiles').value = '';

        document.getElementById('editNoteModal').classList.remove('hidden');
    }

    function removeEditNoteAtt(attId, rowEl) {
        editNoteRemovedAttachmentIds.push(attId);
        if (rowEl) {
            rowEl.classList.add('opacity-30', 'line-through', 'pointer-events-none');
            rowEl.querySelector('button')?.remove();
        }
    }

    function closeEditNoteModal() {
        document.getElementById('editNoteModal').classList.add('hidden');
        editNoteId = null;
        editNoteRemovedAttachmentIds = [];
    }

    async function saveEditNote() {
        if (!editNoteId || !editNoteQuill) return;

        const ticketId = {{ $ticket->ticket_id }};
        const msgHtml  = editNoteQuill.root.innerHTML;
        const formData = new FormData();
        formData.append('message_html', msgHtml);

        // Mention baru yang ditambahkan selama edit ini (mention lama tidak perlu dikirim
        // ulang - backend union-kan dengan yang sudah tersimpan di message).
        // Hanya yang chip-nya masih ada di editor (chip yang dihapus tidak ikut ternotifikasi).
        const editActiveMentions = collectActiveMentions(editNoteQuill, editNotePendingMentions);
        editActiveMentions
            .filter(m => m.type === 'employee')
            .forEach(m => formData.append('mentioned_employee_ids[]', m.id));
        editActiveMentions
            .filter(m => m.type === 'role')
            .forEach(m => formData.append('mentioned_role_ids[]', m.id));

        editNoteRemovedAttachmentIds.forEach(id => formData.append('remove_attachment_ids[]', id));

        const newFiles = document.getElementById('editNoteNewFiles').files;
        for (const file of newFiles) formData.append('attachments[]', file);

        const btn = document.getElementById('editNoteSaveBtn');
        btn.disabled = true;
        btn.textContent = 'Saving...';

        try {
            const res  = await fetch(`/api/tickets/${ticketId}/messages/${editNoteId}/internal-note`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '' },
                credentials: 'same-origin',
                body: formData,
            });
            let json;
            try { json = await res.json(); } catch { showNotification(`Server error (${res.status})`, 'error'); return; }
            if (!json.success) { showNotification(json.message || 'Failed to update note.', 'error'); return; }

            // Update cache + re-render element in place
            const updatedMsg = { ...messageCache.get(editNoteId), message_html: json.data.message_html, message_body: json.data.message_body, edited_at: json.data.edited_at, attachments: json.data.attachments };
            const el = document.querySelector(`[data-msg-id="${editNoteId}"]`);
            if (el) el.outerHTML = createMessageBubble(updatedMsg);

            showNotification('Note updated.', 'success');
            closeEditNoteModal();
        } catch (e) {
            showNotification('Failed to update note.', 'error');
        } finally {
            btn.disabled = false;
            btn.textContent = 'Save';
        }
    }

    async function confirmDeleteNote(msgId) {
        const ok = await showConfirm('Delete this note? It will be replaced with a placeholder and cannot be restored.', 'Delete Internal Note', 'danger');
        if (!ok) return;
        deleteNote(msgId);
    }

    async function deleteNote(msgId) {
        const ticketId = {{ $ticket->ticket_id }};
        try {
            const res  = await fetch(`/api/tickets/${ticketId}/messages/${msgId}/internal-note/delete`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '', 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            let json;
            try { json = await res.json(); } catch { showNotification(`Server error (${res.status})`, 'error'); return; }
            if (!json.success) { showNotification(json.message || 'Failed to delete note.', 'error'); return; }

            const updatedMsg = { ...messageCache.get(msgId), is_deleted: true };
            const el = document.querySelector(`[data-msg-id="${msgId}"]`);
            if (el) el.outerHTML = createMessageBubble(updatedMsg);

            showNotification('Note deleted.', 'success');
        } catch (e) {
            showNotification('Failed to delete note.', 'error');
        }
    }
</script>

@if($canViewCredential ?? false)
{{-- Customer Credential Modal --}}
<div id="credentialModal" class="hidden fixed inset-0 bg-black/50 z-50 items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-lg w-full shadow-2xl" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
            <div class="flex items-center gap-2">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4 text-gray-500">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z" />
                </svg>
                <h3 class="text-base font-bold text-gray-900">Customer Credential - {{ $ticket->endCustomer?->basicData?->name_1 ?? $ticket->customer?->basicData?->name_1 ?? 'Unknown Customer' }}</h3>
            </div>
            <button onclick="closeCredentialModal()" class="w-8 h-8 flex items-center justify-center rounded-lg bg-gray-100 text-gray-600 hover:bg-red-800 hover:text-white transition-all">
                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-4 h-4">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                </svg>
            </button>
        </div>
        <div id="credentialModalContent" class="px-6 py-5 max-h-96 overflow-y-auto"></div>
        <div class="px-6 py-4 border-t border-gray-200 flex justify-end">
            <button onclick="closeCredentialModal()" class="px-4 py-2 bg-white border border-gray-300 text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all">
                Close
            </button>
        </div>
    </div>
    {{-- Intentionally no click-outside-to-close - only the X/Close button closes this modal. --}}
    <div class="absolute inset-0 -z-10"></div>
</div>
@endif

{{-- OneDrive folder generation dihapus - folder ticket kini otomatis dibuat di bawah
     folder Customer Deliverable milik customer ticket saat upload deliverable. --}}

{{-- Confirm modal dipakai dari partial global: resources/views/partials/confirm-modal.blade.php --}}

{{-- ==================== SLA MESSAGE MODAL ==================== --}}
<div id="slaMsgModal" class="hidden fixed inset-0 bg-black/50 z-[70] flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md mx-4 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <div class="flex items-center gap-2">
                <div class="w-8 h-8 rounded-lg bg-indigo-50 flex items-center justify-center">
                    <svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                    </svg>
                </div>
                <div>
                    <h3 class="text-sm font-bold text-gray-900">SLA Message</h3>
                    <p class="text-xs text-gray-400 leading-none mt-0.5">This message will appear in the SLA report in place of the original message</p>
                </div>
            </div>
            <button onclick="closeSlaModal()" class="text-gray-400 hover:text-gray-600 transition p-1 rounded-lg hover:bg-gray-100">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div class="px-6 py-4">
            <textarea id="slaMsgTextarea"
                      rows="4"
                      placeholder="Write the SLA message here..."
                      class="w-full text-sm text-gray-700 border border-gray-200 rounded-xl px-3 py-2.5 resize-none outline-none focus:border-indigo-400 focus:ring-2 focus:ring-indigo-100 transition font-inherit placeholder-gray-300"
                      onkeydown="if(event.key==='Enter'&&(event.ctrlKey||event.metaKey))submitSlaMessage()"></textarea>
            <p class="text-xs text-gray-400 mt-1.5">Ctrl+Enter to save</p>
        </div>
        <div class="flex gap-2 justify-end px-6 pb-5">
            <button onclick="closeSlaModal()"
                    class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition font-medium">
                Cancel
            </button>
            <button id="slaSaveBtn" onclick="submitSlaMessage()"
                    class="px-4 py-2 text-sm font-semibold text-white bg-indigo-600 rounded-lg hover:bg-indigo-700 transition disabled:opacity-50 disabled:cursor-not-allowed">
                Save
            </button>
        </div>
    </div>
</div>

@if($can('ticket.sla-log'))
{{-- ==================== SLA LOG MODAL ==================== --}}
<div id="slaLogModal" class="hidden fixed inset-0 bg-black/50 z-[70] items-center justify-center p-4">
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-6xl max-h-[92vh] flex flex-col overflow-hidden" onclick="event.stopPropagation()">
        <div class="flex-shrink-0 bg-white border-b border-gray-100">
            <div class="flex items-center justify-between px-6 py-4">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 rounded-lg bg-gray-100 flex items-center justify-center">
                        <i class="fas fa-history text-gray-500 text-sm"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-semibold text-gray-800">SLA Log</h3>
                        <p class="text-xs text-gray-400 mt-0.5">Ticket <span class="font-mono font-semibold text-gray-600">{{ $ticket->ticket_number }}</span></p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <button onclick="refreshSlaLogModal()" title="Refresh SLA Log"
                        class="inline-flex items-center gap-1.5 text-xs text-gray-500 hover:text-gray-700 border border-gray-200 hover:border-gray-300 bg-white px-3 py-1.5 rounded-lg transition whitespace-nowrap">
                        <i class="fas fa-sync-alt text-xs" id="slaLogRefreshIcon"></i> Refresh
                    </button>
                    <a href="{{ route('sla.ticket.log-pdf', $ticket->ticket_id) }}" target="_blank" title="Download SLA Log PDF"
                        class="inline-flex items-center gap-1.5 text-xs font-semibold text-red-600 border border-red-200 hover:bg-red-50 px-3 py-1.5 rounded-lg transition whitespace-nowrap">
                        <i class="fas fa-file-pdf text-xs"></i> Download PDF
                    </a>
                    <button onclick="closeSlaLogModal()"
                        class="w-8 h-8 rounded-lg hover:bg-gray-100 flex items-center justify-center text-gray-400 hover:text-gray-600 transition">
                        <i class="fas fa-times text-sm"></i>
                    </button>
                </div>
            </div>
            <div id="slaLogStatsBar" class="hidden px-6 pb-4">
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                    <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-2.5">
                        <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Response</p>
                        <p class="text-sm font-bold text-gray-800 mt-0.5" id="slaLogStatResponseVal">-</p>
                        <p class="text-[10px] mt-0.5" id="slaLogStatResponseStatus"></p>
                    </div>
                    <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-2.5">
                        <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Resolution</p>
                        <p class="text-sm font-bold text-gray-800 mt-0.5" id="slaLogStatResolutionVal">-</p>
                        <p class="text-[10px] mt-0.5" id="slaLogStatResolutionStatus"></p>
                    </div>
                    <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-2.5">
                        <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Waiting</p>
                        <p class="text-sm font-bold text-gray-800 mt-0.5" id="slaLogStatWaitingVal">-</p>
                        <p class="text-[10px] text-gray-400 mt-0.5">total pause time</p>
                    </div>
                    <div class="bg-gray-50 border border-gray-100 rounded-xl px-4 py-2.5">
                        <p class="text-[10px] text-gray-400 uppercase tracking-wider font-semibold">Ball Holder</p>
                        <p class="text-sm font-bold text-gray-800 mt-0.5" id="slaLogStatBallHolder">-</p>
                        <p class="text-[10px] text-gray-400 mt-0.5" id="slaLogStatBallHolderSub"></p>
                    </div>
                </div>
            </div>
        </div>
        <div id="slaLogContent" class="overflow-auto flex-1 bg-gray-50/30">
            <div class="flex items-center justify-center h-32 text-gray-300">
                <i class="fas fa-spinner fa-spin text-3xl"></i>
            </div>
        </div>
    </div>
</div>

<script>
const SLA_LOG_STATUS_CFG = {
    'pending_validation': { label:'Pending Val.' },
    'pending':            { label:'Active' },
    'paused':             { label:'Paused' },
    'met':                { label:'Terpenuhi' },
    'breached':           { label:'Dilanggar' },
};
const SLA_LOG_EVENT_CFG = {
    'email_received':       { icon:'fa-envelope',             color:'text-indigo-500', bg:'bg-indigo-50'  },
    'ticket_validated':     { icon:'fa-check-circle',         color:'text-green-500',  bg:'bg-green-50'   },
    'agent_replied':        { icon:'fa-comment-dots',         color:'text-blue-500',   bg:'bg-blue-50'    },
    'customer_replied':     { icon:'fa-reply',                color:'text-orange-500', bg:'bg-orange-50'  },
    'sla_warning':          { icon:'fa-exclamation-triangle', color:'text-yellow-500', bg:'bg-yellow-50'  },
    'sla_breached':         { icon:'fa-times-circle',         color:'text-red-500',    bg:'bg-red-50'     },
    'ticket_closed':        { icon:'fa-check-double',         color:'text-gray-500',   bg:'bg-gray-100'   },
    'meeting_started':      { icon:'fa-video',                color:'text-violet-500', bg:'bg-violet-50'  },
    'meeting_ended':        { icon:'fa-video-slash',          color:'text-gray-400',   bg:'bg-gray-50'    },
    'escalated_to_sap':     { icon:'fa-arrow-circle-up',      color:'text-purple-500', bg:'bg-purple-50'  },
    'escalated_to_support': { icon:'fa-undo',                 color:'text-teal-500',   bg:'bg-teal-50'    },
};

function slaLogFmtDT(dt) {
    if (!dt) return '-';
    return dt.substring(0, 16).replace('T', ' ');
}
function slaLogFmtHHMM(h) {
    if (h === null || h === undefined) return '-';
    const totalMins = Math.round(parseFloat(h) * 60);
    const hh = Math.floor(totalMins / 60);
    const mm = totalMins % 60;
    return String(hh).padStart(2, '0') + ':' + String(mm).padStart(2, '0');
}
function slaLogEscHtml(s) {
    return String(s ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
}

function openSlaLogModal() {
    document.getElementById('slaLogStatsBar').classList.add('hidden');
    document.getElementById('slaLogContent').innerHTML =
        '<div class="flex items-center justify-center h-32 text-gray-300"><i class="fas fa-spinner fa-spin text-3xl"></i></div>';
    const modal = document.getElementById('slaLogModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';
    _loadSlaLogData();
}

function closeSlaLogModal() {
    const modal = document.getElementById('slaLogModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = '';
}

async function refreshSlaLogModal() {
    const icon = document.getElementById('slaLogRefreshIcon');
    icon?.classList.add('fa-spin');
    await _loadSlaLogData();
    icon?.classList.remove('fa-spin');
}

async function _loadSlaLogData() {
    try {
        const res  = await fetch(`/api/tickets/${ticketId}/sla`, { credentials: 'include' });
        const json = await res.json();
        if (!json.success || !json.data) {
            document.getElementById('slaLogContent').innerHTML =
                '<p class="text-center text-gray-400 text-sm p-8">No SLA data for this ticket.</p>';
            return;
        }

        const d     = json.data;
        const resp  = d.response;
        const resol = d.resolution;

        if (resp) {
            const rStat  = resp.status;
            const rColor = rStat === 'met' ? 'text-green-600' : rStat === 'breached' ? 'text-red-600' : 'text-blue-600';
            document.getElementById('slaLogStatResponseVal').innerHTML =
                `<span class="${rColor}">${resp.actual_hours !== null ? slaLogFmtHHMM(resp.actual_hours) : '-'}</span>`;
            document.getElementById('slaLogStatResponseStatus').textContent =
                `${SLA_LOG_STATUS_CFG[rStat]?.label || rStat} / ${resp.target_hours ?? '-'} jam target`;
            document.getElementById('slaLogStatResponseStatus').className = `text-[10px] mt-0.5 ${rColor}`;
        }
        if (resol) {
            const sStat  = resol.status;
            const sColor = sStat === 'met' ? 'text-green-600' : sStat === 'breached' ? 'text-red-600' : 'text-blue-600';
            document.getElementById('slaLogStatResolutionVal').innerHTML =
                `<span class="${sColor}">${resol.actual_hours !== null ? slaLogFmtHHMM(resol.actual_hours) : '-'}</span>`;
            document.getElementById('slaLogStatResolutionStatus').textContent =
                `${SLA_LOG_STATUS_CFG[sStat]?.label || sStat} / ${resol.target_hours ?? '-'} jam target`;
            document.getElementById('slaLogStatResolutionStatus').className = `text-[10px] mt-0.5 ${sColor}`;
        }
        document.getElementById('slaLogStatWaitingVal').textContent =
            resol?.waiting_hours != null ? slaLogFmtHHMM(resol.waiting_hours) : '-';

        const ballCfg = {
            helpdesk: { label:'Helpdesk',        sub:'Waiting for agent'   },
            customer: { label:'Customer',        sub:'Waiting for customer'},
            sap:      { label:'SAP / 3rd Party', sub:'Escalated'           },
            meeting:  { label:'Meeting',         sub:'On hold - meeting'   },
        };
        const bc = ballCfg[d.ball_holder] || { label: d.ball_holder, sub: '' };
        document.getElementById('slaLogStatBallHolder').textContent    = bc.label;
        document.getElementById('slaLogStatBallHolderSub').textContent = bc.sub;
        document.getElementById('slaLogStatsBar').classList.remove('hidden');

        const events = d.events || [];
        if (!events.length) {
            document.getElementById('slaLogContent').innerHTML =
                '<p class="text-center text-gray-400 text-sm p-8">No SLA events recorded yet.</p>';
            return;
        }

        const rows = events.map(ev => {
            const cfg = SLA_LOG_EVENT_CFG[ev.event_type] || { icon:'fa-circle', color:'text-gray-400', bg:'bg-gray-100' };
            const waitBadge = ev.waiting_hours != null
                ? `<span class="text-[10px] font-semibold text-amber-700 bg-amber-50 px-2 py-0.5 rounded-full ml-1">${slaLogFmtHHMM(ev.waiting_hours)} wait</span>`
                : '';
            const respBadge = ev.response_hours != null
                ? `<span class="text-[10px] font-semibold text-blue-700 bg-blue-50 px-2 py-0.5 rounded-full ml-1">${slaLogFmtHHMM(ev.response_hours)} resp</span>`
                : '';
            const resBadge = ev.resolution_hours != null
                ? `<span class="text-[10px] font-semibold text-green-700 bg-green-50 px-2 py-0.5 rounded-full ml-1">${slaLogFmtHHMM(ev.resolution_hours)} res</span>`
                : '';
            const preview = ev.message_preview
                ? `<p class="text-[10px] text-gray-400 mt-1 italic truncate max-w-xs">"${slaLogEscHtml(ev.message_preview)}"</p>`
                : '';
            const ball = ev.ball_after
                ? `<span class="text-[10px] text-gray-500 bg-gray-100 px-1.5 py-0.5 rounded ml-1">→ ${slaLogEscHtml(ev.ball_after)}</span>`
                : '';

            return `<tr class="border-b border-gray-50 hover:bg-gray-50/50">
                <td class="px-4 py-3 text-[10px] text-gray-400 whitespace-nowrap">${slaLogFmtDT(ev.event_at)}</td>
                <td class="px-4 py-3">
                    <div class="flex items-center gap-2">
                        <span class="w-6 h-6 rounded-full ${cfg.bg} flex items-center justify-center flex-shrink-0">
                            <i class="fas ${cfg.icon} text-[9px] ${cfg.color}"></i>
                        </span>
                        <div>
                            <p class="text-xs font-medium text-gray-700">${slaLogEscHtml(ev.label || ev.event_type)}${ball}</p>
                            ${ev.sender_name ? `<p class="text-[10px] text-gray-400">${slaLogEscHtml(ev.sender_name)}</p>` : ''}
                            ${preview}
                        </div>
                    </div>
                </td>
                <td class="px-4 py-3 text-[10px] text-gray-500">${ev.jarvis_status ? `<span class="bg-gray-100 px-2 py-0.5 rounded font-mono">${slaLogEscHtml(ev.jarvis_status)}</span>` : '-'}</td>
                <td class="px-4 py-3">${waitBadge || '-'}</td>
                <td class="px-4 py-3">${respBadge || '-'}</td>
                <td class="px-4 py-3">${resBadge || '-'}</td>
                <td class="px-4 py-3 text-[10px] text-gray-400 max-w-[180px] truncate">${ev.notes ? slaLogEscHtml(ev.notes) : '-'}</td>
            </tr>`;
        }).join('');

        document.getElementById('slaLogContent').innerHTML = `
            <div class="overflow-x-auto">
            <table class="w-full text-xs">
                <thead>
                    <tr class="border-b border-gray-100 bg-gray-50/80 sticky top-0">
                        <th class="text-left px-4 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wider whitespace-nowrap">Waktu</th>
                        <th class="text-left px-4 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wider">Event</th>
                        <th class="text-left px-4 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wider whitespace-nowrap">Status Jarvis</th>
                        <th class="text-left px-4 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wider whitespace-nowrap">Waiting</th>
                        <th class="text-left px-4 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wider whitespace-nowrap">Response</th>
                        <th class="text-left px-4 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wider whitespace-nowrap">Resolution</th>
                        <th class="text-left px-4 py-2.5 text-[10px] font-semibold text-gray-400 uppercase tracking-wider">Notes</th>
                    </tr>
                </thead>
                <tbody>${rows}</tbody>
            </table>
            </div>`;
    } catch (e) {
        document.getElementById('slaLogContent').innerHTML =
            '<p class="text-center text-red-400 text-sm p-8">Failed to load SLA data.</p>';
    }
}
</script>
@endif

@if($can('ticket.shifting-log'))
{{-- ==================== LOG SHIFTING MODAL ====================
     Shortcut dari room chat - sumber data sama dengan Reporting > Log Shifting
     dan modal klik-kanan di list ticket (GET /api/reporting/log-shifting/{id}). --}}
<div id="logShiftingTicketModal" class="hidden fixed inset-0 bg-black/50 z-[70] items-center justify-center p-4">
    <div class="relative bg-white rounded-2xl shadow-2xl w-full max-w-3xl max-h-[85vh] flex flex-col overflow-hidden" onclick="event.stopPropagation()">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100 flex-shrink-0">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-lg bg-gray-100 flex items-center justify-center">
                    <i class="fas fa-exchange-alt text-gray-500 text-sm"></i>
                </div>
                <div>
                    <h3 class="text-sm font-semibold text-gray-800">Log Shifting</h3>
                    <p class="text-xs text-gray-400 mt-0.5">Ticket <span class="font-mono font-semibold text-gray-600">{{ $ticket->ticket_number }}</span></p>
                </div>
            </div>
            <div class="flex items-center gap-2">
                <button onclick="refreshLogShiftingTicketModal()" title="Refresh Log Shifting"
                    class="inline-flex items-center gap-1.5 text-xs text-gray-500 hover:text-gray-700 border border-gray-200 hover:border-gray-300 bg-white px-3 py-1.5 rounded-lg transition whitespace-nowrap">
                    <i class="fas fa-sync-alt text-xs" id="lstRefreshIcon"></i> Refresh
                </button>
                <button onclick="closeLogShiftingTicketModal()"
                    class="w-8 h-8 rounded-lg hover:bg-gray-100 flex items-center justify-center text-gray-400 hover:text-gray-600 transition">
                    <i class="fas fa-times text-sm"></i>
                </button>
            </div>
        </div>
        <div class="flex-1 overflow-auto">
            <table class="w-full text-xs border-collapse">
                <thead class="sticky top-0 bg-gray-50 z-10">
                    <tr>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide border-b border-gray-200 whitespace-nowrap">Date</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide border-b border-gray-200 whitespace-nowrap">Time</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide border-b border-gray-200">SLA Message</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide border-b border-gray-200 whitespace-nowrap">PIC</th>
                    </tr>
                </thead>
                <tbody id="lstModalBody">
                    <tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">Loading…</td></tr>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function lstEsc(str) {
    return String(str ?? '').replace(/[&<>"']/g, c => ({
        '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    }[c]));
}

function openLogShiftingTicketModal() {
    const modal = document.getElementById('logShiftingTicketModal');
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    document.body.style.overflow = 'hidden';
    _loadLogShiftingData();
}

function closeLogShiftingTicketModal() {
    const modal = document.getElementById('logShiftingTicketModal');
    modal.classList.add('hidden');
    modal.classList.remove('flex');
    document.body.style.overflow = '';
}

async function refreshLogShiftingTicketModal() {
    const icon = document.getElementById('lstRefreshIcon');
    icon?.classList.add('fa-spin');
    await _loadLogShiftingData();
    icon?.classList.remove('fa-spin');
}

async function _loadLogShiftingData() {
    const body = document.getElementById('lstModalBody');
    body.innerHTML = '<tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">Loading…</td></tr>';

    try {
        const res = await fetch(`/api/reporting/log-shifting/{{ $ticket->ticket_id }}`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin'
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message || 'Failed to load data');

        const messages = json.data.messages || [];
        if (!messages.length) {
            body.innerHTML = '<tr><td colspan="4" class="px-4 py-8 text-center text-gray-400">No SLA messages found for this ticket.</td></tr>';
            return;
        }

        body.innerHTML = messages.map(m => {
            const bubble  = m.bubble_date ? new Date(m.bubble_date) : null;
            const dateStr = bubble ? bubble.toLocaleDateString('id-ID', { day: '2-digit', month: 'short', year: 'numeric' }) : '-';
            const timeStr = bubble ? bubble.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', hour12: false }) + ' WIB' : '-';
            return `
            <tr class="border-b border-gray-100">
                <td class="px-3 py-2.5 text-gray-500 whitespace-nowrap">${dateStr}</td>
                <td class="px-3 py-2.5 text-gray-500 whitespace-nowrap">${timeStr}</td>
                <td class="px-3 py-2.5 text-gray-700 whitespace-pre-wrap">${lstEsc(m.sla_message || '-')}</td>
                <td class="px-3 py-2.5 text-gray-700 whitespace-nowrap">${m.sla_message_by ? lstEsc(m.sla_message_by) : '<span class="text-gray-300 italic">Unknown</span>'}</td>
            </tr>`;
        }).join('');
    } catch (e) {
        body.innerHTML = `<tr><td colspan="4" class="px-4 py-8 text-center text-red-500">${lstEsc(e.message)}</td></tr>`;
    }
}
</script>
@endif

{{-- ==================== DELIVERABLE MODAL ==================== --}}
<div id="deliverableModal" class="hidden fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-7xl mx-4 flex flex-col relative" style="max-height:94vh; min-height:70vh">

        {{-- Loading overlay (send to customer) --}}
        <div id="deliverableLoadingOverlay" class="hidden absolute inset-0 bg-white/80 backdrop-blur-sm rounded-2xl z-20 flex flex-col items-center justify-center gap-3">
            <svg class="animate-spin h-8 w-8 text-blue-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
            </svg>
            <p class="text-sm font-semibold text-blue-600">Sending to Customer...</p>
            <p class="text-xs text-gray-400">Please wait</p>
        </div>

        {{-- Header --}}
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200 shrink-0">
            <div class="min-w-0 pr-4">
                <h3 class="text-base font-bold text-gray-900">Deliverable Documents</h3>
                <p class="text-xs text-gray-400 mt-0.5 break-words">{{ $ticket->ticket_number }} - {{ $ticket->description }}</p>
            </div>
            <div class="flex items-center gap-3 shrink-0">
                <button onclick="openNewDocModal()"
                    class="inline-flex items-center justify-center px-5 py-2.5 primary-gradient hover:opacity-90 text-white text-sm font-semibold rounded-lg whitespace-nowrap transition">
                    New Document
                </button>
                <button onclick="closeDeliverableModal()"
                    class="w-9 h-9 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
        </div>

        {{-- Daftar semua tipe dokumen aktif (master Document Type): status
             Mandatory/Optional untuk tiket ini (default sesuai ticket type, bisa
             diubah per tiket kecuali oleh member tiket) dan apakah dokumennya
             sudah diupload. --}}
        <div id="delivChecklist" class="hidden px-6 py-4 border-b border-gray-100 shrink-0">
            <div class="flex items-center justify-between mb-3">
                <div class="min-w-0">
                    <span class="text-[11px] font-semibold text-gray-500 uppercase tracking-wide">Document Types</span>
                    <span id="delivReqSource" class="block text-[11px] text-gray-400 mt-0.5"></span>
                </div>
                <div class="flex items-center gap-2">
                    <span id="delivChecklistBadge" class="hidden items-center px-2 py-0.5 rounded-md text-[11px] font-semibold"></span>
                    <button id="delivReqResetBtn" type="button" onclick="resetDeliverableRequirements()"
                        class="hidden items-center gap-1 px-3 py-1.5 text-xs font-semibold text-gray-600 bg-white border border-gray-300 rounded-md hover:bg-gray-50 transition">
                        Reset to Default
                    </button>
                    <button id="delivReqEditBtn" type="button" onclick="setDelivReqEditing(true)"
                        class="hidden items-center gap-1 px-3 py-1.5 text-xs font-semibold text-gray-700 bg-white border border-gray-300 rounded-md hover:bg-gray-50 transition">
                        Edit Requirement
                    </button>
                    <button id="delivReqCancelBtn" type="button" onclick="setDelivReqEditing(false)"
                        class="hidden items-center px-3 py-1.5 text-xs font-semibold text-gray-600 bg-white border border-gray-300 rounded-md hover:bg-gray-50 transition">
                        Cancel
                    </button>
                    <button id="delivReqSaveBtn" type="button" onclick="saveDeliverableRequirements()"
                        class="hidden items-center px-3 py-1.5 text-xs font-semibold text-white primary-gradient rounded-md hover:opacity-90 transition">
                        Save
                    </button>
                </div>
            </div>
            <div class="overflow-hidden border border-gray-200 rounded-lg max-h-72 overflow-y-auto">
                <table class="w-full text-sm border-collapse">
                    <thead>
                        <tr class="bg-gray-50 border-b border-gray-200 sticky top-0">
                            <th class="px-4 py-2.5 text-left text-xs font-semibold text-gray-500 uppercase tracking-wide">Doc Type</th>
                            <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide w-32">Requirement</th>
                            <th class="px-4 py-2.5 text-center text-xs font-semibold text-gray-500 uppercase tracking-wide w-24">Uploaded</th>
                        </tr>
                    </thead>
                    <tbody id="delivChecklistItems" class="divide-y divide-gray-100"></tbody>
                </table>
            </div>
        </div>

        {{-- Bulk action bar (muncul saat ≥1 dokumen terpilih) --}}
        <div id="delivBulkBar" class="hidden items-center justify-between gap-3 px-6 py-2.5 bg-indigo-50 border-b border-indigo-100 shrink-0">
            <div class="flex items-center gap-3 text-xs">
                <span class="font-semibold text-gray-700">
                    <span id="delivBulkCount">0</span> selected
                </span>
                <button onclick="clearDelivSelection()" class="text-[11px] font-medium text-gray-400 hover:text-gray-600 underline">Clear</button>
            </div>
            <div class="flex items-center gap-2">
                <button onclick="bulkSendDeliverables()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-xs font-semibold rounded-lg transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 12L3.269 3.126A59.768 59.768 0 0121.485 12 59.77 59.77 0 013.27 20.876L5.999 12zm0 0h7.5"/>
                    </svg>
                    Send to Customer
                </button>
                <button onclick="bulkDeleteDeliverables()"
                    class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-lg transition">
                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    Delete
                </button>
            </div>
        </div>

        {{-- Table --}}
        <div class="overflow-auto flex-1 px-2">
            <table class="w-full text-xs border-collapse" id="deliverableTable">
                <thead class="sticky top-0 bg-white z-10">
                    <tr class="border-b border-gray-200">
                        <th class="px-3 py-2.5 w-9 text-center">
                            <input type="checkbox" id="delivSelectAll" onchange="toggleDelivSelectAll(this.checked)"
                                   title="Select all sendable documents"
                                   class="w-4 h-4 accent-red-600 cursor-pointer align-middle disabled:opacity-40 disabled:cursor-not-allowed">
                        </th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Upload Date</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Time</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap" style="min-width:90px">Doc Type</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide" style="min-width:200px">Description</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide" style="min-width:160px">File Name</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Status</th>
                        <th class="px-3 py-2.5 text-left font-semibold text-gray-500 uppercase tracking-wide whitespace-nowrap">Action</th>
                    </tr>
                </thead>
                <tbody id="deliverableBody">
                    <tr>
                        <td colspan="8" class="text-center py-10 text-gray-400">Loading...</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="px-6 py-3 border-t border-gray-100 text-[10px] text-gray-400 shrink-0" id="deliverableFooter"></div>
    </div>
</div>

{{-- ==================== NEW DOCUMENT MODAL ==================== --}}
<div id="newDocModal" class="hidden fixed inset-0 bg-black/60 z-[60] flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl mx-4 max-h-[90vh] flex flex-col">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 shrink-0">
            <h3 class="text-sm font-bold text-gray-900">New Documents</h3>
            <button onclick="closeNewDocModal()" class="w-7 h-7 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div class="px-5 py-4 overflow-y-auto flex-1">
            {{-- Satu baris per dokumen: Doc Type, File, Description (internal) --}}
            <div id="ndRows" class="space-y-3"></div>
            <button type="button" onclick="addNewDocRow()"
                class="mt-3 inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-semibold text-red-700 border border-red-200 rounded-lg hover:bg-red-50 transition">
                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Add Document
            </button>
            {{-- Error --}}
            <p id="ndError" class="hidden mt-3 text-xs text-red-600 font-medium"></p>
        </div>
        <div class="px-5 pb-5 pt-2 flex gap-2 shrink-0">
            <button onclick="submitNewDoc()" id="ndSubmitBtn"
                class="flex-1 bg-red-700 hover:bg-red-800 text-white text-sm font-semibold py-2.5 rounded-lg transition">
                Save Documents
            </button>
            <button onclick="closeNewDocModal()"
                class="px-4 py-2.5 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition">
                Cancel
            </button>
        </div>
    </div>
</div>

{{-- ==================== EDIT DELIVERABLE MODAL ==================== --}}
<div id="editDelivModal" class="hidden fixed inset-0 bg-black/60 z-[60] flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md mx-4 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
            <h3 class="text-sm font-bold text-gray-900">Edit Description</h3>
            <button onclick="closeEditDelivModal()" class="w-7 h-7 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>
        <div class="px-5 py-4 space-y-4">
            <input type="hidden" id="edDelivId">
            <div>
                <label class="text-xs font-semibold text-gray-600 mb-1 block">Description <span class="font-normal text-gray-400">(internal - not sent to customer)</span></label>
                <textarea id="edDescription" rows="5" placeholder="Internal note for this file..."
                    class="w-full px-3 py-2 border border-gray-300 rounded-lg text-sm resize-none focus:ring-2 focus:ring-red-400 focus:outline-none"></textarea>
            </div>
            <p id="edError" class="hidden text-xs text-red-600 font-medium"></p>
        </div>
        <div class="px-5 pb-5 flex gap-2">
            <button onclick="submitEditDeliv()" id="edSubmitBtn"
                class="flex-1 bg-red-700 hover:bg-red-800 text-white text-sm font-semibold py-2.5 rounded-lg transition">
                Save
            </button>
            <button onclick="closeEditDelivModal()"
                class="px-4 py-2.5 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition">
                Cancel
            </button>
        </div>
    </div>
</div>

{{-- ==================== EDIT INTERNAL NOTE MODAL ==================== --}}
<div id="editNoteModal" class="hidden fixed inset-0 bg-black/50 z-[70] flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-2xl w-full max-w-xl mx-4 flex flex-col" style="max-height:85vh">
        <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200 flex-shrink-0">
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center gap-1 text-[10px] bg-amber-200 text-amber-800 px-1.5 py-0.5 rounded font-semibold">
                    <svg class="w-2.5 h-2.5" fill="currentColor" viewBox="0 0 20 20"><path d="M17.414 2.586a2 2 0 00-2.828 0L7 10.172V13h2.828l7.586-7.586a2 2 0 000-2.828z"/><path fill-rule="evenodd" d="M2 6a2 2 0 012-2h4a1 1 0 010 2H4v10h10v-4a1 1 0 112 0v4a2 2 0 01-2 2H4a2 2 0 01-2-2V6z" clip-rule="evenodd"/></svg>
                    Edit Internal Note
                </span>
            </div>
            <button onclick="closeEditNoteModal()" class="w-7 h-7 flex items-center justify-center rounded-full hover:bg-gray-100 text-gray-400 hover:text-gray-600 transition">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>
        <div class="px-5 pt-4 pb-2 flex-1 overflow-y-auto">
            <div class="border border-gray-200 rounded-lg bg-white">
                <div id="editNoteEditorContainer" style="min-height:120px;max-height:260px;overflow-y:auto"></div>
            </div>
            {{-- Existing attachments --}}
            <div id="editNoteExistingAtts" class="mt-3 space-y-0.5"></div>
            {{-- New attachments --}}
            <div class="mt-3">
                <label class="block text-xs font-medium text-gray-600 mb-1">Add attachments</label>
                <input type="file" id="editNoteNewFiles" multiple
                    accept="image/*,.pdf,.doc,.docx,.xls,.xlsx,.txt,.zip,.rar,.csv"
                    class="block w-full text-xs text-gray-600 file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:text-xs file:font-semibold file:bg-amber-50 file:text-amber-700 hover:file:bg-amber-100 cursor-pointer">
            </div>
            <p class="mt-2 text-[11px] text-gray-400">Note: edit and delete are only available within <strong>10 minutes</strong> of posting.</p>
        </div>
        <div class="flex justify-end gap-2 px-5 py-4 border-t border-gray-200 flex-shrink-0">
            <button onclick="closeEditNoteModal()"
                class="px-4 py-2 text-sm text-gray-600 border border-gray-200 rounded-lg hover:bg-gray-50 transition">
                Cancel
            </button>
            <button id="editNoteSaveBtn" onclick="saveEditNote()"
                class="px-4 py-2 text-sm font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-lg transition disabled:opacity-50 disabled:cursor-not-allowed">
                Save
            </button>
        </div>
    </div>
</div>

<script>
// showConfirm() disediakan global oleh partials/confirm-modal.blade.php

// ==================== DELIVERABLE JS ====================
const DELIV_TICKET_ID = {{ $ticket->ticket_id }};
const CSRF = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';
let deliverableData = [];
let delivMandatoryTypes = [];   // doc_type mandatory yang berlaku untuk tiket ini
let delivIsCustomized = false;  // true = tiket punya pengaturan sendiri (bukan default ticket type)
let delivTicketType = null;     // ticket type, untuk keterangan "Default for ..."
let delivReqEditing = false;    // mode edit Requirement aktif
let delivCanConfigure = false;  // member tiket tidak boleh mengubah
let deliverableFolderUrl = null;

async function copyDeliverableFolderLink() {
    if (!deliverableFolderUrl) return;
    let ok = false;

    try {
        if (navigator.clipboard && window.isSecureContext) {
            await navigator.clipboard.writeText(deliverableFolderUrl);
            ok = true;
        }
    } catch (e) {
        ok = false;
    }

    if (!ok) {
        const ta = document.createElement('textarea');
        ta.value = deliverableFolderUrl;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.top = '-1000px';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try { ok = document.execCommand('copy'); } catch (e) { ok = false; }
        document.body.removeChild(ta);
    }

    const label = document.getElementById('delivCopyLinkLabel');
    if (label) {
        label.textContent = ok ? 'Copied!' : 'Press Ctrl+C';
        clearTimeout(window._delivCopyLinkTimer);
        window._delivCopyLinkTimer = setTimeout(() => { label.textContent = 'Copy Link'; }, 1800);
    }
}

async function shareDeliverableFolderLink() {
    if (!deliverableFolderUrl) return;

    if (navigator.share) {
        try {
            await navigator.share({
                title: 'Deliverable Documents - {{ $ticket->ticket_number }}',
                url: deliverableFolderUrl
            });
            return;
        } catch (e) {
            // User membatalkan share sheet atau API gagal - fallback ke copy link.
            if (e && e.name === 'AbortError') return;
        }
    }

    await copyDeliverableFolderLink();
}

// Doc Type dropdown dimuat dari master data (menu Management > Master Ticket
// Settings > Document Type), bukan hardcode lagi - lihat DeliverableDocumentTypeController.
let deliverableDocTypes       = [];
let deliverableDocTypesLoaded = false;

// Batas ukuran file deliverable (sinkron dengan validasi server: 100 MB).
const DELIV_MAX_FILE_BYTES = 100 * 1024 * 1024;

// Parse response API secara aman. Jika server membalas HTML (mis. halaman error
// 413/419/500 dari nginx/PHP saat file melebihi batas upload), `res.json()` akan
// melempar "Unexpected token '<'". Helper ini mengubahnya jadi pesan yang jelas.
async function delivParseJson(res) {
    const text = await res.text();
    try {
        return JSON.parse(text);
    } catch (_) {
        let msg;
        if (res.status === 413) {
            msg = 'File is too large for the server. Reduce the file size or contact an admin to raise the upload limit.';
        } else if (res.status === 419) {
            msg = 'Sesi kedaluwarsa. Muat ulang halaman lalu coba lagi.';
        } else if (res.status >= 500) {
            msg = `Server error (${res.status}). Coba lagi atau hubungi admin.`;
        } else {
            msg = `Respons server tidak valid (${res.status}).`;
        }
        throw new Error(msg);
    }
}

async function openDeliverableModal() {
    document.getElementById('deliverableModal').classList.remove('hidden');
    await loadDeliverables();
}

function closeDeliverableModal() {
    document.getElementById('deliverableModal').classList.add('hidden');
}

async function loadDeliverables() {
    document.getElementById('deliverableBody').innerHTML =
        `<tr><td colspan="8" class="text-center py-10 text-gray-400">Loading...</td></tr>`;
    document.getElementById('deliverableFooter').innerHTML = '';

    try {
        const res  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables`, {
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const json = await res.json();
        if (!json.success) throw new Error(json.message);
        deliverableData = json.data ?? [];
        delivMandatoryTypes = json.mandatory_types ?? [];
        delivIsCustomized = !!json.is_customized;
        delivTicketType = json.ticket_type ?? null;
        delivCanConfigure = !!json.can_configure;
        renderDeliverableTable(deliverableData);
        renderDeliverableChecklist(deliverableData);

        // Update badge
        const badge = document.getElementById('delivBadgeCount');
        if (deliverableData.length > 0) {
            badge.textContent = deliverableData.length;
            badge.classList.remove('hidden');
        } else {
            badge.classList.add('hidden');
        }

        const footer = document.getElementById('deliverableFooter');
        if (!json.has_folder) {
            footer.innerHTML = '<span class="text-orange-500">' + (json.folder_message || 'Folder belum siap untuk upload file.') + '</span>';
        } else if (json.folder_url) {
            deliverableFolderUrl = json.folder_url;
            footer.innerHTML = `
                <div class="flex items-center gap-2">
                    <a href="${json.folder_url}" target="_blank" rel="noopener"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 text-white text-[11px] font-semibold rounded-lg transition hover:opacity-90"
                       style="background-color: var(--primary-color);">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/>
                        </svg>
                        Open OneDrive Folder
                    </a>
                    <button type="button" onclick="copyDeliverableFolderLink()" id="delivCopyLinkBtn"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-gray-200 text-gray-600 text-[11px] font-semibold rounded-lg transition hover:bg-gray-50">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z"/>
                        </svg>
                        <span id="delivCopyLinkLabel">Copy Link</span>
                    </button>
                    <button type="button" onclick="shareDeliverableFolderLink()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 border border-gray-200 text-gray-600 text-[11px] font-semibold rounded-lg transition hover:bg-gray-50">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/>
                        </svg>
                        Share
                    </button>
                </div>`;
        } else {
            deliverableFolderUrl = null;
            footer.innerHTML = '';
        }
    } catch (e) {
        document.getElementById('deliverableBody').innerHTML =
            `<tr><td colspan="8" class="text-center py-8 text-red-500 text-xs">Failed to load: ${e.message}</td></tr>`;
    }
}

function renderDeliverableTable(data) {
    if (!data || data.length === 0) {
        document.getElementById('deliverableBody').innerHTML =
            `<tr><td colspan="8" class="text-center py-14 text-gray-400">
                <svg class="w-9 h-9 mx-auto mb-2 text-gray-200" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                </svg>
                No documents yet. Click <strong>+ New Document</strong> to add one.
            </td></tr>`;
        return;
    }

    const rows = data.map(d => {
        // Toleransi data lama: baris sebelum migrasi masih bisa bernilai "Sended".
        const isSent = d.status === 'Sent' || d.status === 'Sended';
        const statusCls = isSent
            ? 'bg-green-100 text-green-700'
            : 'bg-orange-100 text-orange-700';

        const fileCell = d.file_name
            ? (d.file_url
                ? `<a href="${escHtmlD(d.file_url)}" target="_blank" rel="noopener" class="text-blue-600 hover:underline truncate max-w-[160px] block">${escHtmlD(d.file_name)}</a>`
                : `<span class="text-gray-600 truncate max-w-[160px] block">${escHtmlD(d.file_name)}</span>`)
            : '<span class="text-gray-300">-</span>';

        const editBtn = !isSent
            ? `<button onclick="editDeliverable(${d.id})"
                class="text-[10px] text-amber-600 hover:text-amber-800 font-semibold border border-amber-200 px-1.5 py-0.5 rounded hover:bg-amber-50 transition">
                Edit</button>`
            : '';

        const sendBtn = !isSent
            ? `<button onclick="sendDeliverable(${d.id})"
                class="text-[10px] text-blue-600 hover:text-blue-800 font-semibold border border-blue-200 px-1.5 py-0.5 rounded hover:bg-blue-50 transition ml-1">
                Send to Customer</button>`
            : '';

        // Dokumen yang sudah dikirim ke customer tidak boleh dihapus.
        const delBtn = !isSent
            ? `<button onclick="deleteDeliverable(${d.id})"
                class="text-[10px] text-red-500 hover:text-red-700 font-semibold border border-red-200 px-1.5 py-0.5 rounded hover:bg-red-50 transition ml-1">
                Delete</button>`
            : '';

        // Hanya dokumen yang belum terkirim yang bisa dipilih (bulk send/delete).
        const checkCell = isSent
            ? `<td class="px-3 py-2 w-9"></td>`
            : `<td class="px-3 py-2 w-9 text-center">
                <input type="checkbox" class="deliv-row-check w-4 h-4 accent-red-600 cursor-pointer align-middle"
                       data-id="${d.id}" ${_selectedDelivIds.has(d.id) ? 'checked' : ''}
                       onchange="toggleDelivRow(${d.id}, this.checked)">
               </td>`;

        return `<tr class="border-b border-gray-100 hover:bg-gray-50/60">
            ${checkCell}
            <td class="px-3 py-2 text-gray-600 whitespace-nowrap">${escHtmlD(d.upload_date ?? '-')}</td>
            <td class="px-3 py-2 text-gray-600 whitespace-nowrap">${escHtmlD(d.upload_time ?? '-')}</td>
            <td class="px-3 py-2">
                <span class="inline-block bg-indigo-50 border border-indigo-100 text-indigo-700 text-[10px] font-semibold px-1.5 py-0.5 rounded">${escHtmlD(d.doc_type)}</span>
            </td>
            <td class="px-3 py-2 text-gray-700 max-w-[220px]">
                <span class="line-clamp-2">${d.description ? escHtmlD(d.description) : '<span class="text-gray-300">-</span>'}</span>
            </td>
            <td class="px-3 py-2">${fileCell}</td>
            <td class="px-3 py-2 whitespace-nowrap">
                <span class="text-[10px] font-semibold px-1.5 py-0.5 rounded ${statusCls}">${escHtmlD(d.status)}</span>
            </td>
            <td class="px-3 py-2 whitespace-nowrap">${editBtn}${sendBtn}${delBtn}</td>
        </tr>`;
    });

    document.getElementById('deliverableBody').innerHTML = rows.join('');

    // Buang id terpilih yang barisnya sudah tak ada lagi (mis. setelah terkirim/dihapus),
    // lalu segarkan bar & state select-all.
    const validIds = new Set(delivSelectableIds());
    _selectedDelivIds.forEach(id => { if (!validIds.has(id)) _selectedDelivIds.delete(id); });
    const selectAll = document.getElementById('delivSelectAll');
    if (selectAll) selectAll.disabled = validIds.size === 0;
    updateDelivBulkBar();
}

/**
 * Daftar semua tipe dokumen aktif dari master data (Management > Document
 * Type). Per tiket: kolom "Requirement" = Mandatory/Optional (dropdown bila
 * boleh diubah, teks bila tidak), "Uploaded" = Yes bila tiket ini punya minimal
 * satu dokumen dengan doc_type yang sama (case-insensitive), selain itu No.
 * Badge menghitung kelengkapan mandatory.
 */
async function renderDeliverableChecklist(data) {
    const section = document.getElementById('delivChecklist');
    await loadDeliverableDocTypes();
    if (!deliverableDocTypes.length) {
        section.classList.add('hidden');
        return;
    }

    const key = v => (v || '').trim().toUpperCase();
    const uploadedCounts = {};
    (data || []).forEach(d => {
        const k = key(d.doc_type);
        uploadedCounts[k] = (uploadedCounts[k] || 0) + 1;
    });
    const mandatory = new Set(delivMandatoryTypes.map(key));

    let mandatoryTotal = 0;
    let mandatoryDone  = 0;

    document.getElementById('delivChecklistItems').innerHTML = deliverableDocTypes.map(t => {
        const count = uploadedCounts[key(t.name)] || 0;
        const isMandatory = mandatory.has(key(t.name));
        if (isMandatory) {
            mandatoryTotal++;
            if (count > 0) mandatoryDone++;
        }

        // Default teks biasa; dropdown hanya saat mode edit (tombol Edit Requirement).
        const requirement = (delivCanConfigure && delivReqEditing)
            ? `<select class="deliv-req-select px-2 py-1.5 border border-gray-300 rounded-md text-sm bg-white focus:ring-2 focus:ring-red-400 focus:outline-none"
                    data-doc-type="${escHtmlD(t.name)}">
                    <option value="optional"${isMandatory ? '' : ' selected'}>Optional</option>
                    <option value="mandatory"${isMandatory ? ' selected' : ''}>Mandatory</option>
               </select>`
            : `<span class="${isMandatory ? 'text-red-700 font-semibold' : 'text-gray-500'}">${isMandatory ? 'Mandatory' : 'Optional'}</span>`;

        return `<tr class="${isMandatory && count === 0 ? 'bg-red-50/40' : ''}">
            <td class="px-4 py-2.5 font-medium text-gray-700">${escHtmlD(t.name)}</td>
            <td class="px-4 py-2.5 text-center">${requirement}</td>
            <td class="px-4 py-2.5 text-center font-semibold ${count > 0 ? 'text-green-600' : 'text-gray-400'}">${count > 0 ? 'Yes' : 'No'}</td>
        </tr>`;
    }).join('');

    const badge = document.getElementById('delivChecklistBadge');
    if (mandatoryTotal === 0) {
        badge.classList.add('hidden');
        badge.classList.remove('inline-flex');
    } else {
        const complete = mandatoryDone === mandatoryTotal;
        badge.className = 'inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold '
            + (complete ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800');
        badge.textContent = complete ? 'Complete' : `Incomplete: ${mandatoryDone}/${mandatoryTotal} mandatory`;
    }

    const show = (id, on) => {
        const el = document.getElementById(id);
        el.classList.toggle('hidden', !on);
        el.classList.toggle('inline-flex', on);
    };
    const source = document.getElementById('delivReqSource');
    source.textContent = delivIsCustomized
        ? 'Customized for this ticket'
        : (delivTicketType ? `Default for ${delivTicketType}` : 'No ticket type set');
    show('delivReqResetBtn',  delivCanConfigure && delivIsCustomized && !delivReqEditing);
    show('delivReqEditBtn',   delivCanConfigure && !delivReqEditing);
    show('delivReqCancelBtn', delivCanConfigure && delivReqEditing);
    show('delivReqSaveBtn',   delivCanConfigure && delivReqEditing);

    section.classList.remove('hidden');
}

function setDelivReqEditing(on) {
    delivReqEditing = on;
    renderDeliverableChecklist(deliverableData);
}

// Simpan seluruh pilihan dropdown sekaligus (server mengganti daftar mandatory
// tiket ini). Jika gagal, tetap di mode edit supaya pilihan tidak hilang.
async function saveDeliverableRequirements() {
    const mandatory = [...document.querySelectorAll('#delivChecklistItems .deliv-req-select')]
        .filter(el => el.value === 'mandatory')
        .map(el => el.dataset.docType);

    try {
        const res  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables/requirements`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ mandatory })
        });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to save requirement.');
        applyDelivRequirementsPayload(json, mandatory);
        delivReqEditing = false;
    } catch (e) {
        if (typeof showToast === 'function') showToast(e.message, 'error');
    }
    renderDeliverableChecklist(deliverableData);
}

// Respons simpan/reset membawa kondisi terbaru (mandatory berlaku, apakah customized).
function applyDelivRequirementsPayload(json, fallbackMandatory) {
    delivMandatoryTypes = json.mandatory_types ?? fallbackMandatory ?? [];
    delivIsCustomized = !!json.is_customized;
    if (json.ticket_type !== undefined) delivTicketType = json.ticket_type;
}

// Buang pengaturan tiket ini; kembali mengikuti default ticket type-nya.
async function resetDeliverableRequirements() {
    const label = delivTicketType ? `the default for ${delivTicketType}` : 'the default';
    if (!await showConfirm(`Reset this ticket's document requirements to ${label}?`, 'Reset to Default', 'primary')) return;

    try {
        const res  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables/requirements/reset`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const json = await res.json();
        if (!res.ok || !json.success) throw new Error(json.message || 'Failed to reset requirement.');
        applyDelivRequirementsPayload(json);
        delivReqEditing = false;
    } catch (e) {
        if (typeof showToast === 'function') showToast(e.message, 'error');
    }
    renderDeliverableChecklist(deliverableData);
}

// ── Bulk selection (Send/Delete beberapa dokumen sekaligus) ─────────────────
let _selectedDelivIds = new Set();

// ID dokumen yang boleh dipilih = yang BELUM terkirim ke customer.
function delivSelectableIds() {
    return (deliverableData || [])
        .filter(d => !(d.status === 'Sent' || d.status === 'Sended'))
        .map(d => d.id);
}

function toggleDelivRow(id, checked) {
    if (checked) _selectedDelivIds.add(id); else _selectedDelivIds.delete(id);
    updateDelivBulkBar();
}

function toggleDelivSelectAll(checked) {
    _selectedDelivIds = checked ? new Set(delivSelectableIds()) : new Set();
    document.querySelectorAll('#deliverableBody .deliv-row-check').forEach(cb => { cb.checked = checked; });
    updateDelivBulkBar();
}

function clearDelivSelection() {
    _selectedDelivIds.clear();
    document.querySelectorAll('#deliverableBody .deliv-row-check').forEach(cb => { cb.checked = false; });
    updateDelivBulkBar();
}

function updateDelivBulkBar() {
    const n = _selectedDelivIds.size;
    const countEl = document.getElementById('delivBulkCount');
    if (countEl) countEl.textContent = n;

    const bar = document.getElementById('delivBulkBar');
    if (bar) {
        bar.classList.toggle('hidden', n === 0);
        bar.classList.toggle('flex', n > 0);
    }

    // State checkbox "select all": checked penuh / indeterminate / kosong.
    const selectable = delivSelectableIds();
    const all = document.getElementById('delivSelectAll');
    if (all) {
        if (n === 0)                                     { all.checked = false; all.indeterminate = false; }
        else if (selectable.length > 0 && n >= selectable.length) { all.checked = true;  all.indeterminate = false; }
        else                                             { all.checked = false; all.indeterminate = true;  }
    }
}

async function bulkDeleteDeliverables() {
    const ids = [..._selectedDelivIds];
    if (ids.length === 0) return;
    if (!await showConfirm(`Delete ${ids.length} document${ids.length > 1 ? 's' : ''}? This cannot be undone.`, 'Delete Documents', 'danger')) return;

    const overlay = document.getElementById('deliverableLoadingOverlay');
    if (overlay) overlay.classList.remove('hidden');

    let ok = 0, fail = 0, lastErr = '';
    for (const id of ids) {
        try {
            const res  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables/${id}/delete`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
                credentials: 'same-origin',
            });
            const json = await delivParseJson(res);
            if (!json.success) throw new Error(json.message);
            ok++;
        } catch (e) { fail++; lastErr = e.message; }
    }

    _selectedDelivIds.clear();
    await loadDeliverables();
    if (overlay) overlay.classList.add('hidden');

    if (fail === 0)            showToast(`${ok} document${ok > 1 ? 's' : ''} deleted.`, 'success');
    else if (ok === 0)        showToast('Failed to delete: ' + lastErr, 'error');
    else                      showToast(`${ok} deleted, ${fail} failed.`, 'error');
}

// Bulk send: minta pilih status tiket dulu (sama seperti single send), lalu kirim
// tiap dokumen berurutan. Eksekusi sebenarnya di _doBulkSendDeliverables.
function bulkSendDeliverables() {
    if (_selectedDelivIds.size === 0) return;
    openDeliverableBulkStatusModal();
}

async function _doBulkSendDeliverables(chosenStatus, bodyText) {
    const ids = [..._selectedDelivIds];
    if (ids.length === 0) return;
    await _doSendDeliverables(ids, chosenStatus, bodyText);
    _selectedDelivIds.clear();
}

function escHtmlD(s) {
    if (s === null || s === undefined) return '';
    return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}

// â"€â"€ New Document modal â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€â"€
// Dimuat sekali lalu dicache - daftar tipe dokumen jarang berubah, jadi tidak
// perlu fetch ulang tiap kali modal dibuka.
async function loadDeliverableDocTypes() {
    if (deliverableDocTypesLoaded) return;
    try {
        const res  = await fetch('/api/deliverable-document-types?is_active=1', { credentials: 'same-origin' });
        const json = await res.json();
        deliverableDocTypes = json.success ? (json.data || []) : [];
    } catch (e) {
        deliverableDocTypes = [];
    }
    deliverableDocTypesLoaded = true;
}

// Baris dokumen di modal "New Documents". Tiap baris punya Doc Type, File, dan
// Description (catatan internal - tidak dikirim ke customer).
function ndDocTypeOptions() {
    return '<option value="" selected disabled hidden>Select Type</option>'
        + deliverableDocTypes.map(t => `<option value="${escHtmlD(t.name)}">${escHtmlD(t.name)}</option>`).join('');
}

function addNewDocRow() {
    const row = document.createElement('div');
    row.className = 'nd-row border border-gray-200 rounded-xl p-3 bg-gray-50/50';
    row.innerHTML = `
        <div class="grid grid-cols-1 sm:grid-cols-12 gap-x-3 gap-y-2.5 items-end">
            <div class="sm:col-span-4">
                <label class="text-[11px] font-semibold text-gray-600 mb-1 block">Doc Type <span class="text-red-500">*</span></label>
                <select class="nd-type w-full px-2.5 py-2 border border-gray-300 rounded-lg text-xs bg-white focus:ring-2 focus:ring-red-400 focus:outline-none">${ndDocTypeOptions()}</select>
            </div>
            <div class="sm:col-span-7">
                <label class="text-[11px] font-semibold text-gray-600 mb-1 block">File</label>
                <label class="nd-file-box cursor-pointer flex items-center gap-2 px-2.5 py-2 border border-dashed border-gray-300 rounded-lg bg-white hover:bg-gray-50 transition">
                    <input type="file" class="nd-file hidden" onchange="updateNewDocRowFile(this)">
                    <svg class="nd-file-icon w-3.5 h-3.5 text-gray-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>
                    </svg>
                    <span class="nd-file-name text-xs text-gray-400 truncate flex-1 min-w-0">Choose file...</span>
                    <button type="button" onclick="clearNewDocRowFile(this, event)" title="Remove file"
                        class="nd-file-clear hidden shrink-0 text-gray-400 hover:text-red-500 transition">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </label>
            </div>
            <div class="sm:col-span-1 flex sm:justify-end">
                <button type="button" onclick="removeNewDocRow(this)" title="Remove row"
                    class="nd-remove px-2 py-2 text-gray-400 hover:text-red-500 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                </button>
            </div>
            <div class="sm:col-span-12">
                <label class="text-[11px] font-semibold text-gray-600 mb-1 block">Description <span class="font-normal text-gray-400">(internal - not sent to customer)</span></label>
                <textarea rows="2" maxlength="1000" placeholder="Internal note for this file..."
                    class="nd-desc w-full px-2.5 py-2 border border-gray-300 rounded-lg text-xs resize-none bg-white focus:ring-2 focus:ring-red-400 focus:outline-none"></textarea>
            </div>
        </div>
        <p class="nd-row-status hidden mt-2 text-[11px] font-medium"></p>`;
    document.getElementById('ndRows').appendChild(row);
    refreshNewDocRemoveButtons();
}

function removeNewDocRow(btn) {
    btn.closest('.nd-row')?.remove();
    refreshNewDocRemoveButtons();
}

// Minimal satu baris selalu ada - tombol hapus disembunyikan bila tinggal satu.
function refreshNewDocRemoveButtons() {
    const rows = document.querySelectorAll('#ndRows .nd-row');
    rows.forEach(r => r.querySelector('.nd-remove').classList.toggle('invisible', rows.length === 1));
}

// File terpilih → kotak berubah dari garis putus-putus abu-abu menjadi border hijau
// solid dengan ikon centang dan nama file tebal, supaya jelas beda dengan yang kosong.
function updateNewDocRowFile(input) {
    const f    = input.files[0];
    const box  = input.closest('.nd-file-box');
    const name = box.querySelector('.nd-file-name');
    const icon = box.querySelector('.nd-file-icon');
    name.textContent = f ? f.name : 'Choose file...';
    name.title       = f ? f.name : '';
    name.classList.toggle('text-gray-400', !f);
    name.classList.toggle('text-green-800', !!f);
    name.classList.toggle('font-semibold', !!f);
    icon.classList.toggle('text-gray-400', !f);
    icon.classList.toggle('text-green-600', !!f);
    icon.innerHTML = f
        ? '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/>'
        : '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>';
    box.classList.toggle('border-dashed', !f);
    box.classList.toggle('border-gray-300', !f);
    box.classList.toggle('bg-white', !f);
    box.classList.toggle('border-green-500', !!f);
    box.classList.toggle('bg-green-50', !!f);
    box.querySelector('.nd-file-clear').classList.toggle('hidden', !f);
}

function clearNewDocRowFile(btn, ev) {
    ev.preventDefault();   // jangan buka dialog pilih file (tombol ada di dalam <label>)
    ev.stopPropagation();
    const input = btn.closest('.nd-file-box').querySelector('.nd-file');
    input.value = '';
    updateNewDocRowFile(input);
}

function refreshNewDocTypeOptions() {
    document.querySelectorAll('#ndRows .nd-type').forEach(sel => {
        const current = sel.value;
        sel.innerHTML = ndDocTypeOptions();
        if (current) sel.value = current;
    });
}

function openNewDocModal() {
    document.getElementById('ndRows').innerHTML = '';
    addNewDocRow();
    document.getElementById('ndError').classList.add('hidden');
    document.getElementById('ndSubmitBtn').disabled = false;
    document.getElementById('ndSubmitBtn').textContent = 'Save Documents';
    document.getElementById('newDocModal').classList.remove('hidden');
    // Opsi Doc Type dimuat sekali lalu dicache; isi ulang baris setelah termuat.
    loadDeliverableDocTypes().then(refreshNewDocTypeOptions);
}

function closeNewDocModal() {
    document.getElementById('newDocModal').classList.add('hidden');
}

// Upload file langsung ke Graph dalam potongan (chunked), bypass server Laravel
// sepenuhnya untuk byte file-nya - lihat createUploadSession() di
// TicketDeliverableController untuk alasannya (batas post_max_size PHP & 4 MB
// simple-PUT Graph).
async function _deliverableUploadChunked(uploadUrl, file, onProgress) {
    const CHUNK = 5 * 1024 * 1024; // 5 MB per chunk
    let start  = 0;
    let itemId = null;

    while (start < file.size) {
        const end   = Math.min(start + CHUNK, file.size);
        const chunk = file.slice(start, end);

        const res = await fetch(uploadUrl, {
            method: 'PUT',
            headers: {
                'Content-Range': `bytes ${start}-${end - 1}/${file.size}`,
                'Content-Type': file.type || 'application/octet-stream',
            },
            body: chunk,
        });

        if (res.status === 202) {
            onProgress(Math.round(end / file.size * 95));
        } else if (res.status === 200 || res.status === 201) {
            const data = await res.json();
            itemId = data.id;
            onProgress(100);
        } else {
            const errText = await res.text();
            throw new Error(`OneDrive upload failed (${res.status}): ${errText}`);
        }

        start = end;
    }

    return itemId;
}

// Upload + simpan satu baris dokumen. Mengembalikan tanpa error bila sukses.
async function _saveNewDocRow(rowEl, submitBtn, label) {
    const docType     = rowEl.querySelector('.nd-type').value.trim();
    const description = rowEl.querySelector('.nd-desc').value.trim();
    const file        = rowEl.querySelector('.nd-file').files[0];

    let onedriveItemId = null;

    if (file) {
        // Step 1: minta upload session (tidak membawa byte file - request kecil).
        submitBtn.textContent = `${label} Preparing upload…`;
        const sessionRes  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables/upload-session`, {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
            credentials: 'same-origin',
            body: JSON.stringify({ file_name: file.name }),
        });
        const sessionJson = await delivParseJson(sessionRes);
        if (!sessionJson.success) throw new Error(sessionJson.message);

        // Step 2: upload file langsung ke OneDrive (chunked).
        onedriveItemId = await _deliverableUploadChunked(sessionJson.upload_url, file, pct => {
            submitBtn.textContent = `${label} Uploading… ${pct}%`;
        });
        if (!onedriveItemId) throw new Error('Upload completed but no item ID returned.');
    }

    // Step 3: simpan metadata dokumen (server buat share link kalau ada file).
    submitBtn.textContent = `${label} Saving…`;
    const body = { doc_type: docType };
    if (description) body.description = description;
    if (onedriveItemId) {
        body.onedrive_item_id = onedriveItemId;
        body.file_name        = file.name;
    }

    const res  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json', 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    const json = await delivParseJson(res);
    if (!json.success) throw new Error(json.message);
}

async function submitNewDoc() {
    const rows  = [...document.querySelectorAll('#ndRows .nd-row')];
    const errEl = document.getElementById('ndError');
    errEl.classList.add('hidden');

    // Validasi semua baris dulu sebelum ada yang diupload.
    const invalid = [];
    rows.forEach((row, i) => {
        const statusEl = row.querySelector('.nd-row-status');
        statusEl.classList.add('hidden');
        const file = row.querySelector('.nd-file').files[0];
        const problem = !row.querySelector('.nd-type').value.trim() ? 'Please select a Doc Type.'
            : (file && file.size > DELIV_MAX_FILE_BYTES)
                ? `File is too large (${(file.size / 1024 / 1024).toFixed(1)} MB). Maximum 100 MB.`
                : null;
        if (problem) {
            statusEl.textContent = problem;
            statusEl.className = 'nd-row-status mt-2 text-[11px] font-medium text-red-600';
            invalid.push(i + 1);
        }
    });
    if (invalid.length) {
        errEl.textContent = `Please fix row ${invalid.join(', ')} before saving.`;
        errEl.classList.remove('hidden');
        return;
    }

    const submitBtn = document.getElementById('ndSubmitBtn');
    submitBtn.disabled = true;

    // Simpan berurutan; baris yang sudah berhasil dihapus dari modal supaya bila ada
    // yang gagal, "Save" ulang tidak menggandakan dokumen yang sudah tersimpan.
    let saved = 0;
    try {
        for (let i = 0; i < rows.length; i++) {
            const label = rows.length > 1 ? `(${i + 1}/${rows.length})` : '';
            try {
                await _saveNewDocRow(rows[i], submitBtn, label);
            } catch (e) {
                const statusEl = rows[i].querySelector('.nd-row-status');
                statusEl.textContent = 'Error: ' + e.message;
                statusEl.className = 'nd-row-status mt-2 text-[11px] font-medium text-red-600';
                errEl.textContent = saved > 0
                    ? `${saved} of ${rows.length} saved. Row ${i + 1} failed - fix it and save again.`
                    : `Row ${i + 1} failed: ${e.message}`;
                errEl.classList.remove('hidden');
                showToast('Upload failed: ' + e.message, 'error');
                return;
            }
            rows[i].remove();
            saved++;
        }

        closeNewDocModal();
        showToast(`${saved} document${saved > 1 ? 's' : ''} saved successfully.`, 'success');
    } finally {
        if (saved > 0) await loadDeliverables();
        refreshNewDocRemoveButtons();
        submitBtn.disabled = false;
        submitBtn.textContent = 'Save Documents';
    }
}

// Klik "Send to Customer" → wajib pilih status tiket dulu lewat modal (mirror alur reply
// yang mengirim pesan ke email). Dokumen baru dikirim setelah status dipilih.
function sendDeliverable(id) {
    openDeliverableStatusModal(id);
}

// Pengiriman sebenarnya, dipanggil oleh confirmSendWithStatus setelah status dipilih.
function _doSendDeliverable(id, chosenStatus, bodyText) {
    return _doSendDeliverables([id], chosenStatus, bodyText);
}

// Kirim satu atau beberapa dokumen sekaligus → SATU bubble chat / SATU email.
// `bodyText` hanya diteruskan ke email/bubble, tidak disimpan di database.
async function _doSendDeliverables(ids, chosenStatus, bodyText) {
    // Ambil To/Cc dari kolom composer reply (sama seperti kirim pesan biasa) agar dokumen
    // dikirim ke alamat yang diisi user, BUKAN email ticket default. Commit dulu input yang
    // belum ter-Enter supaya nilai terakhir yang diketik ikut terkirim.
    if (typeof commitToInput === 'function') commitToInput();
    if (typeof commitCcInput === 'function') commitCcInput();
    const toList = (typeof toEmails !== 'undefined' && Array.isArray(toEmails)) ? toEmails : [];
    const ccListSend = (typeof ccEmails !== 'undefined' && Array.isArray(ccEmails)) ? ccEmails : [];

    const overlay = document.getElementById('deliverableLoadingOverlay');
    if (overlay) overlay.classList.remove('hidden');
    try {
        const res  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables/send`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': CSRF,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            credentials: 'same-origin',
            body: JSON.stringify({
                ids,
                body_text: bodyText || null,
                ticket_status: chosenStatus || null,
                to_emails: toList,
                cc_emails: ccListSend,
            }),
        });
        const json = await delivParseJson(res);
        if (!json.success) throw new Error(json.message);
        // Sinkronkan badge/label status tiket (header, panel properties, sidebar) tanpa reload.
        if (chosenStatus && typeof updateStatusUI === 'function') updateStatusUI(chosenStatus);
        await loadDeliverables();
        // Muat ulang chat agar bubble deliverable + status email (termasuk "Tidak terkirim") ikut update.
        if (typeof loadMessages === 'function') { try { await loadMessages(); } catch (_) {} }
        const n = ids.length;
        if (json.email_failed) {
            // Dokumen tersimpan & masuk chat, tapi EMAIL ke customer gagal → peringatan, bukan sukses.
            showToast(json.email_error || 'Document saved, but the email to the customer could not be delivered.', 'error');
        } else {
            showToast(`${n} document${n > 1 ? 's' : ''} sent to customer.`, 'success');
        }
    } catch (e) {
        showDelivError(e.message);
        showToast('Failed to send: ' + e.message, 'error');
    } finally {
        if (overlay) overlay.classList.add('hidden');
    }
}

async function deleteDeliverable(id) {
    if (!await showConfirm('Delete this deliverable document? This cannot be undone.', 'Delete Document', 'danger')) return;
    try {
        const res  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables/${id}/delete`, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': CSRF,
                'Accept': 'application/json',
            },
            credentials: 'same-origin',
        });
        const json = await delivParseJson(res);
        if (!json.success) throw new Error(json.message);
        await loadDeliverables();
        showToast('Document deleted.', 'success');
    } catch (e) {
        showDelivError(e.message);
        showToast('Failed to delete: ' + e.message, 'error');
    }
}

// ── Edit description ─────────────────────────────────────────────────
function editDeliverable(id) {
    const d = deliverableData.find(x => x.id === id);
    if (!d) return;
    document.getElementById('edDelivId').value = id;
    document.getElementById('edDescription').value = d.description ?? '';
    document.getElementById('edError').classList.add('hidden');
    const btn = document.getElementById('edSubmitBtn');
    btn.disabled = false;
    btn.textContent = 'Save';
    document.getElementById('editDelivModal').classList.remove('hidden');
}

function closeEditDelivModal() {
    document.getElementById('editDelivModal').classList.add('hidden');
}

async function submitEditDeliv() {
    const id        = parseInt(document.getElementById('edDelivId').value);
    const description = document.getElementById('edDescription').value.trim();
    const errEl     = document.getElementById('edError');
    const submitBtn = document.getElementById('edSubmitBtn');

    errEl.classList.add('hidden');
    submitBtn.disabled = true;
    submitBtn.textContent = 'Saving…';

    try {
        const res = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables/${id}`, {
            method: 'PATCH',
            headers: {
                'X-CSRF-TOKEN': CSRF,
                'Accept': 'application/json',
                'Content-Type': 'application/json',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ description }),
        });
        const json = await delivParseJson(res);
        if (!json.success) throw new Error(json.message);

        const idx = deliverableData.findIndex(x => x.id === id);
        if (idx !== -1) deliverableData[idx] = json.data;
        renderDeliverableTable(deliverableData);

        closeEditDelivModal();
        showToast('Description updated.', 'success');
    } catch (e) {
        errEl.textContent = 'Error: ' + e.message;
        errEl.classList.remove('hidden');
    } finally {
        submitBtn.disabled = false;
        submitBtn.textContent = 'Save';
    }
}

// Intentionally no backdrop-click-to-close - only the X button closes this modal.

// Tampilkan error di footer modal deliverable (non-blocking)
function showDelivError(msg) {
    const el = document.getElementById('deliverableFooter');
    if (!el) return;
    el.innerHTML = `<span class="text-red-600 font-medium">âš  ${msg}</span>`;
    setTimeout(() => { if (el.querySelector('.text-red-600')) el.innerHTML = ''; }, 5000);
}

// Intentionally no backdrop-click-to-close on any deliverable modal - they
// should only be dismissed via their own close controls (X / Cancel), never
// by an accidental click outside.

// Load badge on page load
(async () => {
    try {
        const res  = await fetch(`/api/tickets/${DELIV_TICKET_ID}/deliverables`, {
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' },
            credentials: 'same-origin'
        });
        const json = await res.json();
        if (json.success && (json.data ?? []).length > 0) {
            const badge = document.getElementById('delivBadgeCount');
            badge.textContent = json.data.length;
            badge.classList.remove('hidden');
        }
    } catch {}
})();

// ==================== GLOBAL MODAL BODY-SCROLL LOCK ====================
// Setiap modal di halaman ini di-toggle lewat class "hidden" pada elemen
// id-nya berakhiran "Modal". Daripada menambal body.style.overflow di tiap
// fungsi open/close satu-satu, MutationObserver ini mengamati class semua
// modal sekaligus - begitu ada modal yang tampil, scroll body dikunci; begitu
// tidak ada modal yang terbuka sama sekali, scroll body dikembalikan.
(function () {
    const modals = Array.from(document.querySelectorAll('[id$="Modal"]'));
    if (!modals.length) return;

    function syncBodyScrollLock() {
        const anyOpen = modals.some(m => !m.classList.contains('hidden'));
        document.body.style.overflow = anyOpen ? 'hidden' : '';
    }

    const observer = new MutationObserver(syncBodyScrollLock);
    modals.forEach(m => observer.observe(m, { attributes: true, attributeFilter: ['class'] }));
    syncBodyScrollLock();
})();
</script>

@endsection



