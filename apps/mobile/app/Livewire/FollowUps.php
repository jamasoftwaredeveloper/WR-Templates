<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\Format;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\WithPagination;
use Wr\Core\Enums\Permission;
use Wr\Core\Models\FollowUp;

class FollowUps extends Page
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $view = 'due';

    protected function permitted(): ?Permission
    {
        return Permission::OperationsView;
    }

    public function updating(string $property): void
    {
        if (in_array($property, ['search', 'view'], true)) {
            $this->resetPage();
        }
    }

    #[On('data-synced')]
    public function refreshData(): void
    {
        //
    }

    public function render()
    {
        $today = Format::todayString();

        $records = FollowUp::query()
            ->with(['invoice.company', 'project.company', 'project.building', 'user'])
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where('note', 'like', '%'.trim($this->search).'%'))
            ->when($this->view === 'due', fn (Builder $query) => $query->whereNotNull('next_follow_up_on')->orderBy('next_follow_up_on'))
            ->when($this->view !== 'due', fn (Builder $query) => $query->orderByDesc('followed_up_on'))
            ->orderByDesc('id')
            ->paginate(25);

        return view('livewire.follow-ups', ['records' => $records, 'today' => $today])->title(\App\Support\Navigation::label('follow-ups'));
    }
}
