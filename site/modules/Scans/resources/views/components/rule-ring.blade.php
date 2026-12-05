{{-- A ring cut in up to four parts (respected / failed / to improve / not evaluated; the last three are the "not respected" and "not evaluated" of the counts), the size of a grade hexagon, with the number of rules in its centre. Read by screen readers as one sentence. --}}
@props(['passed' => 0, 'failed' => 0, 'average' => 0, 'neutral' => 0])
@php
    $total = $passed + $failed + $average + $neutral;
    $offset = 0;
    $summary = __(':passed respected, :failed not respected, :neutral not evaluated, out of :total rules', ['passed' => $passed, 'failed' => $failed + $average, 'neutral' => $neutral, 'total' => $total]);
@endphp
<svg {{ $attributes->class('scans__ring') }} viewBox="2.6 2.6 36.8 36.8" role="img" aria-label="{{ $summary }}">
    <circle class="scans__ring-bg" cx="21" cy="21" r="15.9155" fill="none" />
    @if ($total > 0)
        @foreach (['passed' => $passed, 'failed' => $failed, 'average' => $average, 'neutral' => $neutral] as $name => $value)
            @if ($value > 0)
                @php $share = $value * 100 / $total; @endphp
                <circle class="scans__ring-part scans__ring-part--{{ $name }}" cx="21" cy="21" r="15.9155" fill="none" pathLength="100" stroke-dasharray="{{ round(max($share - 0.8, 0.2), 2) }} 100" stroke-dashoffset="{{ round(-$offset, 2) }}" transform="rotate(-90 21 21)" />
                @php $offset += $share; @endphp
            @endif
        @endforeach
    @endif
    <text class="scans__ring-total" x="21" y="23.6" text-anchor="middle" aria-hidden="true">{{ $total }}</text>
</svg>