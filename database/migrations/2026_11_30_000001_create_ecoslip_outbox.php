<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecoslip_outbox', function (Blueprint $table) {
            $table->id();
            $table->uuid('event_id')->unique();
            $table->uuid('revision');
            $table->string('dataset', 24);
            $table->string('month', 7)->default('');
            $table->char('fingerprint', 64);
            $table->unsignedSmallInteger('attempts')->default(0);
            // useCurrent(): a NOT NULL timestamp without a default is rejected by MariaDB (and MySQL with
            // explicit_defaults_for_timestamp off). Rows are always written with explicit values, so nothing else changes.
            $table->timestamp('available_at')->useCurrent();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('finished_at')->nullable();
            $table->string('error')->nullable();
            $table->index(['revision', 'dataset', 'month', 'id']);
            $table->index(['revision', 'finished_at', 'available_at'], 'ecoslip_outbox_pending_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecoslip_outbox');
    }
};
