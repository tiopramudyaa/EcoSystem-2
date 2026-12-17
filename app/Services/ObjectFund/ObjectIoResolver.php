<?php

namespace App\Services\ObjectFund;

use App\Models\DeliveryProject;
use App\Models\ObjectFund\OfficeSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IO (asal dana) sebuah Object. Pemohon tidak pernah memilihnya:
 *   Office  -> IO cabang di Reimbursement Settings
 *   Project -> IO Number project
 *   Support -> IO Number kontrak support tempat tiket itu berada
 */
class ObjectIoResolver
{
    /** @return Collection<int, string> branch_id => IO */
    public function forBranches(array $ids): Collection
    {
        return $ids === [] ? collect() : $this->clean(
            OfficeSetting::whereIn('branch_id', $ids)->pluck('io_number', 'branch_id')
        );
    }

    /** @return Collection<int, string> project id => IO */
    public function forProjects(array $ids): Collection
    {
        return $ids === [] ? collect() : $this->clean(
            DeliveryProject::whereIn('id', $ids)->pluck('io_number', 'id')
        );
    }

    /** @return Collection<int, string> ticket id => IO (lebih dari satu kontrak: digabung koma) */
    public function forTickets(array $ids): Collection
    {
        if ($ids === [] || !Schema::hasTable('delivery_support_activities')) {
            return collect();
        }

        return DB::table('delivery_support_activities as a')
            ->join('delivery_support as d', 'd.id', '=', 'a.delivery_support_id')
            ->whereIn('a.ticket_id', $ids)
            ->whereNotNull('d.io_number')
            ->where('d.io_number', '!=', '')
            ->orderBy('d.io_number')
            ->get(['a.ticket_id', 'd.io_number'])
            ->groupBy('ticket_id')
            ->map(fn ($rows) => mb_substr($rows->pluck('io_number')->unique()->implode(', '), 0, 255));
    }

    private function clean(Collection $values): Collection
    {
        return $values
            ->map(fn ($io) => trim((string) $io))
            ->filter(fn (string $io) => $io !== '');
    }
}
