<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Folder dokumen sebuah Delivery Support (section Support Documents).
 *
 * Folder bawaan dibuat otomatis untuk setiap support: 01. Administrasi dan
 * 02. Deliverable. Nomor dan nama semua folder (termasuk bawaan) bisa diubah,
 * dan user bebas menambah folder dengan nomor sendiri. Nama tampilan = "NN. Nama".
 */
class DeliverySupportDocumentFolder extends Model
{
    protected $table = 'delivery_support_document_folders';

    protected $fillable = [
        'delivery_support_id',
        'number',
        'name',
        'is_default',
        'is_deliverable',
        'onedrive_folder_id',
    ];

    protected $casts = [
        'number'         => 'integer',
        'is_default'     => 'boolean',
        'is_deliverable' => 'boolean',
    ];

    protected $appends = ['display_name'];

    /** Folder bawaan: nomor => [nama, dipetakan ke folder Customer Deliverable?]. */
    public const DEFAULTS = [
        1 => ['name' => 'Administrasi', 'deliverable' => false],
        2 => ['name' => 'Deliverable',  'deliverable' => true],
    ];

    public const ADMIN_NUMBER = 1;
    public const MAX_NUMBER   = 99;

    public function support()
    {
        return $this->belongsTo(DeliverySupport::class, 'delivery_support_id');
    }

    public function documents()
    {
        return $this->hasMany(DeliverySupportDocument::class, 'folder_id');
    }

    public function getDisplayNameAttribute(): string
    {
        return self::formatDisplayName($this->number, $this->name);
    }

    public static function formatDisplayName(int $number, string $name): string
    {
        return sprintf('%02d. %s', $number, $name);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('number')->orderBy('id');
    }

    /**
     * Pastikan folder bawaan ada untuk support ini. Hanya membuat yang belum ada
     * pada support yang SAMA SEKALI belum punya folder: kalau user sudah
     * menghapus atau mengubah folder bawaan, folder itu tidak dibuat ulang.
     * Dokumen tanpa folder dimasukkan ke 01. Administrasi (folder bernomor
     * terkecil bila 01 sudah diubah). Idempotent dan murah.
     */
    public static function ensureDefaults(DeliverySupport $support): void
    {
        $count = DB::table('delivery_support_document_folders')
            ->where('delivery_support_id', $support->id)
            ->count();

        if ($count === 0) {
            $now  = now();
            $rows = [];
            foreach (self::DEFAULTS as $number => $def) {
                $rows[] = [
                    'delivery_support_id' => $support->id,
                    'number'              => $number,
                    'name'                => $def['name'],
                    'is_default'          => true,
                    'is_deliverable'      => $def['deliverable'],
                    'onedrive_folder_id'  => $def['deliverable'] ? $support->onedrive_deliverable_folder_id : null,
                    'created_at'          => $now,
                    'updated_at'          => $now,
                ];
            }
            DB::table('delivery_support_document_folders')->insertOrIgnore($rows);
        }

        $orphans = DB::table('delivery_support_documents')
            ->where('delivery_support_id', $support->id)
            ->whereNull('folder_id');

        if ($orphans->exists()) {
            $target = DB::table('delivery_support_document_folders')
                ->where('delivery_support_id', $support->id)
                ->orderBy('number')
                ->value('id');

            if ($target) {
                DB::table('delivery_support_documents')
                    ->where('delivery_support_id', $support->id)
                    ->whereNull('folder_id')
                    ->update(['folder_id' => $target]);
            }
        }
    }
}
