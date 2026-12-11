# Panduan Porting: Request Late Access (Closed Period dan Back Date)

Dokumen ini untuk agent atau developer yang akan menerapkan fitur Request Late Access ke branch atau source code lain. Isinya sudah dicocokkan dengan kode di branch `aldy_eco` (commit acuan di Bagian 15). Baca seluruh dokumen sebelum menyentuh kode. Bagian 1 sampai 4 menjelaskan apa yang harus terjadi, Bagian 5 sampai 11 menjelaskan bagaimana kode melakukannya, Bagian 12 sampai 14 adalah perintah kerja, pengujian, dan QA/QC.

Aturan penulisan untuk pekerjaan ini: ikuti gaya kode proyek yang ada, jangan memakai tanda pisah panjang (em dash atau en dash) di UI, panduan, dan dokumen, dan jangan commit atau push kecuali diminta pemilik proyek.

---

## 1. Ringkasan fitur

Karyawan yang lupa mengisi timesheet bisa meminta izin sementara. Ada dua tipe, keduanya lewat tombol **Request Late Access** di `Calendar > Timesheets`:

| Tipe | Membuka apa | Tahap persetujuan | Masa berlaku |
|---|---|---|---|
| **Closed Period** | Satu periode utuh yang sudah lewat atau ditutup, untuk satu domain (Project atau Support) | Head domain, lalu RPMO | Sampai batas waktu (deadline) yang diisi RPMO |
| **Back Date** | 1 sampai 5 tanggal lampau pada satu project, khusus timesheet **Project** | Head Project, lalu RPMO | 72 jam sejak RPMO menyetujui, tetapi tidak melewati akses Closed Period yang menopangnya |

Alur dua tahap: `pending_head` lalu `pending_rpmo` lalu `approved`. Penolakan di tahap mana pun mengubah status menjadi `rejected` dan mengakhiri alur.

---

## 2. Prinsip yang tidak boleh dilanggar

1. **Izin hanya dari Menu Access, bukan dari nama orang atau role tertentu.** Semua pemeriksaan memakai slug menu lewat `menuAllowed($slug)` atau `Employee::canAccessMenu($slug)` (Control Center > Menu Access, tabel `role_menu`). Jangan menulis `if ($roleId === 4)` di kode baru. Nama Ferdinan, Arbin, dan Fithriya di dokumen ini hanya contoh pemegang izin, bukan syarat di kode.
2. **Role tidak menentukan boleh atau tidaknya mengajukan ke Project atau Support.** Yang menentukan adalah pilihan yang diisi pengguna:
   - Closed Period: pengguna memilih **For Timesheet** (Project atau Support) bila punya lebih dari satu pilihan.
   - Back Date: selalu domain Project, apa pun role utama pemohon.
   - Karyawan berrole Support yang menjadi anggota project boleh mengajukan Closed Period atau Back Date untuk Project, dan sebaliknya (lihat Bagian 6).
3. **Head Project memutuskan di Calendar > Timesheets (tab Project).** Bukan di Period Management. Detail kondisinya di Bagian 4.
4. **RPMO memutuskan di RPMO > Period Management** (jendela "Late Access Requests", tombol/menu "Exception Requests").
5. **Pemantau (view only) tidak bisa memutuskan dan tidak menerima notifikasi**, tetapi bisa menekan **Remind Head**.
6. **Tidak mengubah menu, halaman, atau fitur lain.** Perubahan hanya menambah. Satu-satunya menu baru adalah satu slug izin (Bagian 3). Jangan merombak alur Closed Period lama, buka/tutup periode, atau approval timesheet.
7. **Data lama tidak boleh berubah.** Migrasi hanya menambah tabel dan kolom.

---

## 3. Izin (Menu Access) yang dipakai

Semua slug sudah ada di sistem kecuali satu yang baru. Kolom "Dipakai untuk" adalah satu-satunya fungsi izin itu di fitur ini.

| Slug | Nama di Menu Access | Dipakai untuk |
|---|---|---|
| `calendar.timesheets` | Timesheets (halaman) | Membuka halaman Timesheets. Syarat tab Late Access Requests bagi Head dan pemantau |
| `timesheet.create` | Create Timesheet | Syarat pemohon (tombol Request Late Access dan `/backdate/*`) |
| `timesheet.log.project` | Log Project Timesheet | Syarat pemohon Back Date. Juga menambah pilihan Project di form Closed Period |
| `timesheet.approve.project` | Approve or Reject Project Timesheet | Syarat Head Project memakai tab Late Access di Timesheets |
| `rpmo.periods` | Period Management (halaman) | Membuka RPMO > Period Management |
| `rpmo.periods.manage-project` | Manage Project Domain | Putusan **tahap Head** untuk domain Project |
| `rpmo.periods.manage-support` | Manage Support Domain | Putusan **tahap Head** untuk domain Support |
| `rpmo.periods.manage-global` | Manage Global | Putusan **tahap RPMO** (kedua domain) |
| `timesheet.late-access.view-project` | View Late Access Requests (Project) | **BARU.** Lihat saja semua permintaan domain Project di Timesheets tab Project, plus Remind Head |

### 3.1 Slug baru: pendaftaran

Daftarkan lewat migrasi memakai `App\Support\MenuRegistrar` (aturan bakunya: slug baru aktif hanya untuk EC Administrator, role lain nonaktif sampai admin mencentang di Menu Access):

```php
MenuRegistrar::register('calendar.timesheets', [
    'timesheet.late-access.view-project' => 'View Late Access Requests (Project)',
], 11);   // order_seq 1-10 sudah dipakai Create/Approve/Log/Delete Any Status
// down(): MenuRegistrar::remove(['timesheet.late-access.view-project']);
```

File acuan: `database/migrations/2026_12_09_000001_add_late_access_view_project_permission.php`. Tambahkan juga baris slug yang sama ke `database/seeders/MenuSeeder.php` (daftar menu dan grant default: hanya `self::ADMIN`), dan ke `COVERED_GROUPS` tidak perlu karena ini bukan grup menu baru.

### 3.2 Siapa memegang apa (setelan yang diharapkan di production)

Setelan ini diatur pemilik sistem di Menu Access, bukan oleh migrasi. Dokumen ini hanya menyebut kombinasi agar perilaku yang diharapkan jelas.

| Orang (contoh) | Role | Izin kunci yang harus dicentang |
|---|---|---|
| Pak Ferdinan, Head Project | Delivery Project Head | `calendar.timesheets`, `timesheet.approve.project`, `rpmo.periods`, `rpmo.periods.manage-project` (plus `timesheet.create` dan `timesheet.log.project` bila ia juga mencatat timesheet sendiri) |
| Pak Arbin, RPMO | Delivery RPMO Head | `rpmo.periods`, `rpmo.periods.manage-global` |
| Fithriya, pemantau | Delivery Project Administrator (id 62 di DB pengembang) | `calendar.timesheets`, `timesheet.late-access.view-project`. **Tanpa** `rpmo.periods.manage-*` |
| Head Support | Delivery Support Head | `rpmo.periods`, `rpmo.periods.manage-support` |
| Pemohon biasa | Project/Support User, Modul Lead, dst | `calendar.timesheets`, `timesheet.create`, `timesheet.log.project` dan atau `timesheet.log.support` |
| EC Administrator | EC Administrator | Memegang semuanya (seed awal) |

