FROM php:8.4-fpm
RUN apt-get update && apt-get install -y \
    git curl zip unzip supervisor \
    libpng-dev libjpeg62-turbo-dev libwebp-dev libonig-dev libxml2-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_mysql mbstring gd zip bcmath pcntl opcache

# pcntl WAJIB untuk queue worker: tanpa itu `php artisan queue:work` tidak bisa
# menegakkan --timeout / $job->timeout (pakai pcntl_alarm) maupun menangani
# sinyal restart. Efeknya satu job yang menggantung (mis. panggilan HTTP ke
# provider AI yang tidak kunjung balas) membekukan SATU-SATUNYA worker
# selamanya -- seluruh antrean berhenti. Lihat docker/supervisord.conf.

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# upload_max_filesize menampung 1 file terbesar (attachment tiket kini 25 MB,
# beri sedikit headroom untuk overhead multipart). post_max_size harus jauh di
# atasnya karena 1 request bisa membawa beberapa attachment + body pesan.
RUN echo "upload_max_filesize=30M\npost_max_size=80M" > /usr/local/etc/php/conf.d/uploads.ini

# OPcache: tanpa ini setiap request mem-parse ulang ratusan file PHP framework dan
# aplikasi (diukur lokal: ~340 ms vs ~50 ms untuk boot + request pertama dengan 1.004 route).
# validate_timestamps tetap 1 dengan revalidate_freq 30 detik (bukan 0) supaya file yang
# diubah langsung di server tetap terbaca tanpa restart; biayanya hanya satu stat() per file
# tiap 30 detik. Hanya php-fpm yang diuntungkan (opcache.enable_cli tetap off).
RUN printf '%s\n' \
    'opcache.enable=1' \
    'opcache.memory_consumption=256' \
    'opcache.interned_strings_buffer=16' \
    'opcache.max_accelerated_files=20000' \
    'opcache.validate_timestamps=1' \
    'opcache.revalidate_freq=30' \
    > /usr/local/etc/php/conf.d/opcache-app.ini

# Pool php-fpm. Bawaan image hanya pm.max_children=5: lima request lambat bersamaan (kirim
# email lewat Graph, stream AI, export besar) sudah membuat semua pengguna lain antre.
# 10 adalah kenaikan hati-hati karena RAM server tidak diketahui; tiap worker Laravel bisa
# memakai ~60-150 MB. Naikkan lagi bila RAM longgar: cek dengan
# `docker exec <container> php-fpm -tt | grep max_children` dan `docker stats`.
# pm.max_requests mendaur ulang worker supaya kebocoran memori tidak menumpuk.
# Nama zz-* dibaca sesudah www.conf sehingga menimpanya.
RUN printf '%s\n' \
    '[www]' \
    'pm = dynamic' \
    'pm.max_children = 10' \
    'pm.start_servers = 4' \
    'pm.min_spare_servers = 2' \
    'pm.max_spare_servers = 6' \
    'pm.max_requests = 500' \
    > /usr/local/etc/php-fpm.d/zz-tuning.conf

WORKDIR /var/www/html

COPY . .

RUN git config --global --add safe.directory /var/www/ecosystem
RUN composer install --no-interaction --prefer-dist --optimize-autoloader || composer install --no-interaction --prefer-source --optimize-autoloader

RUN chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

# php-fpm DAN queue worker Laravel (php artisan queue:work) dijalankan
# bersama di container ini lewat supervisord -- lihat docker/supervisord.conf.
# Tanpa ini job yang di-queue (mis. Word Report Generator) tidak pernah
# diproses di production karena tidak ada yang menjalankan queue:work.
# Deploy tetap sama seperti sebelumnya (rebuild + restart container ini),
# tidak ada container/langkah server tambahan.
COPY docker/supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# `php artisan optimize` (cache config, event, route, view) dijalankan SAAT CONTAINER START,
# bukan saat build, karena config:cache membaca .env yang berlaku di server. Dijalankan sebagai
# www-data supaya berkas cache di bootstrap/cache dan storage/framework/views bisa ditimpa
# lagi oleh php-fpm. Kalau gagal, aplikasi tetap jalan tanpa cache (tidak memblokir start).
# PENTING: karena config di-cache, mengubah .env di container yang sedang jalan tidak berlaku
# sampai `php artisan config:clear` lalu restart. Deploy biasa (rebuild + restart) otomatis benar.
CMD ["sh", "-c", "su -s /bin/sh www-data -c 'php artisan optimize' || echo 'optimize dilewati, lanjut tanpa cache'; exec /usr/bin/supervisord -c /etc/supervisor/conf.d/supervisord.conf"]
