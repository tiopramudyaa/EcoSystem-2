@extends('dashboard')

@section('title', __('announcements.heading'))
@section('page-title', __('announcements.heading'))
@section('page-subtitle', __('announcements.subtitle'))

@section('content')
<div class="p-4">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h2 class="text-lg font-semibold">{{ __('announcements.list') }}</h2>
        @if ($canCreate)
            <button type="button" id="announcement-add" class="px-4 py-2 rounded-lg bg-red-700 text-white">
                {{ __('announcements.create') }}
            </button>
        @endif
    </div>

    @if (session('success'))
        <p role="status" class="mb-4 p-3 rounded-lg bg-green-50 text-green-800">{{ session('success') }}</p>
    @endif
    @if (session('warning'))
        <p role="status" class="mb-4 p-3 rounded-lg bg-yellow-50 text-yellow-800">{{ session('warning') }}</p>
    @endif
    @if ($errors->any())
        <ul role="alert" class="mb-4 p-3 rounded-lg bg-red-50 text-red-800">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    @endif

    <div class="overflow-x-auto border rounded-xl">
        <table class="w-full text-sm text-left">
            <thead class="bg-gray-50">
                <tr>
                    <th scope="col" class="p-3">{{ __('announcements.title') }}</th>
                    <th scope="col" class="p-3">{{ __('announcements.status') }}</th>
                    <th scope="col" class="p-3">{{ __('announcements.popup_duration') }}</th>
                    <th scope="col" class="p-3">{{ __('announcements.schedule') }}</th>
                    <th scope="col" class="p-3">{{ __('announcements.created_at') }}</th>
                    @if ($canEdit || $canDelete)
                        <th scope="col" class="p-3">{{ __('announcements.actions') }}</th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @forelse ($announcements as $announcement)
                    <tr class="border-t">
                        <td class="p-3">
                            <div class="font-semibold">{{ $announcement->title }}</div>
                            <div class="text-gray-600">{{ \Illuminate\Support\Str::limit($announcement->content, 140) }}</div>
                        </td>
                        <td class="p-3 {{ $announcement->is_active ? 'text-green-700' : 'text-gray-600' }}">
                            {{ __('announcements.' . ($announcement->is_active ? 'active' : 'inactive')) }}
                        </td>
                        <td class="p-3 whitespace-nowrap">
                            {{ $announcement->popup_duration_seconds === 0 ? __('announcements.manual') : __('announcements.seconds', ['seconds' => $announcement->popup_duration_seconds]) }}
                        </td>
                        <td class="p-3 whitespace-nowrap">
                            <div>{{ $announcement->starts_at?->format('d/m/Y H:i') ?? __('announcements.immediate') }}</div>
                            <div>{{ __('announcements.until', ['date' => $announcement->ends_at?->format('d/m/Y H:i') ?? __('announcements.no_end')]) }}</div>
                        </td>
                        <td class="p-3 whitespace-nowrap">{{ $announcement->created_at->format('d/m/Y H:i') }}</td>
                        @if ($canEdit || $canDelete)
                            <td class="p-3 whitespace-nowrap">
                                @if ($canEdit)
                                    <button type="button" class="text-red-700 underline mr-2" data-edit-announcement="{{ $announcement->id }}">
                                        {{ __('announcements.edit') }}
                                    </button>
                                @endif
                                @if ($canDelete)
                                    <form method="POST" action="{{ route('admin.announcements.destroy', $announcement) }}" class="inline" data-delete-announcement>
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="text-red-700 underline">{{ __('announcements.delete') }}</button>
                                    </form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr>
                        <td colspan="{{ $canEdit || $canDelete ? 6 : 5 }}" class="p-6 text-center text-gray-600">
                            {{ __('announcements.empty') }}
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $announcements->links() }}</div>
</div>