Catatan nilai di database pengembang (bisa berbeda di production, jangan menyalin angka id): `timesheet.late-access.view-project` hanya dipegang EC Administrator (id 1) dan Delivery Project Administrator (id 62).

### 3.3 Soal CRUD di Menu Access

Tabel `role_menu` punya empat kolom: `can_view`, `can_create`, `can_edit`, `can_delete`. Implementasi saat ini **hanya membaca `can_view`** (`Employee::canAccessMenu()` memanggil `hasMenuPermission($slug, 'can_view')`). Artinya setiap slug di tabel Bagian 3 adalah saklar nyala/mati lewat `can_view`, dan admin bebas mengatur kombinasinya per role tanpa mengubah kode. Fleksibilitas yang diminta (siapa boleh melihat, memutuskan, mengingatkan, mengajukan) sudah dipenuhi oleh pemisahan slug itu. Jangan menambah pembacaan `can_create/can_edit/can_delete` untuk fitur ini tanpa keputusan pemilik proyek (lihat Bagian 14, keputusan D3).

---

## 4. Penempatan dan pembatasan per peran

### 4.1 Head Project (Pak Ferdinan): di Calendar > Timesheets

Kondisi tab muncul (`LateAccessApproval::projectHeadUsesTimesheets`): ia memegang **ketiganya** `rpmo.periods.manage-project`, `calendar.timesheets`, dan punya tipe approve `project` (`timesheet.approve.project`).

- Di halaman Timesheets, saat tab **Project** aktif, muncul dua tombol: **Timesheets** dan **Late Access Requests (n)**. Angka `n` = permintaan yang menunggu Head (`pending_head`) di domain Project.
- Tombol itu tersembunyi di tab selain Project (`syncLateAccessSwitch(type)`).
- Daftar hanya memuat domain Project dan hanya tahap Head (`headOnly: true`): Head tidak melihat baris `pending_rpmo` sebagai tindakan.
- Bisa **Approve/Reject** (catatan wajib) pada permintaan `pending_head` domain Project, untuk **Closed Period dan Back Date**.
- Notifikasi permintaan baru dari pemohon membawanya ke `/calendar/timesheets?late_access=1`, yang langsung membuka tampilan Late Access Requests.
- Di Period Management ia tetap melihat kontrol buka/tutup domain Project, tetapi antrean Late Access domain Project **disembunyikan** dan diganti catatan biru yang menautkan ke Calendar > Timesheets, tab Project (`exclude: 'project'`).
- Jika Head Project **tidak** memenuhi ketiga syarat di atas, ia tetap memutuskan di Period Management (supaya tidak kehilangan akses persetujuan). Tautan notifikasinya menyesuaikan lewat `LateAccessApproval::headLink`.
- Head tidak bisa memutuskan permintaannya sendiri (Back Date: `You cannot decide your own request`).
- Head hanya bisa memutuskan domain yang diizinkan slug-nya. Head Project tidak bisa memutuskan permintaan domain Support (403).

### 4.2 RPMO (Pak Arbin): di RPMO > Period Management

Syarat: `rpmo.periods` (halaman) dan `rpmo.periods.manage-global` (putusan).

- Membuka RPMO > Period Management, menu/tombol **Exception Requests** membuka jendela **Late Access Requests**.
- Melihat permintaan tahap `pending_rpmo` (sudah disetujui Head) serta riwayat `approved` dan `rejected`. Bila ia juga memegang kedua slug `manage-project` dan `manage-support`, ia melihat semuanya (termasuk tahap Head).
- Approve/Reject di tahap RPMO, catatan wajib:
  - **Closed Period:** wajib mengisi **Access Deadline** (datetime-local, harus setelah sekarang, zona waktu aplikasi Asia/Jakarta). Default tampilan 7 hari dari sekarang.
  - **Back Date:** tidak ada deadline. Sistem mengisi otomatis (72 jam, dibatasi akses Closed Period bila ada).
- Antrean RPMO tidak disembunyikan sebagian. Catatan biru "Project ada di Calendar > Timesheets" hanya muncul untuk Head Project yang bukan RPMO.
- Tidak bisa memutuskan permintaannya sendiri.

### 4.3 Pemantau (Fithriya): lihat saja + Remind Head, di Calendar > Timesheets

Syarat tampilan (`LateAccessApproval::viewerUsesTimesheets`): memegang `timesheet.late-access.view-project` **dan** `calendar.timesheets`, dan bukan Head yang sudah memutuskan di Timesheets.

- Di tab Project muncul tombol **Late Access Requests (n)**, `n` = semua permintaan Project yang masih menunggu (di Head maupun RPMO).
- Melihat **semua tahap dan riwayat** domain Project (Closed Period dan Back Date).
- Kolom aksi hanya menampilkan status. **Tidak ada** tombol Approve/Reject (API juga menolak: `can_decide=false` dan endpoint keputusan memberi 403).
- Pada baris `pending_head` domain Project muncul **Remind Head**. Menekannya mengirim notifikasi tipe `late_exception_reminder` ke semua pemegang `rpmo.periods.manage-project` (kecuali EC Administrator). Batasnya **sekali per 24 jam per permintaan** (cache key `late-access-remind:{type}:{id}`). Pengingat kedua dalam 24 jam dibalas HTTP 429 dan UI menampilkan info, bukan error.
- Pengingat **tidak pernah mengubah status** permintaan.
- Pemantau tidak menerima notifikasi permintaan, karena notifikasi hanya dikirim ke pemegang `manage-*`.
- Hanya domain Project. Permintaan Support tidak terlihat oleh izin ini.

### 4.3b Head Support (Pak Antonius Cahyadi Sutanto): tidak tersenggol oleh Project dan Back Date

Syarat: `rpmo.periods` dan `rpmo.periods.manage-support`. Ia **tidak** memegang `rpmo.periods.manage-project`, `rpmo.periods.manage-global`, atau `timesheet.late-access.view-project`.

