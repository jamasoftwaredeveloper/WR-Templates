<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Forms\FormSchema;
use App\Support\RecordWriter;
use Livewire\Attributes\Locked;
use Wr\Core\Sync\Operation;

/** Modal create/edit flow for forms described by a FormSchema. */
trait EditsRecord
{
    public bool $open = false;

    public bool $viewing = false;

    #[Locked]
    public ?string $editing = null;

    #[Locked]
    public array $original = [];

    public array $form = [];

    abstract protected function schema(): FormSchema;

    /** @return array<string, mixed> */
    protected function fixedValues(): array
    {
        return [];
    }

    protected function prepare(array $data): array
    {
        return $data;
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $schema = $this->schema();

        $allowed = $this->attempt(function () use ($schema): true {
            app(RecordWriter::class)->authorize($schema->entity, Operation::Create);

            return true;
        });

        if ($allowed === null) {
            return;
        }

        $this->editing = null;
        $this->viewing = false;
        $this->form = [...$schema->defaults(), ...$this->newDefaults()];
        $this->original = $this->form;
        $this->open = true;
    }

    protected function newDefaults(): array
    {
        return [];
    }

    public function view(string $id): void
    {
        $this->openRecord($id, true);
    }

    public function edit(string $id): void
    {
        $this->openRecord($id, false);
    }

    protected function openRecord(string $id, bool $viewing): void
    {
        $this->resetErrorBag();
        $schema = $this->schema();
        $record = $this->attempt(fn () => $this->scoped($id));

        if ($record === null) {
            return;
        }

        $this->editing = $record->id;
        $this->viewing = $viewing;
        $this->form = $this->original = $schema->fill($record);
        $this->open = true;
    }

    protected function scoped(string $id)
    {
        return $this->schema()->entity->model()::query()->where($this->fixedValues())->findOrFail($id);
    }

    public function close(): void
    {
        $this->resetErrorBag();
        $this->open = false;
        $this->viewing = false;
        $this->editing = null;
        $this->form = [];
        $this->original = [];
    }

    public function save(): void
    {
        if ($this->viewing) {
            return;
        }

        $schema = $this->schema();

        $saved = $this->write(function (RecordWriter $writer) use ($schema) {
            $data = $this->prepare([...$schema->toDomain($this->form, $this->editing !== null), ...$this->fixedValues()]);

            if ($this->editing !== null) {
                $this->scoped($this->editing);

                // Leave untouched fields alone in case a sync updated them while the form was open.
                foreach ($this->original as $field => $value) {
                    if (($this->form[$field] ?? null) == $value && ! array_key_exists($field, $this->fixedValues())) {
                        unset($data[$field]);
                    }
                }
            }

            return $writer->save($schema->entity, $data, $this->editing);
        });

        if ($saved !== null) {
            $this->close();
            $this->notify(__('ui.saved'));
            $this->afterWrite();
        }
    }

    public function delete(string $id): void
    {
        $entity = $this->schema()->entity;

        $outcome = $this->write(function (RecordWriter $writer) use ($entity, $id) {
            $this->scoped($id);

            return $writer->remove($entity, $id);
        });

        if ($outcome !== null) {
            $this->close();
            $this->notify($outcome->label());
            $this->afterWrite();
        }
    }

    protected function afterWrite(): void
    {
        //
    }
}
