<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Models\Template;
use App\Support\Templates;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Wr\Core\Enums\Permission;
use Wr\Core\Sync\Entity;
use Wr\Core\Sync\Operation;

trait UsesYearTemplate
{
    public string $templateYear = '';

    public string $templateLabel = '';

    public bool $renamingTemplate = false;

    #[Url(as: 'tq')]
    public string $templateSearch = '';

    #[Url(as: 'ty')]
    public string $templateYearFilter = '';

    public bool $templateFiltersOpen = false;

    abstract protected function templateSheet(): string;

    public function bootUsesYearTemplate(): void
    {
        Templates::bind($this->templateSheet());

        if (($id = request()->query('template')) && is_string($id)) {
            $template = Template::query()->where('sheet', $this->templateSheet())->find($id);

            if ($template) {
                Templates::select($template);
            }
        }
    }

    public function updatingTemplateSearch(): void
    {
        $this->resetTemplatePage();
    }

    public function updatingTemplateYearFilter(): void
    {
        $this->resetTemplatePage();
    }

    public function clearTemplateFilters(): void
    {
        $this->reset('templateSearch', 'templateYearFilter');
        $this->templateFiltersOpen = false;
        $this->resetTemplatePage();
    }

    public function openTemplate(string $id): void
    {
        $template = Template::query()->where('sheet', $this->templateSheet())->findOrFail($id);
        Templates::select($template);
        $this->redirectRoute($this->templateRoute());
    }

    public function createTemplate(): void
    {
        abort_unless($this->canCreateTemplate(), 403);

        try {
            $template = Templates::create($this->templateSheet(), (int) $this->templateYear, $this->templateLabel ?: null);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->getMessageBag());

            return;
        }

        Templates::select($template);
        $this->redirectRoute($this->templateRoute());
    }

    public function startRenameTemplate(): void
    {
        $template = Templates::current($this->templateSheet());
        abort_unless($template !== null && $this->canCreateTemplate(), 403);
        $this->templateLabel = $template->label;
        $this->renamingTemplate = true;
    }

    public function saveTemplateName(): void
    {
        $template = Templates::current($this->templateSheet());
        abort_unless($template !== null && $this->canCreateTemplate(), 403);

        try {
            Templates::rename($template, $this->templateLabel);
        } catch (ValidationException $exception) {
            $this->setErrorBag($exception->validator->getMessageBag());

            return;
        }

        $this->renamingTemplate = false;
        $this->notify(__('ui.saved'));
    }

    public function leaveTemplate(): void
    {
        Templates::leave($this->templateSheet());
        $this->resetTemplatePage();
        $this->redirectRoute($this->templateRoute());
    }

    public function deleteTemplate(string $id): void
    {
        abort_unless($this->canDeleteTemplate(), 403);

        $template = Template::query()->where('sheet', $this->templateSheet())->findOrFail($id);
        Templates::retire($template);
        $this->notify(__('ui.deleted'));
        $this->redirectRoute($this->templateRoute());
    }

    protected function templateRoute(): string
    {
        return $this->templateSheet() === 'projects' ? 'projects' : $this->templateSheet();
    }

    protected function canCreateTemplate(): bool
    {
        return $this->can(Permission::OperationsEdit);
    }

    protected function canDeleteTemplate(): bool
    {
        $entity = $this->templateSheet() === 'projects' ? Entity::Projects : Entity::SheetRows;

        return $this->canWrite($entity, Operation::Delete);
    }

    /** @return array<string, mixed> */
    protected function templateViewData(): array
    {
        $sheet = $this->templateSheet();
        $current = Templates::current($sheet);

        if ($this->templateYear === '') {
            $this->templateYear = (string) now()->year;
        }

        $years = [];
        $total = 0;
        $templates = new LengthAwarePaginator([], 0, 10);

        if (Schema::hasTable('templates')) {
            $years = Template::query()
                ->where('sheet', $sheet)
                ->orderByDesc('year')
                ->pluck('year')
                ->unique()
                ->mapWithKeys(fn (int $year): array => [(string) $year => (string) $year])
                ->all();
            $total = Template::query()->where('sheet', $sheet)->count();
            $templates = $this->templateQuery($sheet)->paginate(10);
        }

        $filtersActive = $this->templateSearch !== '' || $this->templateYearFilter !== '';

        return [
            'sheet' => $sheet,
            'template' => $current,
            'templates' => $templates,
            'templateYears' => $years,
            'templateTotal' => $total,
            'templateFiltersActive' => $filtersActive,
            'canCreateTemplate' => $this->canCreateTemplate(),
            'canDeleteTemplate' => $this->canDeleteTemplate(),
        ];
    }

    /** @return Builder<Template> */
    protected function templateQuery(string $sheet): Builder
    {
        $search = trim($this->templateSearch);
        $year = $this->templateYearFilter;

        return Template::query()
            ->where('sheet', $sheet)
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('label', 'like', '%'.$search.'%');

                    if (ctype_digit($search)) {
                        $query->orWhere('year', (int) $search);
                    }
                });
            })
            ->when($year !== '' && ctype_digit($year), fn (Builder $query) => $query->where('year', (int) $year))
            ->orderByDesc('year')
            ->orderBy('label');
    }

    protected function resetTemplatePage(): void
    {
        if (method_exists($this, 'resetPage')) {
            $this->resetPage();
        }
    }
}