- **Back Date selalu domain Project**, jadi permintaan Back Date tidak pernah masuk antreannya dan tidak pernah mengirim notifikasi kepadanya, walau pemohonnya berrole Support atau di-assign ke project.
- **Closed Period yang dipilih pemohon sebagai Project** juga tidak sampai kepadanya. Notifikasi dikirim hanya ke pemegang `manage-{domain}` sesuai domain yang tersimpan di permintaan, dan antreannya difilter domain yang ia kelola.
- Ia hanya menerima dan memutuskan (tahap Head) permintaan **Closed Period dengan For Timesheet = Support**, di RPMO > Period Management. Permintaan Project dari Head Project atau project assignment tidak masuk.
- Pemegang beberapa role (Antonius punya role Delivery Support Head dan role lain) dinilai dari gabungan semua role lewat `canAccessMenu`. Karena itu syarat tidak masuknya notifikasi Project adalah **tidak satu pun rolenya memegang `rpmo.periods.manage-project`**. Verifikasi ini di Menu Access target sebelum serah terima.
- Terverifikasi di database pengembang: `manage-support` ya; `manage-project`, `manage-global`, `view-project`, dan `timesheet.approve.project` tidak; pengecekan penerima notifikasi Project (`Employee::withAnyRole(pemegang manage-project)`) memberi hasil **tidak**.

### 4.3c Tujuan klik notifikasi

Setiap notifikasi yang butuh keputusan harus membuka bagian yang langsung berisi permintaannya:

| Penerima | Tipe notifikasi | Tautan | Hasil klik |
|---|---|---|---|
| Head Project (memenuhi tiga syarat tab) | permintaan baru, pengingat | `/calendar/timesheets?late_access=1` | Timesheets tab Project, langsung ke **Late Access Requests** |
| Head Project (tidak memenuhi syarat), Head Support | permintaan baru, pengingat | `/rpmo/periods?late_access=1` | Period Management, jendela **Late Access Requests** langsung terbuka |
| RPMO | `late_exception_pending_rpmo` (Head sudah setuju) | `/rpmo/periods?late_access=1` | Period Management, jendela **Late Access Requests** langsung terbuka |
| Pemohon | disetujui atau ditolak (Head atau RPMO) | `/calendar/timesheets` | Halaman Timesheets (My History ada di tombol Request Late Access) |

Implementasi: konstanta `LateAccessApproval::PERIOD_LINK = '/rpmo/periods?late_access=1'` dan `TIMESHEET_LINK`; satu-satunya literal `'/rpmo/periods'` di `PeriodManagementController` (notifikasi ke RPMO) diganti memakai konstanta. Di `resources/views/rpmo/periods/index.blade.php` ada skrip kecil di akhir halaman: bila query `late_access` ada dan elemen `#exRequestsModal` tersedia, panggil `openExRequestsModal()`. Di Timesheets perilaku serupa sudah ada (`showLateAccess(true)`). Tes: `test_period_management_link_opens_the_late_access_queue` dan `test_new_back_date_request_sends_the_head_to_the_timesheet_tab`.

### 4.4 Pemohon (karyawan)

- Tombol **Request Late Access** muncul di Timesheets bila bukan mode approval (`!$isHead`) dan punya `timesheet.create`. Orang yang punya tipe approve timesheet (mode approval) tidak melihat tombol ini.
- Modal punya dua tab: **Submit Request** dan **My History** (menampilkan Closed Period, Back Date, dan periode yang boleh diisi saat ini).
- Back Date butuh `timesheet.create` **dan** `timesheet.log.project` (selain itu 403 "You do not have permission to log Project timesheets").
- Pemohon mendapat notifikasi di setiap keputusan.

### 4.5 Ringkasan matriks

| Aksi | Pemohon | Head Project | Head Support | RPMO | Pemantau | EC Admin |
|---|---|---|---|---|---|---|
| Ajukan Closed Period / Back Date | ya | bila punya izin pemohon | bila punya izin pemohon | bila punya izin pemohon | bila punya izin pemohon | ya |
| Lihat antrean | milik sendiri | Project (tahap Head) | Support (tahap Head) | tahap RPMO + riwayat | Project (semua tahap) | semua |
| Approve/Reject tahap Head | tidak | Project | Support | tidak (kecuali juga pegang manage-domain) | tidak | ya |
| Approve/Reject tahap RPMO | tidak | tidak | tidak | ya | tidak | ya |
| Remind Head | tidak | tidak | tidak | tidak | ya (Project, pending_head, 1x/24 jam) | hanya bila punya izin view |
| Tempat melakukannya | Timesheets | **Timesheets** tab Project | Period Management | **Period Management** | **Timesheets** tab Project | keduanya |

---

## 5. Alur lengkap

### 5.1 Closed Period

1. Pemohon membuka Request Late Access, tipe **Closed Period**. Form: **For Timesheet** (hanya tampil bila pilihan lebih dari satu), **Select Period**, **Reason / Notes** (wajib, maks 1000).
2. `GET /api/periods/closed` mengembalikan periode yang boleh diminta dan `domains` (pilihan For Timesheet). Periode yang ditawarkan: `global_status = closed`, atau tertutup untuk domain pemohon, atau lebih lama dari periode sebelumnya (`requiresClosedPeriodAccess`).
3. `POST /api/periods/exception-requests` (`createExceptionRequest`): domain diambil dari pilihan form, atau domain role utama bila tidak ada pilihan. Ditolak (422) bila domain di luar pilihan yang sah.
4. `PeriodService::createLateExceptionRequest`: **satu baris per (period, employee)** (UNIQUE `period_id, employee_id`). Bila sudah ada: pending ditolak ("You already have a pending request for this period."), approved yang masih aktif ditolak, rejected atau expired **dipakai ulang** (direset ke `pending_head`, kolom keputusan dikosongkan).
5. Notifikasi `late_exception_submitted` ke pemegang `manage-{domain}` (kecuali EC Administrator). Tautan per penerima mengikuti `LateAccessApproval::headLink`.
6. Head memutuskan (`headDecideRequest`): approve menjadi `pending_rpmo` (notifikasi ke pemohon `late_exception_head_approved` dan ke pemegang `manage-global` `late_exception_pending_rpmo` dengan tautan `/rpmo/periods`), reject menjadi `rejected` (notifikasi `late_exception_head_rejected`).
7. RPMO memutuskan (`rpmoDecideRequest`): approve wajib `expires_at` (`after:now`), status `approved`, notifikasi `late_exception_approved`. Reject: `late_exception_rejected`.
8. Akses berlaku bila `status = approved` dan `expires_at > now`. `PeriodService::canSubmitTimesheet` mengizinkan tanggal di periode itu untuk pemohon.
9. Closed Period **saja tidak cukup** untuk menanggalkan timesheet Project ke hari lampau. Untuk itu tetap perlu Back Date (lihat 5.2).

### 5.2 Back Date

