<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use App\Services\PasswordService;
use Illuminate\Database\Seeder;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Models\Role;

/** Local super admin so the first install can sign in without extra commands. */
class DefaultAdminSeeder extends Seeder
{
    public const EMAIL = 'admin@wr.local';

    public const PASSWORD = 'Admin12345';

    public const NAME = 'Administrador';

    public function run(PasswordService $passwords): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $role = Role::query()->where('key', DefaultRole::SuperAdmin->value)->first();

        if ($role === null) {
            return;
        }

        $user = User::withTrashed()->where('email', self::EMAIL)->first();

        if ($user === null) {
            $user = User::query()->create([
                'name' => self::NAME,
                'email' => self::EMAIL,
                'locale' => 'es',
                'is_active' => true,
            ]);
        } elseif ($user->trashed()) {
            $user->restore();
            $user->update(['is_active' => true]);
        }

        if (! $user->roleAssignments()->where('role_id', $role->id)->exists()) {
            $user->roleAssignments()->create(['role_id' => $role->id]);
        }

        if ($user->credential === null) {
            $passwords->set($user, self::PASSWORD);
        }
    }
}
