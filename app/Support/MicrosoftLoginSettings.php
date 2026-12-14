<?php

namespace App\Support;

use App\Models\AppConfig;
use App\Models\M365SyncSetting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pengaturan "Login dengan Microsoft" (Settings > Security dan Control Center >
 * Microsoft 365 Identity, khusus EC Administrator).
 *
 * Sumber utamanya adalah tabel m365_sync_settings (dipakai bersama oleh login dan
 * sinkronisasi direktori Microsoft 365). Bila tabel itu belum ada (migrasi belum
 * dijalankan), pengaturan lama di app_configs (satu baris JSON) tetap dibaca dan
 * ditulis, jadi tidak ada yang rusak sebelum migrasi.
 *
 * - Client secret DISIMPAN TERENKRIPSI (Crypt) dan tidak pernah dikembalikan ke
 *   browser; form hanya tahu "ada secret tersimpan atau tidak".
 * - Tenant ID, Client ID, dan secret yang dikosongkan jatuh balik ke app
 *   registration Graph yang sudah ada (services.microsoft_graph.*), jadi satu
 *   app registration cukup dan hanya ada satu tanggal kedaluwarsa secret.
 * - Default MATI. Tombol login Microsoft hanya muncul bila diaktifkan DAN
 *   kredensialnya lengkap.
 * - Dibaca dalam try/catch: masalah DB tidak boleh menjatuhkan halaman login.
 */
final class MicrosoftLoginSettings
{
    public const KEY = 'security.microsoft_login';

    /** Hanya GUID (format tenant/client ID Entra) yang diterima. */
    private const GUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

    /** Baris pengaturan Microsoft 365 Identity, atau null bila tabelnya belum ada. */
    private static function row(): ?M365SyncSetting
    {
        // Satu halaman Settings membaca baris ini lewat belasan accessor: dibaca sekali per request (per instance aplikasi) dan
        // dibuang begitu baris disimpan/dihapus lewat model (lihat M365SyncSetting::booted).
        if (app()->bound(M365SyncSetting::ROW_MEMO)) {
            return app(M365SyncSetting::ROW_MEMO)['row'];
        }

        try {
            $row = M365SyncSetting::query()->find(1);
        } catch (Throwable $e) {
            return null;
        }
        app()->instance(M365SyncSetting::ROW_MEMO, ['row' => $row]);

        return $row;
    }

    /** @return array{enabled: bool, tenant_id: string, client_id: string, client_secret: string} */
    private static function stored(): array
    {
        $row = self::row();
        if ($row !== null) {
            return [
                'enabled'       => (bool) $row->identity_enabled,
                'tenant_id'     => trim((string) $row->tenant_id),
                'client_id'     => trim((string) $row->client_id),
                'client_secret' => (string) $row->client_secret_encrypted,
            ];
        }

        return self::legacyStored();
    }

    /** @return array{enabled: bool, tenant_id: string, client_id: string, client_secret: string} */
    public static function legacyStored(): array
    {
        try {
            $raw = AppConfig::getJson(self::KEY, []);
        } catch (Throwable $e) {
            Log::warning('Microsoft login setting unreadable, treating as disabled', [
                'error' => $e->getMessage(),
            ]);
            $raw = [];
        }

        $raw = is_array($raw) ? $raw : [];

        return [
            'enabled'       => (bool) ($raw['enabled'] ?? false),
            'tenant_id'     => trim((string) ($raw['tenant_id'] ?? '')),
            'client_id'     => trim((string) ($raw['client_id'] ?? '')),
            'client_secret' => (string) ($raw['client_secret'] ?? ''),
        ];
    }

    /** Dipertahankan agar pemanggil lama tetap jalan; pembacaan selalu langsung dari database. */
    public static function forget(): void
    {
    }

    public static function enabled(): bool
    {
        return self::stored()['enabled'];
    }

    public static function tenantId(): string
    {
        $stored = self::stored()['tenant_id'];

        return $stored !== '' ? $stored : trim((string) config('services.microsoft_graph.tenant_id'));
    }

    public static function clientId(): string
    {
        $stored = self::stored()['client_id'];

        return $stored !== '' ? $stored : trim((string) config('services.microsoft_graph.client_id'));
    }

    public static function clientSecret(): string
    {
        $encrypted = self::stored()['client_secret'];

        if ($encrypted !== '') {
            try {
                return Crypt::decryptString($encrypted);
            } catch (Throwable $e) {
                // APP_KEY berganti: secret lama tak terbaca. Jangan diam-diam
                // memakai secret lain, anggap tidak ada supaya admin mengisi ulang.
                Log::warning('Stored Microsoft login client secret could not be decrypted', [
                    'error' => $e->getMessage(),
                ]);

                return '';
            }
        }

        return trim((string) config('services.microsoft_graph.client_secret'));
    }

    /** Ada secret yang tersimpan lewat halaman ini (bukan dari .env)? */
    public static function hasStoredSecret(): bool
    {
        return self::stored()['client_secret'] !== '';
    }

