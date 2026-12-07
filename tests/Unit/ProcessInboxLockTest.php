<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * processInbox dipanggil scheduler tiap 30 detik DAN polling tab tiket. Lock lama (get lalu put)
 * tidak atomik: dua request bersamaan sama-sama lolos dan menyimpan email yang sama dua kali.
 * Tidak menyentuh database.
 */
class ProcessInboxLockTest extends TestCase
{
    public function test_a_second_holder_cannot_take_the_lock_until_it_is_released(): void
    {
        $first  = cache()->lock('process_inbox_lock_test', 30);
        $second = cache()->lock('process_inbox_lock_test', 30);

        $this->assertTrue($first->get());
        $this->assertFalse($second->get(), 'proses kedua tidak boleh ikut masuk');

        $first->release();

        $this->assertTrue($second->get());
        $second->release();
    }

    public function test_process_inbox_uses_an_atomic_lock_released_in_finally(): void
    {
        $src = File::get(app_path('Http/Controllers/EmailController.php'));
        $start = strpos($src, 'public function processInbox(');
        $end   = strpos($src, 'public function processSentItems(');

        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $body = substr($src, $start, $end - $start);

        $this->assertStringContainsString("cache()->lock('process_inbox_lock'", $body);
        $this->assertStringContainsString('finally', $body);
        $this->assertStringContainsString('$lock->release()', $body);
        // Pola lama yang tidak atomik tidak boleh kembali.
        $this->assertStringNotContainsString("cache()->get(\$lockKey)", $body);
        $this->assertStringNotContainsString('cache()->forget($lockKey)', $body);
    }
}
