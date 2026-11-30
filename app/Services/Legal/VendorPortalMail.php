<?php

namespace App\Services\Legal;

use App\Models\Legal\VendorOnboarding\VendorAccount;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class VendorPortalMail
{
    public function send(VendorAccount $account, string $purpose): void
    {
        $token = Str::random(64);
        $digest = hash('sha256', $token);
        $issued = DB::transaction(function () use ($account, $purpose, $digest) {
            $locked = VendorAccount::lockForUpdate()->findOrFail($account->id);
            if ($purpose === 'verify' && $locked->email_verified_at) {
                return false;
            }

            DB::table('vendor_portal_tokens')->updateOrInsert(
                ['vendor_account_id' => $locked->id, 'purpose' => $purpose],
                ['digest' => $digest, 'expires_at' => now()->addMinutes($purpose === 'verify' ? 1440 : 60)],
            );

            return true;
        });
        if (!$issued) {
            return;
        }

        $verification = $purpose === 'verify';
        $route = $verification ? 'vendor.verify.form' : 'vendor.reset.form';
        $url = rtrim(config('app.url'), '/') . route($route, ['token' => $token, 'lang' => app()->getLocale()], false);
        $title = __('vendor_portal.' . ($verification ? 'verify' : 'reset'));
        $body = __('vendor_portal.' . ($verification ? 'verify_mail' : 'reset_mail'));

        try {
            $graph = config('services.microsoft_graph');
            $tenant = rawurlencode($graph['tenant_id']);
            $access = Http::timeout(8)->asForm()->post("https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token", [
                'grant_type' => 'client_credentials',
                'client_id' => $graph['client_id'],
                'client_secret' => $graph['client_secret'],
                'scope' => 'https://graph.microsoft.com/.default',
            ])->throw()->json('access_token');

            $sender = rawurlencode($graph['sender_email']);
            $base = rtrim($graph['base_url'], '/');
            Http::timeout(8)->withToken($access)->post("{$base}/users/{$sender}/sendMail", [
                'message' => [
                    'subject' => $title,
                    'body' => ['contentType' => 'Text', 'content' => $body . "\n\n" . $url],
                    'toRecipients' => [['emailAddress' => ['address' => $account->email]]],
                ],
                'saveToSentItems' => false,
            ])->throw();
        } catch (\Throwable $exception) {
            // The Graph response can contain personal data. Log only identifiers and HTTP status.
            Log::warning('Vendor portal mail delivery failed', [
                'account_id' => $account->id,
                'purpose' => $purpose,
                'exception' => get_class($exception),
                'status' => $exception instanceof \Illuminate\Http\Client\RequestException ? $exception->response->status() : null,
            ]);
        }
    }
}
