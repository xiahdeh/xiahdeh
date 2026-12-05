<div class="stack">
    <div class="page__head">
        <div class="page__title">
            <h1>{{ __('Notifications') }}</h1>
            <p class="page__subtitle">{{ __('What happened to your analyses, and the news of the application.') }}</p>
        </div>
        <div class="row">
            @if ($unread)
                <x-ui::button variant="secondary" size="sm" icon="envelope-open" wire:click="markAllRead" target="markAllRead">{{ __('Mark all as read') }}</x-ui::button>
            @endif
            @if ($items->contains(fn ($item) => $item->read_at))
                <x-ui::button variant="secondary" size="sm" icon="envelope" wire:click="markAllUnread" target="markAllUnread">{{ __('Mark all as unread') }}</x-ui::button>
            @endif
            <a class="icon-btn" href="{{ route('notifications.preferences') }}" wire:navigate title="{{ __('Notification settings') }}" aria-label="{{ __('Notification settings') }}"><x-ui::icon name="cog-6-tooth" /></a>
            @if ($items->isNotEmpty())
                {{-- The destructive action is tucked away in a menu, apart from "Mark all as read", and asks to confirm (CER-09) --}}
                <div class="dropdown" x-data="dropdown" x-on:click.outside="close" x-on:keydown.escape.window="escape">
                    <button type="button" class="icon-btn" x-ref="trigger" x-on:click="toggle" x-bind:aria-expanded="open" aria-haspopup="true" title="{{ __('More actions') }}" aria-label="{{ __('More actions') }}"><x-ui::icon name="ellipsis-horizontal" /></button>
                    <div class="dropdown__panel" x-cloak x-show="open" role="menu">
                        <button type="button" role="menuitem" class="dropdown__item dropdown__item--danger" wire:click="deleteAll" wire:confirm="{{ __('Delete all your notifications?') }}" x-on:click="close"><x-ui::icon name="trash" />{{ __('Delete all') }}</button>
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- The team's own notifications (updates, security notices) apart from the personal ones --}}
    @if ($team)
        <x-ui::pills name="scope" :options="['' => __('All'), 'mine' => __('My notifications'), 'team' => __('Administration')]" wire:model.live="scope" />
    @endif

    <x-ui::card class="notif-list">
        @forelse ($items as $item)
            @include('notifications::partials.item', ['item' => $item, 'key' => 'n'])
        @empty
            <x-ui::empty :title="__('Nothing new for now.')" />
        @endforelse
    </x-ui::card>

    <p class="muted small">{{ __('Read notifications are removed after :days days.', ['days' => config('xiahdeh.notifications.keep_read_days')]) }}</p>

    @if ($hasMore)
        <div class="more"><x-ui::button variant="secondary" wire:click="more" target="more">{{ __('Show more') }}</x-ui::button></div>
    @endif
</div>