@if ($canCreate || $canEdit)
    <dialog id="announcement-editor" aria-labelledby="announcement-editor-title"
        style="width:min(36rem,calc(100% - 2rem));max-height:calc(100% - 2rem);margin:auto;border-radius:.75rem;padding:1.5rem">
        <form method="POST" id="announcement-form">
            @csrf
            <input type="hidden" name="_method" value="POST">
            <input type="hidden" name="form_announcement">
            <h2 id="announcement-editor-title" class="text-lg font-semibold mb-4"></h2>
            @if ($errors->any())
                <ul id="announcement-editor-errors" role="alert" class="mb-4 p-3 rounded-lg bg-red-50 text-red-800">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
            <label class="block mb-3">
                {{ __('announcements.title') }}
                <input name="title" required autofocus maxlength="255" class="block w-full border rounded-lg p-2">
            </label>
            <label class="block mb-3">
                {{ __('announcements.content') }}
                <textarea name="content" required maxlength="16000" rows="6" class="block w-full border rounded-lg p-2"></textarea>
            </label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
                <label>
                    {{ __('announcements.starts_at') }}
                    <input name="starts_at" type="datetime-local" class="block w-full border rounded-lg p-2">
                </label>
                <label>
                    {{ __('announcements.ends_at') }}
                    <input name="ends_at" type="datetime-local" class="block w-full border rounded-lg p-2">
                </label>
            </div>
            <p class="text-sm text-gray-600 mb-3">{{ __('announcements.schedule_help') }}</p>
            <label class="block mb-3">
                {{ __('announcements.popup_duration') }}
                <input name="popup_duration_seconds" type="number" min="0" max="2147483" step="1" class="block w-full border rounded-lg p-2" aria-describedby="announcement-duration-help">
            </label>
            <p id="announcement-duration-help" class="text-sm text-gray-600 mb-3">{{ __('announcements.duration_help') }}</p>
            <label class="inline-flex gap-2 items-center mb-4">
                <input name="is_active" type="checkbox" value="1">
                {{ __('announcements.active') }}
            </label>
            <div class="flex justify-end gap-2">
                <button type="button" id="announcement-editor-cancel" class="px-4 py-2 rounded-lg border">{{ __('announcements.cancel') }}</button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-red-700 text-white">{{ __('announcements.save') }}</button>
            </div>
        </form>
    </dialog>
@endif
@endsection

@push('scripts')
<script>
    (() => {
        document.querySelectorAll('[data-delete-announcement]').forEach(form => {
            form.addEventListener('submit', event => {
                if (!window.confirm(@js(__('announcements.confirm_delete')))) event.preventDefault();
            });
        });

        const dialog = document.getElementById('announcement-editor');
        if (!dialog) return;

        @php
            $editable = $canEdit ? $announcements->getCollection()->mapWithKeys(fn ($row) => [$row->id => [
                'action' => route('admin.announcements.update', $row),
                'title' => $row->title,
                'content' => $row->content,
                'starts_at' => $row->starts_at?->format('Y-m-d\TH:i'),
                'ends_at' => $row->ends_at?->format('Y-m-d\TH:i'),
                'popup_duration_seconds' => $row->popup_duration_seconds,
                'is_active' => $row->is_active,
            ]]) : [];
            $previous = $errors->any() ? request()->session()->getOldInput() : [];
        @endphp
        const editable = @js($editable);
        const previous = @js(\Illuminate\Support\Arr::only($previous, [
            'form_announcement', 'title', 'content', 'starts_at', 'ends_at', 'popup_duration_seconds', 'is_active',
        ]));
        const form = document.getElementById('announcement-form');
        const fields = form.elements;
        const editorErrors = document.getElementById('announcement-editor-errors');

        function openEditor(id, restore = false) {
            const row = id ? editable[id] : null;
            if (id && !row) return;

            const values = restore ? previous : (row ?? {});
            form.action = row ? row.action : @js(route('admin.announcements.store'));
            fields.namedItem('_method').value = row ? 'PUT' : 'POST';
            fields.namedItem('form_announcement').value = id ?? '';
            for (const name of ['title', 'content', 'starts_at', 'ends_at', 'popup_duration_seconds']) {
                fields.namedItem(name).value = values[name] ?? (name === 'popup_duration_seconds' ? 0 : '');
            }
            fields.namedItem('is_active').checked = Boolean(values.is_active ?? (!restore && !row));
            document.getElementById('announcement-editor-title').textContent =
                row ? @js(__('announcements.edit')) : @js(__('announcements.create'));
            if (editorErrors) editorErrors.hidden = !restore;
            dialog.showModal();
        }

        document.getElementById('announcement-add')?.addEventListener('click', () => openEditor(null));
        document.getElementById('announcement-editor-cancel').addEventListener('click', () => dialog.close());
        document.querySelectorAll('[data-edit-announcement]').forEach(button => {
            button.addEventListener('click', () => openEditor(button.dataset.editAnnouncement));
        });

        if (Object.hasOwn(previous, 'form_announcement')) {
            const id = previous.form_announcement;
            if (id || document.getElementById('announcement-add')) openEditor(id, true);
        }
    })();
</script>
@endpush
