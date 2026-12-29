<?php

namespace App\Services\Teams;

use App\Models\TeamsOutboxItem;
use App\Models\Ticket;
use App\Models\TicketTeamsChat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Group chat tiket mengikuti status tiketnya: dihapus dari Teams saat tiket
 * Closed/Cancelled supaya daftar chat anggota tidak menumpuk, dan dipulihkan
 * saat tiket dibuka lagi (keputusan 21 Des 2026).
 *
 * Kenapa sapuan terjadwal, bukan hook di tombol close: status Closed datang
 * dari beberapa jalur (tombol di EcoSystem, konfirmasi customer, JARVIES yang
 * menulis langsung ke tabel `ticket`). Sapuan menangkap semuanya.
 *
 * Penghapusannya soft delete Graph (`DELETE /chats/{id}`), yang bisa dibatalkan
 * lewat `POST /teamwork/deletedChats/{id}/undoDelete`. Keduanya HANYA tersedia untuk izin
 * aplikasi `Chat.ManageDeletion.All`. Riwayat diskusinya sendiri tetap aman di
 * tiket: setiap pesan chat sudah disalin sebagai internal note.
 *
 * Hanya tiket yang ditutup setelah fitur dinyalakan yang chat-nya dihapus:
 * lihat arm().
 *
 * Selama chat terhapus, `sync_enabled` dimatikan supaya outbox, polling, dan
 * jalur lain yang memeriksanya tidak menyentuh chat yang sudah tidak ada.
 */
class TeamsChatLifecycleService
{
    /** Status tiket yang membuat chat-nya dihapus. */
    public const CLOSED_STATUSES = ['closed', 'cancelled'];

    /**
     * Pesan antrean yang lebih tua dari ini tidak lagi ditunggu sebelum chat
     * dihapus (flow 7 sedang bermasalah, misalnya). Pesan yang masih baru
     * ditunggu dulu supaya note terakhir saat close sempat terposting.
     */
    public const OUTBOX_WAIT_MINUTES = 10;

    /** Chat yang baru gagal dihapus/dipulihkan ditahan selama ini sebelum dicoba lagi. */
    public const RETRY_AFTER_MINUTES = 15;

    public function __construct(
        private readonly TeamsGraphClient $graph,
        private readonly TeamsChatService $chats,
    ) {
    }

    public function isEnabled(): bool
    {
        return $this->chats->isEnabled()
            && (bool) config('services.teams_sync.delete_closed_chats');
    }

    /**
     * Tandai chat yang tiketnya kini terbuka sebagai "boleh dihapus nanti".
     *
     * Hanya chat bertanda yang dihapus saat tiketnya ditutup, jadi chat tiket
     * yang sudah Closed sebelum fitur dinyalakan tidak pernah tersentuh
     * (keputusan 29 Des 2026). Lewat query builder supaya updated_at, yang
     * dipakai jeda coba-ulang, tidak ikut berubah. Mengembalikan jumlah baris.
     */
    public function arm(): int
    {
        return DB::table('ticket_teams_chat')
            ->whereNull('close_cleanup_armed_at')
            ->whereNull('chat_deleted_at')
            ->whereIn('ticket_id', function ($q) {
                $q->select('ticket_id')->from('ticket')
                    ->whereNotIn('status', self::CLOSED_STATUSES)
                    ->whereNull('deleted_at');
            })
            ->update(['close_cleanup_armed_at' => now()]);
    }

    /** Chat bertanda yang tiketnya Closed/Cancelled dan masih ada di Teams. */
    public function deletable(int $limit = 25): Collection
    {
        return TicketTeamsChat::query()
            ->whereNull('chat_deleted_at')
            ->whereNotNull('close_cleanup_armed_at')
            ->whereIn('ticket_id', function ($q) {
                $q->select('ticket_id')->from('ticket')->whereIn('status', self::CLOSED_STATUSES);
            })
            ->where(fn ($q) => $this->notBackingOff($q))
            ->orderBy('updated_at')
            ->limit($limit)
            ->get();
    }

    /** Chat yang sudah dihapus padahal tiketnya kini terbuka lagi. */
    public function restorable(int $limit = 25): Collection
    {
        return TicketTeamsChat::query()
            ->whereNotNull('chat_deleted_at')
            ->whereIn('ticket_id', function ($q) {
                $q->select('ticket_id')->from('ticket')
                    ->whereNotIn('status', self::CLOSED_STATUSES)
                    ->whereNull('deleted_at');
            })
            ->where(fn ($q) => $this->notBackingOff($q))
            ->orderBy('chat_deleted_at')
            ->limit($limit)
            ->get();
    }

    /**
     * Hapus satu chat. Mengembalikan 'deleted', 'waiting' (masih ada pesan di
     * antrean kirim), atau 'failed'.
     */
    public function delete(TicketTeamsChat $chat): string
    {
        $waiting = TeamsOutboxItem::where('chat_id', $chat->chat_id)
            ->whereIn('status', [TeamsOutboxItem::STATUS_PENDING, TeamsOutboxItem::STATUS_SENDING])
            ->where('created_at', '>=', now()->subMinutes(self::OUTBOX_WAIT_MINUTES))
            ->exists();

        if ($waiting) {
            return 'waiting';
        }

        try {
            $this->graph->delete(TeamsGraphClient::chatPath($chat->chat_id));
        } catch (TeamsGraphException $e) {
            // 404: chat sudah tidak ada (dihapus orang lain) - hasil akhirnya sama.
            if ($e->status !== 404) {
                $this->fail($chat, 'hapus', $e);

                return 'failed';
            }
        }

        $chat->forceFill([
            'chat_deleted_at' => now(),
            'sync_enabled'    => false,
            'lifecycle_error' => null,
        ])->save();

        Log::info('TeamsChatLifecycle: group chat tiket dihapus', [
            'ticket_id' => $chat->ticket_id,
            'chat_id'   => $chat->chat_id,
        ]);

        return 'deleted';
    }

