<?php

use App\Http\Controllers\BackgroundJobController;
use App\Http\Controllers\DashboardReportController;
use App\Http\Controllers\SheetTransferController;
use App\Http\Middleware\RequireSession;
use App\Livewire;
use App\Support\Navigation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(Auth::check() ? Navigation::home() : route('login')))->name('home');

Route::livewire('login', Livewire\Login::class)->name('login');

Route::middleware(RequireSession::class)->group(function (): void {
    Route::livewire('dashboard', Livewire\Dashboard::class)->name('dashboard');
    Route::get('dashboard/report.xlsx', [DashboardReportController::class, 'excel'])->name('dashboard.excel');
    Route::get('dashboard/report.pdf', [DashboardReportController::class, 'pdf'])->name('dashboard.pdf');
    Route::redirect('invoices', '/projects');
    Route::redirect('invoices/new', '/projects');
    Route::redirect('pending-payment', '/projects');
    Route::redirect('payments', '/projects');
    Route::redirect('follow-ups', '/projects');
    Route::livewire('projects', Livewire\Projects::class)->name('projects');
    Route::livewire('avalon', Livewire\SheetRows::class)->name('avalon');
    Route::livewire('brookfield', Livewire\SheetRows::class)->name('brookfield');
    Route::get('sheets/{sheet}/template', [SheetTransferController::class, 'template'])->name('sheets.template');
    Route::get('sheets/{sheet}/export', [SheetTransferController::class, 'export'])->name('sheets.export');
    Route::get('jobs/{job}', [BackgroundJobController::class, 'show'])->whereUuid('job')->name('jobs.show');
    Route::get('jobs/{job}/download', [BackgroundJobController::class, 'download'])->whereUuid('job')->name('jobs.download');
    Route::get('invoices/{invoice}', fn () => redirect()->route('projects'))->whereUuid('invoice');
    Route::livewire('catalogs/{catalog?}', Livewire\Catalogs::class)->name('catalogs');
    Route::livewire('menus', Livewire\Menus::class)->name('menus');
    Route::livewire('users', Livewire\Users::class)->name('users');
    Route::livewire('roles', Livewire\Roles::class)->name('roles');
    Route::livewire('account', Livewire\Account::class)->name('account');
});