1. Tipe **Back Date**: pilih **Date** (maks 5, hanya tanggal lampau), **Project** (project aktif yang diikuti pemohon, `options`), **Reason / Notes**.
2. Setiap tanggal dicek langsung lewat `GET /api/timesheets/backdate/check?date=` (`TimesheetBackdateService::checkDate`):
   - `not_past`: tanggal hari ini atau masa depan ditolak ("Back Date is only for past dates.").
   - `ok`: `PeriodService::canSubmitTimesheet(..., 'project')` mengizinkan.
   - `needs_closed_period`: periode sudah lewat atau tertutup untuk domain pemohon. Pesannya: "This period has already passed, so you can't back date yet. Request Closed Period access for {Periode} first, then request Back Date once it is approved." UI menampilkan tombol **Request Closed Period** yang berpindah ke tipe Closed Period dengan periode terpilih dan For Timesheet = Project.
   - `not_open`: periode ada di jendela aktif tetapi belum dibuka. Pemohon menunggu.
   - `no_period`: periode belum dibuat.
3. `POST /api/timesheets/backdate` (`store`): validasi `dates` 1 sampai 5 dengan format Y-m-d, `delivery_projects_id`, `notes` wajib. Di `createRequest` (satu transaksi, mengunci baris `employee` dengan `lockForUpdate` agar dua klik tidak membuat permintaan ganda): project harus aktif dan pemohon anggota tim; tiap tanggal dicek ulang; **duplikat** (pemohon + project + tanggal yang sama dengan permintaan pending atau approved yang belum kedaluwarsa) ditolak.
4. Notifikasi `late_exception_submitted` ke pemegang `rpmo.periods.manage-project` (domain Back Date selalu Project).
5. Head memutuskan (`POST /api/periods/backdate-requests/{id}/head-decide`), lalu RPMO (`.../rpmo-decide`). Aturan `decide()`: baris dikunci, status harus sesuai tahap, pemutus bukan pemohon.
6. RPMO approve menghitung `expires_at` lewat `expiryFor`: `now + 72 jam`, lalu dicek ulang tiap tanggal (`checkDate`). **Bila tanggal tidak lagi bisa diisi saat RPMO memutuskan, approve ditolak** ("Cannot approve {tanggal}: ..."). Bila tanggal bergantung pada akses Closed Period, `expires_at` dipotong sampai `expires_at` Closed Period itu (bila lebih awal).
7. Pemakaian akses di form timesheet (`TimesheetController`, lihat Bagian 8): pilih **Submit Date** bertanda `(back date)`, simpan, submit sebelum akses habis.

### 5.3 Diagram status (kedua tipe)

```
pending_head --Head approve--> pending_rpmo --RPMO approve--> approved (aktif sampai expires_at)
     |                              |
     +--Head reject--> rejected     +--RPMO reject--> rejected
```

Closed Period yang `rejected` atau `approved` tetapi kedaluwarsa bisa diajukan ulang (baris sama dipakai ulang). Back Date selalu membuat baris baru.

### 5.4 Jenis notifikasi

Didaftarkan di `app/Models/Notification.php` (judul) dan `resources/views/notifications/index.blade.php` (ikon/warna): `late_exception_submitted`, `late_exception_pending_rpmo`, `late_exception_reminder` (baru), `late_exception_head_approved`, `late_exception_head_rejected`, `late_exception_approved`, `late_exception_rejected`. Tautan untuk pemohon `/calendar/timesheets`, untuk Head lihat `headLink`, untuk RPMO `/rpmo/periods`.

---

## 6. Aturan domain (bagian yang paling sering disalahpahami)

| Hal | Cara menentukan domain |
|---|---|
| Closed Period | **Pilihan pengguna** di "For Timesheet". Pilihan yang sah dari `PeriodService::lateAccessDomains($mainRoleId, $roleIds, $logsProject)`: domain role utama, ditambah Project bila punya `timesheet.log.project`, ditambah Support bila punya role Support. Role utama tanpa domain (Admin, RPMO, dst) menghasilkan daftar kosong dan 422 "Your role does not require late exception access." |
| Back Date | **Selalu Project**. Yang memutuskan Head Project, termasuk bila pemohon berrole Support |
| Siapa Head yang memutuskan | Dari domain yang tersimpan pada permintaan (`domain`), lewat slug `manage-{domain}`. Bukan dari role pemohon |

Yang **masih** bergantung pada role utama (perilaku saat ini, harus dipahami dan jangan diubah diam-diam): `PeriodService::canSubmitTimesheet` mengambil domain dari **role pertama** karyawan (`getRoleIds()[0]`, lalu `getDomainForRole`, yang hanya memetakan role id 2, 4, 5, 15 lewat enum `RoleId`) untuk aturan buka/tutup periode. Akses Closed Period yang disetujui untuk domain pilihan (`$forDomain`) ikut dihitung, sehingga Closed Period Project tetap membuka timesheet Project bagi pemohon berrole utama Support.

Konsekuensi yang diketahui (belum diperbaiki, tunggu keputusan D1 di Bagian 14): karyawan yang role pertamanya Support dan mengisi timesheet **Project** di periode yang domain Support-nya belum dibuka atau tertutup mendapat pesan "Support domain has not been opened..." walau timesheet-nya Project. Pesan ini bukan bug di porting Anda, jangan "memperbaikinya" tanpa keputusan pemilik proyek.

Pemeriksaan wajib di environment target: `RoleId` memetakan id 15 sebagai Delivery Project User, sedangkan di database pengembang id 15 bernama "Modul Lead" dan id 9 bernama "Delivery Project User". Pastikan pemetaan id role di environment target sesuai sebelum menguji.

---

## 7. Model data

### 7.1 Tabel baru (migrasi `2026_12_04_000001_create_timesheet_backdate_requests.php`)

`timesheet_backdate_requests`
- `id`, `employee_id` (FK `employee.employee_id`, cascade), `domain` enum(project,support), `delivery_projects_id`, `notes` text,
- `status` enum(pending_head, pending_rpmo, approved, rejected) default `pending_head`,
- `head_id`, `head_approved_at`, `head_notes`, `rpmo_id`, `rpmo_approved_at`, `rpmo_notes`, `rejected_by`, `rejected_at`, `rejection_notes`,
- `expires_at` (diisi otomatis saat RPMO approve), timestamps,
- indeks `tbr_access_idx (employee_id, delivery_projects_id, status)` dan `tbr_queue_idx (status, domain)`.

`timesheet_backdate_request_dates`
- `id`, `backdate_request_id` (FK cascade), `date`, UNIQUE `(backdate_request_id, date)`. **Tanpa `created_at/updated_at`** (jangan menambahkan kolom itu di insert, itu pernah membuat insert gagal).

`timesheets.backdate_request_id` (nullable, indexed): terisi hanya untuk entri yang lahir dari akses Back Date.

### 7.2 Tabel yang sudah ada

`period_late_exception_requests` (Closed Period): kolom `period_id`, `employee_id`, `domain`, `notes`, `status`, tahap head/rpmo/rejected, `expires_at`. UNIQUE `(period_id, employee_id)` berarti **satu baris per orang per periode** untuk kedua domain. Konsekuensinya: orang yang sama tidak bisa menyimpan permintaan Project dan Support untuk periode yang sama sekaligus (yang kedua memakai ulang baris atau ditolak karena masih pending/aktif). Ini perilaku saat ini.

