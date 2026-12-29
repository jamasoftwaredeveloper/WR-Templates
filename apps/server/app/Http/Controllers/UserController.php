<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Wr\Core\Enums\Permission;

class UserController extends Controller
{
    private const FIELDS = ['name', 'email', 'locale', 'is_active', 'role_ids', 'password'];

    public function __construct(private UserService $users) {}

    public function index(Request $request): JsonResponse
    {
        $this->permit($request, Permission::UsersManage);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = User::query()
            ->with('roleAssignments')
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($query) => $query->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->orderBy('name')
            ->paginate($filters['per_page'] ?? 25)
            ->through(UserService::present(...));

        return response()->json($page);
    }

    public function show(Request $request, User $user): JsonResponse
    {
        $this->permit($request, Permission::UsersManage);

        return response()->json(['data' => UserService::present($user)]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $this->users->save($this->permit($request, Permission::UsersManage), $request->only(self::FIELDS));

        return response()->json(['data' => UserService::present($user)], 201);
    }

    public function update(Request $request, User $user): JsonResponse
    {
        $user = $this->users->save($this->permit($request, Permission::UsersManage), $request->only(self::FIELDS), $user);

        return response()->json(['data' => UserService::present($user)]);
    }

    public function destroy(Request $request, User $user): JsonResponse
    {
        $outcome = $this->users->retire($this->permit($request, Permission::UsersManage), $user);

        return response()->json(['outcome' => $outcome->value]);
    }
}
