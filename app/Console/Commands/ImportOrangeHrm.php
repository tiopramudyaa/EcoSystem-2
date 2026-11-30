<?php

namespace App\Console\Commands;

use App\Services\HrImport\OrangeHrmImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportOrangeHrm extends Command
{
    protected $signature = 'hr:import-orangehrm {--apply : Write the import to ECO} {--report= : New private file for conflict details}';

    protected $description = 'Preview or apply an OrangeHRM export read from standard input';

    public function handle(OrangeHrmImport $import): int
    {
        $apply = (bool) $this->option('apply');
        $db = DB::connection();
        $lock = false;
        $report = null;

        try {
            $snapshot = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
            if ($path = $this->option('report')) {
                $previousMask = umask(0077);
                try {
                    $report = @fopen($path, 'x');
                } finally {
                    umask($previousMask);
                }
                if (!$report) {
                    $this->error('Could not create the private report file.');
                    return self::FAILURE;
                }
            }

            if ($apply && $db->getDriverName() === 'mysql') {
                $lock = (int) $db->selectOne("SELECT GET_LOCK('eco.orangehrm_import', 0) AS acquired")->acquired === 1;
                if (!$lock) {
                    $this->error('An OrangeHRM import is already running.');
                    return self::FAILURE;
                }
            }

            $result = $db->transaction(function () use ($import, $snapshot, $apply, $report) {
                $result = $import->run($snapshot, $apply);
                if ($report && !fwrite($report, json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL)) {
                    throw new \RuntimeException('Report write failed');
                }
                return $result;
            });

            $this->info($apply ? 'Import committed.' : 'Preview only.');
            $this->table(
                ['Module', 'Input units', 'Added', 'Filled', 'Existing', 'Skipped'],
                collect($result['counts'])->map(fn (array $counts, string $module) => [$module, ...array_values($counts)])->all(),
            );
            $attendance = $result['attendance'];
            $this->line(sprintf(
                'Attendance: %d source sessions; %d unmatched or invalid sessions; %d sessions on conflicting ECO days.',
                $attendance['source_sessions'],
                $attendance['unimportable_sessions'],
                $attendance['conflicting_sessions'],
            ));
            $this->line('Sessions over 24 hours marked incomplete: '.$attendance['long_sessions']);
            $this->line('Conflict details: '.count($result['conflicts']));

            return self::SUCCESS;
        } catch (Throwable $error) {
            // Exception messages from database drivers may include employee data.
            $this->error('Import failed ('.class_basename($error).', code '.$error->getCode().').');
            return self::FAILURE;
        } finally {
            if (is_resource($report)) {
                fclose($report);
            }
            if ($lock) {
                $db->selectOne("SELECT RELEASE_LOCK('eco.orangehrm_import')");
            }
        }
    }
}
