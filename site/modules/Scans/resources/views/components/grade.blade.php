{{-- Hexagon badge of a 0-100 score: its letter (A-F) on the grade colour, and optionally its name and value. A tool with its own scale (EcoIndex, A-G) passes its `letter`. --}}
@props(['score' => null, 'label' => null, 'size' => 'md', 'letter' => null])
@php $letter ??= \Modules\Scans\Domain\Support\Grade::letter($score); @endphp
<div {{ $attributes->class(['grade', "grade--{$size}"]) }} @if ($label) role="group" aria-label="{{ $label }} : {{ $letter ?? $score ?? __('n/a') }}" @endif>
    <span class="grade__hex grade__hex--{{ strtolower($letter ?? 'na') }}" aria-hidden="true"><span class="grade__letter">{{ $letter ?? '–' }}</span></span>
    @if ($label)<span class="grade__label" aria-hidden="true">{{ $label }}</span>@endif
    @if ($score !== null)<span class="grade__score" aria-hidden="true">{{ $score }}/100</span>@endif
</div>
