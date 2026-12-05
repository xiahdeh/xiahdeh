<?php

use Illuminate\Support\Facades\Route;
use Modules\Scans\Http\Controllers\VisitorScanController;
use Modules\Scans\Http\Livewire\NewScan;
use Modules\Scans\Http\Livewire\ReportSettingsPage;
use Modules\Scans\Http\Livewire\ScanCompare;
use Modules\Scans\Http\Livewire\ScanList;
use Modules\Scans\Http\Livewire\ScanShow;
use Modules\Scans\Http\Livewire\ScheduleList;
use Modules\Scans\Http\Livewire\VisitorScanShow;

Route::middleware(['auth', 'member'])->group(function () {
    Route::get('/analyse', NewScan::class)->name('scans.create');
    Route::get('/analyses', ScanList::class)->defaults('scope', 'all')->name('scans.all');           // administrators only (checked by the component)
    Route::get('/mes-analyses', ScanList::class)->name('scans.index');
    Route::get('/analyses/comparer', ScanCompare::class)->name('scans.compare');
    Route::get('/analyses/{id}', ScanShow::class)->where('id', '[0-9a-f]{32}')->name('scans.show');
    Route::get('/plannings', ScheduleList::class)->name('schedules.index');
    Route::get('/compte/rapports', ReportSettingsPage::class)->middleware('can:administer')->name('scans.settings');
});

// Visitors (no account): the form framed on www.xiahdeh.com, then the result page, reached by the scan's secret token.
Route::middleware('embeddable:turnstile')->group(function () {
    Route::get('/scanner', [VisitorScanController::class, 'create'])->name('visitor.form');
    Route::post('/scanner', [VisitorScanController::class, 'store'])->name('visitor.store');
});
Route::get('/rapport/{token}', VisitorScanShow::class)->middleware('embeddable')->where('token', '[0-9a-f]{32}')->name('visitor.show');
