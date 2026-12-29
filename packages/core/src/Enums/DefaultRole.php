<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

enum DefaultRole: string
{
    use HasLabel;

    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Standard = 'standard';

    /** Higher ranks may manage lower ones. */
    public function rank(): int
    {
        return match ($this) {
            self::SuperAdmin => 100,
            self::Admin => 50,
            self::Standard => 10,
        };
    }

    /** @return list<Permission> */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => Permission::cases(),
            self::Admin => [
                Permission::DashboardView,
                Permission::OperationsView,
                Permission::OperationsEdit,
                Permission::OperationsDelete,
                Permission::CatalogsView,
                Permission::CatalogsManage,
                Permission::ExportsRun,
                Permission::UsersManage,
            ],
            self::Standard => [
                Permission::DashboardView,
                Permission::OperationsView,
                Permission::OperationsEdit,
                Permission::CatalogsView,
                Permission::ExportsRun,
            ],
        };
    }
}
