<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Folder dokumen per Delivery Support (section Support Documents).
 *
 * - Folder bawaan: 01. Administrasi dan 02. Deliverable. Nomor dan nama bisa
 *   diubah user; user juga bisa menambah folder dengan nomor sendiri.
 * - is_deliverable: folder ini dipetakan ke folder Customer Deliverable yang
 *   sudah ada di OneDrive (delivery_support.onedrive_deliverable_folder_id).
 * - onedrive_folder_id: subfolder OneDrive folder ini.
 *
 * delivery_support_documents.folder_id : folder tempat dokumen berada (dokumen
 * lama masuk ke 01. Administrasi). onedrive_item_id : item ID file di OneDrive.
 */
return new class extends Migration
{
    private const DEFAULTS = [
        1 => ['name' => 'Administrasi', 'deliverable' => false],
        2 => ['name' => 'Deliverable',  'deliverable' => true],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('delivery_support_document_folders')) {
            Schema::create('delivery_support_document_folders', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('delivery_support_id');
                $table->unsignedSmallInteger('number');
                $table->string('name', 100);
                $table->boolean('is_default')->default(false);
                $table->boolean('is_deliverable')->default(false);
                $table->string('onedrive_folder_id')->nullable();
                $table->timestamps();

                $table->foreign('delivery_support_id')
                      ->references('id')->on('delivery_support')
                      ->cascadeOnDelete();
                $table->unique(['delivery_support_id', 'number'], 'ds_doc_folders_support_number_unique');
            });
        }

        Schema::table('delivery_support_documents', function (Blueprint $table) {
            if (!Schema::hasColumn('delivery_support_documents', 'folder_id')) {
                $table->unsignedBigInteger('folder_id')->nullable()->after('delivery_support_id');
                $table->foreign('folder_id', 'ds_documents_folder_id_foreign')
                      ->references('id')->on('delivery_support_document_folders')
                      ->nullOnDelete();
            }
            if (!Schema::hasColumn('delivery_support_documents', 'onedrive_item_id')) {
                $table->string('onedrive_item_id')->nullable()->after('link_document');
            }
        });

        // Support yang sudah ada: buat folder bawaan, hubungkan 02. Deliverable
        // ke folder deliverable yang sudah ada, dan masukkan dokumen lama ke 01.
        $now = now();
        DB::table('delivery_support')->select('id', 'onedrive_deliverable_folder_id')->orderBy('id')
            ->chunkById(200, function ($supports) use ($now) {
                foreach ($supports as $support) {
                    $existing = DB::table('delivery_support_document_folders')
                        ->where('delivery_support_id', $support->id)
                        ->pluck('number')->all();

                    $rows = [];
                    foreach (self::DEFAULTS as $number => $def) {
                        if (!in_array($number, $existing)) {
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
                    }
                    if ($rows) {
                        DB::table('delivery_support_document_folders')->insert($rows);
                    }

                    $adminId = DB::table('delivery_support_document_folders')
                        ->where('delivery_support_id', $support->id)
                        ->where('number', 1)
                        ->value('id');

                    DB::table('delivery_support_documents')
                        ->where('delivery_support_id', $support->id)
                        ->whereNull('folder_id')
                        ->update(['folder_id' => $adminId]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('delivery_support_documents', function (Blueprint $table) {
            if (Schema::hasColumn('delivery_support_documents', 'folder_id')) {
                $table->dropForeign('ds_documents_folder_id_foreign');
                $table->dropColumn('folder_id');
            }
            if (Schema::hasColumn('delivery_support_documents', 'onedrive_item_id')) {
                $table->dropColumn('onedrive_item_id');
            }
        });

        Schema::dropIfExists('delivery_support_document_folders');
    }
};
