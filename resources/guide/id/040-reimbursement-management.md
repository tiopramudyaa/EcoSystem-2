---
key: reimbursement-management
chapter: finance
order: 40
title: Reimbursement Management
summary: Periksa, setujui, dan bayar Reimbursement Employee, serta atur aturan dan langkah persetujuannya.
requires: [general.reimbursement, general.settings.reimbursement, general.approval-workflow.reimbursement, general.reimbursement.from-timesheet]
updated: 2026-12-21
---
Reimbursement Management adalah tempat HR, Finance, dan Approver menangani Request Reimbursement yang diajukan Employee. Halaman ini memiliki tiga tab: `Dashboard`, `Reimbursement Management`, dan `Settings`.

## Siapa yang menggunakan

Approver, HR, dan Finance. Anda hanya melihat tab dan tombol yang diizinkan akses Anda. Bila ada yang tidak tampil, hubungi administrator.

Membuat reimbursement dari timesheet memerlukan izin tersendiri, `Reimbursement - Create from timesheets`.

## Sebelum Anda mulai

- Sebelum membuat dari timesheet: isi `Daily rate` di `Timesheet to Reimbursement`, pastikan entrinya `Approved`, dan periksa bahwa tiap penerima punya rekening di data Employee.
- Employee mengajukan sendiri di `My Workspace` › `Reimbursement` (lihat [[my-reimbursement]]).
- Langkah persetujuan harus sudah ada di `Settings` › `Approval Workflow`. Lihat [[approval-workflows]].

## Langkah demi langkah

### Mencari dokumen

1. Buka `Reimbursement Management` › `Reimbursement Management`.
2. Baca kartu. Klik `Waiting for You` atau `Awaiting Payment` untuk menyaring daftar; klik lagi untuk menghapus saringan.
3. Pilih `Month`, atau gunakan ikon filter di header tabel. Klik `Reset Filter` untuk mengulang.
4. Daftar dibuat ringkas: `Document` (nomor dan tanggal pengajuan), `Description`, `Requester`, `Amount`, `Status`, `Log Date`, dan `Actions`. `Log Date` menampilkan kapan dokumen dibuat, serta tanggal, jam, dan orang pada persetujuan terakhirnya (`Not yet` bila belum ada yang menyetujui). Buka dokumen untuk melihat item, `IO`, penyetuju, dan jejak persetujuannya.

### Menyetujui atau menolak

1. Buka dokumen.
2. Periksa item, kuitansi, dan tautan pendukung di `Reimbursement Item Details`.
3. Bila giliran Anda, klik `Approve & Sign` (`Approve` bila langkah Anda `Approve, not printed`, atau `Mark as reviewed` bila `Review only`), atau klik `Reject`, tulis alasan (minimal 5 karakter), lalu klik `Confirm Rejection`.
4. `Approval Trail` menampilkan setiap langkah, siapa yang bertindak dan kapan, termasuk langkah review.

### Mengonfirmasi transfer (Accounting, Cashier)

1. Saat sebuah reimbursement disetujui sepenuhnya dan langkah Anda adalah `Mark transfer done`, dokumen muncul di `My Approvals` dan Anda mendapat notifikasi.
2. Buka dokumen dan kirim uangnya.
3. Di `Transfer`, tambahkan catatan atau referensi transfer bila perlu, lalu klik `Mark transfer as done`.
4. Bila ada orang lain dengan langkah `Mark transfer done` sesudah Anda, sekarang gilirannya. Saat yang terakhir mengonfirmasi, dokumen menjadi `Paid` dan pemohon diberi tahu.

### Mencatat pembayaran

1. Buka dokumen `Approved` yang berstatus `Awaiting payment`.
2. Di `Record payment`, isi `Paid on` dan `Transfer reference`. Tambahkan catatan bila perlu.
3. Klik `Mark as paid`. Dokumen menampilkan `Paid` beserta tanggalnya.

> [!WARNING]
> Bila Reimbursement sudah masuk periode payroll, ia dibayar bersama gaji. Catat pembayaran di sini hanya bila memang sudah dibayar terpisah.

### Membuat, mengimpor, dan mengekspor

