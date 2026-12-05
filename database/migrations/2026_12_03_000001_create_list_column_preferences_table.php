<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pilihan kolom yang tampil di tabel list (mulai dari Support Tickets), per karyawan.
 * Yang disimpan adalah kolom yang DISEMBUNYIKAN (`hidden`, daftar key), bukan yang
 * tampil, supaya kolom baru yang ditambahkan ke list otomatis muncul bagi semua orang.
 * Satu baris per karyawan per list; tanpa baris = tampilan standar (semua kolom).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('list_column_preferences')) {
            return;
        }

        Schema::create('list_column_preferences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('list_key', 40);
            $table->json('hidden');
            $table->timestamps();

            $table->unique(['employee_id', 'list_key'], 'list_column_preferences_owner_list_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_column_preferences');
    }
};
