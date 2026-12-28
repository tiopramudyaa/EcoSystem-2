<?php

namespace App\Console\Commands;

use App\Models\DeliveryProjectCost;
use App\Services\PlanCostOrganizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TidyPlanCost extends Command
{
    protected $signature = 'plancost:tidy {--project= : Hanya project dengan id ini} {--move : Ikut memindahkan sub-item ke induk yang cocok dengan kodenya} {--apply : Jalankan sungguhan. Tanpa ini hanya laporan (dry run)}';

    protected $description = 'Merapikan Plan Cost project: urut menurut kode, dan (opsional) memindahkan sub-item ke induk sesuai kepala kodenya.';

    public function handle(PlanCostOrganizer $organizer): int
    {
        $apply = (bool) $this->option('apply');
        $ids = DeliveryProjectCost::query()
            ->when($this->option('project'), fn ($q, $p) => $q->where('delivery_projects_id', (int) $p))
            ->distinct()->pluck('delivery_projects_id');

        $this->info(($apply ? 'APPLY' : 'DRY RUN') . ': ' . $ids->count() . ' project(s)');
        $moves = 0;
        $reorders = 0;
        foreach ($ids as $pid) {
            $mis = $organizer->misplaced((int) $pid);
            foreach ($mis as $m) {
                $this->line(sprintf('  project %d: %s %s  [%s] -> [%s]%s', $pid, $m['code'], $m['name'], $m['from'], $m['to'], $m['blocked'] ? '  (kept: ' . $m['blocked'] . ')' : ''));
            }
            if ($apply) {
                DB::transaction(function () use ($organizer, $pid, $mis, &$moves, &$reorders) {
                    if ($this->option('move')) {
                        foreach ($mis as $m) {
                            if (!$m['blocked']) {
                                $cost = DeliveryProjectCost::find($m['id']);
                                if ($cost && $organizer->place($cost)['moved_to']) {
                                    $moves++;
                                }
                            }
                        }
                    }
                    $reorders += $organizer->organize((int) $pid);
                });
            } else {
                $reorders += $organizer->organize((int) $pid, false);
                $moves += count(array_filter($mis, fn ($m) => !$m['blocked']));
            }
        }
        $this->info(($apply ? 'Moved: ' : 'Would move (needs --move): ') . $moves . '; rows ' . ($apply ? 're-ordered: ' : 'that would be re-ordered: ') . $reorders);
        if (!$apply) {
            $this->comment('Nothing was changed. Add --apply to run, and --move to also move items between parents.');
        }

        return self::SUCCESS;
    }
}
