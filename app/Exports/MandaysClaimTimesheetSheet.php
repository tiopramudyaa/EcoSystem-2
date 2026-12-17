<?php

namespace App\Exports;

use App\Exports\Concerns\BindsFormulaAsText;
use App\Models\MandaysClaim;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * One row per timesheet of the exported claims. "MD Share" is the claim's MD split over its
 * timesheets by duration, the same split the reports use. A rejected claim counts no MD.
 */
class MandaysClaimTimesheetSheet implements
    FromCollection,
    WithHeadings,
    WithTitle,
    WithStyles,
    ShouldAutoSize,
    WithStrictNullComparison,
    WithCustomValueBinder
{
    use BindsFormulaAsText;

    /** @param Collection<int, MandaysClaim> $claims  with employee, ticket, customer and timesheets loaded */
    public function __construct(private Collection $claims) {}

    public function title(): string
    {
        return 'Timesheets';
    }

    public function headings(): array
    {
        return [
            'Claim', 'Claim Status', 'Employee', 'Ticket', 'Customer', 'Activity Date', 'Start', 'End',
            'Duration (Hours)', 'Days', 'MD Share', 'On Site / Remote', 'Location', 'GPS Address',
            'Work Description', 'Notes',
        ];
    }

    public function collection(): Collection
    {
        return $this->claims->flatMap(function (MandaysClaim $c) {
            $minutes = (int) $c->timesheets->sum('duration_minutes');
            $counts  = in_array($c->status, ['submitted', 'approved'], true);

            return $c->timesheets
                ->sortByDesc(fn ($t) => ($t->activity_date ?? $t->date)?->format('Y-m-d') . ' ' . $t->start_time)
                ->values()
                ->map(fn ($t) => [
                    'CLM-' . $c->id,
                    ucfirst((string) $c->status),
                    $c->employee?->basicData?->full_name ?: ('EMP#' . $c->employee_id),
                    $c->ticket?->ticket_number ?? ('#' . $c->ticket_id),
                    $c->ticket?->customer?->basicData?->name_1 ?? '-',
                    ($t->activity_date ?? $t->date)?->format('d M Y') ?? '-',
                    substr((string) $t->start_time, 0, 5),
                    substr((string) $t->end_time, 0, 5),
                    round((int) $t->duration_minutes / 60, 2),
                    MandaysClaim::daysFor((int) $t->duration_minutes),
                    // Four decimals so the shares still add up to the claim when summed.
                    $counts && $minutes > 0 ? round($c->md_consumed * (int) $t->duration_minutes / $minutes, 4) : 0,
                    match ($t->presence) { 'onsite' => 'On Site', 'remote' => 'Remote', default => $t->presence ?: '-' },
                    $t->location ?: '-',
                    $t->gps_address ?: '-',
                    $t->description ?: '-',
                    $t->notes ?: '-',
                ]);
        })->values();
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');

        return [
            1 => [
                'font' => ['bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => 'FFCC0000']],
            ],
        ];
    }
}
