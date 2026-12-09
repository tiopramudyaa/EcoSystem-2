<?php

namespace App\Http\Controllers\Delivery;

use App\Http\Controllers\Controller;
use App\Models\DeliverySupport;
use App\Models\DeliverySupportDocument;
use App\Models\DeliverySupportDocumentFolder as Folder;
use App\Services\OneDriveService;
use App\Services\SupportDocumentFolderService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Support Documents: folder dokumen dan dokumen sebuah Delivery Support.
 * Aturan folder: nomor 1 sampai 99 unik per support, nama unik per support,
 * folder hanya bisa dihapus bila kosong. Semua folder (termasuk bawaan) boleh
 * diganti nama dan nomornya.
 */
class DeliverySupportDocumentController extends Controller
{
    private const NAME_MESSAGES = [
        'name.required'  => 'Folder name is required.',
        'name.max'       => 'Folder name may not be longer than 100 characters.',
        'name.not_regex' => 'Folder name cannot contain \\ / : * ? " < > | and cannot start with a number and a dot (the number is typed separately).',
        'number.required' => 'Folder number is required.',
        'number.integer'  => 'Folder number must be a whole number.',
        'number.min'      => 'Folder number must be between 1 and 99.',
        'number.max'      => 'Folder number must be between 1 and 99.',
    ];

    private function folderRules(DeliverySupport $support, ?int $ignoreId = null): array
    {
        return [
            'number' => [
                'required', 'integer', 'min:1', 'max:' . Folder::MAX_NUMBER,
                function ($attribute, $value, $fail) use ($support, $ignoreId) {
                    $used = Folder::where('delivery_support_id', $support->id)
                        ->where('number', (int) $value)
                        ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                        ->first();
                    if ($used) {
                        $fail('Number ' . sprintf('%02d', (int) $value) . ' is already used by the folder "' . $used->display_name . '".');
                    }
                },
            ],
            'name' => [
                'required', 'string', 'max:100',
                'not_regex:~[\\\\/:*?"<>|]~',
                'not_regex:~^\s*\d+\s*\.~',
                function ($attribute, $value, $fail) use ($support, $ignoreId) {
                    $taken = Folder::where('delivery_support_id', $support->id)
                        ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
                        ->get(['name'])
                        ->contains(fn ($f) => mb_strtolower(trim($f->name)) === mb_strtolower(trim((string) $value)));
                    if ($taken) {
                        $fail('A folder with this name already exists in this support.');
                    }
                },
            ],
        ];
    }

    private function folderPayload(Folder $folder): array
    {
        return [
            'id'             => $folder->id,
            'number'         => $folder->number,
            'name'           => $folder->name,
            'display_name'   => $folder->display_name,
            'is_default'     => $folder->is_default,
            'is_deliverable' => $folder->is_deliverable,
        ];
    }

    private function documentPayload(DeliverySupportDocument $document): array
    {
        return [
            'id'            => $document->id,
            'folder_id'     => $document->folder_id,
            'document_name' => $document->document_name,
            'document_type' => $document->document_type,
            'link_document' => $document->link_document,
        ];
    }

    /** Folder milik support ini; folder support lain ditolak (404). */
    private function ownedFolder(DeliverySupport $support, Folder $folder): Folder
    {
        abort_unless((int) $folder->delivery_support_id === (int) $support->id, 404);
        return $folder;
    }

    private function duplicateNumberResponse()
    {
        return response()->json([
            'success' => false,
            'message' => 'That folder number was just taken. Please choose another number.',
        ], 422);
    }

    // ============================================
    // FOLDERS
    // ============================================

    public function storeFolder(Request $request, DeliverySupport $support)
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $request->validate($this->folderRules($support), self::NAME_MESSAGES);

        Folder::ensureDefaults($support);

        try {
            $folder = Folder::create([
                'delivery_support_id' => $support->id,
                'number'              => (int) $request->input('number'),
                'name'                => $request->input('name'),
                'is_default'          => false,
                'is_deliverable'      => false,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            return $this->duplicateNumberResponse();
        }

        $warning = null;
        try {
            (new SupportDocumentFolderService())->ensureOneDriveFolder($folder, $support);
        } catch (\Throwable $e) {
            Log::warning('OneDrive support document folder create failed', [
                'support_id' => $support->id,
                'folder_id'  => $folder->id,
                'error'      => $e->getMessage(),
            ]);
            $warning = 'The folder was added, but it could not be created in OneDrive yet. It will be created on the first upload.';
        }

        return response()->json([
            'success' => true,
            'message' => "Folder {$folder->display_name} added.",
            'warning' => $warning,
            'folder'  => $this->folderPayload($folder->refresh()),
        ]);
    }

    public function updateFolder(Request $request, DeliverySupport $support, Folder $folder)
    {
        $this->ownedFolder($support, $folder);

        $request->merge(['name' => trim((string) $request->input('name'))]);
        $request->validate($this->folderRules($support, $folder->id), self::NAME_MESSAGES);

        $folder->number = (int) $request->input('number');
        $folder->name   = $request->input('name');

        if ($folder->isDirty(['number', 'name'])) {
            try {
                (new SupportDocumentFolderService())->renameOneDriveFolder($folder);
            } catch (\Throwable $e) {
                Log::error('OneDrive support document folder rename failed', [
                    'folder_id' => $folder->id,
                    'error'     => $e->getMessage(),
                ]);
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to rename the folder in OneDrive: ' . $e->getMessage(),
                ], 500);
            }
        }

