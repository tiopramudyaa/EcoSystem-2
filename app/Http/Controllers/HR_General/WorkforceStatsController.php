<?php

namespace App\Http\Controllers\HR_General;

use App\Http\Controllers\Controller;
use App\Services\WorkforceStatsReport;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use PDOException;

class WorkforceStatsController extends Controller
{
    public function index(WorkforceStatsReport $report): Response
    {
        try {
            $data = $report->load();
        } catch (PDOException $exception) {
            Log::warning('Unable to load HCM Stats.', ['database_code' => $exception->getCode()]);
            $data = null;
        }

        return response()->view('hr-general.stats.index', ['report' => $data], $data === null ? 503 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
}
