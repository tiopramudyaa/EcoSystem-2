---
key: my-reimbursement
chapter: my-workspace
order: 50
title: My Reimbursement
summary: Klaim biaya yang sudah Anda bayar, lampirkan tautan bukti, dan pantau klaim sampai disetujui.
requires: [general.my-reimbursement]
updated: 2026-12-17
---
Gunakan `My Reimbursement` untuk mengklaim biaya yang sudah Anda bayar dengan uang pribadi. Klaim diverifikasi oleh Approver sebelum dibayarkan.

## Siapa yang menggunakan

Setiap Employee yang memiliki menu `My Reimbursement`.

## Sebelum Anda mulai

- Kumpulkan struk atau bukti Anda dalam satu folder bersama atau berkas, lalu salin tautannya. Tautan harus dapat dibuka oleh orang yang memverifikasi klaim; sistem tidak dapat memeriksanya untuk Anda.
- Ketahui cabang untuk setiap biaya, tanggal bukti, dan nominalnya.

## Langkah demi langkah

### Mengajukan Reimbursement

1. Buka `My Reimbursement` dari sidebar lalu pilih `Submit Reimbursement`.
2. Jika ada pesan merah bahwa belum ada langkah persetujuan, berhenti. HR harus mengaturnya terlebih dahulu.
3. `Request Date` sudah terisi hari ini dan tidak dapat diubah. Nomor dokumen dibuat saat Anda mengirim.
4. Pilih `Currency` (IDR adalah bawaan).
5. Isi `Reimbursement Title`: satu baris yang merangkum seluruh klaim, misalnya biaya operasional bulan ini.
6. Tempel tautan `Supporting Document`. Jika kolom ditandai wajib, Anda tidak dapat mengirim tanpanya, dan halaman dapat menampilkan situs tautan yang diterima.
7. Isi tabel item. Untuk setiap item isi `Description`, tanggal bukti, `Object`, `Receipt No.`, dan `Amount`. Bila bukti mencakup lebih dari satu hari, klik `+ End date` lalu pilih hari terakhirnya. Setelah Anda memilih office, project, atau tiket, kolom `IO` terisi sendiri.
8. Pilih `Add More Reimbursement` untuk menambah item, atau ikon hapus untuk menghapusnya.
9. Periksa `Signatures`. Bagian ini menunjukkan siapa yang akan menandatangani, berdasarkan Object pada item Anda. Bila sebuah kotak berisi dropdown, pilih orang yang menandatanganinya.
10. `Submit Request` baru aktif setelah semua isian wajib terisi, termasuk tanggal bukti setiap item.
11. Pilih `Submit Request`.

> [!NOTE]
> Melebihi total maksimum akan ditolak atau ditandai untuk pemeriksa, tergantung aturan yang ditetapkan perusahaan Anda.

### Memantau klaim

1. Pada tabel `Reimbursement Requests`, baca `Document No.`, `Date`, `Summary`, `Item`, `Amount`, dan `Status`.
2. Klik nomor dokumen atau ikon detail untuk membuka dokumen beserta itemnya.
3. Di halaman itu, baca jejak persetujuan: siapa yang menandatangani, siapa yang sudah menyetujui dan kapan, serta apakah transfer sudah dilakukan. Gunakan ikon cetak untuk mencetak dokumen.

## Aturan yang perlu diketahui

