<?php

use Illuminate\Support\Facades\Route;
use Modules\Core\Http\Controllers\HomeController;
use Modules\Core\Http\Controllers\SectionController;

Route::get('/', HomeController::class)->name('home');

// Sections made of tabs that modules contribute to (Core\Support\Tabs).
Route::middleware(['auth', 'member'])->group(function () {
    Route::get('/reglages', SectionController::class)->defaults('group', 'settings')->name('settings');
    Route::get('/administration', SectionController::class)->defaults('group', 'admin')->middleware(['can:moderate'])->name('administration');
});
