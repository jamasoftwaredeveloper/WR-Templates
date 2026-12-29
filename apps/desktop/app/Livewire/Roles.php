<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Livewire\Concerns\ManagesListColumns;
use App\Services\RoleService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\Permission;
use Wr\Core\Models\Role;
use Wr\Core\Models\RolePermission;

class Roles extends Page
{
    use ManagesListColumns;

    public const TABS = ['all', 'active', 'inactive', 'system', 'custom'];

    public const METRICS = ['total', 'active', 'inactive', 'system'];

    /** @var list<string> */
    public const COLUMNS = ['name', 'key', 'rank', 'kind', 'permissions', 'is_active'];

    /** @var list<string> */
    public const DEFAULT_COLUMNS = ['name', 'rank', 'kind', 'permissions', 'is_active'];

    /** @var list<string> */
    public const LOCKED_COLUMNS = ['name'];

    /** @var list<string> */
    public const SECONDARY_COLUMNS = ['key', 'rank', 'permissions'];

    #[Url]
    public string $search = '';

    #[Url]
    public string $state = '';

    #[Url]
    public string $tab = 'all';

    #[Url]
    public string $metric = '';

    #[Url]
    public string $sort = 'rank';

    #[Url]
    public string $dir = 'desc';

    public bool $open = false;

    public bool $viewing = false;

    #[Locked]
    public ?string $editing = null;

    #[Locked]
    public bool $system = false;

    public array $form = [];

    protected function permitted(): ?Permission
    {
        return Permission::RolesManage;
    }

    public function mount(): void
    {
        $this->mountListColumns();
    }

    protected function listColumns(): array
    {
        return self::COLUMNS;
    }

    protected function defaultListColumns(): array
    {
        return self::DEFAULT_COLUMNS;
    }

    protected function lockedListColumns(): array
    {
        return self::LOCKED_COLUMNS;
    }

    protected function columnsSessionKey(): string
    {
        return 'roles.columns';
    }

    public function updatedState(): void
    {
        $this->metric = '';
        $this->tab = $this->state !== '' ? $this->state : 'all';
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'all';
        $this->metric = '';
        $this->state = in_array($this->tab, ['active', 'inactive'], true) ? $this->tab : '';
    }

    public function setMetric(string $metric): void
    {
        $this->metric = in_array($metric, self::METRICS, true) ? $metric : '';
        $this->tab = 'all';
        $this->state = match ($this->metric) {
            'active' => 'active',
            'inactive' => 'inactive',
            default => '',
        };
    }

    public function sortBy(string $column): void
    {
        if (! in_array($column, self::COLUMNS, true)) {
            return;
        }

        if ($this->sort === $column) {
            $this->dir = $this->dir === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sort = $column;
            $this->dir = $column === 'rank' ? 'desc' : 'asc';
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'state', 'tab', 'metric');
        $this->tab = 'all';
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->editing = null;
        $this->viewing = false;
        $this->system = false;
        $this->form = ['name' => '', 'key' => '', 'rank' => 10, 'is_active' => true, 'permissions' => []];
        $this->open = true;
    }

    public function view(string $id): void
    {
        $this->openRole($id, true);
    }

    public function edit(string $id): void
    {
        $this->openRole($id, false);
    }

    protected function openRole(string $id, bool $viewing): void
    {
        $role = $this->attempt(fn () => Role::query()->with('permissions')->findOrFail($id));

        if ($role === null) {
            return;
        }

        $this->editing = $role->id;
        $this->viewing = $viewing;
        $this->system = (bool) $role->is_system;
        $this->form = [
            'name' => $role->name,
            'key' => $role->key,
            'rank' => $role->rank,
            'is_active' => (bool) $role->is_active,
            'permissions' => $role->permissions->map(fn (RolePermission $grant): string => $grant->permission->value)->all(),
        ];
        $this->open = true;
    }

    public function close(): void
    {
        $this->resetErrorBag();
        $this->open = false;
        $this->viewing = false;
        $this->editing = null;
        $this->form = [];
    }

    public function save(): void
    {
        if ($this->viewing) {
            return;
        }

        $name = (string) ($this->form['name'] ?? '');
        $data = [
            'name' => $name,
            'is_active' => (bool) ($this->form['is_active'] ?? true),
            'permissions' => array_values((array) ($this->form['permissions'] ?? [])),
        ];

        if (! $this->system) {
            $data['key'] = ($this->form['key'] ?? '') ?: Str::limit(Str::snake(Str::slug($name)), 50, '');
            $data['rank'] = $this->form['rank'] ?? 10;
        }

        $role = $this->editing ? Role::query()->findOrFail($this->editing) : null;
        $saved = $this->attempt(fn () => app(RoleService::class)->save($this->user(), $data, $role));

        if ($saved !== null) {
            $this->close();
            $this->notify(__('ui.saved'));
        }
    }

