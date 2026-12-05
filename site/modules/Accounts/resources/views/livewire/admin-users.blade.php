@php use Modules\Accounts\Domain\Enums\MemberStatus; use Modules\Accounts\Domain\Enums\UserRole; use Modules\Core\Support\Format; @endphp
<div class="stack">
    <x-ui::section :title="__('Administration')" :subtitle="__('Manage who can sign in.')" group="admin">
    </x-ui::section>

    <div class="row row--between">
        <div class="input-group admin__search">
            <x-ui::icon name="magnifying-glass" />
            <input class="input" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Name or e-mail…') }}" aria-label="{{ __('Search a user') }}">
        </div>
        <x-ui::button icon="plus" wire:click="$toggle('creating')">{{ __('Add a user') }}</x-ui::button>
    </div>
    @error('search')<x-ui::alert tone="warning">{{ $message }}</x-ui::alert>@enderror

    <x-ui::card :title="__('Registrations')" icon="user-plus">
        <div class="row row--between">
            <p>{{ $registrationOpen ? __('Open: anybody can ask for an account, it waits for your approval.') : __('Closed: only you create accounts.') }}</p>
            <x-ui::button variant="outline" wire:click="toggleRegistration" target="toggleRegistration">{{ $registrationOpen ? __('Close registrations') : __('Open registrations') }}</x-ui::button>
        </div>
    </x-ui::card>

    @if ($creating)
        <x-ui::card :title="__('New user')" icon="user-plus">
            <form method="post" wire:submit="create" class="stack" novalidate>
                <div class="form-grid">
                    <x-ui::field :label="__('Name')" name="newName" wire:model="newName" autocomplete="off" required />
                    <x-ui::field type="email" :label="__('E-mail')" name="newEmail" wire:model="newEmail" autocomplete="off" required />
                    <x-ui::field type="select" :label="__('Role')" name="newRole" wire:model="newRole" :options="collect(UserRole::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all()" />
                </div>
                <p class="muted small">{{ __('The user receives a link to choose a password.') }}</p>
                <div><x-ui::button type="submit" target="create">{{ __('Create the account') }}</x-ui::button></div>
            </form>
        </x-ui::card>
    @endif

    <div class="row admin__filters" role="group" aria-label="{{ __('Filter by status') }}">
        <button type="button" class="chip {{ $status === '' ? 'chip--solid' : 'chip--primary' }}" wire:click="$set('status', '')" aria-pressed="{{ $status === '' ? 'true' : 'false' }}">{{ __('All users') }} · {{ $counts->sum() }}</button>
        @foreach (MemberStatus::cases() as $case)
            @if (($counts[$case->value] ?? 0) > 0 || $status === $case->value)
                <button type="button" class="chip {{ $status === $case->value ? 'chip--solid' : 'chip--primary' }}" wire:click="$set('status', '{{ $case->value }}')" aria-pressed="{{ $status === $case->value ? 'true' : 'false' }}">{{ $case->label() }} · {{ $counts[$case->value] ?? 0 }}</button>
            @endif
        @endforeach
    </div>

    <x-ui::card>
        @forelse ($users as $user)
            <div class="admin__row admin__row--users" wire:key="usr-{{ $user->id }}">
                <x-ui::pro :name="$user->name" :meta="$user->email" />
                <div class="admin__meta">
                    <span class="chip">{{ $user->status->label() }}</span>
                    @if ($user->isAdministrator())<span class="chip chip--dark">{{ __('Administrator') }}</span>@endif
                    <span class="muted small">{{ Format::date($user->created_at) }}</span>
                </div>
                @unless ($user->is(auth()->user()))
                    <div class="admin__actions">
                        @if (in_array($user->status, [MemberStatus::Pending, MemberStatus::Rejected], true))
                            <x-ui::button size="sm" icon="check" wire:click="approve({{ $user->id }})" target="approve">{{ __('Approve') }}</x-ui::button>
                            @if ($user->status === MemberStatus::Pending)
                                <x-ui::button size="sm" variant="danger" icon="no-symbol" wire:click="ask({{ $user->id }}, 'reject')">{{ __('Refuse') }}</x-ui::button>
                            @endif
                        @else
                            @if ($user->status === MemberStatus::Active)
                                <x-ui::button size="sm" variant="danger" icon="no-symbol" wire:click="ask({{ $user->id }}, 'suspend')">{{ __('Suspend') }}</x-ui::button>
                            @else
                                <x-ui::button size="sm" variant="outline" icon="check" wire:click="toggleSuspension({{ $user->id }})" target="toggleSuspension">{{ __('Reactivate') }}</x-ui::button>
                            @endif
                            <x-ui::button size="sm" variant="secondary" icon="shield-check" wire:click="toggleRole({{ $user->id }})" target="toggleRole">{{ $user->isAdministrator() ? __('Make a user') : __('Make an administrator') }}</x-ui::button>
                        @endif
                        @if ($user->status === MemberStatus::Active)
                            <x-ui::icon-button square icon="key" :label="__('Send a password link')" wire:click="sendPasswordLink({{ $user->id }})" wire:confirm="{{ __('Send this person a link to choose a new password?') }}" />
                        @endif
                        <x-ui::icon-button square icon="envelope" :label="__('Change the sign-in e-mail')" wire:click="ask({{ $user->id }}, 'email')" />
                        <x-ui::button size="sm" variant="danger" icon="trash" wire:click="delete({{ $user->id }})" wire:confirm="{{ __('Delete this account and all its analyses for good?') }}" target="delete">{{ __('Delete') }}</x-ui::button>
                    </div>
                @endunless
            </div>
            @if ($askId === $user->id)
                <form class="admin__ask stack" wire:key="ask-{{ $user->id }}" wire:submit="{{ ['reject' => 'reject', 'suspend' => 'toggleSuspension', 'email' => 'changeEmail'][$askAction] }}({{ $user->id }})" novalidate>
                    @if ($askAction === 'email')
                        <x-ui::field type="email" :label="__('New sign-in e-mail')" name="newMail" wire:model="newMail" autocomplete="off" :hint="__('The old and the new address are both told.')" required />
                    @else
                        <x-ui::field type="textarea" :label="__('Reason (optional)')" name="reason" wire:model="reason" :hint="__('The person reads it in the e-mail they receive.')" />
                    @endif
                    <div class="row">
                        <x-ui::button size="sm" type="submit" :variant="$askAction === 'email' ? 'primary' : 'danger'" target="reject,toggleSuspension,changeEmail">{{ ['reject' => __('Refuse the account'), 'suspend' => __('Suspend the account'), 'email' => __('Change the e-mail')][$askAction] }}</x-ui::button>
                        <x-ui::button size="sm" variant="ghost" wire:click="cancelAsk">{{ __('Cancel') }}</x-ui::button>
                    </div>
                </form>
            @endif
        @empty
            <x-ui::empty :title="__('No user found')" />
        @endforelse
    </x-ui::card>

    <x-ui::pager :page="$page" :per-page="$perPage" :total="$total" />
</div>
