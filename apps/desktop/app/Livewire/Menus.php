<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Support\Navigation;
use Illuminate\Support\Facades\Validator;
use Wr\Core\Enums\Permission;
use Wr\Core\Validation\Validate;

class Menus extends Page
{
    /** @var array<string, string> */
    public array $labels = [];

    protected function permitted(): ?Permission
    {
        return Permission::CatalogsManage;
    }

    public function mount(): void
    {
        $this->fillLabels();
    }

    public function save(): void
    {
        $saved = $this->attempt(function (): true {
            $rules = [];

            $attributes = [];

            foreach (Navigation::editableKeys() as $key) {
                $rules['labels.'.$key] = ['required', 'string', 'max:80'];
                $attributes['labels.'.$key] = Navigation::defaultLabel($key);
            }

            $data = Validate::normalize(['labels' => $this->labels]);
            $valid = Validator::make($data, $rules, [], $attributes)->validate();
            Navigation::save($valid['labels']);

            return true;
        }, '');

        if ($saved) {
            session()->flash('notify', __('ui.menus.saved'));
            $this->redirectRoute('menus');
        }
    }

    public function restore(): void
    {
        Navigation::restore();
        session()->flash('notify', __('ui.menus.restored'));
        $this->redirectRoute('menus');
    }

    public function render()
    {
        $items = [];

        foreach (Navigation::editableKeys() as $key) {
            $items[$key] = [
                'default' => Navigation::defaultLabel($key),
                'hint' => __('ui.menus.hints.'.$key),
            ];
        }

        return view('livewire.menus', ['items' => $items])->title(Navigation::label('menus'));
    }

    private function fillLabels(): void
    {
        $this->labels = [];

        foreach (Navigation::editableKeys() as $key) {
            $this->labels[$key] = Navigation::label($key);
        }
    }
}
