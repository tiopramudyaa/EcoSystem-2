<?php

namespace App\Services\Whatsapp;

use App\Enums\RoleId;
use App\Models\Notification;
use App\Models\WhatsappOutbox;
use App\Support\FonnteSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Memberi tahu admin soal integrasi WhatsApp: lonceng + web push ke setiap EC
 * Administrator, dan bila diatur, pesan ke grup admin.
 *
 * Pesan grup admin masuk antrean yang sama dengan pesan lain: bila gateway sedang
 * putus, ia dicoba ulang dan sampai sesudah pulih. Lonceng tidak bergantung pada
 * WhatsApp. Tiap jenis peringatan punya jeda sendiri agar tidak membanjiri.
 * Kegagalan membuat peringatan tidak boleh menghentikan pengiriman.
 */
class AdminAlert
{
    public const TYPE = 'whatsapp_alert';

    /** Pesan dianggap bermasalah setelah sekian percobaan (sekitar 6 menit). */
    public const STRUGGLING_ATTEMPTS = 3;

    /** Jarak minimum antar peringatan sejenis, juga bila gateway putus-sambung. */
    private const REPEAT_HOURS = 6;

    /** Digit terakhir source_id: peringatan gangguan yang lebih baru menggantikan yang lama. */
    private const KIND_FAILING = 1;
    private const KIND_GAVE_UP = 2;

    private const KEY_FAILING = 'whatsapp_alert_failing';
    private const KEY_GAVE_UP = 'whatsapp_alert_gave_up';
    private const KEY_CONFIG = 'whatsapp_alert_config';
    private const KEY_EXPIRY = 'whatsapp_alert_expiry_';

    /** Sesudah satu run pengiriman. $gaveUp = baris yang baru saja berstatus Failed. */
    public function afterRun(int $gaveUp): void
    {
        $this->guarded(function () use ($gaveUp) {
            // Peringatan itu sendiri tidak dihitung, agar tidak memperingatkan dirinya.
            $struggling = WhatsappOutbox::where('status', WhatsappOutbox::PENDING)
                ->where('event_type', '!=', WhatsappOutbox::EVENT_ADMIN_ALERT)
                ->where('attempts', '>=', self::STRUGGLING_ATTEMPTS);

            $waiting = (clone $struggling)->count();
            // Jedanya sengaja TIDAK dilepas saat pulih: gateway yang putus-sambung
            // akan membanjiri grup admin.
            if ($waiting > 0) {
                $this->once(self::KEY_FAILING, now()->addHours(self::REPEAT_HOURS), function () use ($struggling, $waiting) {
                    $error = $this->lastError($struggling);
                    $this->tellEveryone(
                        "{$waiting} WhatsApp message(s) are not going through and are still being retried. " . ($error ? "Last error: {$error}" : ''),
                        "{$waiting} pesan WhatsApp belum terkirim dan masih dicoba ulang." . ($error ? "\nError terakhir: {$error}" : ''),
                        now()->getTimestamp() * 10 + self::KIND_FAILING,
                    );
                });
            }

            if ($gaveUp > 0) {
                $this->once(self::KEY_GAVE_UP, now()->addHours(self::REPEAT_HOURS), function () {
                    $failed = WhatsappOutbox::where('status', WhatsappOutbox::FAILED)
                        ->where('event_type', '!=', WhatsappOutbox::EVENT_ADMIN_ALERT);
                    $count = (clone $failed)->count();
                    $error = $this->lastError($failed);
                    $this->tellEveryone(
                        "{$count} WhatsApp message(s) have stopped retrying and need Retry on the settings page. " . ($error ? "Last error: {$error}" : ''),
                        "{$count} pesan WhatsApp berhenti dicoba dan perlu Retry di halaman pengaturan." . ($error ? "\nError terakhir: {$error}" : ''),
                        now()->getTimestamp() * 10 + self::KIND_GAVE_UP,
                    );
                });
            }
        });
    }

    /** Integrasi dinyalakan tetapi tidak bisa mengirim sama sekali (hanya lonceng). */
    public function cannotSend(string $reason): void
    {
        $this->guarded(fn () => $this->once(self::KEY_CONFIG, now()->addDay(), fn () => $this->notify("WhatsApp integration is on but cannot send. {$reason}")));
    }

