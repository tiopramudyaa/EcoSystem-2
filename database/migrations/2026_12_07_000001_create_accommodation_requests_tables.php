<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accommodation: satu permintaan berisi daftar baris (accommodation_items): tiap baris adalah satu
 * karyawan dengan satu jenis akomodasi (pesawat, kereta, atau hotel).
 *
 * Alur: draft -> submitted -> approved (email dikirim lewat Microsoft Graph) atau rejected.
 * Status email dicatat terpisah (email_status) supaya kegagalan kirim terlihat dan bisa
 * dikirim ulang tanpa mengubah keputusan approval.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accommodation_requests', function (Blueprint $table) {
            $table->id();

            // Nomor yang dibaca orang (bentuk YYXXXXX: tahun dua digit dan urutan lima digit), dibuat otomatis oleh AccommodationService.
            $table->unsignedBigInteger('request_number')->unique();

            // Pemohon (yang mengisi form). Karyawan yang diberi akomodasi ada di accommodation_items.
            $table->unsignedBigInteger('requester_id');

            // support = terkait ticket, project = terkait delivery project. Tepat satu yang terisi.
            $table->enum('type', ['support', 'project']);
            $table->unsignedBigInteger('ticket_id')->nullable();
            $table->unsignedBigInteger('delivery_project_id')->nullable();

            $table->string('description', 200);
            $table->text('notes')->nullable();

            // Tujuan email. cc_emails dan bcc_emails berisi JSON array alamat.
            $table->string('to_email', 255);
            $table->json('cc_emails')->nullable();
            $table->json('bcc_emails')->nullable();

            $table->enum('status', ['draft', 'submitted', 'approved', 'rejected'])->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->unsignedBigInteger('decided_by')->nullable();
            $table->timestamp('decided_at')->nullable();

            // pending = belum waktunya kirim, sent = Graph menerima, failed = Graph menolak.
            $table->enum('email_status', ['pending', 'sent', 'failed'])->default('pending');
            $table->text('email_error')->nullable();
            $table->timestamp('email_sent_at')->nullable();
            $table->unsignedSmallInteger('email_attempts')->default(0);

            $table->timestamps();
            $table->softDeletes();

            $table->foreign('requester_id', 'acc_requester_fk')->references('employee_id')->on('employee')->cascadeOnDelete();
            $table->foreign('ticket_id', 'acc_ticket_fk')->references('ticket_id')->on('ticket')->cascadeOnDelete();
            $table->foreign('delivery_project_id', 'acc_project_fk')->references('id')->on('delivery_projects')->cascadeOnDelete();
            $table->foreign('decided_by', 'acc_decider_fk')->references('employee_id')->on('employee')->nullOnDelete();

            $table->index(['status', 'created_at'], 'acc_queue_idx');
            $table->index('requester_id', 'acc_requester_idx');
        });

        Schema::create('accommodation_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('accommodation_request_id');
            $table->unsignedBigInteger('employee_id');
            $table->enum('accommodation_type', ['plane', 'train', 'hotel']);
            $table->date('start_date');
            $table->date('finish_date');
            $table->string('leave_from', 200)->nullable();   // kosong untuk hotel
            $table->string('destination', 200);              // kota tujuan, atau kota atau nama hotel
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('accommodation_request_id', 'acci_request_fk')->references('id')->on('accommodation_requests')->cascadeOnDelete();
            $table->foreign('employee_id', 'acci_employee_fk')->references('employee_id')->on('employee')->cascadeOnDelete();
            $table->index(['employee_id', 'accommodation_type', 'start_date'], 'acci_overlap_idx');
        });

        Schema::create('accommodation_attachments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('accommodation_request_id');
            $table->string('original_name', 255);
            $table->string('path', 500);
            $table->string('mime', 150)->nullable();
            $table->unsignedBigInteger('size');
            $table->timestamps();

            $table->foreign('accommodation_request_id', 'acca_request_fk')->references('id')->on('accommodation_requests')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accommodation_attachments');
        Schema::dropIfExists('accommodation_items');
        Schema::dropIfExists('accommodation_requests');
    }
};
