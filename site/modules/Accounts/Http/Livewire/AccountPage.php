<?php

namespace Modules\Accounts\Http\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Accounts\Domain\Actions\DeleteAccount;
use Modules\Accounts\Domain\Actions\ExportAccount;
use Modules\Accounts\Domain\Actions\RequestEmailChange;
use Modules\Accounts\Domain\Models\EmailChange;
use Modules\Core\Support\Attempts;

/** Settings > My account: name, sign-in e-mail (confirmed from the new address), sign-in code, download my data, delete my account. The password is asked again for every sensitive step. */
#[Layout('core::layouts.app')]
class AccountPage extends Component
{
    public string $name = '';

    public string $newEmail = '';

    public string $emailPassword = '';

    public string $twoFactorPassword = '';

    public string $exportPassword = '';

    public string $deletePassword = '';

    public bool $confirmDelete = false;

    public function mount(): void
    {
        $this->name = auth()->user()->name;
    }

    public function save(): void
    {
        $this->validate(['name' => ['required', 'string', 'max:160']]);
        auth()->user()->update(['name' => trim($this->name)]);
        $this->dispatch('toast', message: __('Saved.'), type: 'success');
    }

    public function requestEmailChange(RequestEmailChange $request): void
    {
        $this->resetErrorBag();
        $request(auth()->user(), $this->newEmail, $this->emailPassword);
        $this->reset(['newEmail', 'emailPassword']);
        $this->dispatch('toast', message: __('Check your inbox: we sent a link to your new address.'), type: 'success');
    }

    public function cancelEmailChange(RequestEmailChange $request): void
    {
        $request->cancel(auth()->user());
    }

    /** Turns the sign-in code by e-mail on, or off (the password is asked to turn it off). Administrators always have it. */
    public function setTwoFactor(bool $enabled): void
    {
        $user = auth()->user();
        abort_if($user->isAdministrator(), 403);

        if (! $enabled) {
            $this->resetErrorBag();
            Attempts::checkPassword($user, $this->twoFactorPassword, 'twoFactorPassword');
            $this->reset('twoFactorPassword');
        }

        $user->forceFill(['two_factor_email' => $enabled])->save();
        $this->dispatch('toast', message: $enabled ? __('A code will be sent by e-mail at every sign-in.') : __('The sign-in code is turned off.'), type: 'success');
    }

    public function export(ExportAccount $export)
    {
        $this->resetErrorBag();
        $data = $export(auth()->user(), $this->exportPassword);
        $this->reset('exportPassword');

        return response()->streamDownload(
            fn () => print json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'xiahdeh-my-data-'.now()->format('Ymd').'.json',
            ['Content-Type' => 'application/json'],
        );
    }

    public function delete(DeleteAccount $delete)
    {
        $this->resetErrorBag();
        if (! $this->confirmDelete) {
            throw ValidationException::withMessages(['confirmDelete' => __('Tick the box to confirm.')]);
        }
        $delete(auth()->user(), $this->deletePassword);

        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
        session()->flash('toast', __('Your account has been deleted.'));

        return $this->redirectRoute('login');
    }

    public function render()
    {
        $user = auth()->user();

        return view('accounts::livewire.account-page', [
            'isAdministrator' => $user->isAdministrator(),
            'twoFactor' => $user->two_factor_email,
            'pendingEmail' => EmailChange::query()->where('user_id', $user->id)->where('expires_at', '>', now())->value('new_email'),
        ])->title(__('My account'));
    }
}
