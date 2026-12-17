<?php

namespace App\Exports;

use App\Exports\Concerns\BindsFormulaAsText;
use App\Models\MandaysClaim;
use App\Services\MandaysClaimService;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * The "Claims" sheet: mirrors the Claim Mandays list, one row per claim. Quota and Remaining are per
 * employee and ticket and come from the same service the screen uses.
 */
class MandaysClaimExport implements
    FromCollection,
    WithHeadings,
    WithStyles,
    ShouldAutoSize,
    WithTitle,
    WithCustomValueBinder
{
    use BindsFormulaAsText;

    private const LAST_COL = 'P';

    /** @var Collection<int, MandaysClaim> */
    protected Collection $rows;
    /** "ticketId_employeeId" => approved quota */
    protected array $quotas;
    /** "ticketId_employeeId" => MD of submitted and approved claims */
    protected array $consumed;

    public function __construct(Collection $rows, array $quotas = [], array $consumed = [])
    {
        $this->rows     = $rows;
        $this->quotas   = $quotas;
        $this->consumed = $consumed;
    }

    public function title(): string
    {
        return 'Claims';
    }

    public function collection(): Collection
    {
        return $this->rows->map(function (MandaysClaim $c) {
            $key   = $c->ticket_id . '_' . $c->employee_id;
            $quota = $this->quotas[$key] ?? null;

            return [
                'claim'         => 'CLM-' . $c->id,
                'submit_date'   => $c->submit_date?->format('d M Y') ?? '-',
                'employee'      => $c->employee?->basicData?->full_name ?: ('EMP#' . $c->employee_id),
                'ticket'        => $c->ticket?->ticket_number ?? ('#' . $c->ticket_id),
                'description'   => $c->ticket?->description ?? '-',
                'customer'      => $c->ticket?->customer?->basicData?->name_1 ?? '-',
                'quota_md'      => $quota ?? '-',
                'remaining'     => $quota === null ? '-' : round($quota - ($this->consumed[$key] ?? 0), 2),
                'md_consumed'   => round((float) $c->md_consumed, 2),
                'total_days'    => MandaysClaimService::totalDays($c->timesheets),
                'status'        => ucfirst($c->status ?? '-'),
                'month'         => $c->period_month ?? '-',
                'year'          => $c->period_year ?? '-',
                'approved_by'   => $c->approver?->basicData?->full_name ?: '-',
                'approved_at'   => $c->approved_at?->format('d M Y H:i') ?? '-',
                'notes'         => $c->status === 'rejected' && $c->rejection_reason
                    ? trim(($c->notes ? $c->notes . ' | ' : '') . 'Rejected: ' . $c->rejection_reason)
                    : ($c->notes ?: '-'),
            ];
        });
    }

    public function headings(): array
    {
        return [
            'Claim',
            'Submit Date',
            'Employee',
            'Ticket',
            'Ticket Description',
            'Customer',
            'Quota MD',
            'Remaining',
            'MD Consumed',
            'Total Days Selected',
            'Status',
            'Month',
            'Year',
            'Approved By',
            'Approved At',
            'Notes',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        $lastRow = $this->rows->count() + 1;
        $lastCol = self::LAST_COL;

        $styles = [
            1 => [
                'font'      => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill'      => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFCC0000']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            ],
        ];

        for ($i = 2; $i <= $lastRow; $i++) {
            $rowArgb = ($i % 2 === 0) ? 'FFF9FAFB' : 'FFFFFFFF';
            $styles["A{$i}:{$lastCol}{$i}"] = [
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => $rowArgb]],
            ];
        }

        return $styles;
    }
}
