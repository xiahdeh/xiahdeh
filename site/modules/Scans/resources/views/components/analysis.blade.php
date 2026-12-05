{{-- The analysis written by the AI: a summary and a few prioritised actions. Generated text: always escaped, always labelled as such. --}}
@props(['analysis'])
@php
    $pillars = [
        'accessibility' => __('Accessibility'), 'sobriety' => __('Sobriety'), 'efficiency' => __('Efficiency'),
        'visibility' => __('Visibility'), 'stability' => __('Stability'), 'conformity' => __('Conformity'),
    ];
    $efforts = ['low' => __('Quick win'), 'medium' => __('Some work'), 'high' => __('Big project')];
@endphp
<x-ui::card :title="__('Analysis and action plan')" icon="sparkles">
    <div class="stack">
        <p class="scans__summary-text">{{ $analysis['summary'] ?? '' }}</p>
        @if (! empty($analysis['actions']))
            <ol class="scans__actions">
                @foreach ($analysis['actions'] as $action)
                    <li>
                        <strong>{{ $action['title'] ?? '' }}</strong>
                        <span class="scans__action-tags">
                            @if (isset($pillars[$action['pillar'] ?? '']))<x-ui::chip>{{ $pillars[$action['pillar']] }}</x-ui::chip>@endif
                            @if (isset($efforts[$action['effort'] ?? '']))<x-ui::chip>{{ $efforts[$action['effort']] }}</x-ui::chip>@endif
                        </span>
                        <span class="muted">{{ $action['why'] ?? '' }}</span>
                    </li>
                @endforeach
            </ol>
        @endif
        <p class="muted small">{{ __('Written by an AI from the measurements of this analysis: a guide to start with, not a certainty.') }}</p>
    </div>
</x-ui::card>
