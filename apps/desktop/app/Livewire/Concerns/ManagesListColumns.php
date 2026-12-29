<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

trait ManagesListColumns
{
    /** @var list<string> */
    public array $columns = [];

    public bool $columnsOpen = false;

    public bool $filtersOpen = false;

    /** @return list<string> */
    abstract protected function listColumns(): array;

    /** @return list<string> */
    abstract protected function defaultListColumns(): array;

    /** @return list<string> */
    abstract protected function lockedListColumns(): array;

    abstract protected function columnsSessionKey(): string;

    public function mountListColumns(): void
    {
        $this->columns = $this->storedListColumns();
    }

    public function toggleColumn(string $column): void
    {
        if (! in_array($column, $this->listColumns(), true) || in_array($column, $this->lockedListColumns(), true)) {
            return;
        }

        $this->columns = in_array($column, $this->columns, true)
            ? array_values(array_filter($this->columns, fn (string $item): bool => $item !== $column))
            : [...$this->columns, $column];

        $this->rememberListColumns();
    }

    public function moveColumn(string $column, int $direction): void
    {
        $index = array_search($column, $this->columns, true);

        if ($index === false) {
            return;
        }

        $target = $index + ($direction < 0 ? -1 : 1);

        if (! isset($this->columns[$target])) {
            return;
        }

        [$this->columns[$index], $this->columns[$target]] = [$this->columns[$target], $this->columns[$index]];
        $this->columns = array_values($this->columns);
        $this->rememberListColumns();
    }

    public function resetColumns(): void
    {
        $this->columns = $this->defaultListColumns();
        $this->rememberListColumns();
    }

    /** @return list<string> */
    protected function storedListColumns(): array
    {
        $stored = session($this->columnsSessionKey());

        return $this->normalizedListColumns(is_array($stored) ? $stored : $this->defaultListColumns());
    }

    /** @param  list<mixed>  $columns
     *  @return list<string>
     */
    protected function normalizedListColumns(array $columns): array
    {
        $allowed = $this->listColumns();
        $valid = array_values(array_unique(array_filter($columns, fn ($column): bool => is_string($column) && in_array($column, $allowed, true))));

        foreach (array_reverse($this->lockedListColumns()) as $locked) {
            if (! in_array($locked, $valid, true)) {
                array_unshift($valid, $locked);
            }
        }

        return $valid !== [] ? $valid : $this->defaultListColumns();
    }

    protected function rememberListColumns(): void
    {
        $this->columns = $this->normalizedListColumns($this->columns);
        session([$this->columnsSessionKey() => $this->columns]);
    }

    protected function refreshListColumns(): void
    {
        $this->columns = $this->normalizedListColumns($this->columns !== [] ? $this->columns : $this->storedListColumns());
    }
}