    public function delete(string $id): void
    {
        $outcome = $this->attempt(fn () => app(RoleService::class)->retire($this->user(), Role::query()->findOrFail($id)));

        if ($outcome !== null) {
            $this->close();
            $this->notify($outcome->label());
        }
    }

    public function render()
    {
        $this->tab = in_array($this->tab, self::TABS, true) ? $this->tab : 'all';
        $this->metric = in_array($this->metric, self::METRICS, true) ? $this->metric : '';
        $this->refreshListColumns();

        $all = Role::query()->with('permissions')->orderByDesc('rank')->orderBy('name')->get()->map(fn (Role $role): array => [
            'id' => $role->id,
            'name' => $role->name,
            'key' => $role->key,
            'rank' => $role->rank,
            'is_active' => (bool) $role->is_active,
            'is_system' => (bool) $role->is_system,
            'permissions' => $role->permissions->map(fn (RolePermission $grant): string => $grant->permission->value)->all(),
        ]);

        $filtered = $this->filtered($all, false);
        $listed = $this->sorted($this->filtered($all, true));
        $policy = $this->user()->accessPolicy();

        return view('livewire.roles', [
            'roles' => $listed,
            'permissions' => array_filter(Permission::cases(), fn (Permission $p): bool => $p !== Permission::AdminsManage && $policy->allows($p)),
            'superAdmin' => DefaultRole::SuperAdmin->value,
            'metrics' => [
                'total' => $all->count(),
                'active' => $all->where('is_active', true)->count(),
                'inactive' => $all->where('is_active', false)->count(),
                'system' => $all->where('is_system', true)->count(),
            ],
            'tabCounts' => [
                'all' => $filtered->count(),
                'active' => $filtered->where('is_active', true)->count(),
                'inactive' => $filtered->where('is_active', false)->count(),
                'system' => $filtered->where('is_system', true)->count(),
                'custom' => $filtered->where('is_system', false)->count(),
            ],
            'columnLabels' => $this->columnLabels(),
            'filtersActive' => $this->search !== '' || $this->state !== '' || $this->tab !== 'all' || $this->metric !== '',
        ])->title(\App\Support\Navigation::label('roles'));
    }

    /** @param  Collection<int, array<string, mixed>>  $roles
     *  @return Collection<int, array<string, mixed>>
     */
    private function filtered(Collection $roles, bool $includeView): Collection
    {
        $roles = $roles->when(trim($this->search) !== '', function (Collection $roles): Collection {
            $term = mb_strtolower(trim($this->search));

            return $roles->filter(fn (array $role): bool => str_contains(mb_strtolower($role['name']), $term) || str_contains(mb_strtolower((string) $role['key']), $term));
        });

        if (! $includeView) {
            return $roles->values();
        }

        $roles = $roles
            ->when($this->state === 'active', fn (Collection $roles) => $roles->where('is_active', true))
            ->when($this->state === 'inactive', fn (Collection $roles) => $roles->where('is_active', false));

        $roles = match ($this->tab) {
            'active' => $roles->where('is_active', true),
            'inactive' => $roles->where('is_active', false),
            'system' => $roles->where('is_system', true),
            'custom' => $roles->where('is_system', false),
            default => $roles,
        };

        return (match ($this->metric) {
            'active' => $roles->where('is_active', true),
            'inactive' => $roles->where('is_active', false),
            'system' => $roles->where('is_system', true),
            default => $roles,
        })->values();
    }

    /** @param  Collection<int, array<string, mixed>>  $roles
     *  @return Collection<int, array<string, mixed>>
     */
    private function sorted(Collection $roles): Collection
    {
        $desc = $this->dir !== 'asc';

        return $roles->sortBy(function (array $role) {
            return match ($this->sort) {
                'key' => $role['key'],
                'rank' => $role['rank'],
                'kind' => $role['is_system'] ? 0 : 1,
                'permissions' => count($role['permissions']),
                'is_active' => $role['is_active'] ? 1 : 0,
                default => mb_strtolower($role['name']),
            };
        }, SORT_REGULAR, $desc)->values();
    }

    /** @return array<string, string> */
    private function columnLabels(): array
    {
        return [
            'name' => __('ui.fields.name'),
            'key' => __('ui.fields.key'),
            'rank' => __('ui.fields.rank'),
            'kind' => __('ui.fields.type'),
            'permissions' => __('ui.fields.permissions'),
            'is_active' => __('ui.fields.status_id'),
        ];
    }
}