- `New RB` membuat dokumen atas nama Employee. Anda dapat memilih `Request Date` apa pun, mundur maupun maju.
- `Import RB` memuat banyak dokumen dari berkas template.
- `Monthly Export` mengunduh daftar yang sudah disaring. Tanpa rentang tanggal, yang diekspor adalah bulan berjalan. Dokumen bisa dicetak dengan `Print Form`.

### Menghapus dokumen

Buka dokumen, klik `Delete`, lalu isi alasan. Dokumen yang dihapus tetap terlihat pada filter status `Deleted`. Menghapus memerlukan akses khusus.

### Mengatur reimbursement (Settings)

Setiap item dibebankan ke sebuah Object: `Office`, `Project`, atau tiket `Support`. Object menentukan penyetuju, dana yang diperiksa, dan `IO` asal uangnya. Reimbursement selalu memakai Object; tidak ada saklar untuk mematikannya.

Tab `Settings` terbagi menjadi enam bagian, yang tercantum di sidebar kecil di sebelah kiri. Klik ikon `?` di samping sebuah bagian untuk melihat penjelasan dan nilai yang disarankan. `Use recommended` hanya mengisi kolom; tidak ada yang tersimpan sebelum Anda menyimpan.

1. `Branch`: untuk tiap office isi `IO` dan role atau orang penanggung jawabnya. Aktifkan `Fund active` dan isi nominal bulanan hanya untuk office yang punya dana. Klik `Save offices`. `Setup checklist` di bawah tabel menunjukkan apa yang masih kurang.
2. `Project`: pilih siapa yang menyetujui (`Project Admin`, `Project Manager`), urutannya, dan `Who can charge to a project`. Atur `Project Admin replacement` dan `Project Manager replacement`: orang tertentu, atau siapa pun dengan role tertentu. Klik `Save`.
3. `Support`: pilih apakah `Ticket Lead` dan `Support Manager` menyetujui, `Who can charge to a ticket`, dan `Ticket Lead replacement`. Klik `Save`.
4. `Funds & Exceptions`: pilih `Warn` atau `Block` untuk tiap Object lalu klik `Save`. Di bawahnya, tambahkan alokasi untuk project, `Support contract`, atau satu tiket dengan `Add allocation`, dan tetapkan aturan akses berbeda untuk satu project atau tiket dengan `Save exception`. Untuk project atau kontrak, `Amount comes from` dapat diisi `Plan Cost (read only)`: pilih satu baris biaya dan nominalnya mengikuti Plan Cost tersebut.
5. `Approval Workflow`: di bagian atas pilih apa yang dilakukan pemeriksa dari tiap Object (`Approve & sign`, `Approve, not printed`, atau `Review only`). Di bawahnya, tambah atau atur langkah Anda dan isi `Signs as`, `Can do`, `Employee`, dan `Used for` pada tiap langkah. Contoh: GA Approver dan Direksi dengan `Approve & sign` dipakai untuk `Branch`, lalu Accounting dan Cashier dengan `Mark transfer done`. Klik `Save Workflow`.
6. `Rules`: atur batas, umur kuitansi, perlakuan periode tertutup, dan isian wajib, lalu klik `Save Settings`. Aturan flag hanya menyorot dokumen; block menolaknya. Nilai 0 berarti tanpa batas.

Tab `Rules` juga memiliki `Timesheet to Reimbursement`. Bagian ini menyimpan penerima uang dan cara menghitung hari yang dibayar: `Pay to`, `Coordinator`, `Daily rate` untuk Project, Non Project, dan Office, `Paid presence`, `Minimum hours for one day`, dan `Count non-working days`. Nilainya disimpan dengan `Save Settings`. Lihat `Membuat reimbursement dari timesheet` di bawah.

`Project`, `Support`, dan kebijakan dana di `Funds & Exceptions` disimpan bersama: `Save` di salah satu dari ketiganya menyimpan ketiganya. Setelah menyimpan, halaman terbuka di tab yang sedang Anda pakai. Setiap penyimpanan meminta konfirmasi lebih dulu; bila dibatalkan, tidak ada yang berubah.

### Membuat reimbursement dari timesheet

