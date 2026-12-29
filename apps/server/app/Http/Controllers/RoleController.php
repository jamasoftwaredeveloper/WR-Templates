<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\RoleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Wr\Core\Enums\Permission;
use Wr\Core\Models\Role;

class RoleController extends Controller
{
    private const FIELDS = ['name', 'key', 'rank', 'is_active', 'permissions'];

    public function __construct(private RoleService $roles) {}

    public function index(Request $request): JsonResponse
    {
        $this->permit($request, Permission::RolesManage, Permission::UsersManage);

        $roles = Role::query()->with('permissions')->orderByDesc('rank')->orderBy('name')->get();

        return response()->json([
            'data' => $roles->map(RoleService::present(...))->all(),
            'permissions' => array_map(
                fn (Permission $permission): array => ['value' => $permission->value, 'label' => $permission->label()],
                Permission::cases(),
            ),
        ]);
    }

    public function show(Request $request, Role $role): JsonResponse
    {
        $this->permit($request, Permission::RolesManage, Permission::UsersManage);

        return response()->json(['data' => RoleService::present($role)]);
    }

    public function store(Request $request): JsonResponse
    {
        $role = $this->roles->save($this->permit($request, Permission::RolesManage), $request->only(self::FIELDS));

        return response()->json(['data' => RoleService::present($role->refresh())], 201);
    }

    public function update(Request $request, Role $role): JsonResponse
    {
        $role = $this->roles->save($this->permit($request, Permission::RolesManage), $request->only(self::FIELDS), $role);

        return response()->json(['data' => RoleService::present($role->refresh())]);
    }

    public function destroy(Request $request, Role $role): JsonResponse
    {
        $outcome = $this->roles->retire($this->permit($request, Permission::RolesManage), $role);

        return response()->json(['outcome' => $outcome->value]);
    }
}
