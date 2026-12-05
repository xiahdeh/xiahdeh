<?php

use Illuminate\Support\Facades\Route;
use Modules\Notifications\Http\Livewire\NotificationList;
use Modules\Notifications\Http\Livewire\Preferences;

Route::middleware(['auth', 'member'])->group(function () {
    Route::get('/notifications', NotificationList::class)->name('notifications.index');
    Route::get('/compte/notifications', Preferences::class)->name('notifications.preferences');
});