    /**
     * Pulihkan chat tiket yang dibuka lagi. Mengembalikan 'restored',
     * 'recreated' (chat lama sudah tidak bisa dipulihkan, dibuat grup baru),
     * atau 'failed'.
     */
    public function restore(TicketTeamsChat $chat): string
    {
        try {
            // Chat terhapus hidup sebagai resource deletedChat, bukan di /chats
            // (terbukti 21 Des 2026: /chats/{id}/undoSoftDelete tidak ada).
            $this->graph->post('teamwork/deletedChats/' . rawurlencode($chat->chat_id) . '/undoDelete', []);
        } catch (TeamsGraphException $e) {
            if ($e->status === 404) {
                // Tidak ada di deletedChats: bisa karena sudah dipulihkan dari
                // luar EcoSystem (chat-nya hidup lagi), atau sudah lewat masa
                // pulihnya. Hanya yang kedua yang dibuatkan grup baru.
                if ($this->chatExists($chat->chat_id)) {
                    return $this->markRestored($chat);
                }

                return $this->recreate($chat);
            }

            $this->fail($chat, 'pulihkan', $e);

            return 'failed';
        }

        return $this->markRestored($chat);
    }

    /**
     * Chat masih/lagi ada di Teams? Galat selain 404 dianggap "ada", supaya
     * gangguan sesaat tidak berujung pada grup kedua untuk tiket yang sama.
     */
    private function chatExists(string $chatId): bool
    {
        try {
            $this->graph->get(TeamsGraphClient::chatPath($chatId));

            return true;
        } catch (TeamsGraphException $e) {
            return $e->status !== 404;
        }
    }

    private function markRestored(TicketTeamsChat $chat): string
    {
        // Kursor dimajukan ke sekarang: pesan selama chat terhapus memang tidak
        // ada, dan polling tidak perlu menelusuri celah itu.
        $chat->forceFill([
            'chat_deleted_at' => null,
            'sync_enabled'    => true,
            'lifecycle_error' => null,
            'last_message_at' => now(),
            'poll_failures'   => 0,
        ])->save();

        Log::info('TeamsChatLifecycle: group chat tiket dipulihkan', [
            'ticket_id' => $chat->ticket_id,
            'chat_id'   => $chat->chat_id,
        ]);

        return 'restored';
    }

    /**
     * Chat lama sudah lewat masa pulihnya: buat grup baru lewat jalur yang sama
     * dengan tiket baru (anggota tiket saat ini, kartu tiket dari flow 5).
     *
     * Baris lama dihapus lebih dulu karena createForTicket() idempoten per tiket.
     * Riwayat ticket_message_teams merujuk chat_id lama dan tetap tersimpan.
     */
    private function recreate(TicketTeamsChat $chat): string
    {
        $ticket = Ticket::find($chat->ticket_id);

        if (!$ticket) {
            return 'failed';
        }

        $old = $chat->chat_id;

        DB::transaction(fn () => $chat->delete());

        app(TicketTeamsOnboardingService::class)->onboard(
            $ticket,
            [],
            null,
            TicketTeamsOnboardingService::FIRST_MESSAGE_CUSTOMER,
            'TeamsChatLifecycle@recreate'
        );

        $new = $this->chats->chatForTicket((int) $ticket->ticket_id);

        Log::info('TeamsChatLifecycle: chat lama tidak bisa dipulihkan, grup baru dibuat', [
            'ticket_id'   => $ticket->ticket_id,
            'old_chat_id' => $old,
            'new_chat_id' => $new?->chat_id,
        ]);

        return $new ? 'recreated' : 'failed';
    }

    private function notBackingOff($q): void
    {
        $q->whereNull('lifecycle_error')
            ->orWhere('updated_at', '<', now()->subMinutes(self::RETRY_AFTER_MINUTES));
    }

    private function fail(TicketTeamsChat $chat, string $action, TeamsGraphException $e): void
    {
        $hint = $e->status === 403
            ? ' (izin aplikasi Chat.ManageDeletion.All belum diberikan?)'
            : '';

        // updated_at disetel eksplisit: galat yang sama persis tidak membuat
        // model dirty, dan tanpa ini jeda coba-ulang tidak pernah dimulai lagi.
        $chat->forceFill([
            'lifecycle_error' => mb_substr("Gagal {$action} chat: HTTP {$e->status} {$e->graphCode}{$hint}", 0, 500),
            'updated_at'      => now(),
        ])->save();

        Log::warning("TeamsChatLifecycle: gagal {$action} group chat tiket", [
            'ticket_id' => $chat->ticket_id,
            'chat_id'   => $chat->chat_id,
            'status'    => $e->status,
            'code'      => $e->graphCode,
        ]);
    }
}
