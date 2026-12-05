<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Template pilihan kolom list (mis. "Tampilan SLA"), milik pribadi satu karyawan.
 * Sama seperti list_column_preferences, yang disimpan adalah kolom yang DISEMBUNYIKAN.
 * Tidak ada template Global: setiap template hanya terlihat oleh pemiliknya.
 * Nama unik per karyawan per list.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('list_column_templates')) {
            return;
        }

        Schema::create('list_column_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('employee_id');
            $table->string('list_key', 40);
            $table->string('name', 80);
            $table->json('hidden');
            $table->timestamps();

            $table->unique(['employee_id', 'list_key', 'name'], 'list_column_templates_owner_list_name_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('list_column_templates');
    }
};
