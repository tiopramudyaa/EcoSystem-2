<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Ticket totals per status / priority in ONE query each (GROUP BY), instead of one COUNT per figure.
 * Works on an Eloquent or a query builder already limited to the tickets that should be counted.
 */
class TicketStatusCounts
{
    public const STATUSES = ['open', 'inprocess', 'waiting_on_customer', 'waiting_on_3rd_party', 'waiting_to_confirmation', 'hold', 'cancelled', 'closed'];

    /** @return array{total:int, open:int, inprocess:int, waiting_on_customer:int, waiting_on_3rd_party:int, waiting_to_confirmation:int, hold:int, cancelled:int, closed:int} */
    public static function byStatus($base): array
    {
        $rows = self::group($base, 'status');

        $stats = ['total' => (int) array_sum($rows)];
        foreach (self::STATUSES as $status) {
            $stats[$status] = $rows[$status] ?? 0;
        }

        return $stats;
    }

    /** @return array{high:int, medium:int, low:int} */
    public static function byPriority($base): array
    {
        $rows = self::group($base, 'ticket_priority');

        return ['high' => $rows['high'] ?? 0, 'medium' => $rows['medium'] ?? 0, 'low' => $rows['low'] ?? 0];
    }

    /** @return array<string,int> lower-cased value => count (the database compares case-insensitively, so does this) */
    private static function group($base, string $column): array
    {
        $out = [];
        foreach ((clone $base)->select($column, DB::raw('count(*) as total'))->groupBy($column)->get() as $row) {
            $key = strtolower((string) $row->{$column});
            $out[$key] = ($out[$key] ?? 0) + (int) $row->total;
        }

        return $out;
    }
}
