<?php

namespace App\Services;

use App\Models\DeliverySupport;
use App\Models\DeliverySupportDocumentFolder;

/**
 * Sinkronisasi folder dokumen Delivery Support ke OneDrive.
 *
 * - Folder biasa    : subfolder di folder OneDrive support (onedrive_folder_id),
 *                     bernama "NN. Nama". Folder support dibuat saat dibutuhkan
 *                     (Add Folder atau upload pertama).
 * - Folder deliverable (is_deliverable): dipetakan ke folder Customer Deliverable
 *   yang sudah ada ({root}/{customer}/{support}), supaya link deliverable yang
 *   sudah dibagikan tidak putus. Folder itu tidak pernah di-rename atau dihapus
 *   dari sini karena dipakai juga oleh tombol Deliverable Folder.
 */
class SupportDocumentFolderService
{
    public function __construct(private ?OneDriveService $oneDrive = null)
    {
    }

    private function od(): OneDriveService
    {
        return $this->oneDrive ??= new OneDriveService();
    }

    /** Item ID folder OneDrive milik support; dibuat bila belum ada. */
    public function ensureSupportRoot(DeliverySupport $support): string
    {
        if ($support->onedrive_folder_id) {
            return $support->onedrive_folder_id;
        }

        $id = $this->od()->createFolder($support->name ?: 'Support-' . $support->id);
        $support->forceFill(['onedrive_folder_id' => $id])->saveQuietly();

        return $id;
    }

    /** Item ID folder Customer Deliverable support; dibuat bila belum ada. */
    public function ensureDeliverableRoot(DeliverySupport $support): string
    {
        if ($support->onedrive_deliverable_folder_id && $this->od()->itemExists($support->onedrive_deliverable_folder_id)) {
            return $support->onedrive_deliverable_folder_id;
        }

        $customerName = $support->customerDeliverableFolderName();
        if ($customerName === null) {
            throw new \RuntimeException('Client data not found. Please assign a client to this support first.');
        }

        $rootPath   = config('services.microsoft_graph.customer_deliverable_path', 'DELIVERY SUPPORT/CUSTOMER DELIVERABLE');
        $customerId = $this->od()->findOrCreateFolderInPath($rootPath, $customerName);
        $id         = $this->od()->findOrCreateSubFolderById($customerId, $support->supportDeliverableFolderName());

        $support->forceFill([
            'onedrive_deliverable_folder_id'  => $id,
            'onedrive_deliverable_folder_url' => $this->od()->createAnonymousLink($id),
        ])->saveQuietly();

        return $id;
    }

    /**
     * Item ID folder OneDrive untuk folder dokumen ini; dibuat bila belum ada
     * atau bila ID tersimpan sudah tidak valid.
     */
    public function ensureOneDriveFolder(DeliverySupportDocumentFolder $folder, ?DeliverySupport $support = null): string
    {
        $support ??= $folder->support;

        if ($folder->is_deliverable) {
            $id = $this->ensureDeliverableRoot($support);
        } elseif ($folder->onedrive_folder_id && $this->od()->itemExists($folder->onedrive_folder_id)) {
            return $folder->onedrive_folder_id;
        } else {
            $id = $this->od()->findOrCreateSubFolderById($this->ensureSupportRoot($support), $folder->display_name);
        }

        if ($folder->onedrive_folder_id !== $id) {
            $folder->onedrive_folder_id = $id;
            $folder->saveQuietly();
        }

        return $id;
    }

    /** Rename subfolder OneDrive mengikuti nama tampilan baru. Folder deliverable dilewati. */
    public function renameOneDriveFolder(DeliverySupportDocumentFolder $folder): void
    {
        if ($folder->is_deliverable) {
            return;
        }
        if ($folder->onedrive_folder_id && $this->od()->itemExists($folder->onedrive_folder_id)) {
            $this->od()->renameItem($folder->onedrive_folder_id, OneDriveService::sanitizeSegment($folder->display_name));
        }
    }

    /**
     * Hapus subfolder OneDrive hanya bila kosong. Folder deliverable tidak pernah
     * dihapus dari OneDrive.
     *
     * @return bool true bila folder OneDrive terhapus atau memang tidak ada.
     */
    public function deleteOneDriveFolderIfEmpty(DeliverySupportDocumentFolder $folder): bool
    {
        if ($folder->is_deliverable || !$folder->onedrive_folder_id) {
            return true;
        }

        try {
            $item = $this->od()->getItem($folder->onedrive_folder_id, 'id,folder');
        } catch (\Throwable $e) {
            return true;
        }

        if ((int) ($item['folder']['childCount'] ?? 0) > 0) {
            return false;
        }

        $this->od()->deleteItem($folder->onedrive_folder_id);
        return true;
    }
}
