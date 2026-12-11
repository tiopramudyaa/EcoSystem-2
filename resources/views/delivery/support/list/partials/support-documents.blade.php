{{-- Section Support Documents: dokumen dikelompokkan per folder bernomor.
     Folder bawaan: 01. Administrasi dan 02. Deliverable. Nomor dan nama semua
     folder bisa diubah; user bebas menambah folder dengan nomor sendiri.
     02. Deliverable dipetakan ke folder Customer Deliverable yang sudah ada. --}}
@php
    $sdFolders     = $support->documentFolders;
    $sdDocsByFold  = $support->documents->groupBy('folder_id');
    $sdCanEdit     = $can('delivery-support.documents.edit');
    $sdCanManage   = $can('delivery-support.documents.manage');
    $sdTypes       = \App\Models\DeliverySupportDocument::getDocumentTypes();
    $sdNextNumber  = max(3, (int) $sdFolders->max('number') + 1);
@endphp
<div class="bg-white shadow-md rounded-lg">
    <div class="p-6 border-b border-gray-200 flex justify-between items-center flex-wrap gap-3">
        <div>
            <h2 class="text-lg font-semibold text-gray-700">Support Documents</h2>
            <p class="text-xs text-gray-500 mt-0.5">Each folder below is a sub-folder in OneDrive. The default Deliverable folder is the Customer Deliverable folder of this support.</p>
        </div>
        @if($sdCanManage)
        <div class="flex items-center gap-2">
            <button type="button" onclick="sdOpenFolderModal(null)"
                    class="inline-flex items-center gap-2 px-4 py-2 border border-gray-300 bg-white text-gray-700 text-sm font-semibold rounded-lg hover:bg-gray-50 transition-all duration-200">
                <svg class="w-4 h-4 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 13h6m-3-3v6M3 7a2 2 0 012-2h4l2 2h8a2 2 0 012 2v8a2 2 0 01-2 2H5a2 2 0 01-2-2V7z"/>
                </svg>
                Add Folder
            </button>
            <button type="button" onclick="sdOpenUploadModal(null)"
                    class="inline-flex items-center gap-2 px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all duration-200">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/>
                </svg>
                Upload Document
            </button>
        </div>
        @endif
    </div>
    <div class="p-6">
        <div class="flex items-center justify-end mb-3 text-xs gap-3">
            <button type="button" onclick="sdSetAllFolders(true)" class="text-gray-500 hover:text-gray-800">Expand all</button>
            <span class="text-gray-300">|</span>
            <button type="button" onclick="sdSetAllFolders(false)" class="text-gray-500 hover:text-gray-800">Collapse all</button>
        </div>

        <div id="sdFolderList" class="space-y-3" data-next-number="{{ $sdNextNumber }}">
            @foreach($sdFolders as $folder)
                @php
                    $docs   = $sdDocsByFold->get($folder->id, collect());
                    $isOpen = $docs->count() > 0;
                @endphp
                <div class="sd-folder border border-gray-200 rounded-lg overflow-hidden"
                     data-folder-id="{{ $folder->id }}"
                     data-folder-number="{{ $folder->number }}"
                     data-folder-name="{{ $folder->name }}"
                     data-folder-display="{{ $folder->display_name }}">
                    <div class="flex items-center justify-between gap-3 px-4 py-3 bg-gray-50 cursor-pointer select-none hover:bg-gray-100 transition-colors"
                         onclick="sdToggleFolder(this.closest('.sd-folder'))">
                        <div class="flex items-center gap-2 min-w-0">
                            <svg class="sd-chevron w-4 h-4 text-gray-400 flex-shrink-0 transition-transform duration-200 {{ $isOpen ? 'rotate-90' : '' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/>
                            </svg>
                            <svg class="w-5 h-5 text-amber-500 flex-shrink-0" fill="currentColor" viewBox="0 0 24 24">
                                <path d="M10 4H4a2 2 0 00-2 2v12a2 2 0 002 2h16a2 2 0 002-2V8a2 2 0 00-2-2h-8l-2-2z"/>
                            </svg>
                            <span class="text-sm font-semibold text-gray-800 truncate">{{ $folder->display_name }}</span>
                            <span class="inline-flex items-center justify-center min-w-[1.5rem] px-1.5 py-0.5 rounded-full text-xs font-medium {{ $docs->count() ? 'bg-blue-100 text-blue-700' : 'bg-gray-200 text-gray-500' }}">{{ $docs->count() }}</span>
                        </div>
                        <div class="flex items-center gap-1 flex-shrink-0" onclick="event.stopPropagation()">
                            @if($sdCanManage)
                            <button type="button" title="Upload to this folder" onclick="sdOpenUploadModal({{ $folder->id }})"
                                    class="p-1.5 rounded-md text-gray-500 hover:text-blue-700 hover:bg-blue-50 transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                            </button>
                            @endif
                            @if($sdCanEdit)
                            <button type="button" title="Rename folder" onclick="sdOpenFolderModal(this.closest('.sd-folder'))"
                                    class="p-1.5 rounded-md text-gray-500 hover:text-amber-700 hover:bg-amber-50 transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                            </button>
                            @endif
                            @if($sdCanManage)
                            <button type="button" title="Delete folder" onclick="sdDeleteFolder(this.closest('.sd-folder'))"
                                    class="p-1.5 rounded-md text-gray-500 hover:text-red-700 hover:bg-red-50 transition-colors">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                            @endif
                        </div>
                    </div>
                    <div class="sd-body {{ $isOpen ? '' : 'hidden' }}">
                        @if($docs->isEmpty())
                            <p class="px-4 py-4 text-sm text-gray-400">No documents in this folder.</p>
                        @else
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-100">
                                <thead class="bg-white">
                                    <tr>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Document Name</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Type</th>
                                        <th class="px-4 py-2 text-left text-xs font-medium text-gray-500 uppercase">Action</th>
                                    </tr>
                                </thead>
                                <tbody class="bg-white divide-y divide-gray-100">
                                    @foreach($docs as $document)
                                    <tr class="hover:bg-gray-50" data-document-id="{{ $document->id }}">
                                        <td class="px-4 py-2 text-sm text-gray-800">{{ $document->document_name }}</td>
                                        <td class="px-4 py-2 text-sm text-gray-600">{{ $document->document_type }}</td>
                                        <td class="px-4 py-2 text-sm">
                                            <div class="flex items-center gap-2">
                                                @if($document->link_document)
                                                <a href="{{ $document->link_document }}" target="_blank" rel="noopener"
                                                   class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100 transition-all">Open</a>
                                                @endif
                                                @if($sdCanManage)
                                                <button type="button" onclick="sdDeleteDocument({{ $document->id }}, this)"
                                                        class="inline-flex items-center gap-1 px-3 py-1.5 text-xs font-medium text-red-700 bg-red-50 border border-red-200 rounded-lg hover:bg-red-100 transition-all">Delete</button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @endif
                    </div>
                </div>
            @endforeach
            @if($sdFolders->isEmpty())
                <p class="text-sm text-gray-400">No folders yet.</p>
            @endif
        </div>
    </div>
