<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Container produksi menjalankan `php artisan optimize` (config:cache) saat start. Setelah config
 * di-cache, env() di luar config/ selalu mengembalikan null/default, sehingga nilai di .env
 * diam-diam tidak terbaca. Semua env() harus ada di config/ dan dibaca lewat config().
 * Tidak menyentuh database.
 */
class NoEnvOutsideConfigTest extends TestCase
{
    public function test_env_is_only_called_inside_config_files(): void
    {
        $offenders = [];

        foreach ([app_path(), base_path('routes'), base_path('bootstrap'), resource_path('views'), database_path()] as $dir) {
            if (! is_dir($dir)) {
                continue;
            }

            foreach (File::allFiles($dir) as $file) {
                if (! in_array($file->getExtension(), ['php'], true)) {
                    continue;
                }

                foreach (explode("\n", File::get($file->getPathname())) as $i => $line) {
                    $code = trim($line);
                    if ($code === '' || str_starts_with($code, '//') || str_starts_with($code, '*') || str_starts_with($code, '#')) {
                        continue;
                    }

                    // env( sebagai pemanggilan fungsi, bukan bagian nama lain (getenv, setEnv) dan bukan
                    // teks seperti "belum diatur di .env (jalankan ...)" di dalam pesan.
                    // env(safe-area-inset-*) di dalam <style> adalah fungsi CSS, bukan PHP.
                    if (preg_match('/(?<![A-Za-z0-9_>:$.\/\\\\-])env\((?!\s*safe-area-)/', $code)) {
                        $offenders[] = str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file->getPathname()) . ':' . ($i + 1);
                    }
                }
            }
        }

        $this->assertSame([], $offenders, "Pindahkan ke config/ dan baca lewat config():\n" . implode("\n", $offenders));
    }

    public function test_values_moved_out_of_env_calls_still_resolve_with_their_old_defaults(): void
    {
        $this->assertSame('DELIVERY PROJECT', config('services.microsoft_graph.delivery_project_path'));
        $this->assertArrayHasKey('openssl_conf', config('app'));
    }
}
