<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Livewire\Concerns\ManagesListColumns;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Enums\Permission;
use Wr\Core\Models\Role;

class Users extends Page
{
    use ManagesListColumns;

    public const TABS = ['all', 'active', 'inactive'];

    public const METRICS = ['total', 'active', 'inactive'];

    /** @var list<string> */
    public const COLUMNS = ['name', 'email', 'roles', 'locale', 'is_active'];

    /** @var list<string> */
    public const DEFAULT_COLUMNS = ['name', 'email', 'roles', 'is_active'];

    /** @var list<string> */
    public const LOCKED_COLUMNS = ['name'];

    /** @var list<string> */
    public const SECONDARY_COLUMNS = ['roles', 'locale'];

    #[Url]
    public string $search = '';

    #[Url]
    public string $state = '';

    #[Url]
    public string $role = '';

    #[Url]
    public string $tab = 'all';

    #[Url]
    public string $metric = '';

    #[Url]
    public string $sort = 'name';

    #[Url]
    public string $dir = 'asc';

    public int $page = 1;

    public bool $open = false;

    public bool $viewing = false;

    #[Locked]
    public ?string $editing = null;

    public array $form = [];

    protected function permitted(): ?Permission
    {
        return Permission::UsersManage;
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
        return 'users.columns';
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'state', 'role', 'tab', 'metric', 'sort', 'dir'], true)) {
            $this->page = 1;
        }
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
        $this->state = $this->tab === 'all' ? '' : $this->tab;
        $this->page = 1;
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
        $this->page = 1;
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
            $this->dir = 'asc';
        }

        $this->page = 1;
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'state', 'role', 'tab', 'metric');
        $this->tab = 'all';
        $this->page = 1;
    }

    public function goTo(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->editing = null;
        $this->viewing = false;
        $this->form = ['name' => '', 'email' => '', 'locale' => 'es', 'is_active' => true, 'role_ids' => [], 'password' => ''];
        $this->open = true;
    }

    public function view(string $id): void
    {
        $this->openUser($id, true);
    }

    public function edit(string $id): void
    {
        $this->openUser($id, false);
    }

    protected function openUser(string $id, bool $viewing): void
    {
        $user = $this->attempt(fn () => User::query()->with('roleAssignments')->findOrFail($id));

        if ($user === null) {
            return;
        }

        $this->editing = $user->id;
        $this->viewing = $viewing;
        $this->form = [
            'name' => $user->name,
            'email' => $user->email,
            'locale' => $user->locale,
            'is_active' => (bool) $user->is_active,
            'role_ids' => $user->roleAssignments->pluck('role_id')->all(),
            'password' => '',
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

        $data = [
            'name' => $this->form['name'] ?? '',
            'email' => $this->form['email'] ?? '',
            'locale' => $this->form['locale'] ?? 'es',
            'is_active' => (bool) ($this->form['is_active'] ?? true),
            'role_ids' => array_values((array) ($this->form['role_ids'] ?? [])),
            'password' => ($this->form['password'] ?? '') ?: null,
        ];

        $target = $this->editing ? User::query()->findOrFail($this->editing) : null;
        $saved = $this->attempt(fn () => app(UserService::class)->save($this->user(), $data, $target));

        $this->form['password'] = '';

        if ($saved !== null) {
            $this->close();
            $this->notify(__('ui.saved'));
        }
    }

    public function delete(string $id): void
    {
        $outcome = $this->attempt(fn () => app(UserService::class)->retire($this->user(), User::query()->findOrFail($id)));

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

        $users = $this->sorted($this->listedQuery())->paginate(25, page: $this->page);
        $roles = Role::query()->orderByDesc('rank')->orderBy('name')->get()->keyBy('id');
        $policy = $this->user()->accessPolicy();
        $manageable = fn (array $roleIds): bool => $policy->canManageUser(max([0, ...array_map(
            fn ($id) => (int) ($roles[$id]->rank ?? DefaultRole::SuperAdmin->rank()),
            $roleIds,
        )]));

        return view('livewire.users', [
            'users' => $users,
            'roles' => $roles,
            'roleOptions' => $roles->mapWithKeys(fn (Role $role): array => [$role->id => $role->name])->all(),
            'manageable' => $manageable,
            'self' => $this->user()->id,
            'metrics' => $this->metrics(),
            'tabCounts' => $this->tabCounts(),
            'columnLabels' => $this->columnLabels(),
            'filtersActive' => $this->filtersActive(),
        ])->title(\App\Support\Navigation::label('users'));
    }

    private function listedQuery(): Builder
    {
        return $this->applyListFilters($this->baseQuery(), true);
    }

    private function baseQuery(): Builder
    {
        return User::query()->with('roleAssignments');
    }

    private function applyListFilters(Builder $query, bool $includeView): Builder
    {
        $query
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $term = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $query->where(fn (Builder $query) => $query->where('name', 'like', $term)->orWhere('email', 'like', $term));
            })
            ->when($this->role !== '', fn (Builder $query) => $query->whereHas('roleAssignments', fn (Builder $assignment) => $assignment->where('role_id', $this->role)));

        if ($includeView) {
            $query->when($this->state !== '', fn (Builder $query) => $query->where('is_active', $this->state === 'active'));
            $this->applyTab($query, $this->tab);
            $this->applyMetric($query, $this->metric);
        }

        return $query;
    }

    private function applyTab(Builder $query, string $tab): void
    {
        match ($tab) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => null,
        };
    }

    private function applyMetric(Builder $query, string $metric): void
    {
        match ($metric) {
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            default => null,
        };
    }

    private function sorted(Builder $query): Builder
    {
        $dir = $this->dir === 'asc' ? 'asc' : 'desc';
        $column = match ($this->sort) {
            'email' => 'email',
            'locale' => 'locale',
            'is_active' => 'is_active',
            default => 'name',
        };

        return $query->orderBy($column, $dir)->orderBy('name');
    }

    /** @return array<string, int> */
    private function metrics(): array
    {
        $query = User::query();

        return [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('is_active', true)->count(),
            'inactive' => (clone $query)->where('is_active', false)->count(),
        ];
    }

    /** @return array<string, int> */
    private function tabCounts(): array
    {
        $base = $this->applyListFilters($this->baseQuery(), false);

        return [
            'all' => (clone $base)->count(),
            'active' => tap(clone $base, fn (Builder $query) => $this->applyTab($query, 'active'))->count(),
            'inactive' => tap(clone $base, fn (Builder $query) => $this->applyTab($query, 'inactive'))->count(),
        ];
    }

    /** @return array<string, string> */
    private function columnLabels(): array
    {
        return [
            'name' => __('ui.fields.name'),
            'email' => __('ui.fields.email'),
            'roles' => __('ui.fields.role_ids'),
            'locale' => __('ui.fields.locale'),
            'is_active' => __('ui.fields.status_id'),
        ];
    }

    private function filtersActive(): bool
    {
        return $this->search !== '' || $this->state !== '' || $this->role !== '' || $this->tab !== 'all' || $this->metric !== '';
    }
}
