<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_legacy_imports', function (Blueprint $table) {
            $table->id();
            $table->string('entity', 20);
            $table->string('source_key', 190);
            $table->string('target_key', 120);
            $table->string('batch', 36)->index();
            $table->boolean('created_target');
            $table->char('fingerprint', 64);
            $table->json('source_metadata');
            $table->unique(['entity', 'source_key']);
        });

        DB::table('menu')->where('slug', 'legal.compliance')->update(['name' => 'Compliance Portal']);
    }

    public function down(): void
    {
        if (DB::table('compliance_legacy_imports')->exists()) {
            throw new RuntimeException('Roll back only the intended compliance import before removing its provenance table.');
        }
        Schema::dropIfExists('compliance_legacy_imports');
        DB::table('menu')->where('slug', 'legal.compliance')->update(['name' => 'Compliance Management']);
    }
};
