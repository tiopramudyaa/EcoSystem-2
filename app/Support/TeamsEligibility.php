<?php

namespace App\Support;

use App\Models\Employee;
use Illuminate\Support\Facades\DB;

/**
 * Siapa yang boleh dilibatkan integrasi Teams: dimasukkan ke group chat tiket,
 * diundang sebagai guest, atau di-@mention.
 *
 * Employee yang nonaktif (employee.is_active = false), di-block, atau kena
 * deletion flag di Basic Data TIDAK dilibatkan (permintaan 29 Des 2026). Aturan
 * ini sama dengan {@see Employee::scopeEligibleForTicketTeam()}, yang juga
 * dipakai login dan daftar kandidat Ticket Lead / Ticket Member.
 *
 * Penyaringan lewat email dipakai di jalur yang hanya memegang alamat (daftar
 * anggota chat, antrean guest). Alamat yang tidak milik employee mana pun
 * (akun bersama, alamat tambahan dari .env) tidak tersentuh: aturannya hanya
 * soal status employee.
 */
class TeamsEligibility
{
    /**
     * Employee yang boleh dilibatkan, urutan input dipertahankan.
     *
     * @param  iterable<int|string>  $employeeIds
     * @return list<int>
     */
    public static function eligibleEmployeeIds(iterable $employeeIds): array
    {
        $ids = array_values(array_unique(array_map('intval', is_array($employeeIds) ? $employeeIds : iterator_to_array($employeeIds))));

        if ($ids === []) {
            return [];
        }

        $ok = Employee::query()
            ->whereIn('employee_id', $ids)
            ->eligibleForTicketTeam()
            ->pluck('employee_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_filter($ids, fn ($id) => in_array($id, $ok, true)));
    }

    public static function isEligibleEmployee(int $employeeId): bool
    {
        return self::eligibleEmployeeIds([$employeeId]) !== [];
    }

    /**
     * Buang alamat milik employee yang tidak boleh dilibatkan.
     *
     * Satu alamat bisa tercatat di lebih dari satu employee (mis. data ganda
     * atau orang yang direkrut ulang). Alamat itu baru dibuang kalau SEMUA
     * employee pemiliknya tidak boleh dilibatkan.
     *
     * @param  list<string>  $emails
     * @return list<string>
     */
    public static function rejectIneligibleEmails(array $emails): array
    {
        $blocked = self::ineligibleEmails($emails);

        if ($blocked === []) {
            return array_values($emails);
        }

        return array_values(array_filter(
            $emails,
            fn ($email) => !in_array(mb_strtolower(trim((string) $email)), $blocked, true)
        ));
    }

    public static function isEligibleEmail(string $email): bool
    {
        return self::ineligibleEmails([$email]) === [];
    }

    /**
     * Alamat (huruf kecil) yang semua employee pemiliknya tidak boleh dilibatkan.
     *
     * @param  list<string>  $emails
     * @return list<string>
     */
    public static function ineligibleEmails(array $emails): array
    {
        $keys = array_values(array_unique(array_filter(array_map(
            fn ($e) => mb_strtolower(trim((string) $e)),
            $emails
        ))));

        if ($keys === []) {
            return [];
        }

        // email (huruf kecil) => daftar employee_id pemiliknya
        $owners = [];

        $rows = DB::table('employee_address')
            ->whereIn(DB::raw('LOWER(email_work)'), $keys)
            ->get(['employee_id', 'email_work as email'])
            ->concat(DB::table('auth_users')
                ->whereNotNull('employee_id')
                ->whereIn(DB::raw('LOWER(email)'), $keys)
                ->get(['employee_id', 'email']));

        foreach ($rows as $row) {
            $owners[mb_strtolower(trim((string) $row->email))][] = (int) $row->employee_id;
        }

        if ($owners === []) {
            return [];
        }

        $eligible = self::eligibleEmployeeIds(array_merge(...array_values($owners)));

        $out = [];

        foreach ($owners as $email => $ids) {
            if (array_intersect($ids, $eligible) === []) {
                $out[] = $email;
            }
        }

        return $out;
    }
}
