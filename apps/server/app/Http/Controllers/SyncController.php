<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\SyncConflict;
use App\Sync\PullService;
use App\Sync\PushService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Mutation;
use Wr\Core\Sync\Operation;

class SyncController extends Controller
{
    public function push(Request $request, PushService $push): JsonResponse
    {
        $request->validate([
            'mutations' => ['required', 'array', 'list', 'max:'.config('server.sync.push_limit')],
            'mutations.*' => ['array'],
            'mutations.*.mutation_id' => ['required', 'uuid', 'distinct:ignore_case'],
            'mutations.*.entity' => ['required', Rule::in(array_column(Entity::writable(), 'value'))],
            'mutations.*.id' => ['required', 'uuid'],
            'mutations.*.operation' => ['required', Rule::enum(Operation::class)],
            'mutations.*.base_version' => ['nullable', 'integer', 'min:0'],
            'mutations.*.values' => ['nullable', 'array'],
            'mutations.*.resolves_conflict' => ['nullable', 'uuid'],
        ]);

        // Read the raw payload so nested values are not dropped by validation.
        $mutations = array_map(Mutation::fromArray(...), $request->input('mutations'));

        return response()->json(['results' => $push->handle($this->actor($request), $mutations)]);
    }

    public function pull(Request $request, PullService $pull): JsonResponse
    {
        $data = $request->validate([
            'cursor' => ['nullable', 'integer', 'min:0'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:'.config('server.sync.pull_max')],
            'scope' => ['nullable', 'string', 'size:64'],
        ]);

        return response()->json($pull->handle(
            $this->actor($request),
            (int) ($data['cursor'] ?? 0),
            (int) ($data['limit'] ?? config('server.sync.pull_default')),
            $data['scope'] ?? null,
        ));
    }

    public function conflicts(Request $request): JsonResponse
    {
        $user = $this->actor($request);
        $policy = $user->accessPolicy();
        $visible = array_filter(
            Entity::writable(),
            fn (Entity $entity): bool => $policy->allows($entity->permissionFor(Operation::Update)),
        );

        $conflicts = SyncConflict::query()
            ->where('user_id', $user->id)
            ->whereIn('entity', array_column($visible, 'value'))
            ->whereNull('resolved_at')
            ->latest()
            ->limit(100)
            ->get();

        return response()->json(['data' => $conflicts->map->toPayload()->all()]);
    }

    public function dismiss(Request $request, string $conflict): JsonResponse
    {
        SyncConflict::query()
            ->whereKey($conflict)
            ->where('user_id', $this->actor($request)->id)
            ->whereNull('resolved_at')
            ->firstOrFail()
            ->update(['resolved_at' => now()]);

        return response()->json(null, 204);
    }
}
