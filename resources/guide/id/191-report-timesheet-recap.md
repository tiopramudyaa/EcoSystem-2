---
key: report-timesheet-recap
chapter: reporting
order: 124
title: Timesheet Recap
summary: Lihat timesheet project yang sudah Approved per periode beserta Type, rate dan total, dan atur matriks Master Rate di belakangnya.
requires: [reporting.timesheet-recap, reporting.timesheet-recap.rates, reporting.timesheet-recap.edit, reporting.timesheet-recap.export, reporting.timesheet-recap.settings]
updated: 2026-12-24
---
`Timesheet Recap` menampilkan, per periode, timesheet project yang sudah Approved, dengan `Type`, rate dan total untuk tiap orang dan project. Tab `Master Rate` menyimpan matriks rate di belakangnya. Anda dapat melihat preview, mencetak, dan mengekspor rekap, serta mengatur mata uang dan penanda tangan di `Settings`.

## Siapa yang menggunakan

Administrator, dan role mana pun yang diberi menu `Reporting` › `Timesheet Recap` di Menu Access. Tab `Master Rate` hanya terlihat oleh role yang juga diberi `Timesheet Recap - Master Rate`.

## Sebelum Anda mulai

- Grade diambil dari master grade karyawan, jadi grade yang tidak aktif di sana tidak muncul sebagai kolom. Grade tiap orang berasal dari profil HR-nya.
- Hanya entri timesheet project berstatus `approved` yang dihitung.
- Rate berupa angka biasa, disimpan persis seperti yang diketik di matriks (angka yang sama dengan Excel tim). `Settings` menentukan cara tampilnya: bawaannya angka dalam ribuan Rupiah, jadi 15 tampil Rp 15.000.

## Langkah demi langkah

Untuk membaca rekap:

1. Buka `Reporting` › `Project` › `Timesheet Recap`. Tab `Recap` terbuka lebih dulu.
2. Pilih `Period`. Persempit daftar dengan `Project`, `Grade`, `Type` atau `Search name`. Daftar menyegarkan diri saat Anda mengubah filter atau mengetik di kotak pencarian, dan `Clear filters` mengembalikan filter. Kartu di atas tabel menunjukkan jumlah baris, berapa yang belum punya `Type` atau rate, dan grand total.
3. Baca tiap baris: `Days` adalah jumlah tanggal berbeda yang punya entri Approved, dan satu orang bisa punya dua baris di satu project (Onsite dan Remote).
4. Jika Anda punya izin `Timesheet Recap - Edit Type`, pilih `Type` tiap baris. `Rate` dan `Total` berubah setelah Anda memilih.
5. Dengan izin `Timesheet Recap - Preview, Print and Export`, pilih `Export` lalu `Excel (.xlsx)`, `PDF (A4)`, `Preview` atau `Print`. Masing-masing membuka pemilih kolom yang sama dengan export lain, tempat Anda memilih kolom dan menyimpan template. Hasilnya memakai period dan filter yang sedang aktif.
6. Dengan izin `Timesheet Recap - Settings`, pilih `Settings` di kanan atas untuk mengubah satuan rate (`Thousands of Rupiah`, `Full Rupiah`, `Millions of Rupiah` atau `Custom`) serta siapa yang menandatangani `Approved by` beserta jabatannya.

Untuk mengatur rate:

1. Buka `Reporting` › `Timesheet Recap` lalu pilih tab `Master Rate`.
2. Di sisi kiri, pilih sebuah versi. Tiap versi ditandai `In effect`, `Scheduled` atau `Previous`. Versi lama hanya bisa dibaca. Baris di atas tabel menyebut satuan angka dan memberi contoh.
3. Pada versi terbaru, ketik rate untuk setiap `Incentive Type` dan grade. Biarkan sel kosong bila rate belum ada. Ketik `0` bila grade itu tidak berhak. Sel yang Anda ubah berwarna kuning, dan bilah di bawah menghitung sel yang berubah.
4. Pilih tanggal di `Effective from`. Anda dapat menambahkan `Note` untuk menjelaskan perubahan.
5. Pilih `Save as new version`. Tombol ini nonaktif sampai ada sedikitnya satu sel yang berubah.

## Aturan yang perlu diketahui

