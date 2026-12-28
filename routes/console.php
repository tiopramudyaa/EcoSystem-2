<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('ecoslip:sync-webhook')->everyFiveMinutes()->withoutOverlapping(15);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// UMUR LOCK withoutOverlapping(N) WAJIB DITULIS (N = menit).
//
// Tanpa angka, Laravel memakai 1440 menit (24 jam). Deploy production =
// rebuild + restart container, dan supervisord membunuh `schedule:work`
// beserta proses anaknya. Task yang sedang berjalan saat itu tidak sempat
// melepas lock-nya, sehingga task itu DILEWATI diam-diam selama 24 jam.
// Terjadi 16 Nov 2026 10:09: teams:sync-chat-messages berhenti sehari penuh,
// pesan dari group chat Teams tidak masuk ke tiket, sementara arah keluar
// (lock terpisah) tetap jalan sehingga masalahnya tidak langsung terlihat.
//
// Aturan memilih N: cukup panjang dari run TERLAMA yang wajar (lock yang habis
// saat task masih jalan membuat run berikutnya tumpang tindih), tetapi pendek
// supaya lock yatim cepat kedaluwarsa. Lock yatim sisa deploy juga dibersihkan
// saat container start - lihat [program:scheduler] di docker/supervisord.conf.

// No-op proof-of-life that the external cron is actually calling
// `schedule:run` every minute - see ScheduleHeartbeat for why this needs to
// be its own task rather than inferred from the 7 real ones below.
Schedule::command('schedule-monitor:heartbeat')
    ->everyMinute()
    ->name('scheduler-heartbeat');

// Proses email masuk tiap 30 detik → buat tiket / tambah pesan ke tiket.
// Sub-menit butuh `schedule:work` (supervisord) - dengan cron `schedule:run`
// Laravel menahan prosesnya sepanjang menit itu untuk tick detik ke-30.
// Run yang tumpang tindih sudah dijaga lock internal processInbox()
// ("already_running").
Schedule::command('email:process-inbox')
    ->everyThirtySeconds()
    ->name('email-process-inbox');

// Sinkronisasi direktori Microsoft 365 (Control Center > Microsoft 365 Identity).
// Tidak melakukan apa-apa sampai penegakan diaktifkan di halaman itu.
Schedule::command('m365:sync')->everyFifteenMinutes()->withoutOverlapping(20);

// Reminder Microsoft Teams (lewat Power Automate) untuk tiket yang masih berstatus
// open. Jalan tiap menit karena jarak antar reminder memang dikonfigurasi dalam
// menit; command-nya sendiri yang memutuskan tiket mana yang sudah jatuh tempo
// (services.power_automate.reminder), dan langsung keluar tanpa efek kalau flow
// belum dikonfigurasi. withoutOverlapping supaya run yang lambat tidak menumpuk.
// Alamat dari titik GPS timesheet dilengkapi di sini, bukan saat menyimpan, supaya Save cepat.
Schedule::command('timesheets:geocode-missing')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->name('timesheets-geocode-missing');

Schedule::command('tickets:open-reminders')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->name('tickets-open-reminders');

// Accommodation: ingatkan approver yang belum menjawab (sesudah 3 hari, dan 2 hari sebelum tautan di email
// kedaluwarsa). Command-nya sendiri menjaga "sekali per permintaan".
Schedule::command('accommodation:remind')
    ->dailyAt('08:00')
    ->withoutOverlapping(30)
    ->name('accommodation-reminders');

// Reminder harian (flow 8) ke group chat Teams tiket Closed yang dokumen
// deliverable mandatory-nya belum lengkap, dengan @mention PIC. Tiap jam, bukan
// dailyAt: command-nya sendiri yang menjaga jendela jam kirim dan "sekali per
// hari per tiket", sehingga tiket yang tidak kebagian batch_limit tetap terkirim
// di jam berikutnya. Keluar tanpa efek kalau flow-nya belum dikonfigurasi.
Schedule::command('tickets:deliverable-reminders')
    ->hourly()
    ->withoutOverlapping(30)
    ->name('tickets-deliverable-reminders');

// Recompute delivery activity statuses tiap hari 00:05 (untuk transisi delayed berbasis tanggal)
Schedule::command('activities:recompute-status')
    ->dailyAt('00:05')
    ->name('activities-recompute-status');