</div>

{{-- Add / Rename Folder Modal --}}
<div id="sdFolderModal" class="fixed inset-0 z-50 hidden">
    <div class="fixed inset-0 bg-black/50" onclick="sdCloseModal('sdFolderModal')"></div>
    <div class="fixed inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="pointer-events-auto bg-white rounded-lg text-left overflow-hidden shadow-xl w-full max-w-md">
            <div class="primary-gradient px-6 py-4 flex items-center justify-between">
                <h3 id="sdFolderModalTitle" class="text-lg font-semibold text-white">Add Folder</h3>
                <button type="button" onclick="sdCloseModal('sdFolderModal')" class="text-white/80 hover:text-white transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <form onsubmit="sdSubmitFolder(event)">
                <input type="hidden" id="sdFolderId" value="">
                <div class="px-6 py-5 space-y-3">
                    <div>
                        <label for="sdFolderNumber" class="block text-sm font-medium text-gray-700 mb-1">Folder Number <span class="text-red-500">*</span></label>
                        <input type="number" id="sdFolderNumber" min="1" max="99" step="1" required
                               class="block w-full py-2.5 px-3 border border-gray-300 rounded-md shadow-sm text-sm" placeholder="e.g. 3">
                        <p class="text-xs text-gray-400 mt-1">A number from 1 to 99. Each folder in this support needs its own number.</p>
                    </div>
                    <div>
                        <label for="sdFolderName" class="block text-sm font-medium text-gray-700 mb-1">Folder Name <span class="text-red-500">*</span></label>
                        <input type="text" id="sdFolderName" maxlength="100" required autocomplete="off"
                               class="block w-full py-2.5 px-3 border border-gray-300 rounded-md shadow-sm text-sm" placeholder="e.g. Change Request">
                        <p class="text-xs text-gray-400 mt-1">Type only the name. The number is added in front of it.</p>
                    </div>
                </div>
                <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-2">
                    <button type="button" onclick="sdCloseModal('sdFolderModal')"
                            class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-all">Cancel</button>
                    <button type="submit" id="sdFolderSaveBtn"
                            class="inline-flex items-center gap-2 px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all disabled:opacity-50 disabled:cursor-not-allowed">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