1. Di `Calendar` › `Timesheets`, pilih `Create RB`. Tombol hanya muncul untuk orang yang punya izin `Reimbursement - Create from timesheets` (bawaan hanya EC Administrator).
2. Langkah 1 dari 2: daftar menampilkan entri yang bisa dibayar, terbaru lebih dulu, dari semua tanggal. Persempit dengan `Search`, `Employee`, `Project`, `Type`, `Show`, dan `Period` (dua belas periode pelaporan terakhir, tanggal 21 sampai 20, atau `Custom range` dengan `From` dan `To`). Daftar langsung berubah begitu filter diubah. `Reset filters` mengosongkannya.
3. Centang entri yang akan dibayar. Kotak di kepala tabel mencentang semua entri yang cocok dengan filter, termasuk yang ada di halaman lain. Baris di bawah menampilkan jumlah entri, hari yang dibayar, dan perkiraan nominal. Entri yang sudah dicentang tetap tercentang saat filter diubah, dan baris itu menyebut berapa yang tidak terlihat.
4. Pilih `Review and create`.
5. Langkah 2 dari 2: periksa tiap baris: `Employee`, `Charged to`, `Paid to` beserta rekening yang disamarkan, `Receipt No.`, `Days`, `Rate`, dan `Total`. Arahkan kursor ke jumlah hari untuk melihat tanggalnya. Hapus centang baris yang belum ingin dibayar, atau pilih `Back to the entry list`; pilihan Anda tetap tersimpan.
6. Isi yang diminta di bawah tabel: `Office (branch) to charge`, `Supporting document link`, `Fund category`, orang untuk suatu langkah persetujuan, dan alasan bila nominalnya melewati sisa dana.
7. Centang `I have checked the days, amounts and receivers`, lalu `Create Reimbursement`. Nomor dokumen baru ditampilkan, dan dokumennya mengikuti langkah persetujuan biasa.

### Membatalkan (void) dokumen yang sudah disetujui

1. Buka dokumen yang sudah disetujui dan belum dibayar. Jika sudah dibayar, klik `Reverse payment` lebih dulu.
2. Di bagian `Void`, tulis alasan (minimal 10 karakter) lalu klik `Void document`.
3. Dokumen berstatus `Void`, dana yang dipakainya kembali, dan pemohon diberi tahu.

## Aturan yang perlu diketahui

