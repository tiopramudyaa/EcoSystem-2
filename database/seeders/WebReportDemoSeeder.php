<?php

namespace Database\Seeders;

use App\Models\WebReport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Example reports for Control Center → Web Report Management (the public Web Report form, codes WR-DEMO-0001 and up).
 * Every name, contact and story is made up. Covers every status, a report past its follow-up date, anonymous and named
 * reporters, reports with and without evidence, and one entered by hand as a LAPOR report.
 *
 *   php artisan db:seed --class="Database\Seeders\WebReportDemoSeeder"
 *
 * Safe to run again: a report is matched by its fixed tracking code. Refuses to run in production.
 */
class WebReportDemoSeeder extends Seeder
{
    /** A 1x1 transparent PNG, used as the evidence file of the example reports that have one. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('WebReportDemoSeeder is demo data and does not run in production.');

            return;
        }

        // [code, days ago, status, reporter, contact, reported, chronology, evidence file, public note, internal note, lapor origin]
        $rows = [
            ['WR-DEMO-0001', 1, 'new', null, null, 'A procurement officer',
                'During the vendor review the quotation was changed after bids had closed, and one vendor was told the price of a competitor.', null, null, null, null],
            ['WR-DEMO-0002', 2, 'new', 'Budi Santoso', 'budi.santoso@example.com', 'Warehouse supervisor, Surabaya',
                'Goods leave the warehouse on weekends without a delivery order. I have seen it three times in the last month.', 'gate-log.png', null, null, null],
            ['WR-DEMO-0003', 4, 'new', null, null, 'A project manager',
                'Hours are regularly logged to one project for work done for another customer.', null, null, null, null],
            ['WR-DEMO-0004', 9, 'in_review', null, 'anon.reporter@example.com', 'Sales team, Jakarta office',
                'A customer contact was offered a gift voucher before a contract renewal and was asked not to mention it.', null,
                'Thank you. We are reviewing your report and will update this page.', 'Asked Legal for the gift policy. Waiting for the sales head to reply.', null],
            ['WR-DEMO-0005', 12, 'investigating', 'Citra Lestari', '0812-0000-0001', 'Finance staff member',
                'Reimbursement receipts from the same restaurant appear on several claims with different dates and the same amount.', 'receipts.png',
                'We have started an investigation. We will update this page when we can.', 'Compared with 14 claims. Interview with the claimant planned.', null],
            ['WR-DEMO-0006', 20, 'in_review', null, null, 'A vendor representative',
                'A vendor offered a meal and travel to our team after the audit closed, and asked that the audit finding be reconsidered.', null,
                'Thank you. We are reviewing your report.', null, null],
            ['WR-DEMO-0007', 30, 'investigating', null, null, 'IT contractor',
                'A shared administrator account is used by several contractors and its password has not changed for months.', null,
                'The investigation is ongoing.', 'IT confirmed the account. Password rotation requested.', null],
            ['WR-DEMO-0008', 40, 'closed', 'Dewi Anggraini', 'dewi.anggraini@example.com', 'Branch manager, Bandung',
                'Overtime was approved for staff who were not at the office, according to the access card records.', null,
                'Closed. The overtime was corrected and the approver was briefed. Thank you for reporting.', 'Confirmed with HR. Corrected in the payroll run.', null],
            ['WR-DEMO-0009', 55, 'closed', null, null, 'A delivery driver',
                'A driver asked a customer for cash to release a delayed shipment.', 'chat.png',
                'Closed. The driver has been removed from the route and the customer was contacted.', 'Customer confirmed. Contract with the driver ended.', null],
            ['WR-DEMO-0010', 6, 'new', 'Eko Prasetyo', 'eko.prasetyo@example.com', 'Head of a department',
                'Received on paper through the compliance committee. A supervisor pressures staff to sign attendance sheets for people who were absent.', null, null, null, WebReport::LAPOR_MANUAL],
        ];

        $made = 0;
        foreach ($rows as [$code, $daysAgo, $status, $reporter, $contact, $reported, $story, $evidence, $publicNote, $internalNote, $origin]) {
            if (WebReport::where('tracking_code', $code)->exists()) {
                continue;
            }
            $sent = now()->subDays($daysAgo)->setTime(9, 15);
            $closed = $status === 'closed' ? $sent->copy()->addDays(min(12, $daysAgo - 1)) : null;

            $path = null;
            if ($evidence) {
                $path = config('web-report.directory') . '/demo-' . strtolower($code) . '.png';
                Storage::disk(config('web-report.disk'))->put($path, base64_decode(self::PNG));
            }

            $report = new WebReport([
                'tracking_code' => $code, 'channel' => WebReport::CHANNEL_WEB, 'employee_id' => null,
                'reporter_name' => $reporter, 'reporter_contact' => $contact, 'reported_name' => $reported, 'chronology' => $story,
                'evidence_path' => $path, 'evidence_name' => $evidence, 'status' => $status,
                'public_note' => $publicNote, 'internal_note' => $internalNote, 'lang' => 'en',
                'due_at' => $sent->copy()->addDays(WebReport::followUpDays()), 'closed_at' => $closed,
                'lapor_origin' => $origin,
            ]);
            $report->created_at = $sent;
            $report->updated_at = $closed ?? $sent;
            $report->save();

            $events = [['submitted', null, $sent]];
            if ($status !== 'new') {
                $events[] = ['viewed', null, $sent->copy()->addDay()];
                $events[] = ['status', 'new → in_review', $sent->copy()->addDay()];
            }
            if (in_array($status, ['investigating', 'closed'], true)) {
                $events[] = ['status', 'in_review → investigating', $sent->copy()->addDays(3)];
            }
            if ($closed) {
                $events[] = ['status', 'investigating → closed', $closed];
            }
            foreach ($events as [$action, $detail, $at]) {
                DB::table('web_report_events')->insert(['report_id' => $report->id, 'actor_id' => null, 'action' => $action, 'detail' => $detail, 'created_at' => $at]);
            }
            $made++;
        }

        $this->command?->info("WebReportDemoSeeder: {$made} example report(s) added.");
    }
}
