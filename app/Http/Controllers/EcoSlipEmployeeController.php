<?php

namespace App\Http\Controllers;

use Carbon\CarbonImmutable;
use App\Support\EcoSlipIntegration;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EcoSlipEmployeeController extends Controller
{
    private const MAX_ROWS = 25000;
    private const MAX_BYTES = 8000000;

    public function __invoke(Request $request): JsonResponse
    {
        if (!EcoSlipIntegration::accepts($request, 'employees')) {
            return $this->response(['message' => 'Invalid or missing service token.'], 401);
        }
        if ($disabled = EcoSlipIntegration::disabledResponse('employees')) {
            return $disabled;
        }

        if ($request->query('entity') !== 'ECLECTIC') {
            return $this->response(['message' => 'Entity is outside the export scope.'], 403);
        }

        return $this->snapshot();
    }

    public function snapshot(): JsonResponse
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }

        return DB::transaction(function () {
            $asOf = CarbonImmutable::now('Asia/Jakarta');
            $date = $asOf->toDateString();
            $workers = EcoSlipIntegration::activeInternal()
                ->orderBy('e.employee_id')
                ->limit(self::MAX_ROWS + 1)
                ->get([
                    'e.employee_id', 'e.eci', 'b.first_name', 'b.last_name',
                    'b.employee_group', 'b.employee_subgroup', 'b.position', 'b.home_base',
                    'b.personnel_area', 'b.since_date',
                ]);

            if ($workers->count() > self::MAX_ROWS) {
                return $this->response(['message' => 'Employee export exceeds the row limit.'], 422);
            }

            $employees = [];
            foreach ($workers->chunk(500) as $chunk) {
                $ids = $chunk->pluck('employee_id');
                $contracts = $this->validOn(DB::table('employee_contract')->whereIn('employee_id', $ids)
                    ->where('is_active', true), 'start_date', 'end_date', $date)
                    ->get(['employee_id', 'contract_type', 'start_date', 'end_date', 'salary'])->groupBy('employee_id');
                $banks = $this->validOn(DB::table('employee_bank')->whereIn('employee_id', $ids),
                    'valid_from', 'valid_to', $date)
                    ->get(['employee_id', 'bank_name', 'account_number'])->groupBy('employee_id');
                $identifications = $this->validOn(DB::table('employee_identification')->whereIn('employee_id', $ids)
                    ->whereIn('identification_type', ['NPWP', 'BPJS_KETENAGAKERJAAN']), 'valid_from', 'valid_to', $date)
                    ->get(['employee_id', 'identification_type', 'identification_number'])
                    ->groupBy(['employee_id', 'identification_type']);

                foreach ($chunk as $worker) {
                    $id = $worker->employee_id;
                    $review = [];
                    $contract = $this->single($contracts->get($id), 'Contract', $review);
                    $bank = $this->single($banks->get($id), 'Bank', $review);
                    $identities = $identifications->get($id);
                    $taxId = $this->single($identities?->get('NPWP'), 'TaxId', $review);
                    $employmentId = $this->single($identities?->get('BPJS_KETENAGAKERJAAN'), 'EmploymentId', $review);
                    $employees[] = [
                        'employeeId' => (string) $id,
                        'eci' => trim($worker->eci),
                        'name' => trim($worker->first_name.' '.$worker->last_name),
                        'group' => strtoupper($worker->employee_group),
                        'subgroup' => $worker->employee_subgroup,
                        'position' => $worker->position,
                        'location' => $worker->home_base ?: $worker->personnel_area,
                        'since' => $worker->since_date,
                        'status' => 'Active',
                        'contractType' => $contract?->contract_type,
                        'contractStart' => $contract?->start_date,
                        'contractEnd' => $contract?->end_date,
                        'contractAmount' => $contract?->salary === null ? null : (float) $contract->salary,
                        'bank' => $bank?->bank_name,
                        'account' => $bank?->account_number === null ? null : (string) $bank->account_number,
                        'taxId' => $taxId === null ? null : (string) $taxId->identification_number,
                        'employmentId' => $employmentId === null ? null : (string) $employmentId->identification_number,
                        'reviewFields' => $review,
                    ];
                }
            }

            $response = $this->response([
                'entity' => 'ECLECTIC',
                'generatedAt' => $asOf->format('Y-m-d\TH:i:s.uP'),
                'employees' => $employees,
            ]);

            return strlen($response->getContent()) <= self::MAX_BYTES
                ? $response
                : $this->response(['message' => 'Employee export exceeds the response size limit.'], 422);
        });
    }

    private function validOn(Builder $query, string $from, string $to, string $date): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull($from)->orWhere($from, '<=', $date))
            ->where(fn (Builder $q) => $q->whereNull($to)->orWhere($to, '>=', $date));
    }

    private function single(?Collection $rows, string $field, array &$review): ?object
    {
        if (($rows?->count() ?? 0) > 1) {
            $review[] = $field;
            return null;
        }

        return $rows?->first();
    }

    private function response(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status, ['Cache-Control' => 'no-store']);
    }
}
