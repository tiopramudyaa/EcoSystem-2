---
key: leave-permit-management
chapter: human-capital
order: 80
title: Pengelolaan Leave & Permit
summary: Tinjau pengajuan cuti dan izin, kelola jenis cuti dan kuota, serta baca laporan.
requires: [hr_general.leave_permit]
updated: 2026-12-14
---
`Leave & Permit` adalah halaman HR untuk meninjau pengajuan, mengelola jenis cuti dan kuota, serta membaca laporan. Employee mengajukan lewat My Leave & Permit.

## Siapa yang menggunakan

Staf HR dan administrator yang menangani cuti dan izin.

## Sebelum Anda mulai

Buka `Human Capital` › `Leave & Permit`. Halaman ini dapat memiliki lima tab, tergantung akses Anda: `Approval Inbox`, `Master Data Leave Type`, `All Employee Quotas`, `Reports & Analytics`, dan `Settings`. Penghitung di halaman menunjukkan berapa permintaan yang masih Pending.

## Langkah demi langkah

### Cara kerja persetujuan

Pengajuan melewati langkah yang diatur di tab `Settings`. Bawaannya dua langkah: `HR Review`, tempat HR memeriksa sisa cuti dan kelengkapan pengajuan, dan `Supervisor Approval`, tempat atasan langsung Employee memutuskan berdasarkan kebutuhan operasional. Hanya orang yang disebut pada langkah yang sedang menunggu yang dapat memutuskan. Atasan yang tidak memegang menu Leave & Permit memutuskan dari `My Approvals`.

Saat langkah terakhir menyetujui, Employee, atasan, dan pengganti diberi tahu dan catatan cuti diperbarui. Employee wajib menyerahkan pekerjaan kepada pengganti sebelum cuti dimulai.

### Meninjau pengajuan

1. Buka `Approval Inbox`. Gunakan ikon corong pada `Employee`, `Type`, dan `Status` untuk menyaring daftar.
2. Periksa `Period`, `Total Days`, dan `Quota Limit Check`, yang menunjukkan apakah permintaan masih dalam sisa kuota.
3. Pilih pengajuan untuk membuka `Application Review Details`. Baca alasannya dan buka dokumen pendukung bila ada.
4. Periksa `Backup` dan catatan serah terima. `No backup needed` berarti Employee sudah memastikan dengan atasannya bahwa tidak diperlukan pengganti. Pengajuan dengan pemberitahuan singkat atau pengecualian mendesak menampilkan kotak berwarna berisi justifikasi Employee: baca sebelum Anda menyetujui.
5. Ketik tanggapan Anda di `HR Notes / Feedback`. Kolom ini wajib diisi saat Anda menolak atau meminta perubahan.
6. Pilih `Approve`, `Reject`, atau `Ask for Edit`. Tombolnya hanya tampil saat tiba giliran Anda. Dengan `Ask for Edit`, Employee diminta merevisi permintaannya, dan persetujuan dimulai lagi dari langkah pertama setelah ia menyimpan.

Filter status menawarkan `All Statuses`, `Pending Only`, `Approved`, `Revision Requested`, `Rejected`, dan `Cancelled / Dibatalkan`. `Application Activity Log` menampilkan setiap langkahnya.

> [!NOTE]
> Bila Anda juga memiliki akses ubah, `Edit Details (HR Override)` memungkinkan Anda memperbaiki detail pengajuan.

### Mencatat cuti atas nama Employee

1. Pilih `Log Leave / Permit` di bagian atas halaman.
2. Pilih Employee dan jenis cutinya.
3. Masukkan tanggal. Jumlah hari ditampilkan sebagai pratinjau dan diperiksa terhadap kuota.
4. Sebutkan pengganti bila ingin dicatat. Aturan pemberitahuan dan pengganti tidak menahan Anda di sini, tetapi tingkat pemberitahuannya tetap dicatat.
5. Kirim formulir. Pengajuan tetap melewati langkah persetujuan.

### Mengelola jenis cuti

1. Buka `Master Data Leave Type`.
2. Pilih `Add New Leave Type`, atau ubah yang sudah ada.
3. Isi `Code`, `Category`, `Leave Type Name`, dan `Default Quota (Days)`. Atur `Min Service Period`, `Paid Status`, `Gender Target`, apakah lampiran berkas wajib, dan deskripsi.
4. Centang `Requires a backup` untuk jenis yang mengharuskan Employee menyebut rekan dan menulis catatan serah terima, dan `Requires advance notice` untuk jenis yang harus mengikuti hari pemberitahuan di `Settings`. CTH, CMN, CTU, CSK, CAS, CIM, CKM, CKA, dan CMA sudah tercentang keduanya secara bawaan.
5. Simpan. Setiap jenis dapat diubah antara `Active` dan `Nonactive`.

