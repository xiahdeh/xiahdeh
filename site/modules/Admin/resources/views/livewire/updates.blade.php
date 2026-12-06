@php
    $when = fn ($timestamp) => \Modules\Core\Support\Format::dateTime(\Modules\Core\Support\Format::at((int) $timestamp));
    $statuses = [
        'idle' => __('No update under way.'),
        'queued' => __('Waiting for the next cron run (within a minute).'),
        'applying' => __('Installing: unpacking and replacing the files…'),
        'applied' => __('Files replaced. Finishing: migrations and checks…'),
        'finishing' => __('Finishing: migrations and checks…'),
        'done' => __('The last update was installed.'),
        'failed' => __('The last update failed.'),
        'rolled_back' => __('The last update was cancelled: the previous release is back in place.'),
    ];
    $typeTones = ['patch' => 'green', 'minor' => 'primary', 'major' => 'orange'];
    $typeWords = ['patch' => __('Patch'), 'minor' => __('Minor'), 'major' => __('Major')];
    $lastTone = ['done' => 'green', 'failed' => 'red', 'rolled_back' => 'orange'][$state['status']] ?? null;
@endphp
{{-- The release part of the System card: installed version, the release waiting (with its Install button), the automatic mode and the last update. --}}
<div class="sysblock stack" data-live="updates" data-update-url="{{ route('admin.updates.advance') }}" data-working="{{ __('Installation in progress…') }}" data-failed="{{ __('The installation could not continue.') }}"@if ($state['status'] === 'queued') wire:poll.10s @endif>
    @if ($running)
        <x-ui::alert tone="warning">
            <strong>{{ $statuses[$state['status']] }}</strong>
            {{ __('During the installation the site shows a maintenance page for a few minutes. You will receive an e-mail when it ends.') }}
            @if (in_array($state['status'], ['queued', 'applied'], true))
                {{-- The scheduler would do the next step by itself; this does it now --}}
                <br><x-ui::button size="sm" icon="play" data-update-continue>{{ __('Continue now') }}</x-ui::button>
            @endif
            @if ($state['status'] === 'queued')
                <x-ui::button icon="x-mark" variant="secondary" size="sm" wire:click="cancel" target="cancel">{{ __('Cancel the request') }}</x-ui::button>
            @endif
            @if ($state['bypass'])
                <br>{{ __('To let someone else in, give them this address:') }} <code>{{ $state['bypass'] }}</code>
            @endif
        </x-ui::alert>
    @endif

    <div class="admin__row">
        <div class="admin__main">
            <strong>{{ __('Version :version', ['version' => $version]) }}</strong>
            <span class="muted small">
                @if ($build && $build['id'] && $build['id'] !== $version){{ __('release :id', ['id' => $build['id']]) }} · @endif
                @if (! $build){{ __('Development copy: it never updates itself.') }}@elseif ($available){{ __('A newer release is ready.') }}@else{{ __('Up to date: no newer release found.') }}@endif
            </span>
            @if ($source)
                <span class="muted small" data-live="update-source">
                    {{ __('Releases come from :repo (GitHub).', ['repo' => $source['repo']]) }}
                    @if (! empty($source['status']['last_ok_at'])){{ __('Last answer :date.', ['date' => $when($source['status']['last_ok_at'])]) }}@endif
                </span>
            @endif
        </div>
        @if ($build && $build['type'])<x-ui::chip :tone="$typeTones[$build['type']]">{{ $typeWords[$build['type']] }}</x-ui::chip>@endif
    </div>

    @if ($silent)
        <x-ui::alert tone="warning">
            <strong>{{ __('The release server has not answered for several days.') }}</strong>
            {{ __('A new release, a security fix included, could be waiting without you knowing it.') }}
            @if (! empty($source['status']['error']))<br><span class="small">{{ __('Reason: :reason', ['reason' => $source['status']['error']]) }}</span>@endif
        </x-ui::alert>
    @endif

    @if ($available)
        {{-- The release is there and the way to install it is right under its name; when the server cannot install yet, the button is shown disabled with the reason --}}
        <x-ui::alert tone="success">
            <div class="row row--between">
                <span>
                    <strong>{{ __('Available: release :id', ['id' => $available['id']]) }}</strong>
                    <x-ui::chip :tone="$typeTones[$available['type']]">{{ $typeWords[$available['type']] }}</x-ui::chip><br>
                    <span class="small">
                        {{ __('Signature verified: ready to install.') }}
                        @if (! empty($available['checked_at'])) · {{ __('checked :date', ['date' => $when($available['checked_at'])]) }}@endif
                    </span>
                </span>
                @if ($running)
                    <span class="small"><strong>{{ $statuses[$state['status']] }}</strong></span>
                @elseif ($blocking)
                    <x-ui::button size="sm" icon="arrow-down-tray" disabled>{{ __('Install release :id', ['id' => $available['id']]) }}</x-ui::button>
                @else
                    <x-ui::button size="sm" icon="arrow-down-tray" wire:click="install" wire:confirm="{{ __('Install release :id now? The site will be unavailable for a few minutes. Make sure you have a backup of the database.', ['id' => $available['id']]) }}" target="install">{{ __('Install release :id', ['id' => $available['id']]) }}</x-ui::button>
                @endif
            </div>
            @if ($blocking && ! $running)
                <p class="small"><strong>{{ __('This server cannot install it yet:') }}</strong> {{ $blocking->label }}: {{ $blocking->detail }}</p>
            @endif
        </x-ui::alert>
    @endif

    <div class="sysblock__line">
        {{-- Three choices, three pills: signed releases only, at night, with a backup (see docs/UPGRADING.md) --}}
        <x-ui::pills name="mode" :label="__('Install by itself')" wire:model.live="mode" :options="['off' => __('Never'), 'patch' => __('Patches only'), 'all' => __('Every release')]" />
        <div class="admin__actions">
            <x-ui::button variant="secondary" size="sm" icon="arrow-path" wire:click="checkNow" target="checkNow" title="{{ __('Looks for a newer signed release. Nothing is installed.') }}">{{ __('Check for an update') }}</x-ui::button>
            @if ($rollbackTarget && ! $running)
                <x-ui::button variant="outline" size="sm" icon="arrow-uturn-left" wire:click="rollback" wire:confirm="{{ __('Go back to release :id? The database keeps the migrations already run.', ['id' => $rollbackTarget]) }}" target="rollback">{{ __('Go back to release :id', ['id' => $rollbackTarget]) }}</x-ui::button>
            @endif
        </div>
    </div>

    @if ($state['finished_at'] || $state['log'])
        <x-ui::fold :title="__('Last update')" icon="clock" :tone="$lastTone" :tag="['done' => __('OK'), 'failed' => __('Failed'), 'rolled_back' => __('Cancelled')][$state['status']] ?? null" :meta="$state['finished_at'] ? $when($state['finished_at']) : null" data-live="update-log">
            <div class="admin__row">
                <div class="admin__main">
                    <strong>{{ $statuses[$state['status']] }}</strong>
                    @if ($state['error'])<span class="muted small">{{ __('Reason: :reason', ['reason' => $state['error']]) }}</span>@endif
                </div>
            </div>
            @foreach ($log as $line)
                <div class="journal__row" wire:key="log-{{ $loop->index }}">
                    <div class="admin__main"><span class="small">{{ $line[1] }}</span></div>
                    <div class="muted small">{{ $when($line[0]) }}</div>
                </div>
            @endforeach
        </x-ui::fold>
    @endif
</div>
