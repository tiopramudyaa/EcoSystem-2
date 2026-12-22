<?php

namespace App\Services\Whatsapp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Klien API Fonnte (https://docs.fonnte.com).
 *
 * Semua method mengembalikan ['ok' => bool, 'error' => ?string, 'data' => array]
 * dan tidak pernah melempar exception.
 */
class FonnteClient
{
    private const BASE_URL = 'https://api.fonnte.com';

    /**
     * @param string|null $png isi gambar PNG; $message menjadi keterangannya.
     *                         Lampiran hanya diterima paket Super ke atas.
     */
    public function send(string $token, string $target, string $message, ?string $png = null): array
    {
        return $this->post($token, '/send', [
            'target'      => $target,
            'message'     => $message,
            // '0' mematikan penggantian awalan nomor: target kita ID grup.
            'countryCode' => '0',
            // Tanpa kartu pratinjau link (logo dan judul halaman login).
            // Sama dengan contoh dokumentasi Fonnte: 'preview' => false.
            'preview'     => false,
        ], $png);
    }

    /** Status perangkat, paket, dan sisa kuota. */
    public function device(string $token): array
    {
        return $this->post($token, '/device');
    }

    /** Daftar grup yang tersimpan di Fonnte. */
    public function groups(string $token): array
    {
        return $this->post($token, '/get-whatsapp-group');
    }

    /**
     * Sinkron daftar grup dari WhatsApp. Dokumentasi Fonnte memperingatkan:
     * memanggilnya berlebihan bisa membuat nomor diblokir. Hanya dari tombol.
     */
    public function syncGroups(string $token): array
    {
        return $this->post($token, '/fetch-group');
    }

    private function post(string $token, string $path, array $fields = [], ?string $png = null): array
    {
        try {
            $request = Http::withHeaders(['Authorization' => $token])->timeout($png === null ? 15 : 30);
            if ($png !== null) {
                // Diunggah langsung ('file'), bukan 'url': gambar tidak perlu bisa diakses publik.
                $request->attach('file', $png, 'ticket-summary.png', ['Content-Type' => 'image/png']);
            }
            $response = $fields === []
                ? $request->post(self::BASE_URL . $path)
                : $request->asMultipart()->post(self::BASE_URL . $path, $fields);

            $data = $response->json();
            if (!is_array($data)) {
                return ['ok' => false, 'error' => 'Unexpected response from Fonnte (HTTP ' . $response->status() . ')', 'data' => []];
            }

            // Sebagian respons gagal Fonnte memakai "Status" (S besar).
            $ok = $response->successful() && (bool) ($data['status'] ?? $data['Status'] ?? false);

            return [
                'ok'    => $ok,
                'error' => $ok ? null : (string) ($data['reason'] ?? $data['detail'] ?? 'Fonnte refused the request (HTTP ' . $response->status() . ')'),
                'data'  => $data,
            ];
        } catch (\Throwable $e) {
            Log::warning('FonnteClient: request failed', ['path' => $path, 'error' => $e->getMessage()]);

            return ['ok' => false, 'error' => 'Could not reach Fonnte: ' . $e->getMessage(), 'data' => []];
        }
    }
}