### Mengatur aturan pemberitahuan dan alur

1. Buka tab `Settings`. Tab ini tampil hanya bila Anda memiliki kotak Edit pada tab `Master Data Leave Type`.
2. Di `Approval Workflow`, tambah, urutkan ulang, atau ubah langkahnya. Pilih `Employee's supervisor` untuk langkah atasan, dengan sebuah posisi sebagai cadangan bila Employee tidak punya atasan. Simpan.
3. Di `Advance Notice Rules`, atur `Standard notice (days)` (bawaan 30), `Minimum notice (days)` (bawaan 14), dan panjang justifikasi. Centang `Allow urgent exceptions` agar Employee tetap dapat mengirim di bawah batas minimum dengan justifikasi; hilangkan centang untuk menolaknya. Simpan. Tanggal kalender sebelum batas minimum dinonaktifkan bagi Employee pada formulir pengajuan; bila pengecualian aktif, formulir menawarkan kotak `This is an urgent case` yang membukanya.

### Memeriksa kuota dan laporan

- `All Employee Quotas` mendaftar kuota setiap Employee. Filter berdasarkan nama atau ECI, lalu buka baris untuk melihat detail.
- `Reports & Analytics` menampilkan total seperti hari cuti disetujui yang sudah diambil serta permintaan yang ditolak atau direvisi, dengan tabel per Employee dan per jenis cuti.

Anda dapat memakai `Export` di halaman untuk mengunduh pengajuan.

## Aturan yang perlu diketahui

- Pengajuan diputuskan langkah demi langkah oleh orang yang disebut pada alur. Tidak ada yang dapat memutuskan pengajuannya sendiri.
- Langkah disalin ke pengajuan saat dikirim. Mengubah alur hanya memengaruhi pengajuan baru. Pengajuan yang dikirim sebelum alur ini ada tetap memakai aturan lama: pemegang kotak Edit Approval Inbox yang memutuskannya.
- Orang pada langkah pertama harus ada: langkah atasan tanpa atasan dan tanpa posisi cadangan menahan Employee mengirim pengajuan.
- Pemberitahuan dihitung dalam hari kalender dari hari ini sampai hari pertama cuti: 30 hari atau lebih tepat waktu, 14 sampai 29 hari pemberitahuan singkat, kurang dari 14 hari pengecualian mendesak. Pemberitahuan singkat dan pengecualian mendesak memerlukan justifikasi.
- Pengganti harus rekan aktif yang tidak sedang cuti (pending atau disetujui) pada tanggal yang sama.
- Menyimpan perubahan oleh Employee memulai persetujuan lagi dari langkah pertama.
- Pengajuan impor berstatus `Cancelled / Dibatalkan` dapat dilihat di riwayat. Pengajuan ini tidak bisa diubah atau diproses dan tidak memakai kuota.
- Hanya pengajuan berstatus `pending` yang dapat disetujui, ditolak, atau dikembalikan untuk revisi. Pengajuan yang sudah disetujui, ditolak, atau dalam revisi tidak dapat diputuskan lagi, dan layar menjelaskan status saat ini.

## Apa yang terjadi selanjutnya

Employee melihat keputusannya di My Leave & Permit. Cuti yang disetujui tampil sebagai `Leave / Permit` pada rekap Attendance, lihat [[attendance-management]].

## Pertanyaan umum

**Mengapa saya tidak bisa menyetujui?** Harus tiba giliran Anda: Anda disebut pada langkah yang sedang menunggu. Untuk pengajuan yang dikirim sebelum alur ada, Anda memerlukan akses ubah pada tab Approval Inbox. Tanpa itu, Anda hanya dapat membaca.

**Apa arti peringatan kuota?** Jumlah hari yang diminta melebihi sisa saldo jenis cuti tersebut.

## Topik terkait

- [[attendance-management]]
- [[overtime-management]]

<!-- sources: routes/hr-general.php, resources/views/hr-general/leave-permit/index.blade.php, resources/views/hr-general/leave-permit/components/modal-review.blade.php, resources/views/hr-general/leave-permit/components/modal-type-form.blade.php -->
