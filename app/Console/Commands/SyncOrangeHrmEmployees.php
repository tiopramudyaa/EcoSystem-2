<?php

namespace App\Console\Commands;

use App\Services\OrangeHrm\OrangeHrmSync;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

final class SyncOrangeHrmEmployees extends Command
{
    protected $signature = 'hrm:sync-employees
        {--apply : Apply the initial OrangeHRM import}
        {--decisions= : Private JSON file mapping OrangeHRM emp_number to HCM employee_id, or null for a new employee}
        {--review= : Write reconciliation candidates to a new private JSON file}
        {--local-config= : Use an operator-readable local OrangeHRM Conf.php in a read-only transaction}';

    protected $description = 'Preview or apply the initial OrangeHRM employee import';

    public function handle(OrangeHrmSync $sync): int
    {
        try {
            $decisions = [];
            if ($path = $this->option('decisions')) {
                $raw = is_readable($path) ? file_get_contents($path) : false;
                $parsed = is_string($raw) ? json_decode($raw, flags: JSON_THROW_ON_ERROR) : null;
                if (!$parsed instanceof \stdClass) {
                    throw new RuntimeException('The decisions file must be a readable JSON object.');
                }
                $decisions = (array) $parsed;
            }

            [$summary, $issues, $applied] = $sync->run((bool) $this->option('apply'), $decisions, $this->option('local-config'));
            $this->table(['Metric', 'Count'], collect($summary)->map(fn ($n, $key) => [$key, $n])->values()->all());

            if ($issues !== [] && ($path = $this->option('review'))) {
                $permissions = umask(0077);
                try {
                    $file = @fopen($path, 'xb');
                    if (!$file) {
                        throw new RuntimeException('Cannot create the private review file.');
                    }
                    try {
                        $json = json_encode(array_values($issues), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE);
                        if (fwrite($file, $json.PHP_EOL) !== strlen($json.PHP_EOL)) {
                            throw new RuntimeException('Could not write the private review file.');
                        }
                    } finally {
                        fclose($file);
                    }
                } finally {
                    umask($permissions);
                }
                $this->info('Reconciliation candidates written to the requested private review file.');
            }

            if ($issues !== []) {
                $this->error('Identity conflicts must be resolved before applying the snapshot.');
                return self::FAILURE;
            }

            $this->info($applied ? 'OrangeHRM snapshot applied.' : 'Preview complete. HCM data was not updated.');

            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error($error::class === RuntimeException::class
                ? $error->getMessage()
                : 'OrangeHRM sync failed ('.class_basename($error).', code '.$error->getCode().').');
            return self::FAILURE;
        }
    }
}