    /** Masa aktif Fonnte: $days = sisa hari (negatif bila sudah lewat). */
    public function expiry(Carbon $date, int $days, string $package): void
    {
        $this->guarded(function () use ($date, $days, $package) {
            $state = $days < 0 ? 'expired' : 'soon';
            $this->once(self::KEY_EXPIRY . $date->format('Ymd') . '_' . $state, now()->addDays(30), function () use ($date, $days, $package) {
                $english = $date->format('j F Y');
                $local = $date->copy()->locale('id')->translatedFormat('j F Y');
                $plan = $package !== '' ? " ({$package})" : '';

                [$bell, $group] = match (true) {
                    $days < 0 => [
                        "The Fonnte package{$plan} expired on {$english}. Renew it so WhatsApp messages keep going out.",
                        "Masa aktif Fonnte{$plan} *sudah berakhir* pada {$local}. Mohon segera diperpanjang agar pesan WhatsApp tetap terkirim.",
                    ],
                    default => [
                        'The Fonnte package' . $plan . ' expires ' . ($days === 0 ? 'today' : 'tomorrow') . ", {$english}. Renew it so WhatsApp messages keep going out.",
                        'Masa aktif Fonnte' . $plan . ' berakhir *' . ($days === 0 ? 'hari ini' : 'besok') . "*, {$local}. Mohon segera diperpanjang agar pesan WhatsApp tetap terkirim.",
                    ],
                };

                // Satu pesan grup per tanggal kedaluwarsa, juga bila cache terhapus.
                $this->tellEveryone($bell, $group, (int) $date->format('Ymd') * 10 + ($days < 0 ? 1 : 0));
            });
        });
    }

    private function tellEveryone(string $bell, string $group, int $sourceId): void
    {
        $this->notify($bell);
        $this->queueForGroup($group, $sourceId);
    }

    private function queueForGroup(string $text, int $sourceId): void
    {
        $settings = FonnteSettings::all();
        if ($settings['admin_group_id'] === '') {
            return;
        }

        $link = rtrim((string) config('app.url'), '/') . route('admin.whatsapp-settings', [], false);

        // Selama gangguan, cukup satu peringatan tiap jenis yang menunggu: yang terbaru.
        $kind = $sourceId % 10;
        if (in_array($sourceId > 1_000_000_000 ? $kind : 0, [self::KIND_FAILING, self::KIND_GAVE_UP], true)) {
            WhatsappOutbox::where('event_type', WhatsappOutbox::EVENT_ADMIN_ALERT)
                ->where('status', WhatsappOutbox::PENDING)
                ->whereRaw('source_id % 10 = ?', [$kind])
                ->where('source_id', '>', 1_000_000_000)
                ->update(['status' => WhatsappOutbox::SKIPPED, 'last_error' => 'Replaced by a newer alert.']);
        }

        DB::table('whatsapp_outbox')->insertOrIgnore([
            'event_type' => WhatsappOutbox::EVENT_ADMIN_ALERT,
            'source_id'  => $sourceId,
            'target'     => $settings['admin_group_id'],
            'group_name' => $settings['admin_group_name'],
            'status'     => WhatsappOutbox::PENDING,
            // Waktu dicantumkan karena pesan bisa baru sampai setelah gangguan selesai.
            'message'    => "*EcoSystem: peringatan WhatsApp*\n" . now()->format('d/m/Y H:i') . "\n\n{$text}\n\n{$link}",
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Satu peringatan per jeda. Bila gagal dibuat, jedanya dilepas agar dicoba lagi. */
    private function once(string $key, \DateTimeInterface $until, \Closure $send): void
    {
        if (!Cache::add($key, true, $until)) {
            return;
        }

        try {
            $send();
        } catch (\Throwable $e) {
            Cache::forget($key);
            throw $e;
        }
    }

    private function lastError($query): string
    {
        return mb_substr((string) (clone $query)->orderByDesc('updated_at')->value('last_error'), 0, 200);
    }

    private function notify(string $preview): void
    {
        $adminIds = DB::table('employee_role_assignment')
            ->where('role_id', RoleId::EC_ADMINISTRATOR->value)
            ->distinct()
            ->pluck('employee_id');

        foreach ($adminIds as $adminId) {
            Notification::create([
                'employee_id' => $adminId,
                'type'        => self::TYPE,
                'from_name'   => 'WhatsApp Settings',
                'preview'     => mb_substr(trim($preview), 0, 300),
                'link'        => route('admin.whatsapp-settings', [], false),
                'is_read'     => false,
            ]);
        }
    }

    private function guarded(\Closure $callback): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::warning('WhatsApp AdminAlert failed', ['error' => $e->getMessage()]);
        }
    }
}