Model: `TimesheetBackdateRequest` (relasi `dates`, `project`, `employee`, `head`, `rpmo`, `rejectedBy`, helper `getStatusLabel`, `getStatusColor`, `isAccessActive`, `isExpired`), `TimesheetBackdateRequestDate`, `PeriodLateExceptionRequest`. `Timesheet::$fillable` memuat `backdate_request_id`. `App\Exceptions\BackdateNotAllowedException` membawa `reason` dan `periodId`.

---

## 8. Kode: peta file dan apa yang dikerjakan

Ambil **hanya** file di bawah ini. Commit acuan memuat banyak perubahan lain (merge dari branch lain), jangan ikut membawanya.

### 8.1 Backend

| File | Peran |
|---|---|
| `database/migrations/2026_12_04_000001_create_timesheet_backdate_requests.php` | Tabel Back Date dan kolom `timesheets.backdate_request_id` |
| `database/migrations/2026_12_09_000001_add_late_access_view_project_permission.php` | Slug izin pemantau |
| `database/seeders/MenuSeeder.php` | Tambah slug `timesheet.late-access.view-project` (grant hanya ADMIN) |
| `app/Models/TimesheetBackdateRequest.php`, `TimesheetBackdateRequestDate.php` | Model |
| `app/Models/Timesheet.php` | `backdate_request_id` di `$fillable` |
| `app/Models/Notification.php` | Judul tipe notifikasi, termasuk `late_exception_reminder` |
| `app/Exceptions/BackdateNotAllowedException.php` | Pengecualian domain |
| `app/Services/TimesheetBackdateService.php` | Seluruh aturan Back Date (cek tanggal, buat, putuskan, akses aktif, tanggal tersedia) |
| `app/Services/PeriodService.php` | Tambah `domainForEmployee`, `lateAccessDomains`, parameter `$forDomain` pada `canSubmitTimesheet` |
| `app/Support/LateAccessApproval.php` | Tempat memutuskan, pengingat, `canDecide`, `headLink`, konstanta `VIEW_PROJECT`, `REMIND_HOURS`, `TIMESHEET_LINK`, `PERIOD_LINK` (dengan `?late_access=1`) |
| `app/Http/Controllers/TimesheetBackdateController.php` | Endpoint pemohon dan approver Back Date |
| `app/Http/Controllers/PeriodManagementController.php` | Closed Period (daftar, buat, putusan), `remindHead`, `closedPeriods` dengan `domains`, `index` mengirim `lateInTimesheets` |
| `app/Http/Controllers/CalendarController.php` | `timesheets()` mengirim `lateApproval` dan `lateView` ke view |
| `app/Http/Controllers/TimesheetController.php` | Titik sambung di Bagian 8.3 |
| `routes/api.php` | Bagian 9 |

### 8.2 Frontend

| File | Peran |
|---|---|
| `resources/views/partials/late-access-queue.blade.php` | Antrean bersama (dipakai Period Management dan Timesheets). Bergantung pada `window.lateAccessScope = { only, exclude, headOnly, onLoaded }` yang diisi halaman pemakai **sebelum** partial dimuat. Membutuhkan elemen `#exTab_pending/#exTab_approved/#exTab_rejected`, `#exRequestsList`, dan fungsi `showNotification()` |
| `resources/views/calendar/timesheets.blade.php` | Tombol Request Late Access, modal (tipe, For Timesheet, tanggal, project, catatan, My History), switch Timesheets / Late Access Requests, blok `@if($lateApproval \|\| $lateView)` |
| `resources/views/rpmo/periods/index.blade.php` | Memakai partial antrean, catatan biru untuk Head Project, `exclude: 'project'`, variabel `$lateInTimesheets`, dan skrip pembuka otomatis jendela antrean bila URL memuat `late_access` |
| `public/js/calendar-timesheets.js` | Submit Date bertanda back date, `initBackdateField`, `is_backdate` di payload, lencana "Back dated", petunjuk tanggal |
| `resources/views/notifications/index.blade.php` | Ikon dan judul tipe notifikasi |
| `resources/guide/en/061-late-access-request.md`, `resources/guide/id/061-late-access-request.md` | User Guide wajib (aturan proyek). Juga perbarui `060-period-management`, `085-guide-project-head`, `115-calendar-timesheet` bila terdampak |
| `public/images/guide/late-access-*.png`, `period-management-requests.png`, `timesheets-log-backdate.png` | Screenshot panduan (data contoh saja) |

### 8.3 Titik sambung di `TimesheetController` (tempat paling rawan konflik merge)

Branch lain biasanya sudah mengubah controller ini (misalnya alur Support dan Claim Mandays). **Gabungkan secara manual, jangan menimpa file.** Lima titik:

1. **`store()`, blok Project:** tanggal lampau hanya bila `is_backdate` true dan `date < today`. Panggil `TimesheetBackdateService::activeAccess(employee, project, date)`. Bila tidak ada akses: `backdateDeniedResponse`. Bila ada: `date = tanggal diminta`, `backdate_request_id = access->id`. Tanpa `is_backdate`, perilaku lama (tanggal = hari ini).
2. **Gerbang periode di `store()` dan `update()`:** `canSubmitTimesheet(employee, date, $isProject ? 'project' : null)` (parameter ketiga baru). Jika ditolak dan `backdate_request_id` terisi: `backdateDeniedResponse`.
3. **`update()`:** entri ber-`backdate_request_id` harus tetap Project (422 bila diubah tipe), dan edit hanya bila akses masih aktif untuk project terpilih. Admin dan RPMO Head (bypass gerbang periode) boleh mengedit selama project tidak diganti.
4. **`submit()`:** selain gerbang periode, bila entri ber-`backdate_request_id` dan akses sudah tidak aktif: 422 "Cannot submit: Back Date access for {tanggal} has expired. Submit a new Back Date request."
5. **`index()`:** tambahkan `'is_backdated' => $t->backdate_request_id !== null` pada respons, dan helper privat `backdateDeniedResponse()`.

Perilaku yang harus tetap: entri draf lama dari hari sebelumnya tanpa Back Date tetap bisa disubmit seperti biasa. Entri Support tidak digerbangi periode pada saat dicatat (periode berlaku saat klaim). Jangan mengubah itu.

---

## 9. Rute API (`routes/api.php`)

Pemohon, di dalam `prefix('timesheets')`, **harus berada di atas** `Route::get('/{id}', ...)` agar tidak tertelan:

```
GET  /timesheets/backdate/options     TimesheetBackdateController@options
GET  /timesheets/backdate/check       TimesheetBackdateController@check
GET  /timesheets/backdate/mine        TimesheetBackdateController@mine
GET  /timesheets/backdate/available   TimesheetBackdateController@available
POST /timesheets/backdate             TimesheetBackdateController@store
```

