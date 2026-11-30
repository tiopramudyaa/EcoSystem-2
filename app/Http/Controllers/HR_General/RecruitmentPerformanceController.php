<?php

namespace App\Http\Controllers\HR_General;

use App\Http\Controllers\Controller;
use App\Services\RecruitmentPerformanceReport;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use PDOException;

class RecruitmentPerformanceController extends Controller
{
    public function index(Request $request, RecruitmentPerformanceReport $report): Response
    {
        $rkLang = $request->query('rk_lang') === 'en' ? 'en' : 'id';

        try {
            $data = $report->load();
        } catch (PDOException $exception) {
            Log::warning('Unable to load ADM Recruitment Performance.', [
                'database_code' => $exception->getCode(),
            ]);

            return response()->view('hr-general.recruitment.performance', [
                'rkLang' => $rkLang,
                'available' => false,
            ], 503)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('hr-general.recruitment.performance', $data + [
            'rkLang' => $rkLang,
            'available' => true,
        ])->header('Cache-Control', 'private, no-store');
    }
}
