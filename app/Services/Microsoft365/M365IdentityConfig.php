<?php

namespace App\Services\Microsoft365;

use App\Support\MicrosoftLoginSettings;

/**
 * Credentials of the Microsoft 365 App Registration used by "Login with
 * Microsoft" and by the directory sync.
 *
 * There is ONE set of credentials. It lives in the Microsoft 365 Identity
 * settings (table m365_sync_settings) and is shared with the login. Empty
 * values fall back to the existing Graph App Registration (MS_* in .env), the
 * same way the login always did. All reading rules are in
 * {@see MicrosoftLoginSettings}, so the login and the sync never disagree.
 */
class M365IdentityConfig
{
    public function enabled(): bool
    {
        return MicrosoftLoginSettings::enabled();
    }

    public function tenantId(): string
    {
        return MicrosoftLoginSettings::tenantId();
    }

    public function clientId(): string
    {
        return MicrosoftLoginSettings::clientId();
    }

    public function clientSecret(): string
    {
        return MicrosoftLoginSettings::clientSecret();
    }

    public function hasStoredSecret(): bool
    {
        return MicrosoftLoginSettings::hasStoredSecret();
    }

    public function hasUsableSecret(): bool
    {
        return $this->clientSecret() !== '';
    }

    public function callbackUrl(): string
    {
        return MicrosoftLoginSettings::redirectUri();
    }

    public function graphUrl(): string
    {
        return rtrim((string) config('services.microsoft_graph.base_url', 'https://graph.microsoft.com/v1.0'), '/');
    }

    public function isConfigured(): bool
    {
        return $this->enabled()
            && $this->tenantId() !== ''
            && $this->clientId() !== ''
            && $this->hasUsableSecret()
            && $this->callbackUrl() !== '';
    }

    /** Kept for callers that cache the setting; reading is always live now. */
    public function forget(): void
    {
        MicrosoftLoginSettings::forget();
    }
}