Approver, di dalam `prefix('periods')`, **di atas** `prefix('/{period}')`:

```
GET  /periods/backdate-requests                          TimesheetBackdateController@queue
POST /periods/backdate-requests/{backdate}/head-decide   @headDecide   (whereNumber)
POST /periods/backdate-requests/{backdate}/rpmo-decide   @rpmoDecide   (whereNumber)
POST /periods/late-access/{type}/{id}/remind             PeriodManagementController@remindHead
     (type: closed_period|back_date, id: angka)
```

Closed Period (sudah ada, tetap): `GET /periods/closed`, `GET /periods/my-exception-requests`, `POST /periods/exception-requests`, `GET /periods/exception-requests`, `PATCH|POST /periods/exception-requests/{exRequest}/head-decide` dan `/rpmo-decide`. Varian **POST wajib dipertahankan** karena WAF edge di production menolak method selain GET dan POST. UI selalu memakai POST.

Semua rute berada di grup yang sudah memakai sesi login. Keamanan keputusan ada di controller (slug), bukan di middleware rute, jadi jangan mengandalkan middleware `menu:` saja.

---

## 10. Aturan bisnis lengkap (harus sama persis)

**Kedua tipe**
- Dua tahap: Head, lalu RPMO. Catatan wajib di tiap keputusan (maks 1000). Penolakan mengakhiri alur.
- Alasan permintaan wajib, maks 1000 karakter.
- Head hanya memutuskan domain yang diizinkan slug-nya. Tahap RPMO butuh `manage-global`.
- Pemutus tidak boleh pemohon sendiri (Back Date, dicek di `decide()`).
- Keputusan memeriksa ulang status di dalam transaksi dengan `lockForUpdate`, jadi dua orang yang menekan tombol bersamaan tidak menghasilkan keputusan ganda.
- Remind Head: hanya pemegang `timesheet.late-access.view-project`, hanya domain Project, hanya status `pending_head`, sekali per 24 jam per permintaan (`Cache::add`). Pengingat tidak mengubah status.

**Closed Period**
- Satu baris per orang per periode (lihat Bagian 5.1 butir 4).
- `expires_at` wajib di masa depan saat RPMO approve.
- Pilihan periode: yang ditutup global, ditutup untuk domain pemohon, atau lebih lama dari periode sebelumnya.
- Tidak otomatis membuka Back Date untuk Project.

**Back Date**
- Hanya timesheet Project. Non Project selalu bertanggal hari ini.
- Hanya tanggal lampau, 1 sampai 5 per permintaan, semuanya untuk satu project, project aktif (`!is_closed` dan `category != 'Closed'`) yang diikuti pemohon.
- Tanggal harus berada di periode yang bisa diisi: terbuka untuk domain pemohon, atau tercakup akses Closed Period aktif. Periode berjalan atau sebelumnya yang belum dibuka tidak bisa diajukan (tunggu dibuka).
- Duplikat (pemohon + project + tanggal) ditolak selama ada yang pending atau approved aktif.
- Akses 72 jam dari persetujuan RPMO, dipotong oleh `expires_at` Closed Period yang menopang. Approve ditolak bila ada tanggal yang sudah tidak bisa diisi.
- Selama akses aktif: boleh simpan, edit, submit entri pada tanggal dan project itu. Jam tidak boleh bertabrakan, aktivitas harus berjalan di tanggal itu.
- Bila periode ditutup setelah persetujuan: simpan entri baru dan submit ditolak sampai ada akses Closed Period. Draf yang sudah ada masih bisa diedit pada tanggal yang sama.
- Setelah akses habis: draf tidak bisa diedit atau disubmit (kecuali Admin dan RPMO Head bila project tidak diganti).
- Entri back date tetap Project. Memindahkannya ke project lain butuh akses untuk project itu.

---

## 11. Antarmuka: ringkasan perilaku yang harus tampak sama

- **Tombol Request Late Access** di Timesheets (bukan mode approval).
- **Modal:** tipe (Closed Period / Back Date), info biru yang berubah menurut tipe, For Timesheet (tersembunyi bila hanya satu pilihan), Select Period, atau Date dengan "chip" tanggal (maks 5) + Project + notice amber (disertai tombol Request Closed Period bila periode sudah lewat), Reason / Notes. Tab **My History**.
- **Form Log Working Hours (Project):** Submit Date berisi hari ini dan tanggal back date aktif bertanda `(back date)`, petunjuk batas akses, lencana **Back dated**. Pilihan project dibatasi ke project yang punya akses untuk tanggal terpilih.
- **Late Access Requests:** tab Pending (n), Approved, Rejected. Kolom Requester, Type (lencana), Period / Date, Project (Closed Period: "All projects"), Reason, Action. Baris Head: info Head pada baris `pending_rpmo`. Approved menampilkan "Access active until ..." atau "Access expired ...".
- Hapus pemilih Reporting Period untuk timesheet Project dan Non Project **bukan** bagian dari porting ini (lihat keputusan D2).

---

## 12. Perintah kerja untuk agent pelaksana

Kerjakan **berurutan**. Setiap langkah harus selesai dengan tiga hal, ditulis di akhir langkah sebelum lanjut:

1. **Rangkuman pengerjaan:** file yang diubah, apa yang berubah, apa yang sengaja tidak diubah.
2. **Langkah pengujian:** perintah dan skenario yang dijalankan beserta hasilnya (lulus atau gagal, dengan keluaran).
3. **Keputusan atau lanjutan:** hal yang butuh keputusan pemilik proyek, risiko, dan apa langkah berikut. Bila ada pertanyaan terbuka, **berhenti dan tanya**, jangan menebak.

Jangan commit, push, atau menjalankan perintah destruktif di database yang bukan lokal. Jangan membaca atau menyalin berkas rahasia (`.env`, kunci, token).

### Langkah 0: Pemetaan awal (tanpa mengubah kode)
- Bandingkan branch target dengan acuan: apakah `PeriodService`, `PeriodManagementController`, `TimesheetController`, view Timesheets dan Period Management, serta `routes/api.php` sudah berbeda? Daftarkan setiap perbedaan yang menyentuh Bagian 8.
- Periksa pemetaan `RoleId` terhadap id role di database target (Bagian 6) dan keberadaan slug di Bagian 3.
- Keluaran: daftar konflik dan titik sambung, plus keputusan yang dibutuhkan.

### Langkah 1: Database dan izin
- Salin dua migrasi (Bagian 8.1). Pastikan stempel waktunya berurutan setelah migrasi tabel `reporting_periods` dan `period_late_exception_requests`. Tambah slug ke `MenuSeeder`.
- Uji: `php artisan migrate` di database lokal kosong dan di salinan data, lalu `php artisan migrate:rollback --step=2` dan migrate lagi. Pastikan data lama tidak berubah dan slug baru hanya aktif untuk EC Administrator.

