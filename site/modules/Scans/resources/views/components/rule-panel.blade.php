{{-- Side panel with the explanation of one rule. Livewire shows it while a rule is open; Escape or the backdrop close it. `detail` comes from ReportData::rule(). --}}
@props(['detail'])
@php
    $sectionLabels = [
        'description' => __('What it is'), 'elements' => __('Elements concerned'), 'objectives' => __('Objectives'), 'solutions' => __('Solutions'),
        'controls' => __('How to check'), 'techniques' => __('How to fix it'), 'validation' => __('How to validate it'),
    ];
    $factLabels = [
        'impact' => __('Impact'), 'count' => __('Elements concerned'), 'measured' => __('Measured'), 'value' => __('Value'), 'detail' => __('Detail'),
        'difficulty' => __('Difficulty (1 to 5)'), 'priority' => __('Priority (1 to 5)'),
    ];
    $impactLabels = ['critical' => __('Critical'), 'serious' => __('Serious'), 'moderate' => __('Moderate'), 'minor' => __('Minor')];
    $statusLabel = match ($detail['status']) { 'passed' => __('Respected'), 'average' => __('To improve'), default => __('Failed') };
@endphp
<div class="drawer scans__drawer" role="dialog" aria-modal="true" aria-labelledby="rule-title" x-data="ruleDrawer" x-on:keydown.escape.window="close">
    <div class="drawer__backdrop" wire:click="closeRule"></div>
    <div class="drawer__panel" x-trap.noscroll="active">
        <header class="drawer__head">
            <div class="scans__drawer-title">
                <span class="scans__status" data-status="{{ $detail['status'] }}" aria-hidden="true"></span>
                <h2 class="drawer__title" id="rule-title">{{ $detail['title'] }}</h2>
            </div>
            <button type="button" class="icon-btn icon-btn--sm" wire:click="closeRule" aria-label="{{ __('Close') }}"><x-ui::icon name="x-mark" /></button>
        </header>
        <div class="drawer__body">
            <p><span @class(['chip', 'chip--green' => $detail['status'] === 'passed', 'chip--red' => $detail['status'] === 'failed', 'chip--orange' => $detail['status'] === 'average'])>{{ $statusLabel }}</span>
                @if ($detail['ai'])<span class="chip chip--solid">{{ __('AI only') }}</span>@endif</p>

            @foreach ($detail['sections'] as $section)
                <section class="scans__explain">
                    <h3>{{ $sectionLabels[$section['label']] ?? '' }}</h3>
                    @if (isset($section['html']))
                        {{-- HTML of the Opquast / GreenIT texts, cleaned to p, ul, ol, li, em, strong and code when the catalog was built. --}}
                        <div class="scans__prose">{!! $section['html'] !!}</div>
                    @elseif (isset($section['items']))
                        <ul class="scans__details">
                            @foreach ($section['items'] as $item)<li><code>{{ \Illuminate\Support\Str::limit($item, 400) }}</code></li>@endforeach
                        </ul>
                    @else
                        <p>{{ $section['text'] }}</p>
                    @endif
                </section>
            @endforeach

            @if ($detail['facts'] !== [])
                <dl class="scans__facts">
                    @foreach ($detail['facts'] as $fact)
                        <div><dt>{{ $factLabels[$fact['label']] ?? '' }}</dt><dd>{{ $fact['label'] === 'impact' ? ($impactLabels[$fact['value']] ?? $fact['value']) : $fact['value'] }}</dd></div>
                    @endforeach
                </dl>
            @endif

            @if ($detail['link'])
                <p><a href="{{ $detail['link']['url'] }}" target="_blank" rel="noopener noreferrer">{{ __('See the rule') }} <x-ui::icon name="arrow-top-right-on-square" /></a></p>
            @endif
        </div>
    </div>
</div>
