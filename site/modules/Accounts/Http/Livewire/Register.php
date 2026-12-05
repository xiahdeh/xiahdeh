<?php

namespace Modules\Accounts\Http\Livewire;

use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\Registration;
use Modules\Accounts\Mail\NoticeMail;
use Modules\Core\Support\Attempts;
use Modules\Core\Support\Concerns\ChecksHumanity;

/** Ask for an account (only while an administrator keeps registrations open). The account waits for approval and cannot sign in until then. */
#[Layout('core::layouts.guest')]
class Register extends Component
{
    use ChecksHumanity;

    public string $name = '';

    public string $email = '';

    public string $password = '';

    public string $passwordConfirmation = '';

    /** A field real people never see or fill: a robot that fills every field is turned away. */
    public string $website = '';

    public bool $sent = false;

    public function mount(): void
    {
        abort_unless(Registration::isOpen(), 404);
    }

    public function register(): void
    {
        abort_unless(Registration::isOpen(), 404);
        Attempts::limit('register:'.request()->ip(), 5, 3600, 'email');

        if ($this->website !== '') {
            $this->sent = true; // pretends it worked

            return;
        }

        $this->email = mb_strtolower(trim($this->email));
        $this->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'same:passwordConfirmation', Password::defaults()],
            'passwordConfirmation' => ['required'],
        ], attributes: ['name' => __('name'), 'email' => __('e-mail'), 'password' => __('password'), 'passwordConfirmation' => __('password confirmation')]);
        if (! $this->humanVerified()) {
            return;
        }

        $user = new User(['name' => trim($this->name), 'email' => $this->email, 'password' => $this->password]);
        $user->forceFill(['role' => UserRole::Member, 'status' => MemberStatus::Pending, 'locale' => app()->getLocale()])->save();

        // The administrator is told; the person waits for the approval e-mail.
        Mail::to((string) config('xiahdeh.support_email'))->send(new NoticeMail(
            __('New account waiting for approval'),
            [__(':name (:email) asked for an account.', ['name' => $user->name, 'email' => $user->email]), __('Approve or refuse it in Administration > Users.')],
            __('Open the users'),
            route('admin.users'),
        ));

        $this->reset('password', 'passwordConfirmation');
        $this->sent = true;
    }

    public function render()
    {
        return view('accounts::livewire.register')->title(__('Create an account'));
    }
}
