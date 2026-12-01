---
key: external-letters
chapter: rpmo
order: 40
title: Surat Consultant
summary: Terbitkan Assignment Letter untuk karyawan atau konsultan, serta surat keterangan dan referensi untuk konsultan.
requires: [general.external.assignment-letters, general.external.employment-certificates, general.external.reference-letters]
updated: 2026-12-01
---
Grup `RPMO` memuat `Assignment Letter`, `Employment Certificate`, dan `Reference Letter`. Gunakan Assignment Letter untuk karyawan internal atau konsultan eksternal. Setiap surat diarsipkan sebagaimana diterbitkan.

## Siapa yang menggunakan

Staf HR dan RPMO menerbitkan surat tugas. RPMO menerbitkan surat referensi untuk konsultan eksternal. Setiap halaman memiliki akses sendiri, jadi Anda mungkin hanya melihat sebagian. Tombol `Create Document` hanya tampil bila Anda punya izin Create.

## Sebelum Anda mulai

- Buka `RPMO` lalu pilih `Assignment Letter`, `Employment Certificate`, atau `Reference Letter`.
- Consultant harus sudah ada, lihat [[external-consultants]]. Jika surat merujuk pada penugasan, buat Contract terlebih dahulu, lihat [[external-contracts]].
- Penandatangan harus terdaftar sebagai penandatangan. Hanya penandatangan yang ditetapkan yang ditawarkan; bila ada yang belum tersedia, halaman menampilkan peringatan. Minta administrator mendaftarkan orang tersebut.

## Langkah demi langkah

### Membaca daftar

1. Buka salah satu dari tiga halaman. Kartu menghitung `Available documents` dan surat tiap jenis.
2. Cari berdasarkan Consultant, ID Consultant, nomor surat, atau Contract.
3. Baca tabel: `Document`, `Recipient`, `External contract`, `Issued`, dan `Status`.
4. Gunakan tombol PDF untuk membuka atau mengunduh surat.

Daftar mencatat bahwa setiap surat yang dibuat otomatis diarsipkan dan didaftarkan sebagai surat keluar. Anda juga dapat menemukannya di register, lihat [[letter-templates]].

### Membuat surat

1. Pilih `Create Document`.
2. Di `Document info`, pilih `Document type` (sudah terpilih sesuai halaman yang Anda buka), `Document date`, dan `Language`.
3. Biarkan `Reference no.` kosong untuk penomoran otomatis dari urutan surat keluar, atau ketik sendiri.
4. Isi kepada siapa surat ditujukan (`Addressed to`) dan tujuannya. Kolom tujuan berbeda tiap jenis: `Assignment / purpose`, `Purpose`, atau `Reference summary`.
5. Di `Recipient`, pilih karyawan atau konsultan berdasarkan nama atau ECI. Untuk konsultan eksternal, pilih `Related EXT contract` jika surat perlu merujuk pada kontrak penugasan.
6. Di `Assignment & authorization`, isi `Assignment location`, `Assignment start`, dan `Assignment end`.
7. Pilih `Signer`. Jabatan penandatangan terisi, dan Anda dapat mengubah apa yang tercetak di bawah tanda tangan.
8. Tambahkan `Archive note` (opsional).
9. Pilih `Generate & Archive PDF`.

PDF dibuat dan ditambahkan ke daftar dengan nomor surat dan status.

> [!IMPORTANT]
> Periksa detailnya sebelum membuat surat. Surat yang sudah diterbitkan diarsipkan sebagaimana diterbitkan.

## Apa yang terjadi selanjutnya

Surat muncul di daftar jenisnya dan di `Letter Register` sebagai surat keluar. Buka PDF untuk mencetak atau mengirimkannya.

## Aturan yang perlu diketahui

- Assignment Letter menerima karyawan internal aktif dan konsultan eksternal. Isi tugas, lokasi, serta tanggal mulai dan berakhir yang valid.
- Employment Certificate dan Reference Letter di grup ini memakai data konsultan eksternal. Kontrak yang dipilih harus milik konsultan tersebut.
- Akses arsip dan PDF mengikuti izin jenis surat.

## Pertanyaan umum

**Di mana HR menerbitkan surat referensi internal?** Buka **Human Capital › Reference Letter**.

**Mengapa daftar penandatangan pendek?** Hanya penandatangan yang ditetapkan yang dapat menandatangani surat Consultant.

## Topik terkait

- [[external-consultants]]
- [[external-contracts]]
- [[letter-templates]]

<!-- sources: routes/hr-external.php, app/Support/External/ExternalRules.php, config/hc_external.php, resources/views/rpmo/external/documents/index.blade.php, resources/views/rpmo/external/documents/components/list-table.blade.php, resources/views/rpmo/external/components/signer-warning.blade.php -->
