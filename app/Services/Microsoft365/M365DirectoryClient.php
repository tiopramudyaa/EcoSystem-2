<?php

namespace App\Services\Microsoft365;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class M365DirectoryClient
{
    public function __construct(private readonly M365IdentityConfig $identity) {}

    public function isConfigured(): bool
    {
        return $this->identity->isConfigured();
    }

    /** @return array{users: int, groups: int} */
    public function testConnection(): array
    {
        $token = $this->applicationToken();
        $users = $this->graph($token)->get($this->url('/users'), ['$select' => 'id', '$top' => 1]);
        $groups = $this->graph($token)->get($this->url('/groups'), [
            '$filter' => 'securityEnabled eq true', '$select' => 'id', '$top' => 1,
        ]);

        $this->assertCollectionResponse($users->successful(), $users->json(), 'users');
        $this->assertCollectionResponse($groups->successful(), $groups->json(), 'security groups');

        // Listing groups alone does not prove GroupMember.Read.All consent.
        // Probe one transitive-members endpoint without consuming the full group.
        $probeGroupId = $groups->json('value.0.id');
        if (filled($probeGroupId)) {
            $members = $this->graph($token)->get(
                $this->url('/groups/'.rawurlencode((string) $probeGroupId).'/transitiveMembers/microsoft.graph.user'),
                ['$select' => 'id', '$top' => 1]
            );
            $this->assertCollectionResponse($members->successful(), $members->json(), 'transitive group members');
        }

        return ['users' => count($users->json('value', [])), 'groups' => count($groups->json('value', []))];
    }

    /** @return list<array{id: string, displayName: string, description: ?string}> */
    public function securityGroups(): array
    {
        $token = $this->applicationToken();
        $rows = $this->allPages($token, $this->url('/groups').'?'.http_build_query([
            '$filter' => 'securityEnabled eq true',
            '$select' => 'id,displayName,description',
            '$top' => 999,
        ], '', '&', PHP_QUERY_RFC3986), 'security groups');

        return array_map(static fn (array $group): array => [
            'id' => (string) ($group['id'] ?? ''),
            'displayName' => (string) ($group['displayName'] ?? ''),
            'description' => isset($group['description']) ? (string) $group['description'] : null,
        ], $rows);
    }

    /** @return array{group: array{id: string, displayName: string}, users: list<array<string,mixed>>} */
    public function directorySnapshot(string $groupId): array
    {
        $token = $this->applicationToken();
        $groupResponse = $this->graph($token)->get($this->url('/groups/'.rawurlencode($groupId)), [
            '$select' => 'id,displayName,securityEnabled',
        ]);

        if (! $groupResponse->successful()
            || ! filled($groupResponse->json('id'))
            || $groupResponse->json('securityEnabled') !== true) {
            throw new RuntimeException('The selected Microsoft 365 security group could not be loaded.');
        }

        $usersUrl = $this->url('/groups/'.rawurlencode($groupId).'/transitiveMembers/microsoft.graph.user')
            .'?'.http_build_query([
                '$select' => 'id,displayName,mail,userPrincipalName,proxyAddresses,accountEnabled,userType',
                '$top' => 999,
            ], '', '&', PHP_QUERY_RFC3986);

        return [
            'group' => [
                'id' => (string) $groupResponse->json('id'),
                'displayName' => (string) $groupResponse->json('displayName'),
            ],
            'users' => $this->allPages($token, $usersUrl, 'transitive group members'),
        ];
    }

    private function applicationToken(): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Microsoft 365 Identity is not configured.');
        }

        $tenant = rawurlencode($this->identity->tenantId());
        $response = $this->http()->asForm()->post(
            "https://login.microsoftonline.com/{$tenant}/oauth2/v2.0/token",
            [
                'client_id' => $this->identity->clientId(),
                'client_secret' => $this->identity->clientSecret(),
                'grant_type' => 'client_credentials',
                'scope' => 'https://graph.microsoft.com/.default',
            ]
        );

        if (! $response->successful() || ! filled($response->json('access_token'))) {
            throw new RuntimeException('Microsoft 365 rejected the application credentials or admin consent is missing.');
        }

        return (string) $response->json('access_token');
    }

    /** @return list<array<string,mixed>> */
    private function allPages(string $token, string $url, string $resource): array
    {
        $rows = [];
        $seen = [];

        while ($url !== '') {
            if (isset($seen[$url])) {
                throw new RuntimeException("Microsoft Graph returned a pagination loop for {$resource}.");
            }
            $seen[$url] = true;
            $response = $this->graph($token)->get($url);
            $payload = $response->json();
            $this->assertCollectionResponse($response->successful(), $payload, $resource);

            foreach ($payload['value'] as $row) {
                if (! is_array($row) || ! filled($row['id'] ?? null)) {
                    throw new RuntimeException("Microsoft Graph returned an incomplete {$resource} record.");
                }
                $rows[] = $row;
            }

            $next = $payload['@odata.nextLink'] ?? null;
            if ($next !== null && (! is_string($next) || ! str_starts_with($next, 'https://graph.microsoft.com/'))) {
                throw new RuntimeException("Microsoft Graph returned an invalid pagination link for {$resource}.");
            }
            $url = $next ?? '';
        }

        return $rows;
    }

    private function assertCollectionResponse(bool $successful, mixed $payload, string $resource): void
    {
        if (! $successful || ! is_array($payload) || ! isset($payload['value']) || ! is_array($payload['value'])) {
            throw new RuntimeException("Microsoft Graph could not return a complete list of {$resource}.");
        }
    }

    private function graph(string $token): PendingRequest
    {
        return $this->http()->withToken($token)->withHeaders(['ConsistencyLevel' => 'eventual']);
    }

    private function http(): PendingRequest
    {
        return Http::acceptJson()->timeout(30)->retry(2, 500);
    }

    private function url(string $path): string
    {
        return $this->identity->graphUrl().$path;
    }
}