// Reminder harian untuk Head of Project & Project Admin:
// - contract end date dalam 30 hari / overdue (pertimbangan adendum)
// - TOP invoice jatuh tempo (estimated_date) yang belum diisi Submit Invoice Date
Schedule::command('notifications:project-reminders')
    ->dailyAt('07:00')
    ->name('notifications-project-reminders');

// Reminder harian 15:00 untuk konsultan (position SAP CONSULTANT) yang belum mengisi
// timesheet hari ini (draft sudah dihitung terisi). Tidak jalan di akhir pekan /
// tanggal merah - command-nya sendiri yang mengecek HolidayService.
Schedule::command('notifications:timesheet-reminders')->dailyAt('15:00');

// Remind requesters to file the report (CAR) of an approved cash advance: before the deadline, on the day, and while overdue.
// One reminder per document per day at most, so running it again the same day is harmless.
Schedule::command('cash-advance:car-reminders')->dailyAt('08:30')->withoutOverlapping();

// Contracts waiting for a signature (employee deadline close / approver waiting): one bell reminder per person per day.
Schedule::command('contracts:signing-reminders')->dailyAt('08:00');
// Contracts ending within 3 months: the bell of everyone who can view the Contract menu, at most once per person per week.
Schedule::command('contracts:expiry-reminders')->dailyAt('08:05');
// Legal Basis: pemilik aturan diingatkan (lonceng) saat ulasan 12 bulan hampir jatuh tempo / terlambat; paling banyak sekali per aturan per 7 hari.
Schedule::command('legal-basis:review-reminders')->dailyAt('08:15');
Schedule::command('offboarding:process')->dailyAt('00:10');
// Pengingat mengisi timesheet untuk pemohon Late Access yang sudah disetujui. Waktunya diatur
// di Period Management > Late Access Requests > Settings; command-nya sendiri yang memilih
// permintaan yang sudah jatuh tempo.
Schedule::command('notifications:late-access-reminders')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->name('notifications-late-access-reminders');

// Periksa & perbaiki share link OneDrive tiap hari 02:30 - link bisa mati sendiri
// (kebijakan expiry "Anyone links", scope diturunkan tenant, izin dicabut manual)
// dan tanpa ini kegagalannya baru ketahuan saat customer melapor tidak bisa akses.
Schedule::command('onedrive:audit-links --fix')
    ->dailyAt('02:30')
    ->withoutOverlapping(120)
    ->name('onedrive-audit-links');

// Buang percakapan AI yang kedaluwarsa. Cache file Laravel hanya menghapus entri
// kedaluwarsa saat kuncinya dibaca lagi, jadi percakapan yang ditinggalkan (tab
// ditutup, tidak pernah kembali) menetap di disk selamanya - termasuk lampiran
// gambarnya yang ikut tersimpan di dalam riwayat.
//
// DUA KALI SEHARI, bukan sekali (20 Agu 2026): TTL konteks naik dari 1 jam ke
// 12 jam, jadi berkasnya hidup 12× lebih lama DAN mati di jam yang tersebar
// sepanjang hari. Dengan jadwal harian, percakapan yang kedaluwarsa pukul 16:00
// baru dibersihkan pukul 03:00 esoknya - belasan jam memegang byte gambar yang
// sudah tidak ada gunanya. Pemangkasan arsip DB yang menumpang command ini
// berumur bulan, jadi ikut jalan dua kali sehari sama sekali tidak masalah.
Schedule::command('ai:prune-conversations --apply')
    ->twiceDailyAt(3, 15, 0)
    ->withoutOverlapping(60)
    ->name('ai-prune-conversations');

// Security Center: privilege escalation / mass export / anomalous login
// detection. Correlation-based, so it runs periodically rather than inline
// with the request that wrote the underlying audit_logs/login_activity row.
Schedule::command('security:detect-anomalies')
    ->everyFiveMinutes()
    ->withoutOverlapping(15)
    ->name('security-detect-anomalies');

// Prune audit_logs/security_events/login_activity past their configured
// retention windows (config('security_center.retention')) - see
// App\Console\Commands\PruneSecurityLogs. 04:00 is free (other daily slots:
// 00:05, 02:30, 03:00/15:00, 07:00) and runs after everything else that
// might still be writing to these tables overnight.
Schedule::command('security:prune-logs --apply')
    ->dailyAt('04:00')
    ->withoutOverlapping(120)
    ->name('security-prune-logs');

