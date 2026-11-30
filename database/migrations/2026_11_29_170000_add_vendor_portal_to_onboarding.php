<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('registration_id')->unique()->constrained('vendor_registrations')->cascadeOnDelete();
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->unsignedInteger('session_version')->default(1);
            $table->timestamps();
        });

        Schema::create('vendor_portal_tokens', function (Blueprint $table) {
            $table->foreignId('vendor_account_id')->constrained('vendor_accounts')->cascadeOnDelete();
            $table->string('purpose', 12);
            $table->char('digest', 64)->unique();
            $table->timestamp('expires_at');
            $table->primary(['vendor_account_id', 'purpose']);
        });

        Schema::create('vendor_question_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_en')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::table('vendor_questions', function (Blueprint $table) {
            $table->foreignId('category_id')->nullable()->constrained('vendor_question_categories')->nullOnDelete();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->json('option_labels')->nullable();
        });
        Schema::table('vendor_document_fields', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
        });
        Schema::table('vendor_documents', function (Blueprint $table) {
            $table->string('path')->nullable()->change();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->char('sha256', 64)->nullable();
            $table->string('review_status', 12)->default('pending');
            $table->text('review_note')->nullable();
        });
        Schema::table('vendor_status_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->boolean('visible_to_vendor')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_portal_tokens');
        Schema::dropIfExists('vendor_accounts');
        Schema::table('vendor_questions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('category_id');
            $table->dropUnique(['legacy_id']);
            $table->dropColumn(['legacy_id', 'option_labels']);
        });
        Schema::dropIfExists('vendor_question_categories');
        Schema::table('vendor_document_fields', function (Blueprint $table) {
            $table->dropUnique(['legacy_id']);
            $table->dropColumn('legacy_id');
        });
        Schema::table('vendor_documents', function (Blueprint $table) {
            $table->dropUnique(['legacy_id']);
            $table->dropColumn(['legacy_id', 'sha256', 'review_status', 'review_note']);
        });
        Schema::table('vendor_status_logs', function (Blueprint $table) {
            $table->dropUnique(['legacy_id']);
            $table->dropColumn(['legacy_id', 'visible_to_vendor']);
        });
    }
};
