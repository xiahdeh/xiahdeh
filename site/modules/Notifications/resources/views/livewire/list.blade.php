<div class="stack">
    <div class="page__bar">
        <x-ui::icon-button square icon="arrow-left" :label="__('Back')" :href="route('home')" x-data="historyBack" x-on:click.prevent="go" />
        <div class="row row--actions">
            @if ($unread)
                <x-ui::icon-button square variant="primary" icon="envelope-open" :label="__('Mark all as read')" wire:click="markAllRead" />
            @endif
            @if ($items->contains(fn ($item) => $item->read_at))
                <x-ui::icon-button square icon="envelope" :label="__('Mark all as unread')" wire:click="markAllUnread" />
            @endif
            <x-ui::icon-button square icon="cog-6-tooth" :label="__('Notification settings')" :href="route('notifications.preferences')" wire:navigate />
            @if ($items->isNotEmpty())
                <x-ui::icon-button square variant="danger" icon="trash" :label="__('Delete all')" wire:click="deleteAll" wire:confirm="{{ __('Delete all your notifications?') }}" />
            @endif
        </div>
    </div>

    <div class="page__title">
        <h1>{{ __('Notifications') }}</h1>
        <p class="page__subtitle">{{ __('What happened to your analyses, and the news of the application.') }}</p>
    </div>

    {{-- The team's own notifications (updates, security notices) apart from the personal ones --}}
    @if ($team)
        <nav class="segmented segmented--tabs" aria-label="{{ __('Filter by origin') }}">
            @foreach (['' => __('All'), 'mine' => __('My notifications'), 'team' => __('Administration')] as $key => $label)
                <button type="button" wire:click="setScope('{{ $key }}')" @class(['is-active' => $scope === $key]) @if ($scope === $key) aria-current="true" @endif>{{ $label }}</button>
            @endforeach
        </nav>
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
        <div class="more"><x-ui::button icon="chevron-down" variant="secondary" wire:click="more" target="more">{{ __('Show more') }}</x-ui::button></div>
    @endif
</div>
