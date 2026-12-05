{{-- The simple report: what is sent to prospects and shown to visitors, below the summary of the analysis. The first points to improve of each tool, and the invitation to book a call. --}}
@props(['scan', 'report' => [], 'tools' => []])
@if ($tools !== [])
    <x-ui::card :title="__('What to improve, tool by tool')" icon="list-bullet">
        <div class="stack scans__tools">
            <p class="muted">{{ __('The first points of each tool. Select one to see what it means and how to fix it.') }}</p>
            @foreach ($tools as $tool)
                <x-scans::tool-panel :tool="$tool" :report="$report" :limit="\Modules\Scans\Http\Livewire\ScanShow::SIMPLE_LIMIT" :level="3" />
            @endforeach
        </div>
    </x-ui::card>
@endif

@if (isset($report['errors']['browser']))
    <x-ui::alert>{{ __('The page measurements (EcoIndex, accessibility) could not be made for this scan.') }}</x-ui::alert>
@endif
@if (isset($report['errors']['page']))
    <x-ui::alert>{{ __('The page code and the server could not be read for this scan: the GreenIT and Opquast rules are incomplete.') }}</x-ui::alert>
@endif

<x-scans::cta />