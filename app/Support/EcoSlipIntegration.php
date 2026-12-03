<?php

namespace App\Support;

use App\Enums\RoleId;
use App\Models\AppConfig;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class EcoSlipIntegration
{
    public const KEY = 'security.ecoslip_integration';
    public const CALLBACK = '/api/integrations/ecosystem/v1/webhook';
    public const DEFAULT_URL = 'https://slip.eclectic.co.id';
    public const DATASETS = ['employees', 'attendance', 'internal-timesheets'];
    private const TOKEN_CONFIG = [
        'employees' => 'services.ecoslip_employees.token',
        'attendance' => 'services.ecoslip_attendance.token',
    ];

    public static function settings(): array
    {
        return AppConfig::getJson(self::KEY, []) + [
            'url' => self::DEFAULT_URL, 'enabled' => false, 'revision' => '', 'credentials' => [], 'datasets' => [],
        ];
    }

    /** A dataset is shared unless an administrator switched it off (missing = on, so older settings keep working). */
    public static function datasetEnabled(string $dataset, ?array $settings = null): bool
    {
        return (bool) (($settings ?? self::settings())['datasets'][$dataset] ?? true);
    }

    /** @return array<string, bool> */
    public static function datasetStates(?array $settings = null): array
    {
        $settings ??= self::settings();

        return collect(self::DATASETS)->mapWithKeys(
            fn (string $dataset) => [$dataset => self::datasetEnabled($dataset, $settings)],
        )->all();
    }

    public static function canManage(): bool
    {
        $user = session('user') ?? [];
        $roles = $user['role_ids'] ?? array_filter([$user['role']['id'] ?? null]);

        return in_array(RoleId::EC_ADMINISTRATOR->value, array_map('intval', (array) $roles), true);
    }

    public static function webhookSecret(array $settings): string
    {
        $secret = $settings['credentials']['webhook'] ?? null;
        return $secret === null ? '' : Crypt::decryptString($secret);
    }

    public static function activeInternal(): Builder
    {
        return DB::table('employee as e')
            ->join('employee_basic_data as b', 'b.employee_id', '=', 'e.employee_id')
            ->where('e.is_active', true)
            ->where('b.employee_group', 'INTERNAL')
            ->where(fn (Builder $query) => $query->where('b.block', false)->orWhereNull('b.block'))
            ->where(fn (Builder $query) => $query->where('b.deletion_flag', false)->orWhereNull('b.deletion_flag'));
    }

    public static function token(string $dataset): string
    {
        $stored = self::settings()['credentials'][$dataset] ?? null;

        return $stored !== null
            ? Crypt::decryptString($stored)
            : (string) config(self::TOKEN_CONFIG[$dataset] ?? 'services.ecoslip_internal_timesheets.token', '');
    }

    public static function accepts(Request $request, string $dataset): bool
    {
        $token = $request->bearerToken();
        if ($token === null || $token === '') {
            return false;
        }
        $expected = self::token($dataset);

        return $expected !== '' && hash_equals($expected, $token);
    }

    /** Response for a valid caller asking for a dataset HCM has switched off, or null when the export may proceed. */
    public static function disabledResponse(string $dataset): ?\Illuminate\Http\JsonResponse
    {
        return self::datasetEnabled($dataset) ? null : response()->json(
            ['message' => 'This dataset is turned off in HCM.'], 403, ['Cache-Control' => 'private, no-store'],
        );
    }

    public static function origin(string $url): ?string
    {
        if (!preg_match('~\Ahttps://([a-zA-Z0-9](?:[a-zA-Z0-9.-]*[a-zA-Z0-9]))(?::443)?/?\z~D', $url, $parts)) {
            return null;
        }
        $host = strtolower($parts[1]);
        if (!str_contains($host, '.') || is_numeric(substr(strrchr($host, '.'), 1))
            || !filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)) {
            return null;
        }

        return 'https://'.$host;
    }

    public static function publicAddress(string $origin): string
    {
        $host = parse_url($origin, PHP_URL_HOST);
        $records = dns_get_record($host, DNS_A | DNS_AAAA);
        $addresses = array_values(array_unique(array_filter(array_map(
            static fn (array $record) => $record['ip'] ?? $record['ipv6'] ?? null,
            $records ?: [],
        ))));
        if ($addresses === [] || array_filter($addresses, static function (string $ip): bool {
            if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE)) {
                return true;
            }
            // Only global unicast IPv6, excluding NAT64 and other translation prefixes.
            return str_contains($ip, ':') && (ord(inet_pton($ip)[0]) & 0xe0) !== 0x20;
        })) {
            throw new \RuntimeException('The EcoSlip URL must resolve to public addresses.');
        }

        return $addresses[0];
    }
}
