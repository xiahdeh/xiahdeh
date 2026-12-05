{{-- Lines of a list of Modules\Admin\Domain\Support\Check: label, detail, optional link, and a status chip (info lines carry none). Always in alphabetical order of the label, in every fold. --}}
@php
    $tones = ['ok' => 'green', 'warn' => 'orange', 'bad' => 'red'];
    $words = ['ok' => __('OK'), 'warn' => __('Attention'), 'bad' => __('Problem')];
@endphp
@foreach (collect($checks)->sortBy(fn ($check) => \Illuminate\Support\Str::ascii($check->label), SORT_NATURAL | SORT_FLAG_CASE)->values() as $check)
    <div class="admin__row" wire:key="{{ $prefix ?? 'check' }}-{{ $loop->index }}">
        <div class="admin__main">
            <strong>{{ $check->label }}</strong>
            @if ($check->detail !== '')<span class="muted small">{{ $check->detail }}</span>@endif
            @if ($check->link)<a class="small" href="{{ $check->link }}" target="_blank" rel="noopener noreferrer">{{ __('Details') }}</a>@endif
        </div>
        @if (isset($tones[$check->status]))
            <x-ui::chip :tone="$tones[$check->status]">{{ $words[$check->status] }}</x-ui::chip>
        @endif
    </div>
@endforeach
