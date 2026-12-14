# Berkas Timesheet Review

Semua contoh memakai data dummy dari database lokal. Mulai dari folder 1.

| Folder | Isi | Untuk apa |
|---|---|---|
| `1-panduan` | `Panduan_Go_Live_Timesheet.docx` dan versi PDF | Persiapan go live: server, role, hak akses, tanda tangan, uji coba |
| `2-contoh-hasil-export` | `1_Contoh_normal` | Contoh form dengan isi wajar |
| `2-contoh-hasil-export` | `2_Teks_maksimal_huruf_biasa` | Semua kolom diisi penuh, memastikan tetap satu halaman |
| `2-contoh-hasil-export` | `3_Teks_maksimal_huruf_besar` | Sama, dengan huruf besar semua (kondisi terburuk) |
| `3-contoh-tanda-tangan` | `TEST01.png`, `TEST02.png`, `TEST03.png`, `XX999.png` | Mencoba `Bulk upload`. `XX999.png` sengaja salah (ID tidak ada) |
| `4-rencana` | `Rencana_Export_Timesheet.html` | Catatan rencana dan riwayat perubahan, buka di browser |

Contoh export adalah salinan pada 14 Desember 2026. Bila tampilan form diubah, contoh ini perlu dibuat ulang.

Panduan pemakaian di dalam aplikasi ada di `resources/guide/en` dan `resources/guide/id`.

Folder `2-contoh-hasil-export`, `3-contoh-tanda-tangan`, dan `4-rencana` hanya untuk dibaca di komputer ini, tidak perlu di-commit.

## 5-data-uji

Akun uji dan cara mengisi serta menghapus data demo di server dev: `5-data-uji/BACA_DULU.md`.
