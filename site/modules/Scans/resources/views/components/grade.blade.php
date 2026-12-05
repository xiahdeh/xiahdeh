{{-- Hexagon badge of a 0-100 score: its letter (A-F) on the grade colour with the score in %, small, under it, and optionally its name (`silent`: the name only for screen readers, when a title already says it). A tool with its own scale (EcoIndex, A-G) passes its `letter`. --}}
@props(['score' => null, 'label' => null, 'size' => 'md', 'letter' => null, 'silent' => false])
@php $letter ??= \Modules\Scans\Domain\Support\Grade::letter($score); @endphp
<div {{ $attributes->class(['grade', "grade--{$size}"]) }} @if ($label) role="group" aria-label="{{ $label }} : {{ $letter ?? $score ?? __('n/a') }}" @endif>
    <span class="grade__hex grade__hex--{{ strtolower($letter ?? 'na') }}" aria-hidden="true"><span class="grade__letter">{{ $letter ?? '–' }}</span>@if ($score !== null)<span class="grade__score">{{ $score }}%</span>@endif</span>
    @if ($label && ! $silent)<span class="grade__label" aria-hidden="true">{{ $label }}</span>@endif
</div>
