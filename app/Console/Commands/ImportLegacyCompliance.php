<?php

namespace App\Console\Commands;

use App\Services\Compliance\LegacyComplianceImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class ImportLegacyCompliance extends Command
{
    protected $signature = 'compliance:import-adm {snapshot? : Path to the private snapshot} {--apply : Commit the import} {--rollback= : Revert one import batch}';

    protected $description = 'Validate or import the legacy ADM Compliance catalog';

    public function handle(LegacyComplianceImport $import): int
    {
        $lock = Cache::lock('compliance.adm-import', 900);
        if (!$lock->get()) {
            $this->error('A Compliance import is already running.');

            return self::FAILURE;
        }

        try {
            if ($batch = $this->option('rollback')) {
                $this->line('Removed mappings: '.$import->rollback($batch));
            } elseif ($snapshot = $this->argument('snapshot')) {
                $this->line(json_encode($import->run($snapshot, (bool) $this->option('apply')), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
            } else {
                $this->error('Provide a snapshot path or a batch to roll back.');

                return self::INVALID;
            }
        } finally {
            $lock->release();
        }

        return self::SUCCESS;
    }
}
