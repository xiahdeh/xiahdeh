{{-- PageSpeed Insights: the Core Web Vitals and friends, on mobile and on desktop. --}}
@props(['psi'])
@php
    $metrics = ['lcp' => __('Largest Contentful Paint'), 'fcp' => __('First Contentful Paint'), 'tbt' => __('Total Blocking Time'), 'cls' => __('Cumulative Layout Shift'), 'si' => __('Speed Index')];
    $devices = ['mobile' => __('Mobile'), 'desktop' => __('Desktop')];
    $state = fn (?int $score) => $score === null ? 'na' : ($score >= 90 ? 'good' : ($score >= 50 ? 'average' : 'poor'));
@endphp
<x-ui::card :title="__('Performance (PageSpeed Insights)')" icon="bolt">
    <div class="stack">
        <div class="scans__table-wrap">
            <table class="scans__table">
                <thead>
                    <tr>
                        <th scope="col">{{ __('Metric') }}</th>
                        @foreach ($devices as $label)<th scope="col">{{ $label }}</th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($metrics as $key => $label)
                        <tr>
                            <th scope="row">{{ $label }}</th>
                            @foreach ($devices as $device => $deviceLabel)
                                @php $metric = $psi['metrics'][$device][$key] ?? null; @endphp
                                <td data-state="{{ $state($metric['score'] ?? null) }}">{{ ($metric['display'] ?? '') !== '' ? $metric['display'] : '–' }}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="muted small">{{ __('Measured by Google PageSpeed Insights (Lighthouse). Green: good, orange: to improve, red: poor.') }}</p>
    </div>
</x-ui::card>
