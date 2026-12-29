<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Validation\ValidationException;

/** Signs the device in and out, guarding unsent work from being lost. */
final readonly class Account
{
    public function __construct(
        private ApiClient $api,
        private SessionStore $session,
        private ClientState $state,
        private Replica $replica,
        private SyncClient $sync,
    ) {}

    public function signIn(string $email, string $password, string $apiUrl, bool $discardPending = false): void
    {
        $apiUrl = ApiClient::normalizeUrl($apiUrl);
        $previousUrl = $this->state->apiUrl();
        $moved = $apiUrl !== $previousUrl;

        $this->state->put('api_url', $apiUrl);

        try {
            $tokens = $this->api->login($email, $password);
        } catch (ApiException $exception) {
            $this->state->put('api_url', $previousUrl);

            throw $exception;
        }

        $foreign = $moved || ($this->session->ownerId() !== null && $this->session->ownerId() !== $tokens['user']['id']);

        if ($foreign && $this->sync->pending() > 0 && ! $discardPending) {
            $this->revoke($tokens['access_token']);
            $this->state->put('api_url', $previousUrl);

            throw ValidationException::withMessages(['pending' => __('wr::client.foreign_pending', ['count' => $this->sync->pending()])]);
        }

        if ($foreign) {
            $this->replica->wipe();
        }

        $this->session->store($tokens);
        if ($this->state->get('locale') === null) {
            $this->state->put('locale', in_array($tokens['user']['locale'] ?? null, ['es', 'en'], true) ? $tokens['user']['locale'] : 'es');
        }
    }

    public function signOut(bool $discardPending = false): void
    {
        if ($this->sync->pending() > 0 && ! $discardPending) {
            throw ValidationException::withMessages(['pending' => __('wr::client.pending_on_logout', ['count' => $this->sync->pending()])]);
        }

        try {
            if ($this->session->tokens() !== null) {
                $this->api->post('auth/logout');
            }
        } catch (ApiException) {
            // The device forgets its tokens anyway; the server session expires on its own.
        }

        $this->session->close();
        $this->replica->wipe();
        $this->state->forget('owner_id');
    }

    private function revoke(string $token): void
    {
        $this->api->revokeToken($token);
    }
}
