<?php

namespace App\Http\Controllers\HR_General;

use App\Http\Controllers\Controller;
use App\Services\HrKpiReport;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use PDOException;

class HrKpiController extends Controller
{
    public function index(HrKpiReport $report): Response
    {
        try {
            $data = $report->load();
        } catch (PDOException $exception) {
            Log::warning('Unable to load HCM HR KPI.', ['database_code' => $exception->getCode()]);
            $data = null;
        }

        return response()->view('hr-general.hr-kpi.index', ['report' => $data], $data === null ? 503 : 200)
            ->header('Cache-Control', 'private, no-store');
    }
}