        try {
            $folder->save();
        } catch (UniqueConstraintViolationException $e) {
            return $this->duplicateNumberResponse();
        }

        return response()->json([
            'success' => true,
            'message' => 'Folder updated.',
            'folder'  => $this->folderPayload($folder),
        ]);
    }

    public function destroyFolder(DeliverySupport $support, Folder $folder)
    {
        $this->ownedFolder($support, $folder);

        if ($folder->documents()->exists()) {
            return response()->json([
                'success' => false,
                'message' => 'This folder still has documents. Delete them first.',
            ], 422);
        }

        $note = null;
        try {
            if (!(new SupportDocumentFolderService())->deleteOneDriveFolderIfEmpty($folder)) {
                $note = 'The folder in OneDrive still contains files, so it was kept there.';
            }
        } catch (\Throwable $e) {
            Log::warning('OneDrive support document folder delete failed', [
                'folder_id' => $folder->id,
                'error'     => $e->getMessage(),
            ]);
            $note = 'The folder could not be removed from OneDrive and was kept there.';
        }

        $folder->delete();

        return response()->json([
            'success' => true,
            'message' => 'Folder deleted.',
            'warning' => $note,
        ]);
    }

    // ============================================
    // DOCUMENTS (upload langsung ke OneDrive lewat upload session)
    // ============================================

    private function resolveFolder(Request $request, DeliverySupport $support): Folder
    {
        $request->validate([
            'folder_id' => [
                'required', 'integer',
                Rule::exists('delivery_support_document_folders', 'id')->where('delivery_support_id', $support->id),
            ],
        ], [
            'folder_id.required' => 'Please choose a folder.',
            'folder_id.exists'   => 'The selected folder does not belong to this support.',
        ]);

        return Folder::findOrFail($request->integer('folder_id'));
    }

    public function createUploadSession(Request $request, DeliverySupport $support)
    {
        $request->validate([
            'filename'      => 'required|string|max:255',
            'document_type' => ['required', Rule::in(DeliverySupportDocument::getDocumentTypes())],
        ]);
        $folder = $this->resolveFolder($request, $support);

        try {
            $oneDrive  = new OneDriveService();
            $uploadUrl = $oneDrive->createUploadSession(
                (new SupportDocumentFolderService($oneDrive))->ensureOneDriveFolder($folder, $support),
                $request->input('filename')
            );

            return response()->json(['success' => true, 'upload_url' => $uploadUrl]);
        } catch (\Throwable $e) {
            Log::error('Support createUploadSession failed', [
                'support_id' => $support->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to create upload session: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function finalizeUpload(Request $request, DeliverySupport $support)
    {
        $request->validate([
            'onedrive_item_id' => 'required|string|max:255',
            'document_name'    => 'nullable|string|max:255',
            'document_type'    => ['required', Rule::in(DeliverySupportDocument::getDocumentTypes())],
            'filename'         => 'required|string|max:255',
        ]);
        $folder = $this->resolveFolder($request, $support);

        try {
            $oneDrive = new OneDriveService();
            $itemId   = $request->input('onedrive_item_id');

            // Id item datang dari browser: pastikan file itu memang berada di folder
            // OneDrive tujuan sebelum dibuatkan link, supaya id item lain tidak bisa
            // dibagikan lewat endpoint ini.
            $expectedParent = (new SupportDocumentFolderService($oneDrive))->ensureOneDriveFolder($folder, $support);
            $item           = $oneDrive->getItem($itemId, 'id,parentReference');
            if (($item['parentReference']['id'] ?? null) !== $expectedParent) {
                return response()->json([
                    'success' => false,
                    'message' => 'The uploaded file was not found in the selected folder.',
                ], 422);
            }

            $shareUrl = $oneDrive->createAnonymousLink($itemId, 'view');

            $document = $support->documents()->create([
                'folder_id'        => $folder->id,
                'document_name'    => $request->input('document_name') ?: $request->input('filename'),
                'link_document'    => $shareUrl,
                'onedrive_item_id' => $request->input('onedrive_item_id'),
                'document_type'    => $request->input('document_type'),
            ]);

            return response()->json([
                'success'  => true,
                'message'  => 'Document uploaded successfully.',
                'document' => $this->documentPayload($document),
            ]);
        } catch (\Throwable $e) {
            Log::error('Support finalizeUpload failed', [
                'support_id' => $support->id,
                'error'      => $e->getMessage(),
            ]);
            return response()->json([
                'success' => false,
                'message' => 'Failed to finalize upload: ' . $e->getMessage(),
            ], 500);
        }
    }

    public function destroyDocument(DeliverySupport $support, DeliverySupportDocument $document)
    {
        abort_unless((int) $document->delivery_support_id === (int) $support->id, 404);

        $document->delete();

        return response()->json(['success' => true, 'message' => 'Document deleted successfully.']);
    }
}
