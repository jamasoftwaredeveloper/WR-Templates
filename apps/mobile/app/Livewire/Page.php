<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Models\User;
use App\Support\RecordWriter;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Wr\Core\Domain\DomainRuleException;
use Wr\Core\Enums\Permission;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Operation;

abstract class Page extends Component
{
    protected function permitted(): ?Permission
    {
        return null;
    }

    /** Runs on every request, including Livewire updates. */
    public function boot(): void
    {
        $user = $this->user();
        abort_unless($user?->is_active, 403, __('app.forbidden'));

        $permission = $this->permitted();
        abort_if($permission !== null && ! $this->can($permission), 403, __('app.forbidden'));
    }

    public function can(Permission $permission): bool
    {
        return $this->user()?->hasPermission($permission) ?? false;
    }

    public function canWrite(Entity $entity, Operation $operation = Operation::Update): bool
    {
        return $this->can($entity->permissionFor($operation));
    }

    protected function user(): ?User
    {
        $user = Auth::user();

        return $user instanceof User ? $user : null;
    }

    /** Performs a validated write, turning failures into form errors. */
    protected function write(Closure $callback, string $prefix = 'form.'): mixed
    {
        return $this->attempt(function () use ($callback): mixed {
            return $callback(app(RecordWriter::class)) ?? true;
        }, $prefix);
    }

    protected function attempt(Closure $callback, string $prefix = 'form.'): mixed
    {
        $this->resetErrorBag();

        try {
            return $callback();
        } catch (ValidationException $exception) {
            $this->showErrors($exception->errors(), $prefix);
        } catch (DomainRuleException $exception) {
            $this->addError('general', $exception->translated());
        } catch (AuthorizationException) {
            $this->addError('general', __('app.forbidden'));
        } catch (ModelNotFoundException) {
            $this->addError('general', __('ui.record_missing'));
        }

        return null;
    }

    protected function showErrors(array $errors, string $prefix): void
    {
        foreach ($errors as $field => $messages) {
            $key = $field === 'general' ? 'general' : $prefix.$this->errorField((string) $field);

            foreach ((array) $messages as $message) {
                $this->addError($key, (string) $message);
            }
        }
    }

    protected function errorField(string $field): string
    {
        return $field;
    }

    protected function notify(string $message): void
    {
        $this->dispatch('notify', message: $message);
    }
}
