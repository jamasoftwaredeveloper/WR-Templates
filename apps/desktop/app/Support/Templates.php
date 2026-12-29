<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Template;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Wr\Core\Models\Project;
use Wr\Core\Models\SheetRow;
use Wr\Core\Validation\CatalogScope;

final class Templates
{
    public const SHEETS = ['projects', 'avalon', 'brookfield'];

    /** @var array<string, string> */
    private static array $active = [];

    public static function sheets(): array
    {
        return self::SHEETS;
    }

    public static function activate(Template $template): void
    {
        self::$active[$template->sheet] = $template->id;
        CatalogScope::bind(null, $template->id);
    }

    public static function current(string $sheet): ?Template
    {
        $id = self::$active[$sheet] ?? self::sessionValue('templates.'.$sheet);

        if (! is_string($id) || ! Schema::hasTable('templates')) {
            return null;
        }

        return Template::query()->where('sheet', $sheet)->find($id);
    }

    public static function select(Template $template): void
    {
        session(['templates.'.$template->sheet => $template->id]);
        self::bind($template->sheet);
    }

    public static function leave(string $sheet): void
    {
        session()->forget('templates.'.$sheet);
        CatalogScope::clear();
    }

    public static function bind(?string $sheet = null): void
    {
        $sheet ??= self::sheetFromRoute() ?? self::sessionValue('active_sheet');

        if ($sheet === null || ! in_array($sheet, self::SHEETS, true)) {
            CatalogScope::bind(null, null);

            return;
        }

        self::putSession('active_sheet', $sheet);
        CatalogScope::bind(null, self::current($sheet)?->id);
    }

    private static function sessionValue(string $key): mixed
    {
        try {
            return session($key);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function putSession(string $key, mixed $value): void
    {
        try {
            session([$key => $value]);
        } catch (\Throwable) {
        }
    }

    public static function bindInvoice(?string $invoiceId): void
    {
        if ($invoiceId === null) {
            $sheet = request()->query('sheet', session('invoice_sheet', 'projects'));
            $sheet = in_array($sheet, self::SHEETS, true) ? $sheet : 'projects';
            session(['invoice_sheet' => $sheet]);
            self::bind($sheet);

            return;
        }

        $templateId = DB::table('invoices')->where('id', $invoiceId)->value('template_id');
        $template = is_string($templateId) ? Template::query()->find($templateId) : null;

        if ($template) {
            self::select($template);
            session(['invoice_sheet' => $template->sheet === 'projects' ? 'projects' : $template->sheet]);
        }
    }

    /** @return list<Template> */
    public static function list(string $sheet): array
    {
        if (! Schema::hasTable('templates')) {
            return [];
        }

        return Template::query()->where('sheet', $sheet)->orderByDesc('year')->get()->all();
    }

    public static function create(string $sheet, int $year, ?string $label = null): Template
    {
        abort_unless(in_array($sheet, self::SHEETS, true), 404);

        if ($year < 2000 || $year > 2100) {
            throw ValidationException::withMessages(['year' => __('ui.templates.invalid_year')]);
        }

        if (Template::query()->where('sheet', $sheet)->where('year', $year)->exists()) {
            throw ValidationException::withMessages(['year' => __('ui.templates.duplicate_year')]);
        }

        return Template::query()->create([
            'sheet' => $sheet,
            'year' => $year,
            'label' => trim((string) $label) !== '' ? trim((string) $label) : Navigation::label($sheet).' '.$year,
        ]);
    }

    public static function retire(Template $template): void
    {
        DB::transaction(function () use ($template): void {
            $rows = $template->sheet === 'projects' ? Project::withoutGlobalScopes() : SheetRow::withoutGlobalScopes();
            $rows->where('template_id', $template->id)->get()->each->delete();
            $template->delete();
        });

        if (self::current($template->sheet)?->id === $template->id) {
            self::leave($template->sheet);
        }
    }

    public static function rename(Template $template, string $label): void
    {
        $label = trim($label);

        if ($label === '') {
            throw ValidationException::withMessages(['label' => __('validation.required', ['attribute' => __('ui.templates.name')])]);
        }

        $template->update(['label' => mb_substr($label, 0, 80)]);
    }

    public static function defaultLabel(string $sheet, int $year): string
    {
        return Navigation::label($sheet).' '.$year;
    }

    public static function sheetFromRoute(): ?string
    {
        $name = request()->route()?->getName() ?? '';

        return match (true) {
            str_starts_with($name, 'projects') => 'projects',
            str_starts_with($name, 'avalon') => 'avalon',
            str_starts_with($name, 'brookfield') => 'brookfield',
            default => null,
        };
    }
}
