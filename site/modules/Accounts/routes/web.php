<?php

use Illuminate\Support\Facades\Route;
use Modules\Accounts\Http\Controllers\ConfirmEmailController;
use Modules\Accounts\Http\Controllers\LogoutController;
use Modules\Accounts\Http\Livewire\AccountPage;
use Modules\Accounts\Http\Livewire\AdminUsers;
use Modules\Accounts\Http\Livewire\ForgotPassword;
use Modules\Accounts\Http\Livewire\Login;
use Modules\Accounts\Http\Livewire\Register;
use Modules\Accounts\Http\Livewire\ResetPassword;

// Guests. There is no public registration: the administrator creates the accounts.
Route::middleware('guest')->group(function () {
    Route::get('/connexion', Login::class)->name('login');
    Route::get('/inscription', Register::class)->name('register');
    Route::get('/mot-de-passe/oublie', ForgotPassword::class)->name('password.request');
    Route::get('/mot-de-passe/reinitialiser/{token}', ResetPassword::class)->name('password.reset');
});

Route::post('/deconnexion', LogoutController::class)->middleware('auth')->name('logout');

Route::middleware(['auth', 'member'])->group(function () {
    Route::get('/compte', AccountPage::class)->name('account.settings');
    Route::get('/compte/email/{token}', ConfirmEmailController::class)->middleware('throttle:10,1')->where('token', '[A-Za-z0-9]{40}')->name('account.email.confirm');
    Route::get('/administration/utilisateurs', AdminUsers::class)->middleware('can:administer')->name('admin.users');
});
