<?php

namespace App\Services\Contracts;

use App\Services\External\ExternalContractService;
use App\Services\Management\EmployeeMasterData;
use Illuminate\Support\Facades\Cache;

/**
 * Banner "kontrak akan berakhir" di layout dashboard. Siapa yang melihatnya ditentukan oleh izin menu
 * (config hc_contract.expiry_alert.audiences), jadi role baru yang diberi menu Contract otomatis ikut.
 */
class ContractExpiryAlert
{
    public function __construct(private ContractService $contracts, private ExternalContractService $external) {}

    /** The warning window in days: the larger of `min_days` (3 months) and the "Ending soon" setting. */
    public function days(): int
    {
        return max((int) config('hc_contract.expiry_alert.min_days', 90), (int) EmployeeMasterData::rule('contract', 'ending_soon_days'));
    }

    /** Active contracts of one scope that end from today up to the end of the window. */
    public function countFor(string $scope): int
    {
        $today = now()->toDateString();
        $until = now()->addDays($this->days())->toDateString();

        return $scope === 'internal' ? $this->contracts->endingBetween($today, $until) : $this->external->endingBetween($today, $until);
    }

    /**
     * @param  callable(string):bool  $canView  izin menu: fn (slug) => bool
     * @return array{days:int,total:int,items:array<int,array{label:string,count:int,url:string}>}|null
     */
    public function for(callable $canView): ?array
    {
        $cfg = config('hc_contract.expiry_alert');
        if (!($cfg['enabled'] ?? false)) {
            return null;
        }

        $days = $this->days();
        $today = now()->toDateString();
        $until = now()->addDays($days)->toDateString();

        $items = [];
        foreach ($cfg['audiences'] as $scope => $a) {
            if (!$canView($a['slug'])) {
                continue;
            }
            $count = Cache::remember("contract_expiry_alert:{$scope}:{$days}:{$today}", (int) ($cfg['cache_secs'] ?? 600), fn () => $scope === 'internal'
                ? $this->contracts->endingBetween($today, $until)
                : $this->external->endingBetween($today, $until));
            if ($count > 0) {
                $items[] = [
                    'scope' => $scope,
                    'count' => $count,
                    'url'   => $scope === 'internal'
                        ? route($a['route'], ['status' => 'active', 'end_from' => $today, 'end_to' => $until])
                        : route($a['route']),
                ];
            }
        }

        $total = array_sum(array_column($items, 'count'));

        return $total > 0 ? ['days' => $days, 'total' => $total, 'items' => $items] : null;
    }
}
