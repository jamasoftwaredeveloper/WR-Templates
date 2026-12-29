<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Wr\Core\Enums\Permission;

abstract class Controller
{
    protected function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    protected function permit(Request $request, Permission ...$anyOf): User
    {
        $actor = $this->actor($request);
        $policy = $actor->accessPolicy();

        foreach ($anyOf as $permission) {
            if ($policy->allows($permission)) {
                return $actor;
            }
        }

        abort(403, __('server.errors.forbidden'));
    }
}
