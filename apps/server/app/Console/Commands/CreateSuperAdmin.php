<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\SessionService;
use App\Services\UserService;
use App\Sync\ChangeLedger;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Wr\Core\Enums\DefaultRole;
use Wr\Core\Models\Role;
use Wr\Core\Validation\UserRules;
use Wr\Core\Validation\Validate;

class CreateSuperAdmin extends Command
{
    protected $signature = 'wr:create-super-admin {email} {name} {--locale=es}';

    protected $description = 'Create a super admin account';

    public function handle(ChangeLedger $ledger, SessionService $sessions): int
    {
        $role = Role::query()->where('key', DefaultRole::SuperAdmin->value)->first();

        if ($role === null) {
            $this->error('Run "php artisan db:seed" first.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password');
        $check = Validator::make(['password' => $password], ['password' => ['required', ...UserService::passwordRules()]]);

        if ($check->fails()) {
            $this->error($check->errors()->first());

            return self::FAILURE;
        }

        try {
            $ledger->record(function () use ($role, $password, $sessions): void {
                $valid = Validate::run([
                    'name' => $this->argument('name'),
                    'email' => mb_strtolower(trim($this->argument('email'))),
                    'locale' => $this->option('locale'),
                    'role_ids' => [$role->id],
                ], UserRules::rules());

                $user = User::query()->create(Arr::except($valid, ['role_ids']));
                $user->roleAssignments()->create(['role_id' => $role->id]);
                $sessions->setPassword($user, $password);
            });
        } catch (ValidationException $exception) {
            $this->error(collect($exception->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->info('Super admin created.');

        return self::SUCCESS;
    }
}