// Reactive health check for MS Graph / Anthropic / OpenAI credentials (see
// App\Console\Commands\CheckIntegrationCredentials) - confirmed gap: a dead
// Graph credential currently only surfaces when a customer notices ticket
// emails stopped. Every 6h: frequent enough to catch an outage same-day,
// infrequent enough not to hammer 3 external APIs for a monitoring check.
Schedule::command('schedule-monitor:check-integration-health')
    ->everySixHours()
    ->withoutOverlapping(30)
    ->name('check-integration-health');

// Schedule Monitor's own staleness sweep (see ScheduleMonitorService::
// checkStaleness()). Deliberately NOT given ->name() - it is infrastructure
// for the monitor, not a task the monitor should watch/alert on itself.
Schedule::command('schedule-monitor:check-staleness')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15);

// Queue worker backlog sweep (see ScheduleMonitorService::
// checkQueueHealthAlerts()) - same "infrastructure, not a monitored task"
// reasoning as the staleness sweep above.
Schedule::command('schedule-monitor:check-queue-health')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15);

// Disk capacity sweep (see ScheduleMonitorService::checkDiskUsageAlerts()) -
// same "infrastructure, not a monitored task" reasoning as the sweeps above.
// Cheap (a single disk_free_space() syscall, no directory walk), so every
// 15 minutes is fine.
Schedule::command('schedule-monitor:check-disk-usage')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15);

// Tarik pesan group chat Teams jadi internal note tiket. Command-nya keluar
// seketika kalau TEAMS_SYNC_ENABLED / TEAMS_SYNC_INBOUND masih false, jadi
// menjadwalkannya tiap menit aman walau fiturnya belum dinyalakan.
//
// Tiap 30 detik: internal note dari Teams baru berguna kalau muncul di tiket
// selagi diskusinya berlangsung. UI tiket sendiri sudah polling tiap 15 detik,
// jadi jeda terburuk yang dirasakan orang ~45 detik. Biayanya: panggilan Graph
// per chat aktif jadi dua kali lipat (dibatasi TEAMS_SYNC_CHAT_BATCH).
Schedule::command('teams:sync-chat-messages')
    ->everyThirtySeconds()
    ->withoutOverlapping(10);

// Kirim internal note yang mengantre ke group chat Teams (flow 7). Keluar
// seketika kalau TEAMS_SYNC_ENABLED / TEAMS_SYNC_OUTBOUND masih false.
//
// Terpisah dari teams:sync-chat-messages dengan sengaja: dua arah ini bisa
// dimatikan sendiri-sendiri, dan arah yang bermasalah tidak boleh ikut
// menghentikan arah yang sehat.
//
// Lock 15 menit, lebih longgar dari job 30 detik lain: TeamsOutboxService::due()
// mengambil baris 'pending' tanpa klaim atomik, jadi dua run yang tumpang tindih
// bisa mengirim note yang sama dua kali. Satu batch (25 item, salin berkas
// native s.d. 30 MB) harus selesai jauh sebelum lock ini habis.
Schedule::command('teams:flush-outbox')
    ->everyThirtySeconds()
    ->withoutOverlapping(15);

// Masukkan guest (consultant eksternal) yang baru diundang ke group chat
// tiketnya, begitu Teams sudah mengenalnya. Tiap menit; jeda per baris diatur
// sendiri oleh next_attempt_at (TeamsPendingGuestMember::BACKOFF_MINUTES).
Schedule::command('teams:add-pending-guests')
    ->everyMinute()
    ->withoutOverlapping(10);

// Pesan WhatsApp (Fonnte) ke grup helpdesk: permintaan baru di Ticket Validation
// dan balasan email customer. Keluar tanpa melakukan apa pun selama integrasi
// belum diaktifkan di Control Center > WhatsApp Settings. Di latar belakang agar
// Fonnte yang lambat tidak menunda tugas lain di scheduler yang sama.
Schedule::command('whatsapp:notify-helpdesk')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->runInBackground()
    ->name('whatsapp-notify-helpdesk');

// Pengingat H-1 masa aktif paket Fonnte. Tiap jam agar server yang sempat mati
// tidak melewatkan harinya; pengingatnya sendiri hanya dikirim sekali.
Schedule::command('whatsapp:check-account')
    ->hourly()
    ->withoutOverlapping(10)
    ->runInBackground()
    ->name('whatsapp-check-account');
