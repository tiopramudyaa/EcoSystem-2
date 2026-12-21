<?php

namespace Tests\Unit;

use App\Support\InboundEmailAttachments;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Pembacaan dan penyimpanan lampiran relay email. Kasus di sini tidak
 * menyentuh database (hanya gambar inline yang disimpan, ke disk palsu).
 */
class InboundEmailAttachmentsTest extends TestCase
{
    public function test_kosong_tidak_menghasilkan_berkas(): void
    {
        $this->assertSame(['files' => [], 'skipped' => []], InboundEmailAttachments::parse(null));
        $this->assertSame(['files' => [], 'skipped' => []], InboundEmailAttachments::parse([]));
    }

    public function test_bentuk_power_automate_dibaca(): void
    {
        $out = InboundEmailAttachments::parse([[
            '@odata.type'  => '#microsoft.graph.fileAttachment',
            'name'         => 'image001.png',
            'contentType'  => 'image/png',
            'contentBytes' => base64_encode('PNGDATA'),
            'isInline'     => true,
            'contentId'    => '<image001.png@01DC0000.12345678>',
            'size'         => 7,
        ]]);

        $this->assertCount(1, $out['files']);
        $file = $out['files'][0];
        $this->assertSame('PNGDATA', $file['bytes']);
        $this->assertTrue($file['is_inline']);
        $this->assertSame('image001.png@01DC0000.12345678', $file['content_id']);
        $this->assertSame('image/png', $file['mime']);
    }

    public function test_nama_kunci_snake_case_diterima(): void
    {
        $out = InboundEmailAttachments::parse([[
            'file_name'     => 'laporan.pdf',
            'content_type'  => 'application/pdf',
            'content_bytes' => base64_encode('%PDF'),
            'is_inline'     => 'false',
        ]]);

        $this->assertSame('laporan.pdf', $out['files'][0]['name']);
        $this->assertFalse($out['files'][0]['is_inline']);
    }

    public function test_berkas_bermasalah_dilewati_dan_dilaporkan(): void
    {
        $out = InboundEmailAttachments::parse([
            ['name' => 'email.eml'],                                  // item attachment tanpa isi
            ['name' => 'rusak.pdf', 'contentBytes' => '***bukan base64***'],
            ['name' => 'ok.txt', 'contentBytes' => base64_encode('halo')],
        ]);

        $this->assertCount(1, $out['files']);
        $this->assertSame('ok.txt', $out['files'][0]['name']);
        $this->assertSame([
            ['name' => 'email.eml', 'reason' => 'no_content'],
            ['name' => 'rusak.pdf', 'reason' => 'invalid_base64'],
        ], $out['skipped']);
    }

    public function test_terlalu_banyak_berkas_ditolak(): void
    {
        $this->expectException(ValidationException::class);
        InboundEmailAttachments::parse(array_fill(0, InboundEmailAttachments::MAX_FILES + 1, ['name' => 'a.txt']));
    }

    public function test_nama_berkas_dibersihkan(): void
    {
        $this->assertSame('.._.._etc_passwd', InboundEmailAttachments::cleanName('../../etc/passwd'));
        $this->assertSame('ab.pdf', InboundEmailAttachments::cleanName("a\x00b.pdf"));
    }

    public function test_ekstensi_berbahaya_disimpan_sebagai_bin(): void
    {
        $this->assertSame('bin', InboundEmailAttachments::safeExt('shell.php'));
        $this->assertSame('bin', InboundEmailAttachments::safeExt('page.html'));
        $this->assertSame('bin', InboundEmailAttachments::safeExt('logo.svg'));
        $this->assertSame('bin', InboundEmailAttachments::safeExt('tanpa-ekstensi'));
        $this->assertSame('pdf', InboundEmailAttachments::safeExt('Laporan.PDF'));
        $this->assertSame('xlsx', InboundEmailAttachments::safeExt('data.xlsx'));
    }

    public function test_gambar_inline_disimpan_dan_cid_diganti(): void
    {
        Storage::fake('public');

        $html = '<p>Error:</p><img src="cid:image001.png@01DC0000.12345678" alt="x">';
        $out  = InboundEmailAttachments::store([[
            'name'       => 'image001.png',
            'mime'       => 'image/png',
            'bytes'      => 'PNGDATA',
            'is_inline'  => true,
            'content_id' => 'image001.png@01DC0000.12345678',
        ]], $html, 42);

        $this->assertSame(1, $out['inline_images']);
        $this->assertSame(0, $out['attachments']);
        $this->assertStringNotContainsString('cid:', $out['html']);
        $this->assertMatchesRegularExpression('#src="/storage/staging-inline-images/42/[0-9a-f-]+\.png"#', $out['html']);

        preg_match('#/storage/(staging-inline-images/42/[^"]+)#', $out['html'], $m);
        Storage::disk('public')->assertExists($m[1]);
        $this->assertSame('PNGDATA', Storage::disk('public')->get($m[1]));
    }

    public function test_ekstensi_gambar_dari_mime_bila_nama_tanpa_ekstensi(): void
    {
        $this->assertSame('jpg', InboundEmailAttachments::imageExt(['name' => 'image', 'mime' => 'image/jpeg']));
        $this->assertNull(InboundEmailAttachments::imageExt(['name' => 'logo.svg', 'mime' => 'image/svg+xml']));
    }
}
