<?php

declare(strict_types=1);

namespace Wr\Core\Enums;

enum Permission: string
{
    use HasLabel;

    case DashboardView = 'dashboard.view';

    case OperationsView = 'operations.view';
    case OperationsEdit = 'operations.edit';
    case OperationsDelete = 'operations.delete';

    case CatalogsView = 'catalogs.view';
    case CatalogsManage = 'catalogs.manage';

    case ExportsRun = 'exports.run';

    case UsersManage = 'users.manage';
    case AdminsManage = 'admins.manage';
    case RolesManage = 'roles.manage';
}