- Tanggal pengajuan terkunci ke hari ini untuk dokumen yang diajukan Employee di `My Reimbursement`. `New RB` menerima tanggal apa pun, mundur maupun maju. Periode pelaporan yang sudah ditutup masih dapat menolak sebuah tanggal, tergantung `Closed reporting period` di tab `Rules`. Tanggal kuitansi (tanggal mulai sebuah item) tidak boleh setelah hari ini atau setelah tanggal pengajuan, sekalipun tanggal pengajuannya di masa depan.
- Setiap reimbursement baru memakai Object. Dokumen lama yang diajukan dengan `Branch` tetap memakai bentuk dan alur aslinya.
- Pemohon tidak dapat memilih atau mengetik `IO`. IO diambil dari Object tiap item: `IO` office di Settings, IO Number project, atau IO Number kontrak support tempat tiket itu berada. Object tanpa IO tidak menghalangi pengajuan.
- IO sebuah item terkunci saat dokumen diajukan. Mengubah IO office sesudahnya, atau mengedit dokumen, tidak mengubahnya.
- Penyetuju ditetapkan otomatis saat dokumen diajukan dan tidak berubah sesudahnya. Item project ke `Project Admin` dan `Project Manager`, item support ke `Ticket Lead` (dan `Support Manager` bila diaktifkan), dan item office ke penanggung jawab office itu. Langkah ini lebih dulu, disusul langkah di `Approval Workflow`.
- Siapa yang boleh membebankan: dengan `Team`, lead project, delivery manager, dan anggota, atau lead tiket dan anggota, boleh membebankan ke sana. Tim tiket juga mencakup tim Delivery Support kontraknya (delivery owner, support manager, co PM, support admin, dan manajer tambahan) serta orang yang ditugaskan pada aktivitasnya. Pemegang `Reimbursement - Charge any project or ticket` di Menu Access (bawaan hanya EC Administrator) boleh memilih project dan tiket mana pun; dokumennya tetap disetujui seperti yang lain. Dengan `Lead only`, hanya lead. Office tidak dibatasi. Aturan berlaku untuk pemilik dokumen, juga saat HR membuatkan dokumennya. Project atau tiket yang tidak boleh dipakai pemohon tidak ditawarkan di pencarian. Pengecualian menggantikan aturan bawaan untuk satu project atau tiket itu saja.
- Orang yang sama hanya diminta sekali walau muncul di beberapa item.
- Penyetuju yang ditetapkan dari Object tetap bisa membuka dokumen itu setelah memutuskan, walau tidak punya menu reimbursement.
- Daftar pengelolaan secara bawaan hanya menampilkan dokumen yang masih menunggu. Dokumen yang disetujui dan ditolak muncul lewat kartunya atau filter `Status`.
- Bila pemohon memegang peran pada Object, atau perannya kosong, langkah dialihkan ke penggantinya. Tanpa pengganti, langkah dilewati dan dicatat, kecuali langkah `Project Manager`: langkah ini tidak pernah dilewati, sehingga pengajuan ditolak sampai `Manager replacement` diatur.
- Pemohon tidak pernah bisa menyetujui langkah Object pada dokumennya sendiri, termasuk sebagai pemegang role pengganti.
- Hanya penugasan project yang berlaku hari ini yang dianggap Project Admin atau Project Manager. Penugasan `Project Manager` didahulukan dari `Lead`.
- Setelah diajukan, Object (office, project, atau tiket) sebuah dokumen tidak dapat diganti lewat edit. Nominal dan deskripsi masih dapat dikoreksi. Untuk mengganti Object, tolak atau hapus dokumen lalu ajukan yang baru.
- Pengajuan ditolak beserta alasannya bila project sudah ditutup, penyetuju yang dibutuhkan sudah tidak aktif, project atau tiket tidak punya penyetuju dan tidak ada pengganti, atau office belum punya penanggung jawab.
- Dana berkurang hanya saat dokumen disetujui sepenuhnya, bukan saat diajukan.
- Saat Anda membuka dokumen yang memakai Object, halaman menampilkan panel `Budget check`. Panel ini menunjukkan sisa dana bila dokumen disetujui. Merah berarti di bawah nol, dengan lencana `Over the fund`. Pada `Block`, persetujuan terakhir ditolak. Pemohon tidak melihat panel ini.
- Sisa dana = alokasi dikurangi dokumen yang sudah disetujui, diperiksa ulang tepat sebelum persetujuan terakhir.
- Object tanpa dana tidak diperiksa: office dengan `Fund active` mati, atau project atau tiket tanpa alokasi. Tetap melewati persetujuan.
- Dana office bersifat bulanan dan mengikuti tanggal dokumen. Alokasi project dan tiket tidak punya tanggal berakhir. Alokasi tanpa kategori mencakup semua kategori yang tidak punya alokasi sendiri.
- Dengan `Warn`, nominal di atas sisa dana tetap bisa diajukan bila pemohon menulis alasan (minimal 10 karakter). Penyetuju melihat alasannya dan dokumen ditandai `Over fund allocation`. Dengan `Block`, pengajuan ditolak dan pesannya menyebut sisa dana.
- Alokasi tidak bisa diturunkan di bawah yang sudah dipakai dokumen yang disetujui.
- Satu baris biaya rencana hanya dapat mendanai satu alokasi.
- Nominal bulanan office yang baru berlaku untuk bulan berjalan dan bulan sesudahnya. Setiap perubahan dicatat di log aplikasi.
- Kategori hanyalah label untuk sebuah alokasi, misalnya Transport. Pemohon melihat pilihan `Fund category` hanya untuk project atau tiket yang punya minimal satu alokasi berkategori. Kosongkan kategori untuk satu alokasi umum. `Setup checklist` di tab `Branch` menunjukkan apa yang masih kurang.
- Hanya pengguna yang boleh mencatat pembayaran yang dapat melakukan void, dan hanya untuk dokumen yang sudah disetujui dan belum dibayar. Void memerlukan alasan dan tidak dapat dibatalkan dari layar ini. Dokumen yang di-void tidak dapat dibayar.
- Alokasi yang mengikuti rencana project memakai nominal rilis dari baris biaya yang dipilih (atau budget-nya) dan diperbarui otomatis. Rencana tidak pernah diubah. Bila barisnya dihapus, nominal terakhir tetap dipakai. Satu tiket tidak punya Plan Cost, jadi nominalnya diketik.
- Tiket memakai alokasinya sendiri bila ada. Selain itu tiket memakai alokasi kontrak Delivery Support-nya, yang dipakai bersama semua tiket kontrak tersebut. Bila sebuah tiket tercatat di lebih dari satu kontrak berdana, kontrak terbaru yang dipakai. Sebagai kebiasaan, alokasikan per kontrak.
- Sebuah dokumen mendapat pemeriksa dari Object-nya lebih dulu, lalu setiap langkah aktif yang mencentang minimal satu jenis Object dokumen itu di `Used for`. Dokumen yang mencampur item `Branch` dan `Project` mendapat langkah keduanya. Jangan menambahkan penyetuju project, tiket, atau office sebagai langkah: mereka ditetapkan dari Object.
- Langkah `Approve & sign` memerlukan tanda tangan orangnya di master data Employee, dan masing-masing mendapat kotak tanda tangan di form, halaman detail, dokumen cetak, dan ekspor Excel. Langkah `Approve, not printed` menyetujui atau menolak seperti penyetuju lain, tetapi tidak memerlukan tanda tangan dan tidak mendapat kotak; pemohon tetap melihatnya di jejak persetujuan. Langkah `Review only` tidak memerlukan tanda tangan dan tidak mendapat kotak.
- `Signs as` adalah judul kotak tanda tangan. `Direksi` tampil sebagai `Approver`.
- Bila sebuah langkah `Approve & sign` berisi beberapa Employee, orang yang membuat reimbursement wajib memilih siapa yang menandatangani, dan hanya orang itu yang diminta. Pemohon tidak ditawarkan sebagai penanda tangan dokumennya sendiri kecuali persetujuan sendiri diaktifkan.
- Langkah `Mark transfer done` selalu berjalan paling akhir, setelah dokumen disetujui sepenuhnya. Langkah ini tidak menunda persetujuan maupun pengurangan dana. Pemohon tidak dapat mengonfirmasi transfernya sendiri.
- `Mark as paid` oleh Finance tetap berlaku dan menutup langkah transfer yang masih menunggu. `Reverse payment` membuka kembali langkah itu. Void menutupnya.
- Pemohon melihat langkah tanda tangan dan langkah transfer. Pemohon tidak melihat langkah `Review only` kecuali langkah itu menolak dokumen; selama langkah itu menunggu, yang terbaca adalah `Being reviewed`. HR dan penyetuju melihat semua langkah.
- Langkah yang ditambahkan kemudian dan diterapkan ke dokumen yang sedang berjalan hanya masuk ke dokumen yang Object-nya dicentang di `Used for`. Langkah itu ditempatkan setelah langkah yang sudah dimiliki dokumen dan sebelum langkah `Mark transfer done`-nya.
- Dokumen cetak menampilkan `No`, `Date`, dan `Currency` di atas, lalu item dalam kolom `Description` (dengan tanggal bukti di bawahnya), `IO`, `Receipt No.`, dan `Amount`. Kotak tanda tangan memenuhi lebar halaman dengan ukuran sama (paling banyak empat per baris), dan `Last approved` berisi tanggal persetujuan terakhir. Tautan pendukung dan status tidak ikut dicetak. Ekspor Excel memakai kolom yang sama.
- Di tab `Rules`, bagian `Printed Document`, Anda mengatur `Document title`, `Company name`, apakah `Company line shows` menampilkan nama itu atau nama cabang, `Paper size` (A4, A5, F4, Letter, atau Legal), dan `Correct capital letters automatically`. Bila koreksi aktif, judul dan nama perusahaan dicetak kapital serta judul klaim dan deskripsi item diawali huruf kapital; bila mati, semuanya dicetak persis seperti yang diketik.
- Tanda tangan pemohon diambil dari master data Employee saat dokumen diajukan. Bila saat itu belum diunggah, tanda tangan ditambahkan saat dokumen dicetak berikutnya setelah diunggah.
- Di `Timesheet to Reimbursement`, `Coordinator` wajib diisi bila `Pay to` adalah `One coordinator`, dan harus Employee yang aktif. `Daily rate` boleh kosong atau minimal 1; tarif kosong berarti tipe itu tidak dibayar. `Minimum hours for one day` antara 0 dan 16.

