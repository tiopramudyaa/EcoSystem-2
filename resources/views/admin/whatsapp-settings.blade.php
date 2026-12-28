@extends('dashboard')

@section('title', 'WhatsApp Settings')
@section('page-title', 'WhatsApp Settings')
@section('page-subtitle', 'Send helpdesk follow-up messages to WhatsApp groups through Fonnte')

{{-- Gaya ditulis di sini (kelas wa-*) supaya tidak perlu build ulang CSS. Warna aksen
     mengikuti --primary-rgb (Settings > Appearance / tema musiman), dark mode lewat .wa-dark. --}}
@push('styles')
<style>
    .wa {
        --wa-accent: rgb(var(--primary-rgb, 153, 27, 27));
        --wa-accent-dark: rgb(var(--primary-dark-rgb, 127, 29, 29));
        --wa-tint: rgba(var(--primary-rgb, 153, 27, 27), .08);
        --wa-ring: rgba(var(--primary-rgb, 153, 27, 27), .18);
        --wa-card: #fff; --wa-soft: #f9fafb; --wa-line: #e5e7eb; --wa-text: #111827; --wa-muted: #6b7280;
        --wa-ok-bg: #dcfce7; --wa-ok: #166534; --wa-warn-bg: #fef3c7; --wa-warn: #92400e;
        --wa-bad-bg: #fee2e2; --wa-bad: #991b1b; --wa-info-bg: #dbeafe; --wa-info: #1e40af;
        --wa-chat: #efe7dd; --wa-bubble: #d9fdd3; --wa-bubble-text: #111b21; --wa-link: #027eb5;
        color: var(--wa-text); display: flex; flex-direction: column; gap: 16px; padding-bottom: 72px;
    }
    .wa.wa-dark {
        --wa-card: #1f2937; --wa-soft: #111827; --wa-line: #374151; --wa-text: #f3f4f6; --wa-muted: #9ca3af;
        --wa-tint: rgba(var(--primary-rgb, 153, 27, 27), .22);
        --wa-ok-bg: rgba(34,197,94,.18); --wa-ok: #86efac; --wa-warn-bg: rgba(245,158,11,.18); --wa-warn: #fcd34d;
        --wa-bad-bg: rgba(239,68,68,.20); --wa-bad: #fca5a5; --wa-info-bg: rgba(59,130,246,.20); --wa-info: #93c5fd;
        --wa-chat: #0b141a; --wa-bubble: #005c4b; --wa-bubble-text: #e9edef; --wa-link: #53bdeb;
    }
    .wa button, .wa input, .wa textarea, .wa select { font-family: inherit; }
    .wa [hidden] { display: none !important; }
    .wa-card { background: var(--wa-card); border: 1px solid var(--wa-line); border-radius: 14px; box-shadow: 0 1px 2px rgba(0,0,0,.05); }
    .wa-pad { padding: 20px; }
    .wa-muted { color: var(--wa-muted); font-size: 12px; line-height: 1.6; }
    .wa-alert { display: flex; gap: 10px; align-items: flex-start; border-radius: 12px; padding: 12px 16px; font-size: 13px; line-height: 1.6; }
    .wa-alert ul { margin: 0; padding-left: 18px; list-style: disc; }
    .wa-alert.bad { background: var(--wa-bad-bg); color: var(--wa-bad); }
    .wa-alert.warn { background: var(--wa-warn-bg); color: var(--wa-warn); }

    /* Ringkasan status */
    .wa-hero { display: flex; flex-wrap: wrap; gap: 16px; align-items: center; justify-content: space-between; }
    .wa-hero-main { display: flex; gap: 14px; align-items: center; min-width: 0; }
    .wa-logo { width: 48px; height: 48px; flex: none; border-radius: 14px; display: grid; place-items: center; font-size: 24px; color: #fff; background: linear-gradient(135deg, var(--wa-accent-dark), var(--wa-accent)); }
    .wa-hero h2 { margin: 0; font-size: 16px; font-weight: 700; }
    .wa-switch { display: flex; align-items: center; gap: 12px; cursor: pointer; font-size: 13px; font-weight: 600; }
    .wa-switch input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .wa-track { width: 46px; height: 26px; flex: none; border-radius: 999px; background: #9ca3af; position: relative; transition: background .2s; }
    .wa-track::after { content: ''; position: absolute; top: 3px; left: 3px; width: 20px; height: 20px; border-radius: 50%; background: #fff; transition: transform .2s; }
    .wa-switch input:checked + .wa-track { background: var(--wa-accent); }
    .wa-switch input:checked + .wa-track::after { transform: translateX(20px); }
    .wa-switch input:focus-visible + .wa-track { box-shadow: 0 0 0 3px var(--wa-ring); }
    .wa-switch input:disabled ~ * { opacity: .5; cursor: not-allowed; }
    .wa-checklist { display: flex; flex-wrap: wrap; gap: 8px; width: 100%; border-top: 1px solid var(--wa-line); padding-top: 14px; }
    .wa-check-item { display: inline-flex; align-items: center; gap: 7px; padding: 6px 12px; border-radius: 999px; font-size: 12px; font-weight: 600; text-decoration: none; background: var(--wa-warn-bg); color: var(--wa-warn); }
    .wa-check-item.done { background: var(--wa-ok-bg); color: var(--wa-ok); }

    .wa-pill { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 11px; font-weight: 700; background: var(--wa-soft); color: var(--wa-muted); white-space: nowrap; }
    .wa-pill.ok { background: var(--wa-ok-bg); color: var(--wa-ok); }
    .wa-pill.warn { background: var(--wa-warn-bg); color: var(--wa-warn); }
    .wa-pill.bad { background: var(--wa-bad-bg); color: var(--wa-bad); }
    .wa-pill.info { background: var(--wa-info-bg); color: var(--wa-info); }

    .wa-grid { display: grid; grid-template-columns: minmax(0, 1fr); gap: 16px; align-items: start; }
    @media (min-width: 1200px) { .wa-grid { grid-template-columns: minmax(0, 1fr) 360px; } }
    .wa-col { display: flex; flex-direction: column; gap: 16px; min-width: 0; }
    .wa-step { scroll-margin-top: 96px; }
    .wa-step-head { display: flex; gap: 12px; align-items: flex-start; margin-bottom: 16px; }
    .wa-num { width: 28px; height: 28px; flex: none; border-radius: 50%; display: grid; place-items: center; font-size: 13px; font-weight: 700; background: var(--wa-tint); color: var(--wa-accent); }
    .wa-dark .wa-num { color: #fff; }
    .wa-step h3 { margin: 0 0 2px; font-size: 14px; font-weight: 700; }

    .wa-input { width: 100%; box-sizing: border-box; border: 1px solid var(--wa-line); border-radius: 10px; padding: 9px 12px; font-size: 13px; background: var(--wa-card); color: var(--wa-text); }
    .wa-input:focus { outline: none; border-color: var(--wa-accent); box-shadow: 0 0 0 3px var(--wa-ring); }
    .wa-label { display: block; margin-bottom: 5px; font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--wa-muted); }
    .wa-row { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .wa-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 8px 14px; border-radius: 10px; border: 1px solid var(--wa-line); background: var(--wa-card); color: var(--wa-text); font-size: 12px; font-weight: 600; cursor: pointer; text-decoration: none; }
    .wa-btn:hover:not(:disabled) { border-color: var(--wa-accent); }
    .wa-btn:focus-visible { outline: none; box-shadow: 0 0 0 3px var(--wa-ring); }
    .wa-btn:disabled { opacity: .5; cursor: not-allowed; }
    .wa-btn.primary { background: var(--wa-accent); border-color: var(--wa-accent); color: #fff; }
    .wa-btn.primary:hover:not(:disabled) { background: var(--wa-accent-dark); }
    .wa-btn.link { border: 0; background: none; padding: 4px 6px; color: var(--wa-muted); text-decoration: underline; }

    .wa-box { margin-top: 12px; padding: 12px 14px; border-radius: 12px; background: var(--wa-soft); border: 1px solid var(--wa-line); }
    .wa-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(120px, 1fr)); gap: 10px; }
    .wa-facts b { display: block; font-size: 13px; color: var(--wa-text); word-break: break-word; }

    .wa-list { max-height: 260px; overflow-y: auto; border: 1px solid var(--wa-line); border-radius: 12px; margin-top: 8px; }
    .wa-item { display: flex; align-items: center; gap: 10px; width: 100%; box-sizing: border-box; padding: 9px 12px; border: 0; border-bottom: 1px solid var(--wa-line); background: none; color: var(--wa-text); font-size: 13px; text-align: left; cursor: pointer; }
    .wa-item:last-child { border-bottom: 0; }
    .wa-item:hover { background: var(--wa-soft); }
    .wa-item.on { background: var(--wa-tint); }
    .wa-item input { width: 16px; height: 16px; flex: none; accent-color: var(--wa-accent); }
    .wa-item .grow { flex: 1; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .wa-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 10px; }
    .wa-chip { display: inline-flex; align-items: center; gap: 8px; padding: 5px 6px 5px 12px; border-radius: 999px; background: var(--wa-tint); font-size: 12px; font-weight: 600; }
    .wa-chip button { width: 18px; height: 18px; border: 0; border-radius: 50%; cursor: pointer; background: var(--wa-card); color: var(--wa-text); line-height: 1; }

    .wa-chat { background: var(--wa-chat); border-radius: 12px; padding: 16px 12px; min-height: 140px; }
    .wa-bubble { background: var(--wa-bubble); color: var(--wa-bubble-text); border-radius: 0 12px 12px 12px; padding: 9px 12px; font-size: 13px; line-height: 1.55; white-space: pre-wrap; word-break: break-word; box-shadow: 0 1px 1px rgba(0,0,0,.12); }
    .wa-bubble .url { color: var(--wa-link); text-decoration: underline; }

    .wa-table { width: 100%; border-collapse: collapse; font-size: 13px; }
    .wa-table th { text-align: left; padding: 9px 16px; background: var(--wa-soft); color: var(--wa-muted); font-size: 11px; text-transform: uppercase; letter-spacing: .04em; }
    .wa-table td { padding: 10px 16px; border-top: 1px solid var(--wa-line); vertical-align: top; }
    .wa-filter { padding: 5px 12px; border-radius: 999px; border: 1px solid var(--wa-line); background: none; color: var(--wa-muted); font-size: 12px; font-weight: 600; cursor: pointer; }
    .wa-filter.on { background: var(--wa-accent); border-color: var(--wa-accent); color: #fff; }
    .wa-empty { padding: 28px 16px; text-align: center; }

    .wa-route { border: 1px solid var(--wa-line); border-radius: 12px; margin-top: 10px; overflow: hidden; }
    .wa-route-head { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; padding: 8px 10px; background: var(--wa-soft); }
    .wa-route-toggle { flex: 1; min-width: 180px; display: flex; gap: 10px; align-items: center; border: 0; background: none; padding: 4px 2px; cursor: pointer; text-align: left; color: var(--wa-text); }
    .wa-route-toggle > span { min-width: 0; }
    .wa-route-title { display: block; font-size: 13px; font-weight: 700; }
    .wa-route-summary { display: block; font-size: 12px; color: var(--wa-muted); overflow-wrap: anywhere; }
    .wa-route-toggle i { transition: transform .2s; color: var(--wa-muted); }
    .wa-route.open .wa-route-toggle i { transform: rotate(90deg); }
    .wa-route-body { display: none; padding: 14px; border-top: 1px solid var(--wa-line); }
    .wa-route.open .wa-route-body { display: block; }
    .wa-seg { display: inline-flex; flex-wrap: wrap; gap: 4px; padding: 4px; border-radius: 12px; background: var(--wa-soft); border: 1px solid var(--wa-line); }
    .wa-seg label { position: relative; cursor: pointer; }
    .wa-seg input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .wa-seg span { display: block; padding: 6px 12px; border-radius: 9px; font-size: 12px; font-weight: 600; color: var(--wa-muted); }
    .wa-seg input:checked + span { background: var(--wa-accent); color: #fff; }
    .wa-seg input:focus-visible + span { box-shadow: 0 0 0 3px var(--wa-ring); }

    .wa-emoji { margin-top: 8px; padding: 10px 12px; border: 1px solid var(--wa-line); border-radius: 12px; background: var(--wa-soft); max-height: 220px; overflow-y: auto; }
    .wa-emoji-grid { display: flex; flex-wrap: wrap; gap: 2px; margin-bottom: 8px; }
    .wa-emoji-grid button { width: 34px; height: 34px; border: 0; border-radius: 8px; background: none; font-size: 20px; line-height: 1; cursor: pointer; }
    .wa-emoji-grid button:hover, .wa-emoji-grid button:focus-visible { background: var(--wa-tint); outline: none; }

    .wa-cover { font-size: 12px; line-height: 1.6; }
    .wa-cover > div { padding: 8px 0; border-bottom: 1px solid var(--wa-line); overflow-wrap: anywhere; }
    .wa-cover > div:last-child { border-bottom: 0; }

    .wa-savebar { position: fixed; left: 50%; bottom: 18px; transform: translateX(-50%); z-index: 40; display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 12px; width: max-content; max-width: calc(100vw - 32px); box-sizing: border-box; padding: 10px 14px 10px 18px; border-radius: 14px; background: var(--wa-card); color: var(--wa-text); border: 1px solid var(--wa-line); font-size: 13px; font-weight: 600; box-shadow: 0 10px 30px rgba(0,0,0,.16); }
    .wa-dark .wa-savebar { box-shadow: 0 10px 30px rgba(0,0,0,.45); }
</style>
@endpush

@section('content')
@php
    $dark = (session('user_preferences')['theme'] ?? 'light') === 'dark';
    $posted = old('_token') !== null; // kembali dari validasi gagal
    $enabled = (bool) ($posted ? old('enabled') : $settings['enabled']);
    $routes = array_values($posted ? (array) old('routes', []) : $settings['routes']);
    if ($posted) {
        $routes = array_map(fn ($r) => array_merge((array) $r, [
            'send_validation' => empty($r['kinds_set']) || !empty($r['send_validation']),
            'send_reply'      => empty($r['kinds_set']) || !empty($r['send_reply']),
        ]), $routes);
    }
    $groupNames = collect($settings['routes'])->pluck('group_name', 'group_id');
    $adminGroupId = (string) ($posted ? old('admin_group_id') : $settings['admin_group_id']);
    $adminGroupName = (string) ($posted ? old('admin_group_name') : $settings['admin_group_name']);
    $template = $posted ? (string) old('template') : $settings['template'];
    $replyTemplate = $posted ? (string) old('reply_template') : $settings['reply_template'];
    $captionTemplate = $posted && old('caption_template') !== null ? (string) old('caption_template') : $settings['caption_template'];
    // Setelah validasi gagal, buka tab yang salah.
    $openKind = $errors->has('caption_template') && !$errors->has('template') && !$errors->has('reply_template')
        ? 'caption'
        : ($errors->has('reply_template') && !$errors->has('template') ? 'reply' : 'new');
    [$heroTitle, $heroNote] = match (true) {
        $settings['enabled'] && $isReady => ['Integration is on', 'Each group is told about new validation requests and email replies from its customers.'],
        $isReady => ['Ready, but switched off', 'Turn on the switch and save to start sending.'],
        default => ['Finish the setup', 'Complete the items below, then turn the integration on.'],
    };
    $statusMeta = [
        'sent' => ['Sent', 'ok', 'sent'], 'pending' => ['Waiting', 'warn', 'waiting'], 'sending' => ['Sending', 'info', 'waiting'],
        'failed' => ['Failed', 'bad', 'failed'], 'skipped' => ['Skipped', '', 'skipped'],
    ];
    $counts = $recent->countBy(fn ($row) => $statusMeta[$row->status][2] ?? $row->status);
@endphp

<div class="wa {{ $dark ? 'wa-dark' : '' }}">

    @if ($errors->any())
        <div class="wa-alert bad" role="alert">
            <i class="fas fa-circle-exclamation" style="margin-top:3px"></i>
            <div>
                <strong>Nothing was saved.</strong>
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        </div>
    @endif

    @if ($localAppUrl)
        <div class="wa-alert warn">
            <i class="fas fa-triangle-exclamation" style="margin-top:3px"></i>
            <div>Links in the messages start with <strong>{{ $appUrl }}</strong>, which only opens on this computer. Set <code>APP_URL</code> on the server to the public address before using it for real.</div>
        </div>
    @endif

    <form id="wa-form" method="POST" action="{{ route('admin.whatsapp-settings.update') }}" autocomplete="off" class="wa-col">
        @csrf

        <section class="wa-card wa-pad wa-hero">
            <div class="wa-hero-main">
                <span class="wa-logo"><i class="fab fa-whatsapp"></i></span>
                <div>
                    <div class="wa-row">
                        <h2>{{ $heroTitle }}</h2>
                        <span id="wa-live" class="wa-pill" hidden></span>
                    </div>
                    <div class="wa-muted">{{ $heroNote }}</div>
                </div>
            </div>
            <label class="wa-switch">
                <input id="wa-enabled" type="checkbox" name="enabled" value="1" role="switch" @checked($enabled)>
                <span class="wa-track"></span>
                <span>Send WhatsApp messages</span>
            </label>
            <div class="wa-checklist">
                <a class="wa-check-item" data-check="token" href="#wa-step-1"><i class="fas"></i> Token</a>
                <a class="wa-check-item" data-check="group" href="#wa-step-2"><i class="fas"></i> Group</a>
                <a class="wa-check-item" data-check="customers" href="#wa-step-2"><i class="fas"></i> Customers</a>
                <a class="wa-check-item" data-check="template" href="#wa-step-3"><i class="fas"></i> Message</a>
            </div>
        </section>

        <div class="wa-grid">
            <div class="wa-col">

                {{-- 1. Koneksi --}}
                <section id="wa-step-1" class="wa-card wa-pad wa-step">
                    <div class="wa-step-head">
                        <span class="wa-num">1</span>
                        <div>
                            <h3>Fonnte connection</h3>
                            <div class="wa-muted">Copy the device token from fonnte.com. It is stored encrypted and never shown again.</div>
                        </div>
                    </div>
                    <label class="wa-label" for="wa-token">Fonnte token</label>
                    <div class="wa-row" style="flex-wrap:nowrap">
                        <input id="wa-token" type="password" name="fonnte_token" class="wa-input" autocomplete="new-password"
                               placeholder="{{ $hasToken ? 'A token is saved. Leave empty to keep it.' : 'Paste the device token' }}">
                        <button type="button" id="wa-eye" class="wa-btn" title="Show or hide what you type" aria-label="Show or hide token"><i class="fas fa-eye"></i></button>
                    </div>
                    @if ($hasToken)
                        <div class="wa-row" style="margin-top:10px; justify-content:space-between">
                            <label class="wa-row wa-muted" style="cursor:pointer">
                                <input id="wa-remove-token" type="checkbox" name="remove_token" value="1" @checked($posted && old('remove_token'))> Remove token
                            </label>
                            <button type="button" id="wa-check" class="wa-btn"><i class="fas fa-rotate"></i> Check connection</button>
                        </div>
                        <div id="wa-device" class="wa-box wa-muted" aria-live="polite">Checking the connection...</div>
                    @else
                        <div class="wa-muted" style="margin-top:8px">Paste the token and save. The connection is checked automatically afterwards.</div>
                    @endif
                </section>

                {{-- 2. Grup & customer --}}
                <section id="wa-step-2" class="wa-card wa-pad wa-step">
                    <div class="wa-step-head">
                        <span class="wa-num">2</span>
                        <div>
                            <h3>Groups and customers</h3>
                            <div class="wa-muted">Each group has its own customers. The number connected to Fonnte must already be a member of the group.</div>
                        </div>
                    </div>

                    <div class="wa-row" style="justify-content:space-between">
                        <button type="button" id="wa-add" class="wa-btn primary"><i class="fas fa-plus"></i> Add group</button>
                        @if ($hasToken)
                            <button type="button" id="wa-sync" class="wa-btn"><i class="fas fa-arrows-rotate"></i> Sync from WhatsApp</button>
                        @endif
                    </div>
                    <div id="wa-groups-note" class="wa-muted" style="margin-top:8px" aria-live="polite">
                        {{ $hasToken ? 'Use Sync only after the number has joined a new group.' : 'Save a token first to pick groups from a list.' }}
                    </div>
                    @unless ($canImage)
                        <div class="wa-alert warn" style="margin-top:10px">
                            <i class="fas fa-triangle-exclamation" style="margin-top:3px"></i>
                            <div>This server cannot create images (PHP GD with FreeType is missing), so messages are sent without the summary image.</div>
                        </div>
                    @endunless
                    <div id="wa-routes"></div>
                    <div id="wa-routes-empty" class="wa-empty wa-muted" hidden>
                        <i class="fas fa-users" style="font-size:22px; display:block; margin-bottom:8px"></i>
                        No group yet. Select Add group.
                    </div>
                </section>

                {{-- 3. Pesan --}}
                <section id="wa-step-3" class="wa-card wa-pad wa-step">
                    <div class="wa-step-head">
                        <span class="wa-num">3</span>
                        <div>
                            <h3>Messages</h3>
                            <div class="wa-muted">One for new tickets and one for customer replies, used by every group on the Standard message. The Caption Sinergi tab is a single message for both, used only by groups that choose it. <code>{link}</code> (optional) becomes the direct link. <code>{ticket_number}</code> (optional) becomes the customer's ticket number read from the email title or text, for example 35640. <code>{sinergi_link}</code> (optional) becomes the ticket link in Sinergi's Freshdesk for Sinergi tickets; for other customers, or without a ticket number, it becomes the EcoSystem link, or its line is left out when the message already has <code>{link}</code>. <code>{subject}</code> (optional) becomes the ticket title from the email. <code>{customer}</code>, <code>{sender}</code> and <code>{received_at}</code> (optional) become the customer name, the sender and the time received. Use *bold*, _italic_ or ~strikethrough~ as in WhatsApp.</div>
                        </div>
                    </div>
                    <div class="wa-row" style="margin-bottom:10px" role="tablist">
                        <button type="button" class="wa-filter wa-tab" data-kind="new" role="tab">New ticket</button>
                        <button type="button" class="wa-filter wa-tab" data-kind="reply" role="tab">Customer reply</button>
                        <button type="button" class="wa-filter wa-tab" data-kind="caption" role="tab">Caption Sinergi</button>
                    </div>
                    <textarea id="wa-template" name="template" rows="9" class="wa-input" style="resize:vertical" aria-label="Message for a new ticket">{{ $template }}</textarea>
                    <textarea id="wa-reply-template" name="reply_template" rows="9" class="wa-input" style="resize:vertical" aria-label="Message for a customer reply" hidden>{{ $replyTemplate }}</textarea>
                    <textarea id="wa-caption-template" name="caption_template" rows="9" class="wa-input" style="resize:vertical" aria-label="Caption Sinergi message" hidden>{{ $captionTemplate }}</textarea>
                    <div class="wa-row" style="justify-content:space-between; margin-top:8px">
                        <span class="wa-row">
                            <button type="button" id="wa-emoji-toggle" class="wa-btn" aria-expanded="false" aria-controls="wa-emoji"><i class="far fa-face-smile"></i> Emoji</button>
                            <button type="button" id="wa-insert-link" class="wa-btn"><i class="fas fa-link"></i> Insert {link}</button>
                            <button type="button" id="wa-insert-number" class="wa-btn"><i class="fas fa-hashtag"></i> Insert {ticket_number}</button>
                            <button type="button" id="wa-insert-sinergi" class="wa-btn"><i class="fas fa-up-right-from-square"></i> Insert {sinergi_link}</button>
                            <button type="button" id="wa-insert-subject" class="wa-btn"><i class="fas fa-heading"></i> Insert {subject}</button>
                            <button type="button" id="wa-reset" class="wa-btn link">Reset to default</button>
                        </span>
                        <span id="wa-count" class="wa-muted"></span>
                    </div>
                    <div id="wa-emoji" class="wa-emoji" hidden>
                        @foreach ([
                            'Follow up' => '🔔 📢 📣 🚨 ⚠️ ❗ ❓ ✅ ☑️ ❌ ⏰ ⏳ 📌 📍 🔗 📎 📝 📄 📋 📂 📧 📩 💬 🎫 🛠️ 🔧 ⚙️ 🐞 💻 📱 🔥 🆕 🆘 🔴 🟠 🟡 🟢 🔵',
                            'Faces and hands' => '😀 😄 😁 😊 🙂 😉 🤔 😅 😂 😮 😢 😎 🙏 👍 👎 👌 👏 🙌 💪 👋 👉 👇 👆 👀 🤝',
                            'Others' => '❤️ ⭐ ✨ 🎉 🚀 💡 📅 🕘 ➡️ ▶️ 💯 🏢 👤 👥',
                        ] as $category => $emojis)
                            <div class="wa-label">{{ $category }}</div>
                            <div class="wa-emoji-grid">
                                @foreach (explode(' ', $emojis) as $emoji)
                                    <button type="button" data-emoji="{{ $emoji }}">{{ $emoji }}</button>
                                @endforeach
                            </div>
                        @endforeach
                        <div class="wa-muted">More emojis: press Windows key + . (period) while typing in the message.</div>
                    </div>
                    <div id="wa-template-warn" class="wa-alert warn" style="margin-top:10px" hidden>
                        <i class="fas fa-triangle-exclamation" style="margin-top:3px"></i><div></div>
                    </div>
                </section>

                {{-- 4. Grup admin (peringatan) --}}
                <section id="wa-step-4" class="wa-card wa-pad wa-step">
                    <div class="wa-step-head">
                        <span class="wa-num">4</span>
                        <div>
                            <h3>Admin group (optional)</h3>
                            <div class="wa-muted">Receives alerts when sending fails, and a reminder one day before the Fonnte package expires. The messages are in Indonesian.</div>
                        </div>
                    </div>
                    <div class="wa-box" style="margin-top:0; display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between">
                        <div style="min-width:0">
                            <b id="wa-admin-title" style="font-size:13px"></b>
                            <div id="wa-admin-sub" class="wa-muted" style="word-break:break-all"></div>
                        </div>
                        <span class="wa-row">
                            @if ($hasToken)
                                <button type="button" id="wa-admin-choose" class="wa-btn"><i class="fas fa-list"></i> Choose from my groups</button>
                            @endif
                            <button type="submit" form="wa-test-form" name="admin" value="1" id="wa-admin-test" class="wa-btn"><i class="fas fa-paper-plane"></i> Send test</button>
                            <button type="button" id="wa-admin-remove" class="wa-btn" title="Remove the admin group" aria-label="Remove the admin group"><i class="fas fa-trash"></i></button>
                        </span>
                    </div>
                    <div id="wa-admin-picker" hidden>
                        <input type="search" id="wa-admin-search" class="wa-input" placeholder="Search group name" style="margin-top:8px">
                        <div id="wa-admin-list" class="wa-list"></div>
                    </div>
                    <details style="margin-top:10px">
                        <summary class="wa-muted" style="cursor:pointer">Enter the group ID manually</summary>
                        <div class="wa-box">
                            <label class="wa-label" for="wa-admin-id">Group ID</label>
                            <input type="text" id="wa-admin-id" name="admin_group_id" class="wa-input" value="{{ $adminGroupId }}" placeholder="120363000000000000@g.us">
                            <label class="wa-label" for="wa-admin-name" style="margin-top:10px">Group name</label>
                            <input type="text" id="wa-admin-name" name="admin_group_name" class="wa-input" value="{{ $adminGroupName }}" maxlength="150">
                        </div>
                    </details>
                </section>
            </div>

            <aside class="wa-col">
                <section class="wa-card wa-pad">
                    <div class="wa-label">Preview <span id="wa-preview-kind"></span></div>
                    <div class="wa-chat">
                        @if ($canImage)
                            <a id="wa-card-link" href="{{ route('admin.whatsapp-settings.card-preview') }}" target="_blank" rel="noopener" title="Open the sample image" hidden>
                                <img id="wa-card-img" alt="Sample of the summary image" data-src="{{ route('admin.whatsapp-settings.card-preview') }}" style="display:block; width:100%; border-radius:8px; margin-bottom:6px">
                            </a>
                        @endif
                        <div id="wa-preview" class="wa-bubble"></div>
                    </div>
                    <div class="wa-muted" style="margin-top:8px">The link shown is an example.<span id="wa-card-note" hidden> The image shows sample data; groups with the image turned on receive the real email.</span></div>
                </section>
                <section class="wa-card wa-pad">
                    <div class="wa-label">Who gets what</div>
                    <div id="wa-cover" class="wa-cover" aria-live="polite"></div>
                </section>
            </aside>
        </div>

        <div id="wa-savebar" class="wa-savebar" hidden>
            <span><i class="fas fa-circle" style="font-size:8px; color:#fbbf24; margin-right:8px"></i><span id="wa-savebar-text">You have unsaved changes</span></span>
            <button type="button" id="wa-discard" class="wa-btn">Discard</button>
            <button type="submit" class="wa-btn primary">Save settings</button>
        </div>
    </form>

    <form id="wa-test-form" method="POST" action="{{ route('admin.whatsapp-settings.test') }}">@csrf</form>

    <template id="wa-route-template">
        <article class="wa-route">
            <header class="wa-route-head">
                <button type="button" class="wa-route-toggle" aria-expanded="false">
                    <i class="fas fa-chevron-right"></i>
                    <span><span class="wa-route-title"></span><span class="wa-route-summary"></span></span>
                </button>
                <span class="wa-pill warn wa-route-state">Incomplete</span>
                <button type="submit" form="wa-test-form" name="group_id" class="wa-btn wa-route-test"><i class="fas fa-paper-plane"></i> Send test</button>
                <button type="button" class="wa-btn wa-route-remove" title="Remove this group" aria-label="Remove this group"><i class="fas fa-trash"></i></button>
            </header>
            <div class="wa-route-body">
                <div class="wa-label">WhatsApp group</div>
                <div class="wa-box" style="margin-top:0; display:flex; flex-wrap:wrap; gap:12px; align-items:center; justify-content:space-between">
                    <div style="min-width:0">
                        <b class="wa-group-title" style="font-size:13px"></b>
                        <div class="wa-muted wa-group-sub" style="word-break:break-all"></div>
                    </div>
                    @if ($hasToken)
                        <button type="button" class="wa-btn wa-group-choose"><i class="fas fa-list"></i> Choose from my groups</button>
                    @endif
                </div>
                <div class="wa-group-picker" hidden>
                    <input type="search" class="wa-input wa-group-search" placeholder="Search group name" style="margin-top:8px">
                    <div class="wa-list wa-group-list"></div>
                </div>
                <details style="margin-top:10px">
                    <summary class="wa-muted" style="cursor:pointer">Enter the group ID manually</summary>
                    <div class="wa-box">
                        <label class="wa-label">Group ID</label>
                        <input type="text" class="wa-input wa-group-id" data-name="group_id" placeholder="120363000000000000@g.us">
                        <label class="wa-label" style="margin-top:10px">Group name</label>
                        <input type="text" class="wa-input wa-group-name" data-name="group_name" maxlength="150">
                    </div>
                </details>

                <label class="wa-box" style="display:flex; gap:10px; align-items:flex-start; cursor:pointer">
                    <input type="checkbox" class="wa-attach" data-name="attach_image" value="1" style="margin-top:3px; accent-color:var(--wa-accent)">
                    <span>
                        <b style="font-size:13px">Attach a summary image of the email</b>
                        <span class="wa-muted" style="display:block">Subject, sender, Cc, customer and the email text. Everyone in this group can read it without signing in.</span>
                    </span>
                </label>

                <div class="wa-label" style="margin-top:16px">Message used by this group</div>
                <div class="wa-seg" role="radiogroup">
                    <label><input type="radio" data-name="message_template" value="standard" checked><span>Standard</span></label>
                    <label><input type="radio" data-name="message_template" value="caption_sinergi"><span>Caption Sinergi</span></label>
                </div>
                <div class="wa-muted" style="margin-top:8px">Standard uses the New ticket and Customer reply messages. Caption Sinergi is one message for both, edited under Messages.</div>

                <input type="hidden" data-name="kinds_set" value="1">
                <div class="wa-label" style="margin-top:16px">Messages this group receives</div>
                <label class="wa-box" style="display:flex; gap:10px; align-items:flex-start; cursor:pointer; margin-top:0">
                    <input type="checkbox" class="wa-send-validation" data-name="send_validation" value="1" checked style="margin-top:3px; accent-color:var(--wa-accent)">
                    <span>
                        <b style="font-size:13px">New requests</b>
                        <span class="wa-muted" style="display:block">A new email or portal request waiting in Ticket Validation.</span>
                    </span>
                </label>
                <label class="wa-box" style="display:flex; gap:10px; align-items:flex-start; cursor:pointer">
                    <input type="checkbox" class="wa-send-reply" data-name="send_reply" value="1" checked style="margin-top:3px; accent-color:var(--wa-accent)">
                    <span>
                        <b style="font-size:13px">Customer replies</b>
                        <span class="wa-muted" style="display:block">A customer's reply by email on an existing ticket.</span>
                    </span>
                </label>
                <div class="wa-muted wa-kind-warn" style="color:var(--wa-warn)" hidden>Tick at least one kind of message.</div>

                <div class="wa-label" style="margin-top:16px">Customers for this group</div>
                <div class="wa-seg" role="radiogroup">
                    <label><input type="radio" data-name="mode" value="only" checked><span>Only these customers</span></label>
                    <label><input type="radio" data-name="mode" value="except"><span>All customers except these</span></label>
                </div>
                <div class="wa-muted wa-mode-note" style="margin:8px 0"></div>
                <div class="wa-chips"></div>
                <input type="search" class="wa-input wa-customer-search" placeholder="Search customer name or code">
                <div class="wa-row" style="justify-content:space-between; margin-top:8px">
                    <label class="wa-row wa-muted" style="cursor:pointer"><input type="checkbox" class="wa-only-selected"> Show ticked only</label>
                    <span class="wa-row">
                        <span class="wa-muted wa-customer-count"></span>
                        <button type="button" class="wa-btn link wa-take-others" hidden>Tick customers of other groups</button>
                        <button type="button" class="wa-btn link wa-clear">Clear</button>
                    </span>
                </div>
                <div class="wa-list">
                    @forelse ($customers as $customer)
                        <label class="wa-item wa-customer" data-search="{{ mb_strtolower($customer['name'] . ' ' . $customer['code']) }}">
                            <input type="checkbox" data-name="customer_ids" value="{{ $customer['id'] }}" data-label="{{ $customer['name'] }}">
                            <span class="grow">{{ $customer['name'] }}</span>
                            @if (($childCounts[$customer['id']] ?? 0) > 0)
                                <span class="wa-pill info">+{{ $childCounts[$customer['id']] }} end customers</span>
                            @endif
                            <span class="wa-muted">{{ $customer['code'] }}</span>
                        </label>
                    @empty
                        <div class="wa-empty wa-muted">No customers yet.</div>
                    @endforelse
                    <div class="wa-empty wa-muted wa-customer-none" hidden>No customer matches.</div>
                </div>
            </div>
        </article>
    </template>

    <section class="wa-card" style="overflow:hidden">
        <div class="wa-pad wa-row" style="justify-content:space-between">
            <div>
                <h3 style="margin:0; font-size:14px; font-weight:700">Recent messages</h3>
                <div class="wa-muted">The latest 20 messages, plus failed ones. EC Administrators get a notification when sending fails.</div>
            </div>
            <div class="wa-row">
                @foreach (['all' => 'All', 'sent' => 'Sent', 'waiting' => 'Waiting', 'failed' => 'Failed', 'skipped' => 'Skipped'] as $key => $text)
                    <button type="button" class="wa-filter {{ $key === 'all' ? 'on' : '' }}" data-filter="{{ $key }}">
                        {{ $text }} {{ $key === 'all' ? $recent->count() : ($counts[$key] ?? 0) }}
                    </button>
                @endforeach
                <a href="{{ route('admin.whatsapp-settings') }}" class="wa-btn"><i class="fas fa-rotate"></i> Refresh</a>
                @if ($failedTotal > 0)
                    <form method="POST" action="{{ route('admin.whatsapp-settings.retry-all') }}" id="wa-retry-all" style="display:inline">
                        @csrf
                        <button type="submit" class="wa-btn primary">Retry all failed ({{ $failedTotal }})</button>
                    </form>
                @endif
            </div>
        </div>
        <div style="overflow-x:auto">
            <table class="wa-table">
                <thead><tr><th>Event</th><th>Group</th><th>Status</th><th>Time</th><th>Note</th><th></th></tr></thead>
                <tbody>
                    @foreach ($recent as $row)
                        @php [$statusText, $tone, $group] = $statusMeta[$row->status] ?? [ucfirst($row->status), '', $row->status]; @endphp
                        <tr class="wa-log" data-group="{{ $group }}">
                            <td>
                                @if ($row->event_type === \App\Models\WhatsappOutbox::EVENT_ADMIN_ALERT)
                                    Admin alert
                                @else
                                    {{ $row->event_type === \App\Models\WhatsappOutbox::EVENT_VALIDATION ? 'Validation request' : 'Customer email reply' }}
                                    <span class="wa-muted">#{{ $row->source_id }}</span>
                                @endif
                            </td>
                            <td>{{ $row->group_name ?: ($groupNames[$row->target] ?? null) ?: ($row->target ?: '-') }}</td>
                            <td><span class="wa-pill {{ $tone }}">{{ $statusText }}</span></td>
                            <td style="white-space:nowrap">
                                {{ $row->created_at?->format('d M Y H:i') }}
                                <div class="wa-muted">{{ $row->created_at?->diffForHumans() }}</div>
                            </td>
                            <td class="wa-muted">
                                {{ $row->last_error }}
                                @if ($row->attempts > 1) <div>{{ $row->attempts }} attempts</div> @endif
                            </td>
                            <td style="text-align:right; white-space:nowrap">
                                @if (isset($recentLinks[$row->id]))
                                    <a class="wa-btn" href="{{ $recentLinks[$row->id] }}">Open</a>
                                @endif
                                @if ($row->status === \App\Models\WhatsappOutbox::FAILED)
                                    <form method="POST" action="{{ route('admin.whatsapp-settings.retry', $row->id) }}" style="display:inline">
                                        @csrf
                                        <button type="submit" class="wa-btn primary">Retry</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div id="wa-log-empty" class="wa-empty wa-muted" @if ($recent->isNotEmpty()) hidden @endif>
            <i class="fas fa-inbox" style="font-size:22px; display:block; margin-bottom:8px"></i>
            No messages here yet.
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const csrf = @json(csrf_token());
    const hasToken = @json($hasToken);
    const defaults = { new: @json($defaultTemplate), reply: @json($defaultReplyTemplate), caption: @json($defaultCaptionTemplate) };
    const kindNames = { new: 'New ticket', reply: 'Customer reply', caption: 'Caption Sinergi' };
    const sampleLinks = { new: @json($appUrl . '/staging-tickets?open=123'), reply: @json($appUrl . '/ticket/123'), caption: @json($appUrl . '/staging-tickets?open=123') };
    const subjectSample = @json('#CONTOH #FM #Error pada modul Funds Management');
    const sinergiSample = @json(\App\Support\FonnteSettings::SINERGI_TICKET_URL . '35640');
    const savedRoutes = @json($routes);
    const maxGroups = @json($maxGroups);
    const startDirty = @json($posted);
    const GROUP_ID = /^[0-9\-]+@g\.us$/;

    const byId = (id) => document.getElementById(id);
    const form = byId('wa-form');
    const areas = { new: byId('wa-template'), reply: byId('wa-reply-template'), caption: byId('wa-caption-template') };
    let kind = @json($openKind);
    const area = () => areas[kind];
    const validMessage = (text) => text.trim() !== '' && [...text].length <= 2000;
    const routesBox = byId('wa-routes');
    let leaving = false;
    let initial = null;
    let groups = null; // daftar grup dari Fonnte, dimuat sekali
    let nextUid = 1;

    const escapeHtml = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const cards = () => [...routesBox.querySelectorAll('.wa-route')];
    const q = (card, selector) => card.querySelector(selector);
    const boxesOf = (card) => [...card.querySelectorAll('input[data-name="customer_ids"]')];
    const modeOf = (card) => q(card, 'input[data-name="mode"]:checked').value;
    const idOf = (card) => q(card, '.wa-group-id').value.trim();
    const nameOf = (card) => q(card, '.wa-group-name').value.trim();
    const titleOf = (card) => nameOf(card) || (idOf(card) ? 'Group without a name' : `Group ${cards().indexOf(card) + 1}`);
    const sendsNew = (card) => q(card, '.wa-send-validation').checked;
    const sendsReply = (card) => q(card, '.wa-send-reply').checked;
    const hasKind = (card) => sendsNew(card) || sendsReply(card);
    const usesCaption = (card) => q(card, 'input[data-name="message_template"][value="caption_sinergi"]').checked;
    const isComplete = (card) => (modeOf(card) === 'except' || boxesOf(card).some((b) => b.checked)) && hasKind(card);
    const kindLabel = (card) => (sendsNew(card) && sendsReply(card) ? '' : (sendsNew(card) ? 'new requests only' : (sendsReply(card) ? 'customer replies only' : 'no message kind ticked')));

    function listNames(names, limit = 5) {
        return names.slice(0, limit).join(', ') + (names.length > limit ? ` and ${names.length - limit} more` : '');
    }

    // ── Keadaan halaman ──────────────────────────────────────────────────────
    const snapshot = () => JSON.stringify([...new FormData(form)].filter(([k]) => k !== '_token').sort());
    const isDirty = () => initial !== null && (startDirty || snapshot() !== initial);

    function refreshCard(card, dirty) {
        const id = idOf(card);
        const mode = modeOf(card);
        const ticked = boxesOf(card).filter((b) => b.checked);
        const names = ticked.map((b) => b.dataset.label);

        q(card, '.wa-route-title').textContent = titleOf(card);
        q(card, '.wa-route-summary').textContent = (mode === 'except'
            ? (names.length ? `All customers except ${listNames(names, 3)}` : 'All customers')
            : (names.length ? `Only ${listNames(names, 3)}` : 'No customer ticked yet'))
            + (kindLabel(card) ? ` · ${kindLabel(card)}` : '')
            + (usesCaption(card) ? ' · Caption Sinergi' : '')
            + (q(card, '.wa-attach').checked ? ' · with image' : '');
        q(card, '.wa-kind-warn').hidden = hasKind(card);
        q(card, '.wa-group-title').textContent = id ? (nameOf(card) || 'Group without a name') : 'No group chosen yet';
        q(card, '.wa-group-sub').textContent = id || 'Pick one from your list, or enter its ID.';

        const ready = GROUP_ID.test(id) && isComplete(card);
        const state = q(card, '.wa-route-state');
        state.textContent = ready ? 'Complete' : 'Incomplete';
        state.className = 'wa-pill wa-route-state ' + (ready ? 'ok' : 'warn');

        q(card, '.wa-mode-note').textContent = mode === 'except'
            ? 'This group receives every customer that is not ticked below. Ticked customers and their end customers are left out. With nothing ticked, it receives everything.'
            : 'This group receives only the ticked customers and their end customers.';
        q(card, '.wa-take-others').hidden = mode !== 'except' || cards().length < 2;
        q(card, '.wa-customer-count').textContent = `${ticked.length} ticked`;
        boxesOf(card).forEach((b) => b.closest('.wa-item').classList.toggle('on', b.checked));

        const chips = q(card, '.wa-chips');
        chips.innerHTML = '';
        ticked.forEach((box) => {
            const chip = document.createElement('span');
            chip.className = 'wa-chip';
            chip.innerHTML = `${escapeHtml(box.dataset.label)}<button type="button" aria-label="Untick ${escapeHtml(box.dataset.label)}">&times;</button>`;
            chip.querySelector('button').addEventListener('click', () => {
                box.checked = false;
                filterCustomers(card);
                refresh();
            });
            chips.appendChild(chip);
        });

        const test = q(card, '.wa-route-test');
        test.value = id;
        test.disabled = dirty || !hasToken || !GROUP_ID.test(id);
        test.title = !hasToken ? 'Save a token first' : (dirty ? 'Save your changes first' : 'Sends the saved messages this group receives, with [TEST] in front');
    }

    // Siapa menerima apa, dihitung dari customer induk yang ada di daftar.
    function showCoverage() {
        const out = byId('wa-cover');
        const all = cards();
        if (!all.length) {
            out.innerHTML = '<div class="wa-muted">Add a group to see which customers it receives.</div>';
            return;
        }
        const customers = boxesOf(all[0]).map((b) => ({ id: b.value, name: b.dataset.label }));
        const rules = all.map((card) => ({
            title: titleOf(card) + (kindLabel(card) ? ` (${kindLabel(card)})` : ''),
            mode: modeOf(card),
            ids: new Set(boxesOf(card).filter((b) => b.checked).map((b) => b.value)),
        }));
        const gets = (rule, id) => (rule.mode === 'except' ? !rule.ids.has(id) : rule.ids.has(id));
        const twice = [];
        const nobody = [];
        customers.forEach((c) => {
            const hits = rules.filter((rule) => gets(rule, c.id)).length;
            if (hits === 0) nobody.push(c.name);
            if (hits > 1) twice.push(c.name);
        });

        let html = rules.map((rule) => {
            const names = customers.filter((c) => gets(rule, c.id)).map((c) => c.name);
            const text = names.length === customers.length && names.length ? 'Every customer' : (names.length ? listNames(names) : 'No customer yet');
            return `<div><b>${escapeHtml(rule.title)}</b><br>${escapeHtml(text)}</div>`;
        }).join('');
        if (twice.length) html += `<div><span class="wa-pill warn">In more than one group</span><br>${escapeHtml(listNames(twice))}</div>`;
        html += nobody.length
            ? `<div><span class="wa-pill">Not sent anywhere</span><br>${escapeHtml(listNames(nobody))}</div>`
            : '<div><span class="wa-pill ok">Every customer is covered</span></div>';
        out.innerHTML = html;
    }

    function refresh() {
        const dirty = isDirty();
        const all = cards();
        const ids = all.map(idOf);

        all.forEach((card) => refreshCard(card, dirty));
        byId('wa-routes-empty').hidden = all.length > 0;
        byId('wa-add').disabled = all.length >= maxGroups;
        showCoverage();

        const withImage = all.some((card) => q(card, '.wa-attach').checked);
        byId('wa-card-note').hidden = !withImage;
        const cardLink = byId('wa-card-link');
        if (cardLink) {
            const img = byId('wa-card-img');
            cardLink.hidden = !withImage;
            const url = `${img.dataset.src}${img.dataset.src.includes('?') ? '&' : '?'}kind=${kind}`;
            if (withImage && img.getAttribute('src') !== url) {
                img.src = url;
                cardLink.href = url;
            }
        }

        const removing = byId('wa-remove-token')?.checked;
        const done = {
            token: byId('wa-token').value.trim() !== '' || (hasToken && !removing),
            group: all.length > 0 && ids.every((id) => GROUP_ID.test(id)) && new Set(ids).size === ids.length,
            customers: all.length > 0 && all.every(isComplete),
            template: Object.values(areas).every((a) => validMessage(a.value)),
        };
        Object.entries(done).forEach(([key, ok]) => {
            const chip = form.querySelector(`[data-check="${key}"]`);
            chip.classList.toggle('done', ok);
            chip.querySelector('i').className = 'fas ' + (ok ? 'fa-circle-check' : 'fa-circle-exclamation');
        });
        // Saklar hanya bisa dinyalakan bila lengkap; mematikannya selalu bisa.
        const toggle = byId('wa-enabled');
        const complete = Object.values(done).every(Boolean);
        toggle.disabled = !complete && !toggle.checked;
        toggle.closest('label').title = toggle.disabled ? 'Complete the checklist first' : '';

        refreshAdminGroup(dirty);

        byId('wa-savebar').hidden = !dirty;
        byId('wa-savebar-text').textContent = toggle.checked && !complete
            ? 'Finish the checklist before saving, or switch sending off'
            : 'You have unsaved changes';
    }

    // ── Kartu grup ───────────────────────────────────────────────────────────
    function filterCustomers(card) {
        const term = q(card, '.wa-customer-search').value.trim().toLowerCase();
        const only = q(card, '.wa-only-selected').checked;
        let visible = 0;
        boxesOf(card).forEach((b) => {
            const row = b.closest('.wa-item');
            const show = row.dataset.search.includes(term) && (!only || b.checked);
            row.hidden = !show;
            if (show) visible++;
        });
        q(card, '.wa-customer-none').hidden = visible > 0 || !boxesOf(card).length;
    }

    function renderGroups(card) {
        const term = q(card, '.wa-group-search').value.trim().toLowerCase();
        const list = q(card, '.wa-group-list');
        const current = idOf(card);
        const taken = cards().filter((c) => c !== card).map(idOf);
        const shown = (groups || []).filter((g) => g.name.toLowerCase().includes(term));
        list.innerHTML = shown.length ? '' : '<div class="wa-empty wa-muted">No group matches.</div>';
        shown.forEach((g) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'wa-item' + (g.id === current ? ' on' : '');
            item.disabled = taken.includes(g.id);
            item.title = g.id;
            item.innerHTML = `<span class="grow">${escapeHtml(g.name || g.id)}</span>`
                + (item.disabled ? '<span class="wa-pill">Already added</span>' : '')
                + (g.id === current ? '<i class="fas fa-check"></i>' : '');
            item.addEventListener('click', () => {
                q(card, '.wa-group-id').value = g.id;
                q(card, '.wa-group-name').value = g.name;
                q(card, '.wa-group-picker').hidden = true;
                refresh();
            });
            list.appendChild(item);
        });
    }

    function setOpen(card, open) {
        card.classList.toggle('open', open);
        q(card, '.wa-route-toggle').setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    function addCard(route, open) {
        const card = byId('wa-route-template').content.firstElementChild.cloneNode(true);
        const uid = `r${nextUid++}`;
        card.querySelectorAll('[data-name]').forEach((input) => {
            const key = input.dataset.name;
            input.name = `routes[${uid}][${key}]` + (key === 'customer_ids' ? '[]' : '');
        });
        routesBox.appendChild(card);

        q(card, '.wa-group-id').value = route.group_id || '';
        q(card, '.wa-group-name').value = route.group_name || '';
        q(card, `input[data-name="mode"][value="${route.mode === 'except' ? 'except' : 'only'}"]`).checked = true;
        q(card, '.wa-attach').checked = Boolean(Number(route.attach_image));
        q(card, `input[data-name="message_template"][value="${route.message_template === 'caption_sinergi' ? 'caption_sinergi' : 'standard'}"]`).checked = true;
        q(card, '.wa-send-validation').checked = route.send_validation === undefined ? true : Boolean(Number(route.send_validation));
        q(card, '.wa-send-reply').checked = route.send_reply === undefined ? true : Boolean(Number(route.send_reply));
        const ticked = new Set((route.customer_ids || []).map(String));
        // Yang sudah dicentang ditaruh paling atas agar langsung terlihat.
        const none = q(card, '.wa-customer-none');
        boxesOf(card)
            .map((b) => { b.checked = ticked.has(b.value); return b; })
            .sort((x, y) => Number(y.checked) - Number(x.checked))
            .forEach((b) => none.parentElement.insertBefore(b.closest('.wa-item'), none));

        q(card, '.wa-route-toggle').addEventListener('click', () => setOpen(card, !card.classList.contains('open')));
        q(card, '.wa-route-remove').addEventListener('click', async () => {
            const used = idOf(card) || boxesOf(card).some((b) => b.checked);
            if (used && !(await showConfirm(`Remove "${titleOf(card)}" from the settings? It takes effect when you save.`, 'Remove group', 'danger'))) return;
            card.remove();
            refresh();
        });
        q(card, '.wa-group-choose')?.addEventListener('click', async (e) => {
            const picker = q(card, '.wa-group-picker');
            if (!picker.hidden) { picker.hidden = true; return; }
            if (!groups && !(await loadGroups(false, e.currentTarget))) return;
            picker.hidden = false;
            renderGroups(card);
        });
        q(card, '.wa-group-search').addEventListener('input', () => renderGroups(card));
        q(card, '.wa-customer-search').addEventListener('input', () => filterCustomers(card));
        q(card, '.wa-only-selected').addEventListener('change', () => filterCustomers(card));
        q(card, '.wa-clear').addEventListener('click', () => {
            boxesOf(card).forEach((b) => { b.checked = false; });
            filterCustomers(card);
            refresh();
        });
        q(card, '.wa-take-others').addEventListener('click', () => {
            const others = new Set(cards()
                .filter((c) => c !== card && modeOf(c) === 'only')
                .flatMap((c) => boxesOf(c).filter((b) => b.checked).map((b) => b.value)));
            boxesOf(card).forEach((b) => { if (others.has(b.value)) b.checked = true; });
            filterCustomers(card);
            refresh();
        });
        card.querySelectorAll('input[type="search"]').forEach(blockEnter);
        setOpen(card, open);

        return card;
    }

    byId('wa-add').addEventListener('click', () => {
        cards().forEach((c) => setOpen(c, false));
        const card = addCard({}, true);
        refresh();
        card.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });

    // ── Fonnte ───────────────────────────────────────────────────────────────
    async function post(url, body) {
        const res = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body || {}),
        });
        if (!res.ok) throw new Error(res.status === 429 ? 'Too many requests. Wait a minute and try again.' : `Request failed (HTTP ${res.status}).`);
        return res.json();
    }

    async function loadGroups(sync, button) {
        const note = byId('wa-groups-note');
        button.disabled = true;
        note.textContent = sync ? 'Syncing with WhatsApp...' : 'Loading groups...';
        try {
            const res = await post(@json(route('admin.whatsapp-settings.groups')), { sync });
            if (!res.success) {
                note.textContent = `${res.message} If the number just joined a group, try Sync from WhatsApp.`;
                return false;
            }
            groups = res.data;
            note.textContent = `${groups.length} group(s) found on this number.`;
            cards().filter((c) => !q(c, '.wa-group-picker').hidden).forEach(renderGroups);
            return true;
        } catch (e) {
            note.textContent = e.message;
            return false;
        } finally {
            button.disabled = false;
        }
    }

    // ── Grup admin ───────────────────────────────────────────────────────────
    function refreshAdminGroup(dirty) {
        const id = byId('wa-admin-id').value.trim();
        const name = byId('wa-admin-name').value.trim();
        byId('wa-admin-title').textContent = id ? (name || 'Group without a name') : 'No admin group';
        byId('wa-admin-sub').textContent = id || 'Alerts then only appear in the EcoSystem bell.';
        byId('wa-admin-remove').hidden = !id;
        const test = byId('wa-admin-test');
        test.hidden = !id;
        test.disabled = dirty || !hasToken || !GROUP_ID.test(id);
        test.title = test.disabled ? 'Save your changes first' : 'Sends a test message with [TEST] in front';
    }

    function setAdminGroup(id, name) {
        byId('wa-admin-id').value = id;
        byId('wa-admin-name').value = name;
        byId('wa-admin-picker').hidden = true;
        refresh();
    }

    function renderAdminGroups() {
        const term = byId('wa-admin-search').value.trim().toLowerCase();
        const list = byId('wa-admin-list');
        const shown = (groups || []).filter((g) => g.name.toLowerCase().includes(term));
        list.innerHTML = shown.length ? '' : '<div class="wa-empty wa-muted">No group matches.</div>';
        shown.forEach((g) => {
            const item = document.createElement('button');
            item.type = 'button';
            item.className = 'wa-item' + (g.id === byId('wa-admin-id').value.trim() ? ' on' : '');
            item.title = g.id;
            item.innerHTML = `<span class="grow">${escapeHtml(g.name || g.id)}</span>`;
            item.addEventListener('click', () => setAdminGroup(g.id, g.name));
            list.appendChild(item);
        });
    }

    byId('wa-admin-choose')?.addEventListener('click', async (e) => {
        const picker = byId('wa-admin-picker');
        if (!picker.hidden) { picker.hidden = true; return; }
        if (!groups && !(await loadGroups(false, e.currentTarget))) return;
        picker.hidden = false;
        renderAdminGroups();
    });
    byId('wa-admin-search').addEventListener('input', renderAdminGroups);
    byId('wa-admin-search').addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    byId('wa-admin-remove').addEventListener('click', () => setAdminGroup('', ''));

    byId('wa-retry-all')?.addEventListener('submit', async (e) => {
        e.preventDefault();
        const retryForm = e.currentTarget;
        const ok = await showConfirm('Send every failed message again, including old ones? Interrupted messages and admin alerts are not included, and unsaved changes on this page are lost.', 'Retry all failed', 'primary');
        if (ok) { leaving = true; retryForm.submit(); }
    });

    byId('wa-sync')?.addEventListener('click', async (e) => {
        const button = e.currentTarget;
        const ok = await showConfirm('Fonnte warns that syncing too often can get the WhatsApp number banned. Sync now?', 'Sync from WhatsApp', 'primary');
        if (ok) loadGroups(true, button);
    });

    function livePill(text, tone) {
        const pill = byId('wa-live');
        pill.hidden = false;
        pill.className = `wa-pill ${tone}`;
        pill.textContent = text;
    }

    async function checkDevice() {
        const out = byId('wa-device');
        const button = byId('wa-check');
        button.disabled = true;
        out.textContent = 'Checking the connection...';
        livePill('Checking...', '');
        try {
            const res = await post(@json(route('admin.whatsapp-settings.device')));
            const d = res.data || {};
            if (!res.success) {
                out.textContent = res.message;
                livePill('Not connected', 'bad');
                return;
            }
            const connected = d.device_status === 'connect';
            livePill(connected ? 'Device connected' : 'Device disconnected', connected ? 'ok' : 'bad');
            const facts = [['Number', d.device], ['Status', d.device_status], ['Package', d.package], ['Quota left', d.quota], ['Expires', d.expired]];
            out.innerHTML = '<div class="wa-facts">' + facts.map(([k, v]) => `<div>${k}<b>${escapeHtml(v ?? '-')}</b></div>`).join('') + '</div>'
                + (connected ? '' : '<div style="margin-top:8px">Scan the QR code again on fonnte.com, then check again.</div>');
        } catch (e) {
            out.textContent = e.message;
            livePill('Check failed', 'warn');
        } finally {
            button.disabled = false;
        }
    }
    byId('wa-check')?.addEventListener('click', checkDevice);

    byId('wa-eye').addEventListener('click', (e) => {
        const input = byId('wa-token');
        input.type = input.type === 'password' ? 'text' : 'password';
        e.currentTarget.querySelector('i').className = 'fas ' + (input.type === 'password' ? 'fa-eye' : 'fa-eye-slash');
    });

    // ── Pesan, emoji & preview ───────────────────────────────────────────────
    function showPreview() {
        const text = escapeHtml(area().value)
            .replace(/(^|\s)\*([^*\n]+)\*(?=\s|$|[.,!?])/g, '$1<b>$2</b>')
            .replace(/(^|\s)_([^_\n]+)_(?=\s|$|[.,!?])/g, '$1<i>$2</i>')
            .replace(/(^|\s)~([^~\n]+)~(?=\s|$|[.,!?])/g, '$1<s>$2</s>')
            .split('{link}').join(`<span class="url">${escapeHtml(sampleLinks[kind])}</span>`)
            .split('{ticket_number}').join('35640')
            .split('{sinergi_link}').join(`<span class="url">${escapeHtml(sinergiSample)}</span>`)
            .split('{subject}').join(escapeHtml(subjectSample));
        byId('wa-preview').innerHTML = text || '<i>The message is empty.</i>';
        // Dihitung per karakter seperti validasi server; satu emoji bisa lebih dari satu unit UTF-16.
        const length = [...area().value].length;
        byId('wa-count').textContent = `${length} / 2000`;
        byId('wa-preview-kind').textContent = `· ${kindNames[kind]}`;
        document.querySelectorAll('.wa-tab').forEach((tab) => {
            const name = kindNames[tab.dataset.kind];
            tab.textContent = validMessage(areas[tab.dataset.kind].value) ? name : `${name} (needs fixing)`;
            tab.classList.toggle('on', tab.dataset.kind === kind);
            tab.setAttribute('aria-selected', tab.dataset.kind === kind ? 'true' : 'false');
        });
        const warning = area().value.trim() === '' ? 'The message cannot be empty.'
            : (length > 2000 ? 'The message is longer than 2000 characters.' : '');
        byId('wa-template-warn').hidden = !warning;
        byId('wa-template-warn').querySelector('div').textContent = warning;
    }

    function insertText(text) {
        const target = area();
        target.setRangeText(text, target.selectionStart, target.selectionEnd, 'end');
        target.focus();
        showPreview();
        refresh();
    }

    byId('wa-insert-link').addEventListener('click', () => insertText('{link}'));
    byId('wa-insert-number').addEventListener('click', () => insertText('{ticket_number}'));
    byId('wa-insert-sinergi').addEventListener('click', () => insertText('{sinergi_link}'));
    byId('wa-insert-subject').addEventListener('click', () => insertText('{subject}'));
    byId('wa-emoji-toggle').addEventListener('click', (e) => {
        const panel = byId('wa-emoji');
        panel.hidden = !panel.hidden;
        e.currentTarget.setAttribute('aria-expanded', panel.hidden ? 'false' : 'true');
    });
    byId('wa-emoji').addEventListener('click', (e) => {
        const button = e.target.closest('[data-emoji]');
        if (button) insertText(button.dataset.emoji);
    });
    byId('wa-reset').addEventListener('click', () => {
        area().value = defaults[kind];
        showPreview();
        refresh();
    });
    Object.values(areas).forEach((a) => a.addEventListener('input', showPreview));

    function showKind(next) {
        kind = next;
        Object.entries(areas).forEach(([key, a]) => { a.hidden = key !== kind; });
        showPreview();
        refresh();
    }
    document.querySelectorAll('.wa-tab').forEach((tab) => tab.addEventListener('click', () => showKind(tab.dataset.kind)));

    // ── Riwayat ──────────────────────────────────────────────────────────────
    const logRows = [...document.querySelectorAll('.wa-log')];
    document.querySelectorAll('.wa-filter[data-filter]').forEach((button) => button.addEventListener('click', () => {
        document.querySelectorAll('.wa-filter[data-filter]').forEach((b) => b.classList.toggle('on', b === button));
        let visible = 0;
        logRows.forEach((row) => {
            row.hidden = button.dataset.filter !== 'all' && row.dataset.group !== button.dataset.filter;
            if (!row.hidden) visible++;
        });
        byId('wa-log-empty').hidden = visible > 0;
    }));

    // ── Simpan ───────────────────────────────────────────────────────────────
    // Enter di kotak pencarian tidak boleh menyimpan form.
    function blockEnter(input) {
        input.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
    }
    form.addEventListener('input', refresh);
    form.addEventListener('change', refresh);
    form.addEventListener('submit', () => { leaving = true; });
    byId('wa-test-form').addEventListener('submit', () => { leaving = true; });
    byId('wa-discard').addEventListener('click', () => {
        leaving = true;
        window.location.assign(@json(route('admin.whatsapp-settings')));
    });
    window.addEventListener('beforeunload', (e) => {
        if (leaving || !isDirty()) return;
        e.preventDefault();
        e.returnValue = '';
    });

    savedRoutes.forEach((route) => addCard(route, savedRoutes.length === 1 || startDirty));
    initial = snapshot();
    showKind(kind);
    if (hasToken) checkDevice();
})();
</script>
@endpush
