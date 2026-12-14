{{-- Modal Support Documents (Add/Rename Folder dan Upload Document).
     Sengaja di-include di luar <section>: section memakai .card-hover yang punya
     transform saat di-hover, sehingga modal position:fixed di dalamnya ikut
     seukuran section (layar berkedip gelap-terang). --}}
@php
    $sdFolders = $support->documentFolders;
    $sdTypes   = \App\Models\DeliverySupportDocument::getDocumentTypes();
@endphp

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
        <div class="pointer-events-auto bg-white rounded-lg text-left overflow-hidden shadow-xl w-full max-w-md" style="max-height:90vh;overflow-y:auto">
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
                    <span class="block text-sm font-medium text-gray-700 mb-1">File <span class="text-red-500">*</span></span>
                    <input type="file" id="sdUploadFile" class="hidden" onchange="sdRenderFile()">
                    <button type="button" id="sdDropZone" onclick="document.getElementById('sdUploadFile').click()"                            class="w-full flex flex-col items-center gap-1 px-4 py-5 border-2 border-dashed border-gray-300 rounded-lg bg-gray-50 text-center cursor-pointer">
                        <svg class="w-6 h-6 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                        <span class="text-sm font-medium text-gray-700">Choose File</span>
                        <span class="text-xs text-gray-400">or drop a file here</span>
                    </button>
                    <div id="sdFileInfo" class="hidden flex items-center justify-between gap-3 px-3 py-2 border border-gray-300 rounded-lg bg-gray-50">
                        <div class="min-w-0">
                            <p id="sdFileName" class="text-sm font-medium text-gray-800 truncate"></p>
                            <p id="sdFileSize" class="text-xs text-gray-400"></p>
                        </div>
                        <button type="button" id="sdFileRemove" onclick="sdClearFile()" title="Remove file" aria-label="Remove file"
                                class="flex-shrink-0 p-1.5 rounded-md text-gray-500 hover:text-red-700 hover:bg-red-50 disabled:opacity-50">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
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