{{-- Upload Document Modal --}}
<div id="sdUploadModal" class="fixed inset-0 z-50 hidden">
    <div class="fixed inset-0 bg-black/50" onclick="sdCloseModal('sdUploadModal')"></div>
    <div class="fixed inset-0 flex items-center justify-center p-4 pointer-events-none">
        <div class="pointer-events-auto bg-white rounded-lg text-left overflow-hidden shadow-xl w-full max-w-md">
            <div class="primary-gradient px-6 py-4 flex items-center justify-between">
                <h3 class="text-lg font-semibold text-white">Upload Document</h3>
                <button type="button" onclick="sdCloseModal('sdUploadModal')" class="text-white/80 hover:text-white transition-colors">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
            <div class="px-6 py-5 space-y-3">
                <div>
                    <label for="sdUploadFolder" class="block text-sm font-medium text-gray-700 mb-1">Folder <span class="text-red-500">*</span></label>
                    <select id="sdUploadFolder" class="block w-full py-2.5 px-3 border border-gray-300 rounded-md shadow-sm text-sm">
                        <option value="">-- Select --</option>
                        @foreach($sdFolders as $folder)
                            <option value="{{ $folder->id }}">{{ $folder->display_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="sdUploadType" class="block text-sm font-medium text-gray-700 mb-1">Document Type <span class="text-red-500">*</span></label>
                    <select id="sdUploadType" class="block w-full py-2.5 px-3 border border-gray-300 rounded-md shadow-sm text-sm">
                        <option value="">-- Select --</option>
                        @foreach($sdTypes as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="sdUploadName" class="block text-sm font-medium text-gray-700 mb-1">Document Name</label>
                    <input type="text" id="sdUploadName" maxlength="255" autocomplete="off"
                           class="block w-full py-2.5 px-3 border border-gray-300 rounded-md shadow-sm text-sm" placeholder="Leave empty to use the file name">
                </div>
                <div>
                    <label for="sdUploadFile" class="block text-sm font-medium text-gray-700 mb-1">File <span class="text-red-500">*</span></label>
                    <input type="file" id="sdUploadFile" class="block w-full text-sm text-gray-600">
                    <p class="text-xs text-gray-400 mt-1">Maximum 100 MB.</p>
                </div>
                <p id="sdUploadStatus" class="hidden text-sm text-gray-600"></p>
            </div>
            <div class="px-6 py-4 border-t border-gray-100 flex justify-end gap-2">
                <button type="button" onclick="sdCloseModal('sdUploadModal')"
                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 transition-all">Cancel</button>
                <button type="button" id="sdUploadBtn" onclick="sdSubmitUpload()"
                        class="inline-flex items-center gap-2 px-4 py-2 primary-gradient text-white text-sm font-semibold rounded-lg hover:opacity-90 transition-all disabled:opacity-50 disabled:cursor-not-allowed">Upload</button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    const CSRF = '{{ csrf_token() }}';
    const URLS = {
        folderStore:   '{{ route('delivery.support.document-folders.store', $support->id, false) }}',
        folderBase:    '{{ route('delivery.support.document-folders.store', $support->id, false) }}',
        uploadSession: '{{ route('delivery.support.documents.upload-session', $support->id, false) }}',
        finalize:      '{{ route('delivery.support.documents.finalize-upload', $support->id, false) }}',
        documentBase:  '{{ route('delivery.support.documents.upload-session', $support->id, false) }}'.replace(/\/create-upload-session$/, ''),
    };
    const HEADERS = { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': CSRF };

    function notify(message, type) {
        if (typeof showToast === 'function') showToast(message, type || 'info');
        else if (typeof showNotification === 'function') showNotification(message, type || 'info');
        else alert(message);
    }
    // Setelah perubahan, muat ulang halaman ke section ini supaya daftar folder
    // dan dokumen selalu sama dengan data di server.
    function reloadHere() {
        window.location.hash = 'support-documents';
        window.location.reload();
    }
    async function postJson(url, method, body) {
        const res  = await fetch(url, { method, headers: HEADERS, body: body ? JSON.stringify(body) : undefined });
        let data = {};
        try { data = await res.json(); } catch (e) { /* bukan JSON */ }
        if (!res.ok || data.success === false) {
            const firstError = data.errors ? Object.values(data.errors)[0][0] : null;
            throw new Error(firstError || data.message || 'Request failed (' + res.status + ').');
        }
        return data;
    }

    window.sdCloseModal = id => document.getElementById(id).classList.add('hidden');
    const openModal = id => document.getElementById(id).classList.remove('hidden');

    window.sdToggleFolder = function (folder) {
        const body = folder.querySelector('.sd-body');
        const open = body.classList.toggle('hidden') === false;
        folder.querySelector('.sd-chevron').classList.toggle('rotate-90', open);
    };
    window.sdSetAllFolders = function (open) {
        document.querySelectorAll('#sdFolderList .sd-folder').forEach(f => {
            f.querySelector('.sd-body').classList.toggle('hidden', !open);
            f.querySelector('.sd-chevron').classList.toggle('rotate-90', open);
        });
    };

    // ── Folder: tambah / ganti nama + nomor ───────────────────────────────
    window.sdOpenFolderModal = function (folderEl) {
        const list = document.getElementById('sdFolderList');
        document.getElementById('sdFolderId').value     = folderEl ? folderEl.dataset.folderId : '';
        document.getElementById('sdFolderNumber').value = folderEl ? folderEl.dataset.folderNumber : list.dataset.nextNumber;
        document.getElementById('sdFolderName').value   = folderEl ? folderEl.dataset.folderName : '';
        document.getElementById('sdFolderModalTitle').textContent = folderEl ? 'Edit Folder' : 'Add Folder';
        openModal('sdFolderModal');
        document.getElementById('sdFolderName').focus();
    };
    window.sdSubmitFolder = async function (e) {
        e.preventDefault();
        const id  = document.getElementById('sdFolderId').value;
        const btn = document.getElementById('sdFolderSaveBtn');
        const body = {
            number: parseInt(document.getElementById('sdFolderNumber').value, 10),
            name:   document.getElementById('sdFolderName').value.trim(),
        };
        btn.disabled = true;
        try {
            const data = await postJson(id ? URLS.folderBase + '/' + id : URLS.folderStore, 'POST', body); // POST saja: WAF edge di production menolak PATCH/DELETE
            notify(data.warning ? data.message + ' ' + data.warning : data.message, data.warning ? 'warning' : 'success');
            reloadHere();
        } catch (err) {
            notify(err.message, 'error');
            btn.disabled = false;
        }
    };
    window.sdDeleteFolder = async function (folderEl) {
        if (!confirm('Delete folder "' + folderEl.dataset.folderDisplay + '"? A folder can only be deleted when it has no documents.')) return;
        try {
            const data = await postJson(URLS.folderBase + '/' + folderEl.dataset.folderId + '/delete', 'POST');
            notify(data.warning ? data.message + ' ' + data.warning : data.message, data.warning ? 'warning' : 'success');
            reloadHere();
        } catch (err) {
            notify(err.message, 'error');
        }
    };

    // ── Dokumen ───────────────────────────────────────────────────────────
    window.sdDeleteDocument = async function (documentId, btn) {
        if (!confirm('Delete this document from the list? The file in OneDrive is not removed.')) return;
        btn.disabled = true;
        try {
            await postJson(URLS.documentBase + '/' + documentId + '/delete', 'POST');
            notify('Document deleted successfully.', 'success');
            reloadHere();
        } catch (err) {
            notify(err.message, 'error');
            btn.disabled = false;
        }
    };

    window.sdOpenUploadModal = function (folderId) {
        document.getElementById('sdUploadFolder').value = folderId ? String(folderId) : '';
        document.getElementById('sdUploadType').value   = '';
        document.getElementById('sdUploadName').value   = '';
        document.getElementById('sdUploadFile').value   = '';
        document.getElementById('sdUploadStatus').classList.add('hidden');
        document.getElementById('sdUploadBtn').disabled = false;
        openModal('sdUploadModal');
    };

    async function uploadChunked(uploadUrl, file, onProgress) {
        const CHUNK = 5 * 1024 * 1024;
        let start = 0, itemId = null;
        while (start < file.size) {
            const end = Math.min(start + CHUNK, file.size);
            const res = await fetch(uploadUrl, {
                method: 'PUT',
                headers: {
                    'Content-Range': 'bytes ' + start + '-' + (end - 1) + '/' + file.size,
                    'Content-Type': file.type || 'application/octet-stream',
                },
                body: file.slice(start, end),
            });
            if (res.status === 202) {
                onProgress(Math.round(end / file.size * 95));
            } else if (res.status === 200 || res.status === 201) {
                itemId = (await res.json()).id;
                onProgress(100);
            } else {
                throw new Error('OneDrive upload failed (' + res.status + '): ' + await res.text());
            }
            start = end;
        }
        return itemId;
    }

    window.sdSubmitUpload = async function () {
        const folderId = document.getElementById('sdUploadFolder').value;
        const type     = document.getElementById('sdUploadType').value;
        const name     = document.getElementById('sdUploadName').value.trim();
        const file     = document.getElementById('sdUploadFile').files[0];
        const btn      = document.getElementById('sdUploadBtn');
        const status   = document.getElementById('sdUploadStatus');

        if (!folderId) return notify('Please choose a folder.', 'error');
        if (!type)     return notify('Please select a document type.', 'error');
        if (!file)     return notify('Please select a file first.', 'error');
        if (file.size > 100 * 1024 * 1024) return notify('File size must not exceed 100 MB.', 'error');

        btn.disabled = true;
        status.classList.remove('hidden');
        status.textContent = 'Preparing upload...';
        try {
            const session = await postJson(URLS.uploadSession, 'POST', { filename: file.name, document_type: type, folder_id: folderId });
            const itemId  = await uploadChunked(session.upload_url, file, pct => { status.textContent = 'Uploading... ' + pct + '%'; });
            if (!itemId) throw new Error('Upload completed but no item ID returned.');

            status.textContent = 'Finalizing...';
            await postJson(URLS.finalize, 'POST', {
                onedrive_item_id: itemId, filename: file.name, document_name: name, document_type: type, folder_id: folderId,
            });
            notify('Document uploaded successfully!', 'success');
            reloadHere();
        } catch (err) {
            notify(err.message || 'An error occurred during upload.', 'error');
            btn.disabled = false;
            status.classList.add('hidden');
        }
    };
})();
</script>
