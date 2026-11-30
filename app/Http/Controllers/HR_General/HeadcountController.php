<?php

namespace App\Http\Controllers\HR_General;

use App\Http\Controllers\Controller;
use App\Services\HeadcountReport;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use PDOException;

class HeadcountController extends Controller
{
    public function index(HeadcountReport $headcount): Response
    {
        try {
            $report = $headcount->load();
        } catch (PDOException $exception) {
            Log::warning('Unable to load ADM Headcount.', ['database_code' => $exception->getCode()]);

            return response()->view('hr-general.headcount.index', ['report' => null], 503)
                ->header('Cache-Control', 'private, no-store');
        }

        return response()->view('hr-general.headcount.index', ['report' => $report])
            ->header('Cache-Control', 'private, no-store');
    }
}
