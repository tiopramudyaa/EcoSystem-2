<?php

namespace App\Services\Whatsapp;

use App\Support\FonnteSettings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Pengingat H-1 masa aktif paket Fonnte. Tanggalnya dibaca dari status device
 * (format yang diterima dari Fonnte: "4 January 2027").
 */
class AccountExpiryReminder
{
    /** Sebelum jam ini tidak ada pengingat. */
    private const FROM_HOUR = 8;

    public function __construct(
        private readonly FonnteClient $fonnte,
        private readonly AdminAlert $alert,
    ) {}

    /** Mengembalikan keterangan singkat untuk output command. */
    public function run(): string
    {
        $settings = FonnteSettings::all();
        if (!FonnteSettings::isReady($settings)) {
            return 'integration is off';
        }
        if (now()->hour < self::FROM_HOUR) {
            return 'before ' . self::FROM_HOUR . ':00';
        }

        $response = $this->fonnte->device(FonnteSettings::token($settings));
        if (!$response['ok']) {
            Log::warning('AccountExpiryReminder: device check failed', ['error' => $response['error']]);

            return 'device check failed';
        }

        $date = $this->parse($response['data']['expired'] ?? null);
        if (!$date) {
            Log::warning('AccountExpiryReminder: expiry date not understood', ['expired' => $response['data']['expired'] ?? null]);

            return 'no expiry date';
        }

        $days = (int) round(now()->startOfDay()->diffInDays($date, false));
        if ($days > 1) {
            return "expires in {$days} days";
        }

        $this->alert->expiry($date, $days, (string) ($response['data']['package'] ?? ''));

        return $days < 0 ? 'expired' : 'reminder due';
    }

    private function parse(mixed $value): ?Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        try {
            // Angka panjang = unix timestamp; selain itu tanggal teks.
            $date = ctype_digit($value) && strlen($value) >= 9
                ? Carbon::createFromTimestamp((int) $value, config('app.timezone'))
                : Carbon::parse($value);

            return $date->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }
}