### Menghitung hari dari timesheet

- Hanya entri `Approved` bertipe Project, Non Project, dan Office yang `Daily rate`-nya diisi yang dihitung. Entri Support lewat Claim Mandays.
- Satu tanggal dibayar sekali per karyawan, berapa pun jumlah entrinya. Bila satu tanggal punya beberapa project, hari itu masuk ke project dengan jam terbanyak.
- `Paid presence`, `Minimum hours for one day` (jam di tanggal yang sama dijumlahkan), dan `Count non-working days` (akhir pekan dan hari libur) menentukan tanggal yang dihitung.
- `Receipt No.` adalah `P` diikuti jumlah hari, dan total adalah jumlah hari dikali tarif harian.
- Mencentang satu entri ikut mencentang semua entri yang bisa dibayar milik karyawan yang sama pada tanggal yang sama, karena satu tanggal dibayar sekali.
- Daftar memuat paling banyak 5.000 entri terbaru berstatus `Approved` atau `Submitted` yang belum masuk reimbursement, dan paling banyak 2.000 bisa dipilih sekali jalan. Peringatan di langkah 2 mencakup rekening belum ada, penerima yang tidak boleh membebankan ke project itu, tanggal yang lebih tua dari batas umur struk, serta batas jumlah item dan total per dokumen.
- Bila `Pay to` adalah `Each employee`, ada satu dokumen per karyawan per project atau tipe. Bila `One coordinator`, ada satu dokumen per project atau tipe dengan satu baris per karyawan, dan koordinator menjadi pemohonnya.
- Semua dokumen yang dipilih dibuat sekaligus. Bila satu ditolak, tidak ada yang dibuat.
- Satu entri hanya bisa masuk satu reimbursement, dan satu tanggal tidak dibayar lagi. Entri dilepas bila dokumen ditolak, di-void, atau dihapus sebelum dibayar. Dokumen yang sudah dibayar lalu dihapus tetap menguncinya.
- Bila dana sebuah project dibagi per kategori, pilih `Fund category` project itu sebelum membuat. Kalau hanya ada satu kategori, sudah terisi sendiri. Pilihan ini hanya dibutuhkan untuk baris yang Anda centang.
- Paling banyak 50 dokumen dibuat sekali jalan. Dokumen yang tercantum di slip gaji tetap menahan entrinya walaupun sudah di-void; periode payroll yang masih terbuka melepasnya setelah dihitung ulang. Dokumen yang di-void tidak dimasukkan ke slip gaji.
- Dokumen yang dibuat dari timesheet tidak bisa diubah, termasuk nominalnya. Tolak atau hapus, lalu buat lagi.
- Dokumen `One coordinator` yang memuat karyawan lain tidak pernah dimasukkan ke slip gaji. Bayar lewat transfer dengan `Record payment`.

