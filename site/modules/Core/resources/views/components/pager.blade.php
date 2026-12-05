{{-- Page navigation of a list that uses the Paginates trait: which rows are shown, a choice of page size, previous / next. --}}
@props(['page', 'perPage', 'total', 'options' => [25, 50, 100, 200]])
@php
    $last = max(1, (int) ceil($total / max(1, $perPage)));
    $from = $total === 0 ? 0 : ($page - 1) * $perPage + 1;
    $to = min($total, $page * $perPage);
@endphp
@if ($total > min($options))
    <nav class="pager" aria-label="{{ __('Page navigation') }}">
        <p class="pager__info" role="status">{{ __(':from to :to of :total', ['from' => $from, 'to' => $to, 'total' => $total]) }}</p>
        <label class="pager__size">
            <span>{{ __('Per page') }}</span>
            <select class="select" wire:model.live="perPage">
                @foreach ($options as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach
            </select>
        </label>
        <div class="pager__nav">
            <x-ui::icon-button square icon="chevron-left" :label="__('Previous page')" wire:click="goTo({{ $page - 1 }})" :disabled="$page <= 1" />
            <span class="pager__page">{{ __('Page :page of :last', ['page' => $page, 'last' => $last]) }}</span>
            <x-ui::icon-button square icon="chevron-right" :label="__('Next page')" wire:click="goTo({{ $page + 1 }})" :disabled="$page >= $last" />
        </div>
    </nav>
@endif