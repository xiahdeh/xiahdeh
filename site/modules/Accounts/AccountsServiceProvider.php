<?php

namespace Modules\Accounts;

use Illuminate\Auth\Events\Login as LoggedIn;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;
use Modules\Accounts\Console\CreateUser;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Http\Livewire\AccountPage;
use Modules\Accounts\Http\Livewire\AdminUsers;
use Modules\Accounts\Http\Livewire\ForgotPassword;
use Modules\Accounts\Http\Livewire\Login;
use Modules\Accounts\Http\Livewire\PasswordForm;
use Modules\Accounts\Http\Livewire\Register;
use Modules\Accounts\Http\Livewire\ResetPassword;
use Modules\Accounts\Http\Middleware\EnsureMemberIsActive;
use Modules\Core\Events\LocaleChanged;
use Modules\Core\Module\ModuleServiceProvider;
use Modules\Core\Support\Locales;
use Modules\Core\Support\Nav;
use Modules\Core\Support\Tabs;

/**
 * Users: sign-in, password, own account, and the list of users in the Administration.
 * Owns the User model; other modules may depend on it (Models/Enums/Contracts/Events only).
 */
class AccountsServiceProvider extends ModuleServiceProvider
{
    public static function slug(): string
    {
        return 'accounts';
    }

    protected function registerModule(): void
    {
        config([
            'auth.providers.users.model' => User::class,
            'auth.defaults.guard' => 'web',
        ]);
    }

    protected function bootModule(): void
    {
        Route::aliasMiddleware('member', EnsureMemberIsActive::class);
        // Changing the password closes the user's other sessions (needs this middleware to take effect).
        app('router')->pushMiddlewareToGroup('web', AuthenticateSession::class);

        // One level of Administration for now, decided by the role alone. "moderate" stays a separate gate
        // so a lighter role can be added later without touching the screens.
        Gate::define('administer', fn (User $user) => $user->canModerate());
        Gate::define('moderate', fn (User $user) => $user->canModerate());

        // The language a user picked follows them: saved when they choose, restored at sign-in.
        Event::listen(LocaleChanged::class, fn (LocaleChanged $event) => $event->user->forceFill(['locale' => $event->locale])->save());
        Event::listen(LoggedIn::class, function (LoggedIn $event): void {
            if (is_string($locale = $event->user->locale ?? null) && Locales::supports($locale)) {
                session()->put('locale', $locale);
            }
        });

        // Strong passwords everywhere; leaked-password lookup only in production (network call).
        Password::defaults(fn () => $this->app->isProduction()
            ? Password::min(10)->letters()->numbers()->uncompromised()
            : Password::min(10)->letters()->numbers());

        foreach ([
            'accounts.login' => Login::class,
            'accounts.register' => Register::class,
            'accounts.forgot-password' => ForgotPassword::class,
            'accounts.reset-password' => ResetPassword::class,
            'accounts.password-form' => PasswordForm::class,
            'accounts.account-page' => AccountPage::class,
            'accounts.admin-users' => AdminUsers::class,
        ] as $name => $class) {
            Livewire::component($name, $class);
        }

        if ($this->app->runningInConsole()) {
            $this->commands([CreateUser::class]);
        }

        $this->app->make(Nav::class)->add('user', 'My account', 'account.settings', 'user-circle', priority: 10, module: 'accounts');
        $tabs = $this->app->make(Tabs::class);
        $tabs->add('settings', 'My account', 'account.settings', priority: 10, module: 'accounts');
        $tabs->add('admin', 'Users', 'admin.users', priority: 10, when: fn () => Gate::allows('administer'), module: 'accounts');
    }
}