## Apa yang terjadi selanjutnya

Dokumen yang disetujui menunggu pembayaran. Bila [[payroll]] menyertakan Reimbursement yang disetujui, nilainya dibayar bersama gaji.

## Pertanyaan umum

**Mengapa saya tidak bisa menyetujui dokumen?** Hanya orang yang langkahnya sedang berjalan yang dapat bertindak. Halaman menampilkan langkah saat ini.

**Apakah perubahan aturan memengaruhi dokumen yang ada?** Perubahan aturan berlaku untuk pengajuan baru. Dokumen yang sedang berjalan tetap memakai langkahnya.

**Mengapa sebuah entri timesheet tidak muncul di `Create RB`?** Entri yang sudah ada di reimbursement, serta entri `Draft` atau `Rejected`, tidak ditampilkan. Untuk entri lain, atur `Show` ke `Cannot be paid`: tiap entri menyebut alasannya, misalnya `Not approved yet` atau `Support: use Claim Mandays`.

**Nominal reimbursement dari timesheet salah. Bisakah diubah?** Tidak. Tolak atau hapus dokumennya, perbaiki data timesheet atau tarifnya, lalu buat lagi.

## Topik terkait

- [[my-reimbursement]]
- [[approval-workflows]]
- [[payroll]]
- [[my-approvals]]

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/ReimbursementController.php, app/Http/Controllers/HR_General/ReimbursementSettingController.php, resources/views/hr-general/reimbursement/*.blade.php, app/Models/Reimbursement/ReimbursementRequest.php, app/Http/Controllers/HR_General/TimesheetReimbursementController.php, app/Services/Reimbursement/TimesheetReimbursementService.php, app/Services/Payroll/PayrollEngine.php -->
