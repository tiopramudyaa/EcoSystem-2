<?php

namespace App\Services;

use App\Models\AppConfig;
use App\Models\EmployeeHrProfile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Pengaturan Timesheet Recap (app_configs, kunci `timesheet_recap.*`).
 *
 *  - currency_symbol : simbol di depan angka, bawaan Rp.
 *  - multiplier      : pengali nilai matriks saat ditampilkan. Angka di matriks mengikuti Excel (mis. 15),
 *                      dan 1000 menampilkannya sebagai Rp 15.000.
 *  - decimals        : jumlah angka desimal, 0 sampai 2.
 *  - approved_by_employee_id dan approved_by_title : penanda tangan laporan (satu tanda tangan).
 */
class TimesheetRecapSettings
{
    public const DEFAULTS = [
        'currency_symbol' => 'Rp',
        'multiplier' => 1000,
        'decimals' => 0,
        'approved_by_employee_id' => null,
        'approved_by_title' => 'Head RPMO',
    ];

    public static function get(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $k => $default) {
            $v = AppConfig::get('timesheet_recap.' . $k);
            $out[$k] = ($v === null || $v === '') ? $default : $v;
        }
        $out['multiplier'] = max(1, min(1000000, (int) $out['multiplier']));
        $out['decimals'] = max(0, min(2, (int) $out['decimals']));
        $out['currency_symbol'] = mb_substr(trim((string) $out['currency_symbol']), 0, 10);
        $out['approved_by_employee_id'] = $out['approved_by_employee_id'] ? (int) $out['approved_by_employee_id'] : null;

        return $out;
    }

    public static function save(array $in): void
    {
        $symbol = mb_substr(trim((string) ($in['currency_symbol'] ?? '')), 0, 10);
        $pairs = [
            'currency_symbol' => $symbol,
            'multiplier' => (string) max(1, min(1000000, (int) ($in['multiplier'] ?? 1))),
            'decimals' => (string) max(0, min(2, (int) ($in['decimals'] ?? 0))),
            'approved_by_employee_id' => !empty($in['approved_by_employee_id']) ? (string) (int) $in['approved_by_employee_id'] : '',
            'approved_by_title' => mb_substr(trim((string) ($in['approved_by_title'] ?? '')), 0, 60),
        ];
        foreach ($pairs as $k => $v) {
            AppConfig::set('timesheet_recap.' . $k, $v, 'Timesheet Recap setting');
        }
    }

    /** Angka matriks menjadi teks uang, mis. 15 menjadi "Rp 15.000". Null menjadi teks kosong. */
    public static function money(?float $amount, ?array $s = null): string
    {
        if ($amount === null) {
            return '';
        }
        $s ??= self::get();
        $num = number_format($amount * $s['multiplier'], $s['decimals'], ',', '.');

        return trim($s['currency_symbol'] . ' ' . $num);
    }

    /** Nama, jabatan, dan gambar tanda tangan (data URI, atau null) penanda tangan Approved by. */
    public static function approver(?array $s = null): array
    {
        $s ??= self::get();
        $id = $s['approved_by_employee_id'];
        $name = '';
        $image = null;
        if ($id) {
            $row = DB::table('employee_basic_data')->where('employee_id', $id)->first(['first_name', 'last_name']);
            $name = $row ? TimesheetFormService::personName($row->first_name, $row->last_name) : '';
            $path = EmployeeHrProfile::signaturePathOf($id);
            if ($path) {
                try {
                    $disk = Storage::disk(EmployeeHrProfile::FILE_DISK);
                    $mime = $disk->mimeType($path) ?: 'image/png';
                    $image = 'data:' . $mime . ';base64,' . base64_encode($disk->get($path));
                } catch (\Throwable) {
                    $image = null;
                }
            }
        }

        return ['id' => $id, 'name' => $name, 'title' => $s['approved_by_title'], 'signature' => $image];
    }
}
