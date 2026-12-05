<?php

use Illuminate\Support\Facades\Route;
use Modules\Admin\Http\Controllers\UpdateAdvanceController;
use Modules\Admin\Http\Livewire\JournalPage;
use Modules\Admin\Http\Livewire\SystemPage;

// System (with the updates) and the journal of the Administration (administrators only). The working tabs come from the other modules.
Route::middleware(['auth', 'member', 'can:administer'])->get('/administration/systeme', SystemPage::class)->name('admin.system');
// "Install now": the next step of the update that is waiting (the page calls it once per step; bootstrap/app.php keeps it open in maintenance).
Route::middleware(['auth', 'member', 'can:administer'])->post('/administration/systeme/avancer', UpdateAdvanceController::class)->name('admin.updates.advance');
// The updates are part of the System page; the old address (and the links of old e-mails) lead there.
Route::redirect('/administration/mises-a-jour', '/administration/systeme')->name('admin.updates');
Route::middleware(['auth', 'member', 'can:administer'])->get('/administration/journal', JournalPage::class)->name('admin.journal');
