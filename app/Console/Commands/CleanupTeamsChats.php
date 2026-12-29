<?php

namespace App\Console\Commands;

use App\Services\Teams\TeamsChatLifecycleService;
use Illuminate\Console\Command;

/**
 * Hapus group chat Teams milik tiket Closed/Cancelled, dan pulihkan chat milik
 * tiket yang dibuka lagi. Lihat TeamsChatLifecycleService.
 *
 * Dijadwalkan tiap menit, jadi "langsung saat close" berarti dalam hitungan
 * menit (ditambah jeda menunggu pesan yang masih di antrean kirim).
 */
class CleanupTeamsChats extends Command
{
    protected $signature = 'teams:cleanup-chats
                            {--dry-run : Tampilkan chat yang akan dihapus/dipulihkan tanpa memanggil Graph}
                            {--limit=25 : Maksimal chat per jenis per putaran}';

    protected $description = 'Hapus group chat Teams tiket yang ditutup, pulihkan yang dibuka lagi';

    public function handle(TeamsChatLifecycleService $lifecycle): int
    {
        if (!$lifecycle->isEnabled()) {
            $this->line('Hapus chat tiket tertutup tidak aktif (TEAMS_SYNC_DELETE_CLOSED_CHATS) - dilewati.');

            return self::SUCCESS;
        }

        $limit = max(1, (int) $this->option('limit'));

        // Tandai dulu chat tiket yang sedang terbuka; hanya chat bertanda yang
        // dihapus saat tiketnya ditutup. Dry-run tidak menulis apa pun.
        if (!$this->option('dry-run')) {
            $lifecycle->arm();
        }

        $deletable  = $lifecycle->deletable($limit);
        $restorable = $lifecycle->restorable($limit);

        if ($this->option('dry-run')) {
            $this->table(
                ['aksi', 'ticket_id', 'chat_id', 'galat terakhir'],
                $deletable->map(fn ($c) => ['hapus', $c->ticket_id, $c->chat_id, $c->lifecycle_error])
                    ->concat($restorable->map(fn ($c) => ['pulihkan', $c->ticket_id, $c->chat_id, $c->lifecycle_error]))
                    ->all()
            );

            return self::SUCCESS;
        }

        $counts = [];

        foreach ($restorable as $chat) {
            $result = $lifecycle->restore($chat);
            $counts[$result] = ($counts[$result] ?? 0) + 1;
        }

        foreach ($deletable as $chat) {
            $result = $lifecycle->delete($chat);
            $counts[$result] = ($counts[$result] ?? 0) + 1;

            // Kegagalan beruntun hampir selalu soal izin yang sama untuk semua
            // chat; berhenti di sini daripada memanggil Graph puluhan kali.
            if (($counts['failed'] ?? 0) >= 3) {
                break;
            }
        }

        $summary = collect($counts)->map(fn ($n, $k) => "{$k}: {$n}")->implode(', ');
        $this->line($summary !== '' ? $summary : 'Tidak ada chat yang perlu diproses.');

        return self::SUCCESS;
    }
}
