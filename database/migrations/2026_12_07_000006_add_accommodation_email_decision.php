<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keputusan Approve atau Reject diambil oleh penerima email lewat tautan di email, bukan oleh approver
 * internal. Saat permintaan diajukan, email langsung dikirim dengan tautan itu.
 *
 *   decision_token_hash   sha256 dari token tautan (token asli hanya ada di email). Dibuat ulang tiap
 *                         email dikirim, jadi tautan lama langsung mati.
 *   decision_expires_at   batas waktu tautan.
 *   decided_by_name       nama yang diketik penerima saat memutuskan (orang luar tidak punya akun).
 *   decided_via           link = penerima email, staff = dibatalkan oleh pembuat atau pemegang fungsi.
 *
 * Fungsi accommodation.approve tetap ada (slug sama) tetapi artinya sekarang melihat semua permintaan,
 * membatalkan, dan mengirim ulang, jadi namanya diganti.
 */
return new class extends Migration
{
    public const SLUG = 'accommodation.approve';

    public function up(): void
    {
        if (Schema::hasTable('accommodation_requests') && !Schema::hasColumn('accommodation_requests', 'decision_token_hash')) {
            Schema::table('accommodation_requests', function (Blueprint $table) {
                $table->string('decision_token_hash', 64)->nullable()->after('email_attempts')->index();
                $table->timestamp('decision_expires_at')->nullable()->after('decision_token_hash');
                $table->string('decided_by_name', 150)->nullable()->after('decided_by');
                $table->string('decided_via', 10)->nullable()->after('decided_by_name');
            });

            // Permintaan lama yang masih menunggu approver internal belum pernah dikirim emailnya:
            // tandai gagal supaya pembuatnya bisa memakai Resend Email.
            DB::table('accommodation_requests')
                ->where('status', 'submitted')
                ->where('email_status', 'pending')
                ->update([
                    'email_status' => 'failed',
                    'email_error'  => 'The email was not sent yet. Use Resend Email.',
                ]);
        }

        if (Schema::hasTable('menu')) {
            DB::table('menu')->where('slug', self::SLUG)->update(['name' => 'Manage All Accommodation Requests']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('menu')) {
            DB::table('menu')->where('slug', self::SLUG)->update(['name' => 'Approve or Reject Accommodation Request']);
        }

        if (Schema::hasTable('accommodation_requests') && Schema::hasColumn('accommodation_requests', 'decision_token_hash')) {
            Schema::table('accommodation_requests', function (Blueprint $table) {
                $table->dropIndex(['decision_token_hash']);
                $table->dropColumn(['decision_token_hash', 'decision_expires_at', 'decided_by_name', 'decided_via']);
            });
        }
    }
};
