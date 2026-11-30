@if (session('user.type') === 'employee')
    <dialog id="employee-announcement-popup" aria-labelledby="employee-announcement-heading"
        style="width:min(40rem,calc(100% - 2rem));max-height:calc(100% - 2rem);margin:auto;border-radius:.75rem;padding:1.5rem">
        <h2 id="employee-announcement-heading" class="text-lg font-semibold mb-4">{{ __('announcements.heading') }}</h2>
        <div id="employee-announcement-content"></div>
        <p id="employee-announcement-timer" class="text-sm text-gray-600 mt-4" hidden></p>
        <p id="employee-announcement-error" role="alert" class="text-sm text-red-700 mt-3" hidden>{{ __('announcements.dismiss_failed') }}</p>
        <div class="flex justify-end mt-4">
            <button type="button" class="px-4 py-2 rounded-lg bg-red-700 text-white" id="employee-announcement-close">
                {{ __('announcements.close') }}
            </button>
        </div>
    </dialog>
    <script>
        (() => {
            const dialog = document.getElementById('employee-announcement-popup');
            const close = document.getElementById('employee-announcement-close');
            const error = document.getElementById('employee-announcement-error');
            const headers = {Accept: 'application/json'};
            let announcements = [];
            let timeout;
            let dismissing = false;

            async function dismiss() {
                if (dismissing) return;
                dismissing = true;
                clearTimeout(timeout);
                close.disabled = true;
                error.hidden = true;

                try {
                    const response = await fetch(@js(route('announcements.dismiss')), {
                        method: 'POST',
                        headers: {...headers, 'Content-Type': 'application/json', 'X-CSRF-TOKEN': @js(csrf_token())},
                        body: JSON.stringify({announcement_ids: announcements.map(announcement => announcement.id)}),
                        keepalive: true,
                    });
                    if (response.status !== 204) throw new Error('Dismiss request failed');
                    dialog.close();
                    announcements = [];
                } catch {
                    error.hidden = false;
                } finally {
                    dismissing = false;
                    close.disabled = false;
                }
            }

            async function checkAnnouncements() {
                if (typeof dialog.showModal !== 'function') return;
                try {
                    const response = await fetch(@js(route('announcements.pending')), {headers, cache: 'no-store'});
                    if (!response.ok) return;
                    const result = await response.json();
                    if (!result.announcements.length) return;
                    announcements = result.announcements;
                } catch {
                    return;
                }

                const content = document.getElementById('employee-announcement-content');
                for (const announcement of announcements) {
                    const item = document.createElement('article');
                    item.className = 'border rounded-lg p-3 mb-3';
                    const title = document.createElement('h3');
                    title.className = 'font-semibold';
                    title.textContent = announcement.title;
                    const period = document.createElement('p');
                    period.className = 'text-sm text-gray-600 mb-2';
                    period.textContent = announcement.starts_at ?? @js(__('announcements.immediate'));
                    if (announcement.ends_at) {
                        period.textContent += ' · ' + @js(__('announcements.until', ['date' => ':date'])).replace(':date', announcement.ends_at);
                    }
                    const body = document.createElement('p');
                    body.style.whiteSpace = 'pre-wrap';
                    body.style.overflowWrap = 'anywhere';
                    body.textContent = announcement.content;
                    item.append(title, period, body);
                    content.append(item);
                }

                const seconds = announcements.reduce((max, announcement) => Math.max(max, announcement.popup_duration_seconds), 0);
                if (seconds > 0) {
                    const timer = document.getElementById('employee-announcement-timer');
                    timer.textContent = @js(__('announcements.auto_close', ['seconds' => ':seconds'])).replace(':seconds', seconds);
                    timer.hidden = false;
                    timeout = setTimeout(dismiss, seconds * 1000);
                }
                dialog.showModal();
            }

            close.addEventListener('click', dismiss);
            dialog.addEventListener('cancel', event => {
                event.preventDefault();
                dismiss();
            });
            checkAnnouncements();
        })();
    </script>
@endif
