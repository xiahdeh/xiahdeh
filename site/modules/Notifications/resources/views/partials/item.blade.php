{{-- One notification: opens it, or flips read/unread, or deletes it. $item, $key; $closes = close the bell panel on open. --}}
<div class="notif-row {{ $item->read_at ? '' : 'is-unread' }}" wire:key="{{ $key }}-{{ $item->id }}">
    <button type="button" class="notif" wire:click="open('{{ $item->id }}')" @if (! empty($closes)) x-on:click="close" @endif>
        <span class="notif__title">@if (! empty($item->data['team']))<span class="notif__tag">{{ __('Administration') }}</span> @endif{{ $item->data['title'] ?? '' }}</span>
        @if (! empty($item->data['text']))<span class="notif__text">{{ $item->data['text'] }}</span>@endif
        <span class="notif__time">{{ $item->created_at->diffForHumans() }}</span>
    </button>
    <div class="notif-row__actions">
        <button type="button" class="icon-btn icon-btn--sm" wire:click="toggle('{{ $item->id }}')" title="{{ $item->read_at ? __('Mark as unread') : __('Mark as read') }}" aria-label="{{ $item->read_at ? __('Mark as unread') : __('Mark as read') }}">
            <x-ui::icon :name="$item->read_at ? 'envelope' : 'envelope-open'" />
        </button>
        <button type="button" class="icon-btn icon-btn--sm" wire:click="delete('{{ $item->id }}')" title="{{ __('Delete') }}" aria-label="{{ __('Delete') }}">
            <x-ui::icon name="trash" />
        </button>
    </div>
</div>
