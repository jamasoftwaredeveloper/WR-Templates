<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\MenuLabel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Wr\Core\Enums\Permission;
use Wr\Core\Models\Company;

final class Navigation
{
    /** @return array<string, array{route: string, permission: ?Permission, icon: string}> */
    public static function items(): array
    {
        return [
            'dashboard' => ['route' => 'dashboard', 'permission' => Permission::DashboardView, 'icon' => 'chart'],
            'projects' => ['route' => 'projects', 'permission' => Permission::OperationsView, 'icon' => 'briefcase'],
            'avalon' => ['route' => 'avalon', 'permission' => Permission::OperationsView, 'icon' => 'receipt'],
            'brookfield' => ['route' => 'brookfield', 'permission' => Permission::OperationsView, 'icon' => 'receipt'],
            'catalogs' => ['route' => 'catalogs', 'permission' => Permission::CatalogsView, 'icon' => 'list'],
            'menus' => ['route' => 'menus', 'permission' => Permission::CatalogsManage, 'icon' => 'list'],
            'users' => ['route' => 'users', 'permission' => Permission::UsersManage, 'icon' => 'users'],
            'roles' => ['route' => 'roles', 'permission' => Permission::RolesManage, 'icon' => 'shield'],
        ];
    }

    public static function visible(): array
    {
        $user = Auth::user();

        return array_filter(self::items(), fn (array $item): bool => $item['permission'] === null || $user?->hasPermission($item['permission']));
    }

    public static function home(): string
    {
        $items = self::visible();
        $first = reset($items);

        return route($first ? $first['route'] : 'login');
    }

    public static function label(string $key): string
    {
        $custom = self::custom()[$key] ?? null;

        return is_string($custom) && $custom !== '' ? $custom : self::defaultLabel($key);
    }

    public static function defaultLabel(string $key): string
    {
        return match ($key) {
            'projects' => 'WR GENERAL',
            'avalon' => 'Avalon',
            'brookfield' => 'Brookfield Properties',
            'catalogs' => 'MASTER LIST',
            default => __('ui.nav.'.$key),
        };
    }

    /** @return list<string> */
    public static function editableKeys(): array
    {
        return array_keys(self::items());
    }

    /** @param  array<string, string>  $labels */
    public static function save(array $labels): void
    {
        foreach (self::editableKeys() as $key) {
            $label = trim((string) ($labels[$key] ?? ''));

            if ($label === '' || $label === self::defaultLabel($key)) {
                MenuLabel::query()->whereKey($key)->delete();

                continue;
            }

            MenuLabel::query()->updateOrCreate(['key' => $key], ['label' => $label]);
        }
    }

    public static function restore(): void
    {
        MenuLabel::query()->delete();
    }

    public static function currentKey(): string
    {
        $name = request()->route()?->getName() ?? '';

        return $name;
    }

    public static function companyId(string $name): ?string
    {
        if (! Schema::hasTable('companies')) {
            return null;
        }

        return Company::query()->where('name', $name)->value('id')
            ?? Company::withoutGlobalScopes()->where('name', $name)->value('id');
    }

    /** @return array<string, string> */
    private static function custom(): array
    {
        if (! Schema::hasTable('menu_labels')) {
            return [];
        }

        return MenuLabel::query()->pluck('label', 'key')->all();
    }
}
