<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_portal_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamp('email_verified_at')->nullable();
            $table->unsignedInteger('session_version')->default(1);
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('sales_portal_tokens', function (Blueprint $table) {
            $table->foreignId('sales_account_id')->constrained('sales_portal_accounts')->cascadeOnDelete();
            $table->string('purpose', 10);
            $table->char('digest', 64)->unique();
            $table->timestamp('expires_at');
            $table->primary(['sales_account_id', 'purpose']);
        });

        Schema::table('sales_compliance_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id')->nullable()->change();
            $table->foreignId('sales_account_id')->nullable()->constrained('sales_portal_accounts')->restrictOnDelete();
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
            $table->json('legacy_details')->nullable();
        });
        Schema::table('sales_compliance_attachments', function (Blueprint $table) {
            $table->string('original_name', 500)->change();
            $table->timestamp('verified_at')->nullable();
            $table->string('verified_by')->nullable();
        });
        Schema::table('sales_compliance_answers', function (Blueprint $table) {
            $table->json('question_snapshot')->nullable();
        });
        Schema::table('sales_compliance_questions', function (Blueprint $table) {
            $table->unsignedBigInteger('legacy_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('sales_compliance_questions', fn (Blueprint $table) => $table->dropUnique(['legacy_id']));
        Schema::table('sales_compliance_questions', fn (Blueprint $table) => $table->dropColumn('legacy_id'));
        Schema::table('sales_compliance_answers', fn (Blueprint $table) => $table->dropColumn('question_snapshot'));
        Schema::table('sales_compliance_attachments', fn (Blueprint $table) => $table->dropColumn(['verified_at', 'verified_by']));
        Schema::table('sales_compliance_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sales_account_id');
            $table->dropUnique(['legacy_id']);
        });
        Schema::table('sales_compliance_requests', fn (Blueprint $table) => $table->dropColumn(['legacy_id', 'legacy_details']));
        Schema::dropIfExists('sales_portal_tokens');
        Schema::dropIfExists('sales_portal_accounts');
    }
};
