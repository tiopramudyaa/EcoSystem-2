<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class EcoSlipWebhook
{
    public function send(array $settings, string $dataset, ?string $month = null, ?string $id = null): void
    {
        $origin = EcoSlipIntegration::origin($settings['url']);
        $secret = EcoSlipIntegration::webhookSecret($settings);
        if ($origin === null || $secret === '') {
            throw new RuntimeException('Save the EcoSlip URL and webhook secret first.');
        }
        if (!extension_loaded('curl')) {
            throw new RuntimeException('The callback sender requires the PHP cURL extension.');
        }

        $host = parse_url($origin, PHP_URL_HOST);
        $address = EcoSlipIntegration::publicAddress($origin);
        $resolve = $host.':443:'.(str_contains($address, ':') ? '['.$address.']' : $address);
        $timestamp = (string) time();
        $body = json_encode([
            'id' => $id ?? (string) Str::uuid(),
            'dataset' => $dataset,
            'entity' => 'ECLECTIC',
            'month' => $month,
        ], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        try {
            $response = Http::connectTimeout(5)->timeout(12)->withoutRedirecting()
                ->withOptions(['proxy' => '', 'curl' => [CURLOPT_RESOLVE => [$resolve], CURLOPT_FRESH_CONNECT => true]])
                ->withHeaders(['X-Ecosystem-Timestamp' => $timestamp, 'X-Ecosystem-Signature' => $signature])
                ->withBody($body, 'application/json')
                ->post($origin.EcoSlipIntegration::CALLBACK);
        } catch (\Illuminate\Http\Client\ConnectionException) {
            throw new RuntimeException('Could not reach the EcoSlip callback.');
        }
        if ($response->status() !== ($dataset === 'ping' ? 204 : 202)) {
            throw new RuntimeException('EcoSlip callback returned HTTP '.$response->status().'.');
        }
    }
}
