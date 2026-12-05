{{-- Progress over time: the chart of every analysis of this address that belongs to the same person (click a point for its scores and a link to that analysis). --}}
@props(['history', 'current', 'mode' => 'scan', 'query' => []])
@php
    $key = fn (array $p) => $p['id'] ?? $p['token'] ?? null;
    $links = collect($history)->mapWithKeys(fn ($p) => [$key($p) => \Modules\Scans\Domain\Support\SeriesLink::to($p, $mode, $query)])->all();
@endphp
<x-ui::card :title="__('Progress over time')" icon="arrow-trending-up">
    <x-scans::evolution-chart :history="$history" :current="$current" :links="$links" />
</x-ui::card>
