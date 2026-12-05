{{-- Live progress of a scan: waiting in the queue, or the five stages of the analysis one by one (see ScanSteps). `note` says what the visitor may do meanwhile. --}}
@props(['scan', 'note' => null, 'cancelable' => true])
@php
    $stages = \Modules\Scans\Domain\Support\ScanSteps::stages($scan['steps'] ?? [], $scan['status'] ?? null);
@endphp
<x-ui::card :title="($scan['status'] ?? null) === 'queued' ? __('Waiting in the queue') : __('Analysis in progress')" icon="clock">
    <div class="stack">
        {{-- A native <progress>: no inline style (the CSP forbids it) and read as a progress bar by screen readers. --}}
        <progress class="scans__bar" max="100" value="{{ (int) ($scan['progress'] ?? 0) }}" aria-label="{{ __('Progress') }}">{{ (int) ($scan['progress'] ?? 0) }}%</progress>
        <ol class="scans__steps">
            @foreach ($stages as $stage)
                <li data-state="{{ $stage['state'] }}" @if ($stage['state'] === 'running') aria-current="step" @endif>
                    <span class="scans__dot" aria-hidden="true"></span>
                    <span>{{ $stage['label'] }}</span>
                    <span class="sr-only">{{ match ($stage['state']) { 'done' => __('Done'), 'running' => __('Running'), 'error' => __('Failed'), default => __('Pending') } }}</span>
                </li>
            @endforeach
        </ol>
        @if ($note)<p class="muted small">{{ $note }}</p>@endif
        @if ($cancelable)
            <div><x-ui::button variant="danger" icon="x-mark" wire:click="cancel" wire:confirm="{{ __('Stop this analysis?') }}" target="cancel">{{ __('Cancel the analysis') }}</x-ui::button></div>
        @endif
    </div>
</x-ui::card>
