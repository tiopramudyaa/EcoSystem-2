<?php

namespace App\Support;

use App\Services\HrProfile\ImageSanitizer;
use Illuminate\Http\Request;

/** Opsi hapus latar yang ikut dikirim saat mengunggah tanda tangan. */
class SignatureOptions
{
    public const RULES = [
        'remove_background' => 'nullable|boolean',
        'sensitivity'       => 'nullable|integer|min:0|max:100',
        'background'        => ['nullable', 'string', 'regex:/^\d{1,3},\d{1,3},\d{1,3}$/'],
    ];

    /** Pesan validasi berkas yang menyebut jenis dan ukuran yang diizinkan. */
    public const MESSAGES = [
        'signature.required' => 'Choose a signature image first. Allowed: PNG or JPG, maximum 1 MB.',
        'signature.file'     => 'Choose a signature image first. Allowed: PNG or JPG, maximum 1 MB.',
        'signature.uploaded' => 'The upload failed. Allowed: PNG or JPG, maximum 1 MB.',
        'signature.max'      => 'The image is too large. Maximum size is 1 MB (PNG or JPG).',
    ];

    /** Panggil setelah validasi dengan RULES. */
    public static function from(Request $request): array
    {
        $background = $request->input('background');

        return [
            'remove_background' => $request->boolean('remove_background'),
            'sensitivity'       => (int) $request->input('sensitivity', ImageSanitizer::DEFAULT_SENSITIVITY),
            'background'        => $background
                ? array_map(fn ($v) => min(255, (int) $v), explode(',', $background))
                : null,
        ];
    }
}
