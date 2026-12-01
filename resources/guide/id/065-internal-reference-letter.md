---
key: internal-reference-letter
chapter: human-capital
order: 65
title: Reference Letter
summary: Terbitkan dan arsipkan surat referensi kerja untuk karyawan internal.
requires: [general.letters.reference]
updated: 2026-12-01
---
Gunakan **Human Capital › Reference Letter** untuk menerbitkan surat referensi kerja bagi karyawan internal.

## Siapa yang menggunakan

Staf HR yang mendapat akses **Reference Letter**. Izin **Create** diperlukan untuk menerbitkan surat.

## Sebelum Anda mulai

Periksa data induk karyawan dan pastikan siapa penandatangannya. Siapkan catatan tentang pekerjaan karyawan dan tanggal kerja terakhir jika relevan.

## Langkah demi langkah

1. Buka **Human Capital › Reference Letter**, lalu pilih **Create Document**.
2. Isi tanggal dan bahasa surat. Biarkan **Reference no.** kosong untuk memakai urutan surat keluar.
3. Di bagian **Recipient**, pilih karyawan berdasarkan nama atau ECI. Isi **Last working day** bila berlaku, tambahkan catatan, dan pilih penandatangan.
4. Pilih **Generate & Archive PDF**. Gunakan **View** atau **PDF** di arsip untuk membuka atau mengunduh surat.

## Aturan yang perlu diketahui

- Pemilih memuat karyawan internal yang masih atau sudah berhenti bekerja dan memiliki data induk. Sistem memeriksa kembali penerima saat surat diterbitkan.
- PDF memakai nama, ECI, jabatan, departemen, dan tanggal bergabung yang tercatat saat surat diterbitkan.
- Arsip memuat surat yang dibuat dari halaman ini. Izin menu mengatur siapa yang dapat membuka arsip dan PDF.
- Penandatangan harus terdaftar di **Document Identity › Signers**. Opsi tanda tangan memakai tanda tangan yang tersimpan jika tersedia.

## Apa yang terjadi selanjutnya

Surat masuk ke register sebagai surat keluar. Entri arsip menampilkan tanggal terbit dan status surat.

## Pertanyaan umum

**Di mana surat referensi konsultan eksternal dibuat?** RPMO menerbitkannya lewat **RPMO › Reference Letter** dengan data konsultan eksternal.

<!-- sources: routes/hr-general.php, routes/hr-external.php, app/Http/Controllers/HR_General/ExternalDocumentController.php, app/Services/External/ExternalDocumentService.php, resources/views/rpmo/external/documents/index.blade.php -->