### Langkah 2: Model, service, exception, support
- Salin model, `BackdateNotAllowedException`, `TimesheetBackdateService`, `LateAccessApproval`; tambahkan metode `PeriodService` (Bagian 8.1).
- Uji: jalankan test service di Langkah 7 untuk `checkDate`, `createRequest`, `decide`, `expiryFor`.

### Langkah 3: Controller dan rute
- Salin `TimesheetBackdateController`, gabungkan perubahan `PeriodManagementController` dan `CalendarController`, tambahkan rute sesuai Bagian 9 (perhatikan urutan di atas `/{id}` dan `/{period}`).
- Uji: `php artisan route:list --path=timesheets/backdate` dan `--path=periods`. Pastikan `GET /api/timesheets/backdate/options` tidak dijawab oleh `TimesheetController@show`.

### Langkah 4: Titik sambung `TimesheetController`
- Terapkan lima titik di Bagian 8.3 dengan menggabung manual.
- Uji: skenario Project dengan dan tanpa `is_backdate`; entri back date kehilangan akses; submit draf lama biasa tetap lulus; entri Support tidak berubah perilakunya.

### Langkah 5: Antarmuka
- Gabungkan partial antrean, blok view Timesheets, perubahan view Period Management, `calendar-timesheets.js`, ikon notifikasi.
- Uji di browser, minimal dengan lima akun: pemohon, Head Project, RPMO, pemantau, Head Support. Verifikasi matriks Bagian 4.5 sel demi sel, termasuk tab Late Access tersembunyi di tab selain Project dan catatan biru di Period Management.

### Langkah 6: User Guide
- Salin dan sesuaikan `061-late-access-request.md` (EN dan ID, front matter dan struktur mengikuti topik lain), perbarui topik terkait, tambahkan screenshot dari database demo (maks 600 KB, tanpa data nyata).
- Uji: `php docs/HRGA/tools/guide-check.php` dan `php artisan test tests/Unit/Guide`, keduanya 0 galat dan 0 peringatan.

### Langkah 7: Test otomatis
- Salin `tests/Unit/TimesheetBackdateTest.php` dan sesuaikan helper bila skema test branch target berbeda. Cakupan yang ada (jangan dikurangi): aturan tanggal dan periode, batas permintaan, persetujuan dua tahap dan 72 jam, potongan oleh Closed Period, gerbang simpan/edit/submit, penolakan setelah periode ditutup, domain Closed Period (pilihan, pemisahan Head, role utama Support), izin lihat saja dan Remind Head (sekali per hari), penempatan tab per role, rute tidak tertelan `/{id}`, registrasi slug di bawah `calendar.timesheets`, tautan notifikasi Head.
- Perintah (Windows, perlu ekstensi sqlite): `php -d extension=pdo_sqlite -d extension=sqlite3 vendor/phpunit/phpunit/phpunit --do-not-cache-result tests/Unit/TimesheetBackdateTest.php`. Jalankan **tanpa** variabel lingkungan database demo.
- Lalu jalankan seluruh `tests/Unit` untuk memastikan tidak ada regresi. Catat kegagalan yang sudah ada sebelumnya (misalnya `RoleAccessEnforcementTest::test_mandays_notifications_follow_role_access_not_role_ids` gagal sebelum perubahan ini) dan bedakan dari kegagalan baru.

### Langkah 8: Uji alur penuh dan serah terima
- Jalankan alur penuh di lokal (Bagian 13), lalu serahkan ringkasan akhir: file berubah, hasil test, temuan QA/QC, keputusan terbuka.

---

## 13. Skenario uji manual (wajib lulus)

Siapkan akun: pemohon Project, pemohon Support (anggota sebuah project), Head Project, Head Support, RPMO, pemantau, EC Administrator. Siapkan periode: sekarang (terbuka), sebelumnya (tertutup), dan satu yang lebih lama.

1. **Back Date periode terbuka:** pemohon memilih 1 tanggal lampau, project, catatan, Submit. Muncul di tab Late Access Head Project (angka bertambah), notifikasi sampai ke Head. Head approve, notifikasi ke RPMO. RPMO approve tanpa deadline. Pemohon melihat Active di My History, memilih tanggal bertanda `(back date)`, menyimpan dan submit.
2. **Back Date periode lewat:** pilih tanggal di periode lama. Notice amber dan tombol Request Closed Period muncul, tanggal tidak ditambahkan. Tombol memindahkan ke Closed Period dengan periode dan For Timesheet = Project terisi.
3. **Closed Period Project oleh pemohon Support:** For Timesheet = Project, diputuskan Head Project (di Timesheets) lalu RPMO dengan deadline. Timesheet Project di periode itu terbuka walau role utama Support.
4. **Closed Period Support:** For Timesheet = Support, tahap Head di Period Management oleh Head Support. Head Project tidak melihat dan tidak bisa memutuskan (403).
5. **Pemantau:** melihat semua tahap Project, tanpa tombol Approve/Reject, Remind Head muncul hanya pada `pending_head`. Tekan sekali: sukses, baris menjadi "Head reminded ...". Tekan lagi: info 24 jam. Tidak ada notifikasi masuk ke pemantau. Panggil endpoint keputusan dengan akun pemantau: 403.
6. **Batas:** 6 tanggal ditolak, tanggal hari ini ditolak, duplikat ditolak, project yang bukan miliknya ditolak, memutuskan permintaan sendiri ditolak.
7. **Kedaluwarsa:** setelah akses habis (atau Closed Period penopang habis), simpan, edit, dan submit entri back date ditolak dengan pesan yang benar. RPMO approve ditolak bila periode keburu tertutup.
8. **Head Project tanpa tiga syarat tab** (misalnya tanpa `timesheet.approve.project`): tetap memutuskan di Period Management dan notifikasinya menautkan ke sana.
9. **Head Support (Antonius):** ajukan Back Date oleh pemohon berrole Support dan Closed Period dengan For Timesheet = Project. Pastikan **tidak ada** notifikasi dan **tidak ada** baris di antrean Head Support. Ajukan Closed Period For Timesheet = Support: notifikasi masuk dan klik membuka Period Management dengan jendela Late Access Requests langsung terbuka.
10. **Klik notifikasi:** untuk tiap baris tabel 4.3c, klik notifikasi dan pastikan mendarat di bagian permintaan (bukan halaman kosong atau dashboard).
11. **Regresi:** Non Project tetap bertanggal hari ini. Timesheet Support dan Claim Mandays tidak berubah. Buka/tutup periode, Period Management lain, dan approval timesheet biasa tidak berubah.

---

## 14. Perintah untuk agent QA dan QC (flow dan query)

