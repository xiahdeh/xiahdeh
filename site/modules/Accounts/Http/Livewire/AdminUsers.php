<?php

namespace Modules\Accounts\Http\Livewire;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Modules\Accounts\Domain\Actions\ApproveUser;
use Modules\Accounts\Domain\Actions\ChangeUserEmail;
use Modules\Accounts\Domain\Actions\ChangeUserRole;
use Modules\Accounts\Domain\Actions\CreateUser;
use Modules\Accounts\Domain\Actions\DeleteUser;
use Modules\Accounts\Domain\Actions\RejectUser;
use Modules\Accounts\Domain\Actions\SendPasswordLink;
use Modules\Accounts\Domain\Actions\SuspendUser;
use Modules\Accounts\Domain\Enums\MemberStatus;
use Modules\Accounts\Domain\Enums\UserRole;
use Modules\Accounts\Domain\Models\User;
use Modules\Accounts\Domain\Support\Registration;
use Modules\Core\Events\AdminActionPerformed;
use Modules\Core\Support\Concerns\ForAdministrators;
use Modules\Core\Support\Concerns\Paginates;

/**
 * Administration > Users: create an account (a link to choose the password is e-mailed), approve or refuse a request, suspend
 * (with a reason the person reads), change the role or the sign-in e-mail, send a password link, delete. Every rule is in an Action.
 */
#[Layout('core::layouts.app')]
class AdminUsers extends Component
{
    use ForAdministrators;
    use Paginates;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Filter on the status of the account: "" (all) or a MemberStatus value. */
    #[Url(as: 'statut', except: '')]
    public string $status = '';

    public bool $creating = false;

    public string $newName = '';

    public string $newEmail = '';

    public string $newRole = 'member';

    /** The account an action is being prepared for (reason to write, new address to type), and which action. */
    public ?int $askId = null;

    public string $askAction = '';

    public string $reason = '';

    public string $newMail = '';

    public function mount(): void
    {
        $this->normalizePaging();
        if (MemberStatus::tryFrom($this->status) === null) {
            $this->status = '';
        }
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function updatedStatus(): void
    {
        $this->page = 1;
        if (MemberStatus::tryFrom($this->status) === null) {
            $this->status = '';
        }
    }

    private function other(int $id): User
    {
        $user = User::query()->findOrFail($id);
        if ($user->is(auth()->user())) {
            throw ValidationException::withMessages(['search' => __('You cannot do this on your own account.')]);
        }

        return $user;
    }

    /** Opens the little form under an account: the reason of a refusal or suspension, or the new e-mail address. */
    public function ask(int $id, string $action): void
    {
        abort_unless(in_array($action, ['reject', 'suspend', 'email'], true), 422);
        $this->other($id);
        $this->askId = $id;
        $this->askAction = $action;
        $this->reset('reason', 'newMail');
        $this->resetValidation();
    }

    public function cancelAsk(): void
    {
        $this->reset('askId', 'askAction', 'reason', 'newMail');
        $this->resetValidation();
    }

    /** What was typed for this account's form (nothing when the action was not prepared for it). */
    private function reasonFor(int $id): ?string
    {
        if ($this->askId !== $id) {
            return null;
        }
        $this->validate(['reason' => ['nullable', 'string', 'max:500']], attributes: ['reason' => __('reason')]);

        return trim($this->reason) === '' ? null : trim($this->reason);
    }

    public function create(CreateUser $createUser): void
    {
        $data = $this->validate([
            'newName' => ['required', 'string', 'max:160'],
            'newEmail' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'newRole' => ['required', Rule::enum(UserRole::class)],
        ], attributes: ['newName' => __('name'), 'newEmail' => __('e-mail'), 'newRole' => __('role')]);

        $createUser(auth()->user(), $data['newName'], $data['newEmail'], UserRole::from($data['newRole']));

        $this->reset('creating', 'newName', 'newEmail');
        $this->newRole = 'member';
        $this->dispatch('toast', message: __('Account created. A link to choose the password was sent.'), type: 'success');
    }

    public function approve(int $id, ApproveUser $approve): void
    {
        $approve(auth()->user(), $this->other($id));
        $this->dispatch('toast', message: __('Account approved. The person was told by e-mail.'), type: 'success');
    }

    public function reject(int $id, RejectUser $reject): void
    {
        $user = $this->other($id);
        $reject(auth()->user(), $user, $this->reasonFor($id));
        $this->cancelAsk();
        $this->dispatch('toast', message: __('Account refused. The person was told by e-mail.'), type: 'success');
    }

    public function toggleRegistration(): void
    {
        $this->administratorsOnly();
        $open = ! Registration::isOpen();
        Registration::set($open);
        event(new AdminActionPerformed(auth()->user(), $open ? 'registration.opened' : 'registration.closed', 'setting', 0, Registration::SETTING, []));
        $this->dispatch('toast', message: $open ? __('Registrations are open: every new account waits for your approval.') : __('Registrations are closed.'), type: 'success');
    }

    public function toggleSuspension(int $id, SuspendUser $suspend): void
    {
        $user = $this->other($id);
        $status = $suspend(auth()->user(), $user, $this->reasonFor($id));
        $this->cancelAsk();
        $this->dispatch('toast', message: __('Status changed: :status', ['status' => $status->label()]), type: 'success');
    }

    public function toggleRole(int $id, ChangeUserRole $changeRole): void
    {
        $role = $changeRole(auth()->user(), $this->other($id));
        $this->dispatch('toast', message: __('Role changed: :role', ['role' => $role->label()]), type: 'success');
    }

    public function sendPasswordLink(int $id, SendPasswordLink $send): void
    {
        $send(auth()->user(), $this->other($id));
        $this->dispatch('toast', message: __('A link to choose a new password was sent.'), type: 'success');
    }

    public function changeEmail(int $id, ChangeUserEmail $change): void
    {
        $user = $this->other($id);
        abort_unless($this->askId === $id && $this->askAction === 'email', 422);
        $this->validate(['newMail' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)]], attributes: ['newMail' => __('e-mail')]);

        $change(auth()->user(), $user, $this->newMail);
        $this->cancelAsk();
        $this->dispatch('toast', message: __('Sign-in e-mail changed. Both addresses were told.'), type: 'success');
    }

    public function delete(int $id, DeleteUser $delete): void
    {
        if (! $delete(auth()->user(), $this->other($id))) {
            $this->dispatch('toast', message: __('The analyses of this account could not be deleted right now, so the account was kept. Try again in a moment.'), type: 'error');

            return;
        }
        $this->dispatch('toast', message: __('Account deleted, with its analyses.'), type: 'success');
    }

    public function render()
    {
        $query = User::query()
            ->when(trim($this->search) !== '', function (Builder $q) {
                $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($this->search)).'%';
                $q->where(fn (Builder $w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like));
            })
            ->when($this->status !== '', fn (Builder $q) => $q->where('status', $this->status))
            ->orderBy('id');

        $total = $query->count();
        $this->clampPage($total);

        $counts = User::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('accounts::livewire.admin-users', [
            'users' => $query->forPage($this->page, $this->perPage)->get(),
            'total' => $total,
            'registrationOpen' => Registration::isOpen(),
            'counts' => $counts,
        ])->title(__('Users'));
    }
}
