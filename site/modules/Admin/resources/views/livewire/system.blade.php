@php
    $tones = ['ok' => 'green', 'warn' => 'orange', 'bad' => 'red'];
    $sectionIcons = ['lock-closed', 'server-stack', 'squares-2x2', 'puzzle-piece', 'arrow-down-tray'];
    $maintenanceHint = __('Shows visitors a "back soon" page while you work. You keep access.');
@endphp
<div class="stack">
    <x-ui::section :title="__('Administration')" :subtitle="__('Is this installation up to date and healthy?')" group="admin" />

    @if ($down)
        <x-ui::alert tone="warning">
            <strong>{{ __('The site is in maintenance mode.') }}</strong>
            {{ __('Visitors see a "back soon" page; you can still use the site.') }}
            @if ($bypassUrl)
                <br>{{ __('To let someone else in, give them this address:') }} <code>{{ $bypassUrl }}</code>
            @endif
        </x-ui::alert>
    @endif

    {{-- One card: the release, the safe actions, then a fold per subject (tag and + / − on the right). Nothing is said twice:
         the installed version and the release waiting are only in the release block, the site's state only in the banner above. --}}
    <x-ui::card :title="__('System')" icon="adjustments-horizontal" data-live="system-status">
        <x-slot:action>
            <x-ui::icon-button icon="arrow-path" :label="__('Refresh')" wire:click="$dispatch('ecosystem-refresh')" title="{{ __('Asks the package registry again for the latest versions and known flaws.') }}" />
        </x-slot:action>

        <livewire:admin.updates />

        {{-- Actions: one line of buttons (hover a button for what it does) --}}
        <div class="sysblock row">
            @if ($down)
                <x-ui::button variant="secondary" size="sm" icon="wrench-screwdriver" wire:click="toggleMaintenance" target="toggleMaintenance" :title="$maintenanceHint">{{ __('Bring the site back online') }}</x-ui::button>
            @else
                <x-ui::button variant="outline" size="sm" icon="wrench-screwdriver" wire:click="toggleMaintenance" wire:confirm="{{ __('Put the site in maintenance mode? Visitors will see a temporary page.') }}" target="toggleMaintenance" :title="$maintenanceHint">{{ __('Put the site in maintenance') }}</x-ui::button>
            @endif
            <x-ui::button variant="outline" size="sm" icon="circle-stack" wire:click="migrate" wire:confirm="{{ __('Run the pending migrations now? Make sure you have a backup of the database.') }}" target="migrate" title="{{ __('Runs the database changes of a new release. Make a backup first.') }}">{{ __('Run the migrations') }}</x-ui::button>
            <x-ui::button variant="secondary" size="sm" icon="trash" wire:click="clearCaches" target="clearCaches" title="{{ __('Empties the stored configuration, routes, views and cache, then builds them again. Do it after copying files by FTP.') }}">{{ __('Refresh the caches') }}</x-ui::button>
            <x-ui::button variant="secondary" size="sm" icon="envelope" wire:click="sendTestEmail" target="sendTestEmail" title="{{ __('Sends a short message to your own address to check that sending works.') }}">{{ __('Send a test e-mail') }}</x-ui::button>
        </div>

        {{-- All folds closed at first: the tag says whether something needs a look --}}
        @foreach ($sections as $title => $checks)
            @php
                $problems = array_values(array_filter($checks, fn ($check) => $check->needsAttention()));
                $worst = collect($problems)->contains(fn ($check) => $check->status === 'bad') ? 'bad' : (count($problems) ? 'warn' : 'ok');
                $isServer = $title === __('Server');
            @endphp
            <x-ui::fold :title="$title" :icon="$sectionIcons[$loop->index] ?? 'cube'" :tone="$tones[$worst]" :tag="$worst === 'ok' ? __('OK') : trans_choice(':count point|:count points', count($problems))" :meta="trans_choice(':count check|:count checks', count($checks))" wire:key="system-fold-{{ $loop->index }}">
                @include('admin::partials.checks', ['checks' => $checks, 'prefix' => 'check-'.$loop->index])

                @if ($isServer && $failedJobs !== [])
                    <div class="admin__reason stack">
                        <strong>{{ trans_choice(':count failed job (latest shown)|:count failed jobs (latest shown)', count($failedJobs)) }}</strong>
                        <ul class="rows">
                            @foreach ($failedJobs as $job)
                                <li class="rows__row">
                                    <span class="rows__key">{{ $job['name'] }} <span class="muted small">· {{ $job['queue'] }} · {{ $job['at'] }}</span></span>
                                    <span class="rows__value small">{{ $job['error'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                        <div class="row">
                            <x-ui::button variant="outline" size="sm" icon="arrow-path" wire:click="retryJobs" target="retryJobs" title="{{ __('Puts every failed job back in the waiting line.') }}">{{ __('Retry the failed jobs') }}</x-ui::button>
                        </div>
                    </div>
                @endif
            </x-ui::fold>
        @endforeach

        <livewire:admin.ecosystem />
    </x-ui::card>
</div>