### 14.1 Agent QA (alur dan fungsi)
Tugas: membuktikan perilaku sesuai dokumen ini, bukan membaca kodenya saja.
- Jalankan seluruh Bagian 13 dan Matriks 4.5 pada data demo, beri bukti (hasil perintah, tangkapan layar, atau keluaran test) untuk tiap butir.
- Uji kasus tepi: dua tab menekan Submit bersamaan (hanya satu permintaan terbentuk); dua orang memutuskan bersamaan (hanya satu berhasil); permintaan Closed Period yang rejected diajukan ulang; Back Date dengan Closed Period yang `expires_at`-nya lebih awal dari 72 jam; project ditutup setelah permintaan; Head yang juga pemohon.
- Pastikan role **tidak** memengaruhi pilihan Project atau Support seperti Bagian 2 butir 2 dan Bagian 6.
- Laporkan setiap penyimpangan terhadap dokumen, jangan memperbaiki perilaku yang ada tanpa keputusan (terutama keterbatasan domain di Bagian 6).

### 14.2 Agent QC (kualitas kode dan beban)
Tugas: memastikan tidak membebani website dan tidak menyenggol fitur lain.
- **Query:** aktifkan log query (`DB::listen` atau Debugbar) pada tiap endpoint di Bagian 9 dan catat jumlah query serta waktu. Periksa dengan `EXPLAIN` bahwa pencarian akses aktif memakai `tbr_access_idx` dan antrean memakai `tbr_queue_idx`. Titik yang harus diukur dan diperiksa potensi N+1:
  - `TimesheetBackdateService::availableDates` (memanggil `canSubmitTimesheet` dan `openProjectOf` per baris).
  - `checkDate` dalam loop tanggal (maks 5) di `createRequest`, dan `expiryFor` saat approve.
  - `queue()` dan `listExceptionRequests()`: satu `menuAllowed()` memuat `Employee::find` per panggilan. Hitung berapa kali dipanggil per request dan pertimbangkan memakai satu instance `Employee`.
  - Antrean memuat seluruh riwayat tanpa paginasi. Ukur waktu dengan data banyak dan beri rekomendasi (batas waktu atau pagination) bila lambat. Jangan mengubah tanpa persetujuan.
  - `LateAccessApproval::reminder` membaca cache per baris.
- **Dampak ke fitur lain:** bandingkan jumlah query dan waktu endpoint `GET /api/timesheets`, `POST /api/timesheets`, `POST /api/timesheets/{id}/submit`, dan `canSubmitTimesheet` sebelum dan sesudah. Parameter `$forDomain` tidak boleh menambah query pada jalur biasa.
- **Transaksi dan penguncian:** pastikan `createRequest` dan `decide()` memakai `DB::transaction` dengan `lockForUpdate` dan tidak ada kunci panjang.
- **Frontend:** antrean tidak boleh polling terus-menerus (hanya dimuat saat halaman atau tombol dibuka, dan setelah keputusan). Periksa tidak ada duplikasi pemanggilan `loadExRequests`.
- **Keamanan:** semua keputusan dicek di server dengan slug; tidak ada nilai dari klien yang dipercaya untuk `domain`, `status`, atau `expires_at` Back Date; teks pengguna di-escape di antrean (`_exEsc`); rute POST tidak melewati CSRF.
- **Gaya dan aturan proyek:** tanpa em dash atau en dash, tanpa slug teknis di teks UI/panduan, User Guide EN/ID berpasangan, `guide-check` bersih.
- Keluaran QC: tabel temuan (lokasi, dampak, saran, perlu keputusan atau tidak). Perbaiki hanya yang jelas salah dan tidak mengubah perilaku, sisanya dilaporkan.

### 14.3 Keputusan terbuka (jangan diputuskan sendiri)

| Kode | Pertanyaan | Catatan |
|---|---|---|
| D1 | Apakah domain aturan buka/tutup periode harus mengikuti **tipe timesheet** (Project atau Support) dan bukan role pertama? | Perubahan ini menyentuh `PeriodService::canSubmitTimesheet`, `getDomainForRole`, `TimesheetController` (pesan penolakan), `TimesheetBackdateService`, `MandaysClaimService` dan panduan. Belum disetujui. Jangan dikerjakan dalam porting ini |
| D2 | Pilihan Reporting Period di form timesheet untuk Project dan Non Project disembunyikan dari UI? | Saat ini pilihan itu tampil tetapi ditolak dengan pesan. Belum disetujui |
| D3 | Perlukah izin granular memakai `can_create/can_edit/can_delete` di Menu Access untuk fitur ini? | Saat ini hanya `can_view` per slug (Bagian 3.3) |
| D4 | Antrean tanpa paginasi: perlu dibatasi? | Tunggu hasil ukur QC |

---

## 15. Acuan di repositori

Fitur dibangun bertahap di branch `aldy_eco`:

| Commit | Isi |
|---|---|
| `3a6954f6` | Back Date pertama (tabel, service, controller, tes dasar) |
| `f8e51bc2` | Pemindahan persetujuan Head Project ke Calendar > Timesheets, antrean bersama |
| `6e7d701d` | Revisi ketiga: izin lihat saja, Remind Head, domain Closed Period berdasarkan pilihan pengguna, Back Date selalu Project, notifikasi dan tautan |

Gunakan untuk membandingkan per file, misalnya `git diff 3a6954f6~1 6e7d701d -- <file>`. Commit-commit itu juga memuat perubahan lain, jadi **jangan** `cherry-pick` penuh. Dokumen hasil uji alur ada di folder ini (`Hasil_Uji_Alur_Late_Access.docx`), dan rencana awal di `Rencana_Request_Late_Access.docx`, `Rencana_Pindah_Persetujuan_Head.docx`, `Panduan_UAT_dan_Deploy.docx`.

Bukti verifikasi di acuan: 66 pemeriksaan alur penuh dan 91 test (`tests/Unit/TimesheetBackdateTest.php` plus `tests/Unit/Guide`) lulus pada 9 Desember 2026.

## 16. Daftar periksa serah terima

- [ ] Dua migrasi berjalan dan bisa di-rollback, data lama utuh.
- [ ] Slug `timesheet.late-access.view-project` hanya aktif untuk EC Administrator sampai admin mengaturnya.
- [ ] Matriks Bagian 4.5 terbukti per sel.
- [ ] Head Support tidak menerima notifikasi atau antrean Project dan Back Date (Bagian 4.3b).
- [ ] Klik notifikasi mendarat di antrean permintaan (Bagian 4.3c).
- [ ] Head Project memutuskan di Timesheets, RPMO di Period Management, pemantau lihat saja plus Remind Head.
- [ ] Role tidak membatasi pilihan Project atau Support (Bagian 2 dan 6).
- [ ] Lima titik `TimesheetController` digabung tanpa merusak alur Support dan Claim Mandays.
- [ ] Seluruh `tests/Unit` tanpa regresi baru, `guide-check` bersih.
- [ ] Laporan QA dan QC terlampir, keputusan D1 sampai D4 dijawab pemilik proyek atau dicatat sebagai terbuka.
- [ ] Tidak ada commit atau push yang dilakukan tanpa permintaan.