- Setiap item punya kolom `Object`. Pilih dulu keperluannya: `Office (branch)`, `Project`, atau `Support (ticket)`. Lalu pilih office, project, atau tiketnya. Satu dokumen boleh mencampur ketiganya.
- `Office (branch)` terbuka untuk semua orang. Secara bawaan `Project` dan `Support (ticket)` hanya menawarkan project dan tiket yang Anda kerjakan: sebagai lead, anggota, atau untuk tiket sebagai tim Delivery Support dan petugas aktivitasnya. Administrator dengan izin yang sesuai melihat semuanya.
- Tanggal pengajuan selalu hari saat Anda mengirim. Bila sebuah klaim memerlukan tanggal lain, minta HR membuatkannya dengan `New RB`.
- Bukti satu hari hanya menampilkan satu tanggal. Memilih hari yang sama untuk awal dan akhir, atau mengklik `x` di samping tanggal akhir, mengembalikannya ke satu tanggal. Tanggal bukti (tanggal mulai) tidak boleh setelah hari ini; hari sesudahnya tidak bisa dipilih di kalender. Tanggal akhir tidak boleh sebelum tanggal mulai.
- `IO` menunjukkan asal uang untuk item itu. Nilainya mengikuti Object dan tidak dapat Anda ubah. Bila tertulis `No IO set`, Anda tetap dapat mengajukan.
- `Reviewed by (assigned automatically)` menunjukkan langkah yang akan dilalui dokumen, berdasarkan Object pada item Anda. Apa yang dilakukan tiap langkah tidak ditampilkan, dan langkah pemeriksaan internal tidak dicantumkan. Anda hanya memilih orang bila sebuah kotak tanda tangan menawarkan lebih dari satu, dan Anda belum dapat mengirim sebelum memilihnya.
- Selama langkah review internal menunggu, klaim Anda terbaca `Being reviewed`. Langkah review internal tidak tercantum di jejak persetujuan Anda, kecuali bila langkah itu menolak klaim.
- `Paid` muncul setelah Finance mengonfirmasi transfer. Sebelum itu klaim yang disetujui menampilkan `Awaiting payment`.
- `Fund category` hanya muncul bila project atau tiket yang Anda pilih punya kategori. Wajib dipilih bila dananya hanya dibagi per kategori, dan opsional bila ada juga dana umum.
- Project harus masih berjalan. Untuk `Support`, klik kotak tiket untuk melihat tiket terbaru, atau ketik nomor tiket atau kata dari deskripsinya, lalu pilih tiket dari daftar. Daftar berasal dari menu Ticket. Teks yang diketik tanpa memilih tiket tidak diterima.
- Bila nominal di atas dana yang ditetapkan untuk sebuah Object, kotak `Reason for exceeding the fund` muncul. Tulis minimal 10 karakter agar dapat diajukan, kalau tidak dokumen ditolak. Pada kebijakan `Block`, dokumen tidak dapat diajukan sampai nominal dikurangi.
- Bila pengajuan ditolak karena project, tiket, atau office belum punya penyetuju, pesannya menyebut namanya. Minta Finance mengaturnya.
- Dana tidak ditampilkan kepada Anda. Dana hanya berpengaruh bila nominal melebihinya.
- Dokumen yang di-void tampil `Void` beserta alasannya, dan tidak dapat dibayar.
## Apa yang terjadi selanjutnya

Klaim berpindah dari `Submitted` ke `In review`, dan teks status menyebutkan langkah yang sedang ditunggu. Penolakan mengakhiri klaim dan alasannya ada di jejak persetujuan. Lihat [[statuses-and-approvals]].

> [!IMPORTANT]
> Anda tidak dapat membatalkan atau mengedit klaim yang sudah dikirim. Hanya HR yang dapat mengubahnya. Jika Anda salah, hubungi HR sebelum klaim disetujui.

## Pertanyaan umum

**Saya tidak dapat mengirim.** Pastikan setiap item memiliki Object, nominal, dan deskripsi, serta nomor bukti atau tautan yang diwajibkan sudah terisi.

**Tautan saya ditolak.** Perusahaan hanya mengizinkan tautan dari situs tertentu. Situs yang diterima tercantum di bawah kolom.

## Topik terkait

- [[statuses-and-approvals]]
- [[my-cash-advance]]
- [[my-approvals]]

<!-- sources: routes/hr-general.php, app/Http/Controllers/HR_General/MyReimbursementController.php, resources/views/hr-general/reimbursement/my-reimbursement.blade.php, resources/views/hr-general/reimbursement/submit.blade.php, resources/views/hr-general/reimbursement/show.blade.php, resources/views/hr-general/reimbursement/components/item-rows.blade.php, app/Models/Reimbursement/ReimbursementRequest.php -->