- Rekap hanya memuat timesheet project yang sudah Approved. Entri draft, submitted dan rejected tidak pernah muncul.
- Satu periode berjalan dari tanggal 21 bulan sebelumnya sampai tanggal 20.
- `Days` menghitung tanggal berbeda, bukan jumlah entri. Beberapa entri pada satu tanggal dihitung satu.
- `Type` dipilih manual. Jika baris belum punya `Type` sendiri di periode ini, yang tampil adalah `Type` periode terakhir sebelumnya untuk orang, project dan presence yang sama, ditandai `from` dengan periodenya, selama grade orang itu masih sama dengan saat `Type` dipilih. Anda dapat mengubahnya, dan periode sebelumnya tetap seperti semula. Jika orang itu mengerjakan project lain, atau gradenya berubah, `Type` mulai kosong.
- Orang atau project baru dimulai dengan `Type` kosong.
- `Total` adalah `Days` dikali `Rate`. Baris tanpa `Type`, tanpa grade atau tanpa rate tidak punya `Rate` dan `Total` (ditandai, tidak dihitung 0) dan tidak ikut grand total.
- `Rate` diambil dari versi matriks yang berlaku pada hari terakhir periode.
- Hanya pemegang izin `Timesheet Recap - Edit Type` yang dapat memilih `Type`.
- Rate dan Total tampil sebagai angka matriks dikali satuan yang dipilih di `Settings`. Contoh: 15 dalam ribuan Rupiah tampil Rp 15.000. Bawaannya ribuan Rupiah (Rp, pengali 1000, tanpa desimal). `Custom` memungkinkan Anda mengatur simbol, pengali dan desimal sendiri.
- Mengubah satuan tidak mengubah angka yang tersimpan, hanya cara membacanya. Bila rate sudah dipakai, `Settings` memperingatkan bahwa semua nilai dan total berubah dengan faktor yang sama. Ubah satuan sebelum rate dipakai, atau isi ulang matriks sebagai versi baru.
- File Excel menyimpan `Days`, `Rate` dan `Total` sebagai angka sungguhan (bisa dijumlah) dengan format uang, serta baris `Grand total`. PDF, Preview dan Print memakai header merah seperti export lain, di kertas A4 landscape.
- Laporan punya satu blok tanda tangan, `Approved by`, berisi orang dan jabatan dari `Settings` dan gambar tanda tangan dari master data karyawan. Tidak ada `Prepared by`.
- Preview, Print dan PDF memakai halaman yang sama. `Print` membukanya dan langsung memulai dialog cetak. Teks tidak pernah dipotong, dan baris grand total hanya muncul bila kolom `Total` ikut dipilih.
- Hanya pemegang izin `Timesheet Recap - Preview, Print and Export` yang dapat membuka Preview, Print dan Export, dan hanya pemegang izin `Timesheet Recap - Settings` yang dapat mengubah pengaturan.
- Menyimpan tidak pernah mengubah versi lama. Selalu dibuat versi baru, dan versi lama tetap ada di daftar.
- Setiap versi butuh tanggal `Effective from` sendiri. Tanggal yang sudah dipakai versi lain ditolak.
- Rate pada suatu tanggal diambil dari versi terbaru yang `Effective from`-nya sama dengan atau sebelum tanggal itu.
- Menyimpan tanpa perubahan dari versi terbaru ditolak.
- Rate harus berupa angka dari 0 sampai 99.999.999,99. Koma diterima sebagai tanda desimal.
- Sel kosong berarti rate belum ada. Itu tidak sama dengan `0`.
- Tipe lembur tetap ada di matriks tetapi belum bisa dipilih di rekap, karena aplikasi belum punya konsep lembur.
- Setiap versi yang disimpan tercatat di Audit Log.
- Hanya pemegang izin `Timesheet Recap - Master Rate` yang dapat melihat atau mengubah matriks.

## Apa yang terjadi selanjutnya

Rate baru berlaku untuk rekap pada tanggal sejak `Effective from`. Tanggal sebelumnya tetap memakai versi sebelumnya.

## Pertanyaan umum

**Saya tidak melihat tab `Master Rate`.** Minta administrator memberi role Anda `Timesheet Recap - Master Rate` di Menu Access.

**Grade yang saya butuhkan tidak ada.** Tambahkan atau aktifkan di master grade. Setelah itu grade tampil sebagai kolom.

**Saya salah menyimpan angka.** Buka versi terbaru lalu simpan versi koreksi dengan `Effective from` yang lebih baru. Versi lama tidak bisa diubah.

<!-- sources: routes/web.php, app/Http/Controllers/TimesheetRecapController.php, app/Services/TimesheetRateService.php, resources/views/reporting/timesheet-recap.blade.php -->
