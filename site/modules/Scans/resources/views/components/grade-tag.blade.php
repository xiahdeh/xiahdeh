{{-- A grade as a tag: its letter and score (B • 78%) on the grade's colour. The only way a score is shown (no more hexagon badge); a tool with its own scale (EcoIndex, A-G) passes its `letter`. --}}
@props(['score' => null, 'letter' => null])
@php
    $letter ??= \Modules\Scans\Domain\Support\Grade::letter($score);
    $text = ($letter ?? '–').($score !== null ? ' • '.$score.'%' : '');
    $spoken = __('Grade').' '.($letter ?? __('n/a')).($score !== null ? ', '.$score.'%' : '');
@endphp
<span {{ $attributes->class(['scans__chip', 'scans__chip--grade']) }} style="--tone: var(--grade-{{ strtolower($letter ?? 'na') }})">
    <span class="sr-only">{{ $spoken }}</span>
    <span aria-hidden="true">{{ $text }}</span>
</span>
