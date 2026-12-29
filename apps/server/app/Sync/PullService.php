<?php

declare(strict_types=1);

namespace App\Sync;

use App\Models\SyncChange;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Wr\Core\Domain\AccessPolicy;
use Wr\Core\Enums\Permission;
use Wr\Core\Models\RoleUser;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\EntityGroup;
use Wr\Core\Sync\RecordSerializer;

/** Delivers changes after a server cursor, limited to what the user may see. */
final class PullService
{
    public function handle(User $user, int $cursor, int $limit, ?string $scope): array
    {
        $policy = $user->accessPolicy();
        $entities = $this->visibleEntities($policy);
        $allAccess = $policy->allows(Permission::UsersManage) || $policy->allows(Permission::RolesManage);
        $ownRoles = RoleUser::query()->where('user_id', $user->id)->orderBy('role_id')->pluck('role_id')->all();

        $currentScope = hash('sha256', json_encode([
            $user->id,
            array_map(fn (Entity $entity): string => $entity->value, $entities),
            $allAccess,
            $allAccess ? [] : $ownRoles,
            $policy->rank,
        ]));

        // A change in visibility means earlier pages may be missing or no longer allowed.
        $reset = $cursor > 0 && $scope !== $currentScope;
        $from = $reset ? 0 : $cursor;

        $head = (int) SyncChange::query()->max('id');

        $rows = SyncChange::query()
            ->where('id', '>', $from)
            ->where('id', '<=', $head)
            ->whereIn('entity', array_map(fn (Entity $entity): string => $entity->value, $entities))
            ->orderBy('id')
            ->limit($limit + 1)
            ->get(['id', 'entity', 'record_id']);

        $hasMore = $rows->count() > $limit;
        $page = $rows->take($limit);
        $next = $page->last()?->id ?? $from;

        $changes = [];

        foreach ($page->groupBy(fn (SyncChange $change): string => $change->entity->value) as $name => $group) {
            $entity = Entity::from($name);
            /** @var Builder $query */
            $query = $entity->model()::withTrashed()->whereKey($group->pluck('record_id')->unique()->values()->all());

            if (! $allAccess && $entity->group() === EntityGroup::Access) {
                $this->restrictAccess($entity, $query, $user, $ownRoles, $entities);
            }

            foreach ($query->orderBy('id')->get() as $model) {
                $changes[] = ['entity' => $entity->value, 'record' => RecordSerializer::row($model)];
            }
        }

        usort($changes, fn (array $a, array $b): int => Entity::from($a['entity'])->order() <=> Entity::from($b['entity'])->order());

        if (! $hasMore) {
            $next = max($next, $head);
        }

        return [
            'changes' => $changes,
            'cursor' => (int) $next,
            'has_more' => $hasMore,
            'scope' => $currentScope,
            'reset' => $reset,
        ];
    }

    /** @return list<Entity> */
    private function visibleEntities(AccessPolicy $policy): array
    {
        $operations = $policy->allows(Permission::OperationsView) || $policy->allows(Permission::DashboardView);
        $catalogs = $operations || $policy->allows(Permission::CatalogsView);

        return array_values(array_filter(Entity::cases(), fn (Entity $entity): bool => match ($entity->group()) {
            EntityGroup::Access => true,
            EntityGroup::Catalog => $catalogs,
            EntityGroup::Operation => $operations,
        }));
    }

    private function restrictAccess(Entity $entity, Builder $query, User $user, array $ownRoles, array $entities): void
    {
        match ($entity) {
            Entity::Roles => $query->whereKey($ownRoles),
            Entity::RolePermissions => $query->whereIn('role_id', $ownRoles),
            Entity::RoleUser => $query->where('user_id', $user->id),
            // Public names are needed to show who wrote each follow-up.
            Entity::Users => in_array(Entity::FollowUps, $entities, true) ? $query : $query->whereKey($user->id),
            default => null,
        };
    }
}
