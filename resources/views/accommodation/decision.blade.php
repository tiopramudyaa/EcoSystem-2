<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Accommodation request{{ !empty($request) ? ' ' . $request->number() : '' }} - EcoSystem</title>
    <style>
        :root {
            --brand:#991b1b; --brand-dark:#7f1d1d;
            --ink:#111827; --text:#374151; --muted:#6b7280; --faint:#9ca3af;
            --line:#e5e7eb; --soft:#f9fafb; --page:#f3f4f6;
            --ok:#15803d; --ok-soft:#f0fdf4; --ok-line:#bbf7d0;
            --no:#b91c1c; --no-soft:#fef2f2; --no-line:#fecaca;
            --wait:#b45309; --wait-soft:#fffbeb; --wait-line:#fde68a;
        }
        * { box-sizing:border-box; }
        html { -webkit-text-size-adjust:100%; }
        body { margin:0; background:var(--page); color:var(--text); font:15px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", sans-serif; }
        .wrap { max-width:760px; margin:0 auto; padding:1.5rem 1rem 3rem; }

        .top { display:flex; align-items:center; justify-content:space-between; gap:1rem; margin-bottom:1.1rem; }
        .brand { display:flex; align-items:center; gap:.6rem; font-weight:700; color:var(--ink); letter-spacing:.01em; }
        .brand .mark { width:2rem; height:2rem; border-radius:.55rem; background:linear-gradient(135deg,var(--brand),var(--brand-dark)); display:grid; place-items:center; color:#fff; font-size:.95rem; font-weight:800; }
        .top .hint { font-size:.78rem; color:var(--faint); }

        .card { background:#fff; border:1px solid var(--line); border-radius:.9rem; box-shadow:0 1px 2px rgba(17,24,39,.04), 0 8px 24px -12px rgba(17,24,39,.08); margin-bottom:1rem; overflow:hidden; }
        .pad { padding:1.35rem 1.5rem; }
        .eyebrow { margin:0 0 .35rem; font-size:.72rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--muted); }
        h1 { margin:0; font-size:1.45rem; line-height:1.25; color:var(--ink); letter-spacing:-.01em; }
        h2 { margin:0 0 .9rem; font-size:.72rem; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--muted); }
        .sub { margin:0; color:var(--muted); font-size:.9rem; }

        .pill { display:inline-flex; align-items:center; gap:.4rem; padding:.22rem .7rem; border-radius:999px; font-size:.75rem; font-weight:700; border:1px solid transparent; white-space:nowrap; }
        .pill::before { content:""; width:.5rem; height:.5rem; border-radius:50%; background:currentColor; }
        .pill.wait { color:var(--wait); background:var(--wait-soft); border-color:var(--wait-line); }
        .pill.ok { color:var(--ok); background:var(--ok-soft); border-color:var(--ok-line); }
        .pill.no { color:var(--no); background:var(--no-soft); border-color:var(--no-line); }
        .pill.off { color:var(--muted); background:var(--soft); border-color:var(--line); }

        .head { display:flex; align-items:flex-start; justify-content:space-between; gap:1rem; flex-wrap:wrap; }
        .facts { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:.9rem 1.5rem; margin:1.15rem 0 0; padding-top:1.1rem; border-top:1px solid var(--line); }
        .facts dt { font-size:.72rem; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--faint); }
        .facts dd { margin:.15rem 0 0; font-weight:600; color:var(--ink); overflow-wrap:anywhere; }
        .about { margin:1.1rem 0 0; padding:.8rem 1rem; border-left:3px solid var(--brand); background:var(--soft); border-radius:0 .5rem .5rem 0; color:var(--ink); font-weight:500; overflow-wrap:anywhere; }

        .person { border-top:1px solid var(--line); }
        .person-head { display:flex; align-items:center; gap:.7rem; padding:.9rem 1.5rem .5rem; }
        .avatar { width:2rem; height:2rem; border-radius:50%; background:#fee2e2; color:var(--brand); display:grid; place-items:center; font-weight:700; font-size:.82rem; flex:none; }
        .person-head strong { color:var(--ink); }
        .person-head .n { margin-left:auto; font-size:.78rem; color:var(--faint); }
        .stop { display:flex; gap:.85rem; padding:.6rem 1.5rem; }
        .stop:last-child { padding-bottom:1.1rem; }
        .kind { width:2.3rem; height:2.3rem; border-radius:.6rem; display:grid; place-items:center; flex:none; }
        .kind svg { width:1.15rem; height:1.15rem; fill:none; stroke:currentColor; stroke-width:1.8; stroke-linecap:round; stroke-linejoin:round; }
        .kind.plane { background:#eff6ff; color:#1d4ed8; } .kind.train { background:#ecfdf5; color:#047857; } .kind.hotel { background:#fffbeb; color:#b45309; }
        .stop-body { min-width:0; flex:1; }
        .stop-title { margin:0; font-weight:600; color:var(--ink); overflow-wrap:anywhere; }
        .stop-title small { font-weight:500; color:var(--muted); font-size:.8rem; margin-left:.35rem; }
        .stop-meta { margin:.1rem 0 0; font-size:.86rem; color:var(--muted); }
        .stop-note { margin:.35rem 0 0; font-size:.84rem; color:var(--text); background:var(--soft); border-radius:.45rem; padding:.35rem .6rem; white-space:pre-line; overflow-wrap:anywhere; }

        .notes { padding:1.1rem 1.5rem 1.3rem; border-top:1px solid var(--line); }
        .notes p { margin:0; white-space:pre-line; overflow-wrap:anywhere; }
        .notes .files { margin-top:.8rem; font-size:.84rem; color:var(--muted); }

        .who { display:flex; align-items:center; gap:.7rem; margin:0 0 1.1rem; padding:.7rem .9rem; background:var(--soft); border:1px solid var(--line); border-radius:.65rem; }
        .who .avatar { background:var(--brand); color:#fff; }
        .who small { display:block; color:var(--muted); font-size:.72rem; letter-spacing:.04em; text-transform:uppercase; font-weight:600; }
        .who strong { color:var(--ink); overflow-wrap:anywhere; }

        .choices { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; margin:0 0 1rem; }
        .choice { position:relative; display:block; }
        .choice input { position:absolute; opacity:0; inset:0; width:100%; height:100%; margin:0; cursor:pointer; }
        .choice .box { display:flex; align-items:center; gap:.75rem; padding:.85rem 1rem; border:2px solid var(--line); border-radius:.75rem; background:#fff; transition:border-color .15s, background .15s; }
        .choice .ico { width:2.1rem; height:2.1rem; border-radius:50%; display:grid; place-items:center; background:var(--soft); color:var(--muted); flex:none; transition:all .15s; }
        .choice .ico svg { width:1.05rem; height:1.05rem; fill:none; stroke:currentColor; stroke-width:2.4; stroke-linecap:round; stroke-linejoin:round; }
        .choice strong { display:block; color:var(--ink); line-height:1.2; }
        .choice small { color:var(--muted); font-size:.78rem; }
        .choice:hover .box { border-color:#d1d5db; }
        .choice.ok input:checked + .box { border-color:var(--ok); background:var(--ok-soft); }
        .choice.ok input:checked + .box .ico { background:var(--ok); color:#fff; }
        .choice.no input:checked + .box { border-color:var(--no); background:var(--no-soft); }
        .choice.no input:checked + .box .ico { background:var(--no); color:#fff; }
        .choice input:focus-visible + .box { outline:3px solid rgba(29,78,216,.35); outline-offset:2px; }

        label.f { display:flex; justify-content:space-between; gap:.5rem; margin:0 0 .35rem; font-size:.84rem; font-weight:600; color:var(--ink); }
        label.f .count { font-weight:500; color:var(--faint); font-size:.78rem; }
        textarea { width:100%; padding:.65rem .8rem; border:1px solid #d1d5db; border-radius:.6rem; font:inherit; color:var(--ink); background:#fff; resize:vertical; min-height:5.5rem; }
        textarea:focus { outline:none; border-color:var(--no); box-shadow:0 0 0 3px rgba(185,28,28,.14); }
        textarea.bad { border-color:var(--no); }
        textarea.ok:focus { border-color:var(--ok); box-shadow:0 0 0 3px rgba(21,128,61,.14); }
        .err { margin:0 0 1rem; padding:.7rem .9rem; border:1px solid var(--no-line); border-radius:.6rem; background:var(--no-soft); color:var(--no); font-size:.88rem; }
        .fielderr { margin:.35rem 0 0; color:var(--no); font-size:.82rem; }

        .btn { width:100%; display:flex; align-items:center; justify-content:center; gap:.5rem; padding:.85rem 1rem; border:0; border-radius:.7rem; background:#9ca3af; color:#fff; font:inherit; font-weight:700; cursor:not-allowed; transition:background .15s; }
        .btn.ready { cursor:pointer; }
        .btn.ok { background:var(--ok); } .btn.ok:hover { background:#166534; }
        .btn.no { background:var(--no); } .btn.no:hover { background:#991b1b; }
        .btn:focus-visible { outline:3px solid rgba(29,78,216,.35); outline-offset:2px; }
        .btn.busy { opacity:.7; cursor:progress; }
        .legal { margin:.85rem 0 0; font-size:.78rem; color:var(--faint); text-align:center; }

        .state { text-align:center; padding:2.4rem 1.5rem; }
        .state .ico { display:inline-grid; place-items:center; width:3.4rem; height:3.4rem; margin-bottom:.9rem; border-radius:50%; }
        .state .ico svg { width:1.6rem; height:1.6rem; fill:none; stroke:currentColor; stroke-width:2.6; stroke-linecap:round; stroke-linejoin:round; }
        .state h1 { font-size:1.3rem; }
        .state .sub + .sub { margin-top:.4rem; }
        .state .ico.ok { background:#dcfce7; color:var(--ok); } .state .ico.no { background:#fee2e2; color:var(--no); } .state .ico.info { background:#f3f4f6; color:var(--muted); }

        .foot { margin-top:1.6rem; text-align:center; font-size:.76rem; color:var(--faint); }

        @media (max-width:600px) {
            .pad, .notes, .person-head, .stop { padding-left:1.1rem; padding-right:1.1rem; }
            .choices { grid-template-columns:1fr; }
            h1 { font-size:1.25rem; }
            .top .hint { display:none; }
        }
        @media (prefers-reduced-motion:reduce) { * { transition:none !important; } }
    </style>
</head>
<body>
@php
    $icon = [
        'check' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>',
        'cross' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M18 6 6 18M6 6l12 12"/></svg>',
        'info'  => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 8v5M12 17h.01"/></svg>',
    ];
    $kindIcon = [
        'plane' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M17.8 19.2 16 11l3.5-3.5C21 6 21.5 4 21 3c-1-.5-3 0-4.5 1.5L13 8 4.8 6.2c-.5-.1-.9.1-1.1.5l-.3.5c-.2.5-.1 1 .3 1.3L9 12l-2 3H4l-1 1 3 2 2 3 1-1v-3l3-2 3.5 5.3c.3.4.8.5 1.3.3l.5-.2c.4-.3.6-.7.5-1.2z"/></svg>',
        'train' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M8 3.1V7a4 4 0 0 0 8 0V3.1M9 15l-1-1M15 15l1-1M9 19c-2.8 0-5-2.2-5-5v-4a8 8 0 0 1 16 0v4c0 2.8-2.2 5-5 5ZM8 19l-2 3M16 19l2 3"/></svg>',
        'hotel' => '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M2 20v-8a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v8M4 10V6a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v4M12 4v6M2 18h20"/></svg>',
    ];
@endphp
<div class="wrap">
    <div class="top">
        <div class="brand"><span class="mark">E</span> EcoSystem</div>
        <span class="hint">You opened this from an email. No login needed.</span>
    </div>

    @if($state === 'invalid')
        <div class="card state">
            <div class="ico info">{!! $icon['info'] !!}</div>
            <h1>This link is not valid</h1>
            <p class="sub">Check that you opened the whole link from the email. If it still does not work, ask the requester to send the request again.</p>
        </div>

    @elseif($state === 'done')
        <div class="card state">
            <div class="ico {{ $decision === 'approved' ? 'ok' : 'no' }}">{!! $decision === 'approved' ? $icon['check'] : $icon['cross'] !!}</div>
            <h1>Request {{ $number }} {{ $decision }}</h1>
            <p class="sub">Thank you. Your reply was saved and the requester has been told. You can close this page.</p>
        </div>

    @else
        @php
            $cancelled = $request->status === 'cancelled';
            $pill = match (true) {
                $state === 'open'               => ['wait', 'Waiting for your reply'],
                $state === 'blocked'            => ['wait', 'Waiting for another approver'],
                $state === 'expired'            => ['off', 'Link expired'],
                $request->status === 'approved' => ['ok', 'Approved'],
                $cancelled                      => ['off', 'Cancelled'],
                default                         => ['no', 'Rejected'],
            };
            $groups = $request->items->groupBy('employee_id');
        @endphp

        <div class="card pad">
            <div class="head">
                <div>
                    <p class="eyebrow">Accommodation request</p>
                    <h1>{{ $request->number() }}</h1>
                </div>
                <span class="pill {{ $pill[0] }}">{{ $pill[1] }}</span>
            </div>
            <p class="about">{{ $request->description }}</p>
            <dl class="facts">
                <div><dt>Type</dt><dd>{{ $request->type === 'support' ? 'Support' : 'Project' }}</dd></div>
                <div><dt>{{ $request->type === 'support' ? 'Ticket' : 'Project' }}</dt><dd>{{ $request->requestFor() }}</dd></div>
                <div><dt>Requested by</dt><dd>{{ $by }}</dd></div>
                <div><dt>Request date</dt><dd>{{ $request->created_at?->format('d M Y') }}</dd></div>
                @if($state === 'open' && $request->decision_expires_at)
                    <div><dt>Reply before</dt><dd>{{ $request->decision_expires_at->format('d M Y') }}</dd></div>
                @endif
            </dl>
        </div>

        @if($state === 'decided')
            <div class="card state">
                <div class="ico {{ $request->status === 'approved' ? 'ok' : ($cancelled ? 'info' : 'no') }}">{!! $request->status === 'approved' ? $icon['check'] : ($cancelled ? $icon['info'] : $icon['cross']) !!}</div>
                <h1>{{ $decidedText }}</h1>
                @if($request->decided_via === 'link' && $request->decided_by_name)
                    <p class="sub">Replied by {{ $request->decided_by_name }}{{ $request->decided_at ? ' on ' . $request->decided_at->format('d M Y, H:i') : '' }}.</p>
                @endif
                @if($request->status === 'approved' && $request->approval_note)
                    <p class="sub" style="white-space:pre-line;">Note: {{ $request->approval_note }}</p>
                @endif
                <p class="sub">The first reply is final, so nothing more is needed.</p>
            </div>
        @elseif($state === 'blocked')
            <div class="card state">
                <div class="ico info">{!! $icon['info'] !!}</div>
                <h1>This reply is not for you</h1>
                <p class="sub">{{ $blocked }} Another approver will answer this request.</p>
            </div>
        @elseif($state === 'expired')
            <div class="card state">
                <div class="ico info">{!! $icon['info'] !!}</div>
                <h1>This link has expired</h1>
                <p class="sub">Ask {{ $by }} to send the email again. The new email has a fresh link.</p>
            </div>
        @endif

        <div class="card">
            <div class="pad" style="padding-bottom:.5rem;"><h2 style="margin:0;">Itinerary</h2></div>
            @foreach($groups as $rows)
                @php
                    $first = $rows->first();
                    $name  = $first->employee?->basicData?->full_name ?? ('EMP#' . $first->employee_id);
                @endphp
                <div class="person">
                    <div class="person-head">
                        <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($name, 0, 1)) }}</span>
                        <strong>{{ $name }}</strong>
                        <span class="n">{{ $rows->count() }} {{ $rows->count() === 1 ? 'item' : 'items' }}</span>
                    </div>
                    @foreach($rows as $item)
                        @php
                            $start  = $item->start_date->format('d M Y');
                            $finish = $item->finish_date->format('d M Y');
                            $when   = $start === $finish ? $start : $start . ' to ' . $finish;
                            $title  = $item->accommodation_type === 'hotel'
                                ? $item->destination
                                : (($item->leave_from ?: '?') . ' → ' . $item->destination);
                            $nights = $item->accommodation_type === 'hotel' ? $item->nights() : 0;
                        @endphp
                        <div class="stop">
                            <span class="kind {{ $item->accommodation_type }}">{!! $kindIcon[$item->accommodation_type] ?? '' !!}</span>
                            <div class="stop-body">
                                <p class="stop-title">{{ $title }}<small>{{ $item->typeLabel() }}</small></p>
                                <p class="stop-meta">{{ $when }}@if($nights) &middot; {{ $nights }} {{ $nights === 1 ? 'night' : 'nights' }}@endif</p>
                                @if(trim((string) $item->notes) !== '')
                                    <p class="stop-note">{{ $item->notes }}</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach

            @if(trim((string) $request->notes) !== '' || $request->attachments->isNotEmpty())
                <div class="notes">
                    @if(trim((string) $request->notes) !== '')
                        <h2>Notes from the requester</h2>
                        <p>{{ $request->notes }}</p>
                    @endif
                    @if($request->attachments->isNotEmpty())
                        <p class="files">{{ $request->attachments->count() }} attachment(s) came with the email.</p>
                    @endif
                </div>
            @endif
        </div>

        @if($state === 'open')
            @php($old = $old ?? [])
            @php($pick = $choice ?? null)
            <form method="POST" action="{{ route('accommodation.reply.decide', ['token' => $token]) }}" class="card pad" id="replyForm" novalidate>
                @csrf
                <h2>Your reply</h2>
                @if(!empty($error))
                    <p class="err" role="alert">{{ $error }}</p>
                @endif

                <p class="who">
                    <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($email, 0, 1)) }}</span>
                    <span><small>Replying as</small><strong>{{ $email }}</strong></span>
                </p>

                <div class="choices" role="radiogroup" aria-label="Decision">
                    <label class="choice ok">
                        <input type="radio" name="decision" value="approve" {{ $pick === 'approve' ? 'checked' : '' }}>
                        <span class="box"><span class="ico">{!! $icon['check'] !!}</span><span><strong>Approve</strong><small>Go ahead and book it</small></span></span>
                    </label>
                    <label class="choice no">
                        <input type="radio" name="decision" value="reject" {{ $pick === 'reject' ? 'checked' : '' }}>
                        <span class="box"><span class="ico">{!! $icon['cross'] !!}</span><span><strong>Reject</strong><small>Send it back with a reason</small></span></span>
                    </label>
                </div>

                <div id="reasonBox" style="display:none;margin-bottom:1rem;">
                    <label class="f" for="reason"><span id="reasonLabel">Reason for rejecting</span><span class="count" id="reasonCount"></span></label>
                    <textarea id="reason" name="reason" maxlength="1000" placeholder="Tell the requester what to change">{{ $old['reason'] ?? '' }}</textarea>
                    <p class="fielderr" id="reasonErr" role="alert" hidden>Write the reason for rejecting.</p>
                </div>

                <button type="submit" class="btn" id="sendBtn" disabled>Choose Approve or Reject</button>
                <p class="legal">The first reply is final and cannot be changed afterwards.</p>
            </form>
            <script>
                (function () {
                    var form = document.getElementById('replyForm');
                    var box = document.getElementById('reasonBox');
                    var label = document.getElementById('reasonLabel');
                    var reason = document.getElementById('reason');
                    var count = document.getElementById('reasonCount');
                    var err = document.getElementById('reasonErr');
                    var btn = document.getElementById('sendBtn');

                    function choice() {
                        var picked = form.querySelector('input[name=decision]:checked');
                        return picked ? picked.value : null;
                    }
                    function sync() {
                        var c = choice();
                        // One box for both: a required reason to reject, an optional note to approve.
                        box.style.display = c ? '' : 'none';
                        label.textContent = c === 'approve' ? 'Note (optional)' : 'Reason for rejecting';
                        reason.placeholder = c === 'approve' ? 'Anything the requester should know' : 'Tell the requester what to change';
                        reason.classList.toggle('ok', c === 'approve');
                        if (c === 'approve') {
                            reason.classList.remove('bad');
                            err.hidden = true;
                        }
                        count.textContent = reason.value.length + ' / 1000';
                        btn.className = 'btn' + (c ? ' ready ' + (c === 'approve' ? 'ok' : 'no') : '');
                        btn.disabled = !c;
                        btn.textContent = c === 'approve' ? 'Approve request' : (c === 'reject' ? 'Reject request' : 'Choose Approve or Reject');
                    }
                    form.addEventListener('change', sync);
                    reason.addEventListener('input', function () {
                        reason.classList.remove('bad');
                        err.hidden = true;
                        sync();
                    });
                    form.addEventListener('submit', function (event) {
                        if (choice() === 'reject' && reason.value.trim() === '') {
                            event.preventDefault();
                            reason.classList.add('bad');
                            err.hidden = false;
                            reason.focus();
                            return;
                        }
                        btn.disabled = true;
                        btn.classList.add('busy');
                        btn.textContent = 'Sending...';
                    });
                    sync();

                    // On a phone the itinerary is long: a person who came from the Approve or Reject button of the email,
                    // or who got an error, lands on the reply and not at the top of the page.
                    if ((choice() || document.querySelector('.err')) && window.matchMedia('(max-width: 640px)').matches) {
                        form.scrollIntoView({ block: 'start' });
                    }
                })();
            </script>
        @endif
    @endif

    <p class="foot">Sent by EcoSystem. Do not forward this page: the link belongs to the person it was sent to.</p>
</div>
</body>
</html>