    /** Ada nilai yang dipakai dari .env karena kolomnya dikosongkan di halaman ini? */
    public static function usesEnvFallback(): bool
    {
        $stored = self::stored();

        return $stored['tenant_id'] === '' || $stored['client_id'] === '' || $stored['client_secret'] === '';
    }

    /** Tenant/client ID untuk mengisi form (tanpa fallback env). */
    public static function storedTenantId(): string
    {
        return self::stored()['tenant_id'];
    }

    public static function storedClientId(): string
    {
        return self::stored()['client_id'];
    }

    public static function credentialsComplete(): bool
    {
        return preg_match(self::GUID_PATTERN, self::tenantId()) === 1
            && preg_match(self::GUID_PATTERN, self::clientId()) === 1
            && self::clientSecret() !== '';
    }

    /** Dipakai halaman login dan Settings: tombol tampil hanya bila true. */
    public static function loginAvailable(): bool
    {
        return self::enabled() && self::credentialsComplete();
    }

    /** URI yang harus didaftarkan di Entra (Web redirect URI). */
    public static function redirectUri(): string
    {
        return route('microsoft.callback');
    }

    /** Hanya EC Administrator (salah satu role-nya) yang boleh mengubah pengaturan ini. */
    public static function canManage(): bool
    {
        $user    = session('user') ?? [];
        $roleIds = $user['role_ids'] ?? array_filter([$user['role']['id'] ?? null]);

        return in_array(\App\Enums\RoleId::EC_ADMINISTRATOR->value, array_map('intval', (array) $roleIds), true);
    }

    public static function isValidGuid(string $value): bool
    {
        return preg_match(self::GUID_PATTERN, $value) === 1;
    }

    /**
     * @param string|null $clientSecret null/'' = pertahankan secret yang sudah ada.
     * @return array{enabled: bool, secret_changed: bool, identity_changed: bool}
     */
    public static function save(bool $enabled, string $tenantId, string $clientId, ?string $clientSecret): array
    {
        $current = self::stored();

        $secretChanged = $clientSecret !== null && trim($clientSecret) !== '';
        $secret = $secretChanged ? Crypt::encryptString(trim($clientSecret)) : $current['client_secret'];
        $tenantId = trim($tenantId);
        $clientId = trim($clientId);

        if (self::row() === null && !self::tableExists()) {
            AppConfig::setJson(
                self::KEY,
                [
                    'enabled'       => $enabled,
                    'tenant_id'     => $tenantId,
                    'client_id'     => $clientId,
                    'client_secret' => $secret,
                ],
                'Login dengan Microsoft (Settings > Security). Client secret terenkripsi.'
            );

            return ['enabled' => $enabled, 'secret_changed' => $secretChanged, 'identity_changed' => false];
        }

        $setting = M365SyncSetting::current();
        $identityChanged = (string) $setting->tenant_id !== $tenantId || (string) $setting->client_id !== $clientId;
        $enabledChanged  = (bool) $setting->identity_enabled !== $enabled;

        $updates = [
            'identity_enabled'        => $enabled,
            'tenant_id'               => $tenantId !== '' ? $tenantId : null,
            'client_id'               => $clientId !== '' ? $clientId : null,
            'client_secret_encrypted' => $secret !== '' ? $secret : null,
        ];

        // Changing the App Registration invalidates the chosen group and preview;
        // changing only the on/off switch keeps the group but pauses enforcement.
        if ($identityChanged) {
            $updates += [
                'mode'                  => M365SyncSetting::MODE_DISABLED,
                'group_id'              => null,
                'group_name'            => null,
                'latest_preview_run_id' => null,
            ];
        } elseif ($enabledChanged) {
            $updates += [
                'mode'                  => $enabled && filled($setting->group_id)
                    ? M365SyncSetting::MODE_PREVIEW
                    : M365SyncSetting::MODE_DISABLED,
                'latest_preview_run_id' => null,
            ];
        }

        if ($identityChanged || $secretChanged || $enabledChanged) {
            $updates += [
                'last_connection_test_at' => null,
                'last_connection_test_ok' => null,
                'last_connection_error'   => null,
            ];
        }

        $setting->update($updates);
        \Illuminate\Support\Facades\Cache::forget('m365-security-groups');

        return ['enabled' => $enabled, 'secret_changed' => $secretChanged, 'identity_changed' => $identityChanged];
    }

    private static function tableExists(): bool
    {
        try {
            return \Illuminate\Support\Facades\Schema::hasTable('m365_sync_settings');
        } catch (Throwable $e) {
            return false;
        }
    }

    /** Target untuk audit log perubahan pengaturan. */
    public static function auditTarget(): array
    {
        return self::row() !== null
            ? ['M365SyncSetting', 1]
            : ['AppConfig', (int) (AppConfig::where('key', self::KEY)->value('id') ?? 0)];
    }
}
