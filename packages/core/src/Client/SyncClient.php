<?php

declare(strict_types=1);

namespace Wr\Core\Client;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Sync\ConflictReason;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Mutation;
use Wr\Core\Sync\Operation;
use Wr\Core\Sync\Outcome;

/** Pushes the outbox, pulls server changes and keeps the device copy consistent. */
final readonly class SyncClient
{
    public function __construct(
        private ApiClient $api,
        private ClientState $state,
        private SessionStore $session,
        private Baselines $baselines,
        private Replica $replica,
        private LocalWriter $writer,
    ) {}

    /**
     * @return string 'synced', 'offline', 'expired' or 'busy'
     */
    public function run(): string
    {
        $lock = Cache::lock('wr-client:sync', 300);

        if (! $lock->get()) {
            return 'busy';
        }

        try {
            if (! $this->session->active()) {
                return $this->finish('expired');
            }

            $this->state->put('sync_status', 'syncing');
            $this->push();
            $this->session->storeProfile($this->api->get('auth/me')['data']);
            $this->pull();
            $this->refreshConflicts();
            $this->state->put('last_sync_at', now()->toIso8601ZuluString());

            return $this->finish('synced');
        } catch (ApiException $exception) {
            $status = $exception->unauthenticated() ? 'expired' : 'offline';
            $this->state->put('sync_error', $exception->getMessage());
            $this->state->put('sync_status', $status);
            $this->state->touch();

            return $status;
        } catch (Throwable $exception) {
            $this->state->put('sync_status', 'offline');

            throw $exception;
        } finally {
            $lock->release();
        }
    }

    public function pending(): int
    {
        return OutboxEntry::query()->count();
    }

    public function keepServer(SyncIssue $issue): void
    {
        if ($issue->kind === SyncIssue::CONFLICT) {
            try {
                $this->api->delete('sync/conflicts/'.$issue->id);
            } catch (ApiException $exception) {
                if ($exception->status !== 404) {
                    throw $exception;
                }
            }
        }

        $issue->delete();
        $this->state->touch();
    }

    public function keepMine(SyncIssue $issue): void
    {
        if (! $issue->canKeepMine()) {
            throw new DomainRuleException('cannot_keep_mine');
        }

        $version = (int) ($issue->server_values['record']['version'] ?? 0);
        $values = $issue->client_values ?? [];

        DB::transaction(function () use ($issue, $version, $values): void {
            match ($issue->reason) {
                ConflictReason::EditedElsewhere => $this->writer->remove($issue->entity, $issue->record_id, $issue->id, $version),
                ConflictReason::DeletedElsewhere => $this->writer->restore($issue->entity, $issue->record_id, $values, $issue->id, $version),
                default => $this->forceUpdate($issue, $values, $version),
            };

            $issue->delete();
        });
    }

    private function forceUpdate(SyncIssue $issue, array $values, int $version): void
    {
        $this->writer->save($issue->entity, $values, $issue->record_id, $issue->id, $version);

        // Force every field the user had changed, even if the local result already matches.
        OutboxEntry::query()->where('resolves_conflict', $issue->id)->update([
            'values' => json_encode(array_intersect_key($values, array_flip($issue->entity->writableFields()))),
        ]);
    }

    private function finish(string $status): string
    {
        $this->state->forget('sync_error');
        $this->state->put('sync_status', $status);

        return $status;
    }

    private function push(): void
    {
        $limit = (int) config('wr-client.push_batch');

        while (($batch = $this->nextBatch($limit)) !== []) {
            $results = $this->api->post('sync/push', [
                'mutations' => array_map(fn (OutboxEntry $entry): array => $entry->toMutation()->toArray(), $batch),
            ])['results'] ?? [];

            $byId = array_column($results, null, 'mutation_id');
            $handled = 0;

            DB::transaction(function () use ($batch, $byId, &$handled): void {
                foreach ($batch as $entry) {
                    if (! isset($byId[$entry->mutation_id])) {
                        continue;
                    }

                    $this->settle($entry, $byId[$entry->mutation_id]);
                    $handled++;
                }
            });

            if ($handled === 0) {
                throw new ApiException(__('wr::client.request_failed'), 0);
            }
        }
    }

    /** @return list<OutboxEntry> */
    private function nextBatch(int $limit): array
    {
        return DB::transaction(function () use ($limit): array {
            $entries = OutboxEntry::query()->orderBy('id')->limit($limit)->get();
            $sent = $entries->filter->sent;

            // Retry frozen mutations alone so they keep their original grouping behaviour.
            if ($sent->isNotEmpty()) {
                $entries = $sent->values();
            }

            OutboxEntry::query()->whereKey($entries->modelKeys())->update(['sent' => true]);

            return $entries->all();
        });
    }

    private function settle(OutboxEntry $entry, array $result): void
    {
        $entry->delete();
        $outcome = Outcome::from($result['outcome']);
        $later = OutboxEntry::query()->where(['entity' => $entry->entity->value, 'record_id' => $entry->record_id, 'sent' => false]);

        if ($outcome->succeeded()) {
            $later->where('base_version', $entry->base_version)->update(['base_version' => (int) $result['version']]);

            return;
        }

        if ($outcome === Outcome::Conflict && $result['conflict']) {
            $issue = SyncIssue::fromConflict($result['conflict']);
            $this->absorbLater($issue, $later->orderBy('id')->get()->all());

            return;
        }

        (clone $later)->delete();

        SyncIssue::query()->updateOrCreate(['id' => $entry->mutation_id], [
            'mutation_id' => $entry->mutation_id,
            'kind' => SyncIssue::REJECTED,
            'entity' => $entry->entity->value,
            'record_id' => $entry->record_id,
            'message' => collect($result['errors'] ?? [])->flatten()->implode(' '),
            'operation' => $entry->operation->value,
            'fields' => array_keys($result['errors'] ?? []),
            'client_values' => $entry->values,
            'server_values' => ['record' => $result['record'] ?? null],
            'created_at' => now(),
        ]);
    }

    /**
     * Edits made while the conflicted change was in flight build on rejected data,
     * so they join the conflict instead of being sent on their own.
     *
     * @param  list<OutboxEntry>  $later
     */
    private function absorbLater(SyncIssue $issue, array $later): void
    {
        foreach ($later as $entry) {
            if ($entry->operation === Operation::Update && $issue->operation === Operation::Update) {
                $issue->update(['client_values' => [...($issue->client_values ?? []), ...$entry->values]]);
            }

            $entry->delete();
        }
    }

    private function pull(): void
    {
        $cursor = (int) $this->state->get('cursor', 0);
        $scope = $this->state->get('scope');
        $changes = [];
        $reset = false;

        do {
            $page = $this->api->get('sync/pull', array_filter([
                'cursor' => $cursor,
                'limit' => (int) config('wr-client.pull_limit'),
                'scope' => $scope,
            ], fn ($value) => $value !== null));

            if ($page['reset'] ?? false) {
                $reset = true;
                $changes = [];
            }

            array_push($changes, ...($page['changes'] ?? []));
            $cursor = (int) $page['cursor'];
            $scope = $page['scope'];
        } while ($page['has_more'] ?? false);

        if ($changes === [] && ! $reset && ! DB::table('sync_baselines')->exists()) {
            $this->state->put('cursor', $cursor);
            $this->state->put('scope', $scope);

            return;
        }

        $this->replica->transaction(function () use ($changes, $reset, $cursor, $scope): void {
            $this->baselines->restore();

            if ($reset) {
                foreach (array_reverse(Entity::cases()) as $entity) {
                    DB::table($entity->value)->delete();
                }
            }

            $this->replica->apply($changes);
            $this->replay();
            $this->state->put('cursor', $cursor);
            $this->state->put('scope', $scope);
            $this->state->touch();
        });
    }

    /** Reapplies edits made while the sync was running. */
    private function replay(): void
    {
        $mutations = OutboxEntry::query()->orderBy('id')->get()->map->toMutation()->values()->all();

        foreach (Mutation::ordered($mutations) as $mutation) {
            try {
                DB::transaction(fn () => $this->writer->replay($mutation));
            } catch (ValidationException|DomainRuleException|ModelNotFoundException) {
                // The server decides on the next push.
            }
        }
    }

    private function refreshConflicts(): void
    {
        $conflicts = $this->api->get('sync/conflicts')['data'] ?? [];
        $resolving = OutboxEntry::query()->whereNotNull('resolves_conflict')->pluck('resolves_conflict')->all();
        $open = [];

        DB::transaction(function () use ($conflicts, $resolving, &$open): void {
            foreach ($conflicts as $conflict) {
                if (in_array($conflict['id'], $resolving, true)) {
                    continue;
                }

                $known = SyncIssue::query()->find($conflict['id']);
                $issue = SyncIssue::fromConflict($conflict);

                if ($known !== null) {
                    $issue->update(['client_values' => $known->client_values]);
                }

                $open[] = $issue->id;
            }

            SyncIssue::query()->conflicts()->whereKeyNot($open)->delete();
        });
    }
}
