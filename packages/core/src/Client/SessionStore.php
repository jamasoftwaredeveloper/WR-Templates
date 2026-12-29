<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Carbon\CarbonImmutable;
use Wr\Core\Domain\AccessPolicy;
use Wr\Core\Enums\Permission;

/** Device session. Tokens are only persisted encrypted and never exposed to the views. */
final class SessionStore
{
    public function __construct(private ClientState $state, private DeviceVault $vault) {}

    public function store(array $tokens): void
    {
        $this->state->put('session', $this->vault->seal([
            'access_token' => $tokens['access_token'],
            'access_expires_at' => $tokens['access_expires_at'],
            'refresh_token' => $tokens['refresh_token'],
            'refresh_expires_at' => $tokens['refresh_expires_at'],
        ]));
        $this->storeProfile($tokens['user']);
        $this->state->forget('session_expired');
    }

    public function storeProfile(array $profile): void
    {
        $this->state->put('profile', $profile);
        $this->state->put('owner_id', $profile['id']);
    }

    public function tokens(): ?array
    {
        return $this->vault->open($this->state->get('session'));
    }

    public function profile(): ?array
    {
        return $this->state->get('profile');
    }

    public function userId(): ?string
    {
        return $this->profile()['id'] ?? null;
    }

    /** Owner of the data currently stored on this device. */
    public function ownerId(): ?string
    {
        return $this->state->get('owner_id');
    }

    /** The app stays usable offline for as long as the device session could still be renewed. */
    public function active(): bool
    {
        $tokens = $this->tokens();

        return $tokens !== null
            && $this->profile() !== null
            && CarbonImmutable::parse($tokens['refresh_expires_at'])->isFuture();
    }

    public function expired(): bool
    {
        return (bool) $this->state->get('session_expired', false);
    }

    public function expire(): void
    {
        $this->state->forget('session');
        $this->state->put('session_expired', true);
    }

    public function close(): void
    {
        $this->state->forget('session', 'profile', 'session_expired');
    }

    public function policy(): AccessPolicy
    {
        $profile = $this->profile() ?? [];
        $permissions = array_filter(array_map(
            fn (mixed $value): ?Permission => Permission::tryFrom((string) $value),
            $profile['permissions'] ?? [],
        ));

        return new AccessPolicy((int) ($profile['rank'] ?? 0), array_values($permissions));
    }

    public function allows(Permission $permission): bool
    {
        return $this->active() && $this->policy()->allows($permission);
    }
}
