{{-- The action plan, written from the scores and the unmet rules (see ActionPlan): a sentence on the overall quality, then a timeline of the three pillars, the weakest first and numbered, each with its sub-pillars (weakest first) and, for every tool, its first unmet rules as tags. No gain and no duration are promised. --}}
@props(['scores' => [], 'report' => []])
@php $plan = \Modules\Scans\Domain\Support\ActionPlan::for($scores, $report, app()->getLocale()); @endphp
<x-ui::card :title="__('Action plan')" icon="sparkles">
    <div class="stack">
        <p class="scans__summary-text">{{ $plan['summary'] }}</p>
        <ol class="scans__plan">
            @foreach ($plan['points'] as $point)
                <li class="scans__plan-step" style="--tone: var(--grade-{{ $point['tone'] }})">
                    <span class="scans__plan-rank" aria-hidden="true">{{ $point['rank'] }}</span>
                    <div class="scans__plan-card">
                        <div class="scans__plan-head">
                            <strong>{{ $point['label'] }}</strong>
                            <x-scans::grade-tag :score="$point['score']" />
                        </div>
                        <p class="muted">{{ $point['text'] }}</p>
                        @foreach ($point['subs'] as $sub)
                            <section class="scans__plan-sub">
                                <div class="scans__plan-head">
                                    <strong>{{ $sub['label'] }}</strong>
                                    <x-scans::grade-tag :score="$sub['score']" class="scans__chip--plain" />
                                </div>
                                @foreach ($sub['tools'] as $tool)
                                    <div class="scans__plan-tool">
                                        <span class="muted">{{ $tool['name'] }}</span>
                                        <ul class="scans__tags" aria-label="{{ __('Unmet rules') }}">
                                            @foreach ($tool['rules'] as $rule)
                                                <li class="scans__chip">{{ $rule }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                            </section>
                        @endforeach
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</x-ui::card>
