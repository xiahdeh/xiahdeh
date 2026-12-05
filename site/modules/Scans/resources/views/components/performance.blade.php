{{-- PageSpeed Insights: the Core Web Vitals and friends of the device being looked at, as a plain table (the tool panel gives it its title). --}}
@props(['psi', 'device' => 'mobile'])
@php
    $metrics = ['lcp' => __('Largest Contentful Paint'), 'fcp' => __('First Contentful Paint'), 'tbt' => __('Total Blocking Time'), 'cls' => __('Cumulative Layout Shift'), 'si' => __('Speed Index')];
    $state = fn (?int $score) => $score === null ? 'na' : ($score >= 90 ? 'good' : ($score >= 50 ? 'average' : 'poor'));
@endphp
<div class="stack">
    <div class="scans__table-wrap">
        <table class="scans__table scans__table--measures">
            <thead>
                <tr>
                    <th scope="col">{{ __('Metric') }}</th>
                    <th scope="col">{{ $device === 'desktop' ? __('Desktop') : __('Mobile') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($metrics as $key => $label)
                    @php $metric = $psi['metrics'][$device][$key] ?? null; @endphp
                    <tr>
                        <th scope="row">{{ $label }}</th>
                        <td data-state="{{ $state($metric['score'] ?? null) }}">{{ ($metric['display'] ?? '') !== '' ? $metric['display'] : '–' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="muted small">{{ __('Measured by Google PageSpeed Insights (Lighthouse). Green: good, orange: to improve, red: poor.') }}</p>
</div>
