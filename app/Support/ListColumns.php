<?php

namespace App\Support;

use App\Models\Employee;
use App\Models\ListColumnPreference;

/**
 * Kolom list yang bisa diatur tampilannya per karyawan.
 *
 * Katalog di sini adalah satu-satunya daftar key kolom; key yang sama dipasang di
 * header tabel sebagai atribut `data-col` (dijaga test ListColumnsTest supaya tidak
 * melenceng). `locked` = selalu tampil (kolom sticky di kiri). `permission` = kolom
 * hanya ada bagi yang punya izin menu itu, jadi hanya mereka yang bisa mengatur-nya.
 *
 * Yang disimpan per karyawan adalah kolom yang DISEMBUNYIKAN, sehingga kolom baru
 * otomatis muncul. Tidak ada baris = tampilan standar.
 */
class ListColumns
{
    /** @var array<string, array{label: string, columns: array<int, array{key: string, label: string, locked?: bool, permission?: string}>}> */
    public const LISTS = [
        'ticket' => [
            'label'   => 'Support Tickets',
            'columns' => [
                ['key' => 'last_update',        'label' => 'Last Update', 'locked' => true],
                ['key' => 'ticket_number',      'label' => 'Tiket', 'locked' => true],
                ['key' => 'description',        'label' => 'Description'],
                ['key' => 'start_date',         'label' => 'Start Date'],
                ['key' => 'close_date',         'label' => 'Close Date'],
                ['key' => 'day_on_close',       'label' => 'Day on Close'],
                ['key' => 'customer',           'label' => 'Customer'],
                ['key' => 'ticket_lead',        'label' => 'Ticket Lead'],
                ['key' => 'priority',           'label' => 'Priority'],
                ['key' => 'scale',              'label' => 'Scale'],
                ['key' => 'status',             'label' => 'Status'],
                ['key' => 'type',               'label' => 'Type'],
                ['key' => 'document_status',    'label' => 'Document Status'],
                ['key' => 'module',             'label' => 'Module'],
                ['key' => 'assign_delivery',    'label' => 'Assign Delivery'],
                ['key' => 'customer_mandays',   'label' => 'Customer Mandays'],
                ['key' => 'activity_date',      'label' => 'Activity Date'],
                ['key' => 'progress',           'label' => 'Progress'],
                ['key' => 'target_response',    'label' => 'Target Respon Time (Hour)'],
                ['key' => 'response_time',      'label' => 'Respon Time (Hour)'],
                ['key' => 'response_status',    'label' => 'Respon Time Status'],
                ['key' => 'target_resolution',  'label' => 'Target Resolution Time'],
                ['key' => 'resolution_due',     'label' => 'Due Date/Time Resolution Time'],
                ['key' => 'resolution_time',    'label' => 'Resolution Time'],
                ['key' => 'resolution_status',  'label' => 'Resolution Time Status'],
                ['key' => 'sla_report',         'label' => 'SLA Report', 'permission' => 'sla.report'],
                ['key' => 'actions',            'label' => 'Actions', 'permission' => 'ticket.hide'],
            ],
        ],
    ];

    public static function isValidList(string $list): bool
    {
        return array_key_exists($list, self::LISTS);
    }

    /**
     * Kolom yang ada untuk karyawan ini (kolom berizin yang tidak dimilikinya dibuang).
     *
     * @return array<int, array{key: string, label: string, locked: bool}>
     */
    public static function catalog(string $list, ?Employee $employee): array
    {
        $out = [];
        foreach (self::LISTS[$list]['columns'] ?? [] as $col) {
            if (isset($col['permission']) && !($employee && $employee->canAccessMenu($col['permission']))) {
                continue;
            }
            $out[] = ['key' => $col['key'], 'label' => $col['label'], 'locked' => (bool) ($col['locked'] ?? false)];
        }

        return $out;
    }

    /**
     * Saring daftar key ke yang boleh disembunyikan: dikenal, tidak terkunci, tanpa duplikat.
     * Kolom berizin tidak dibuang di sini (izin bisa berubah); hanya yang tak dikenal dan terkunci.
     *
     * @param  mixed $keys
     * @return string[]
     */
    public static function sanitizeHidden(string $list, $keys): array
    {
        if (!is_array($keys)) {
            return [];
        }

        $hideable = [];
        foreach (self::LISTS[$list]['columns'] ?? [] as $col) {
            if (empty($col['locked'])) {
                $hideable[] = $col['key'];
            }
        }

        $asked = array_map('strval', array_filter($keys, 'is_scalar'));

        // Urut seperti katalog, tanpa duplikat.
        return array_values(array_filter($hideable, fn (string $k) => in_array($k, $asked, true)));
    }

    /** Kolom tersembunyi milik karyawan ini untuk satu list (kosong = tampilan standar). */
    public static function hiddenFor(string $list, $employeeId): array
    {
        if (!$employeeId || !self::isValidList($list)) {
            return [];
        }

        $row = ListColumnPreference::where('employee_id', (int) $employeeId)->where('list_key', $list)->first();

        return $row ? self::sanitizeHidden($list, $row->hidden) : [];
    }
}
