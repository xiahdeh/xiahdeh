@php
    $tone = fn (array $checks) => collect($checks)->contains(fn ($c) => $c->status === 'bad') ? 'red' : (collect($checks)->contains(fn ($c) => $c->status === 'warn') ? 'orange' : 'green');
    $count = fn (array $checks) => count(array_filter($checks, fn ($c) => $c->needsAttention()));
    $siteTone = $tone($site);
    $packagesTone = $tone($packages);
@endphp
<div wire:init="load" data-live="ecosystem">
    {{-- What this site runs against the latest versions, and the known security flaws: the registry is asked only while this screen is open --}}
    <x-ui::fold :title="__('Versions')" icon="cpu-chip" :tone="$siteTone" :tag="$siteTone === 'green' ? __('OK') : trans_choice(':count point|:count points', $count($site))" :meta="__('This site, PHP, Laravel, database')">
        @include('admin::partials.checks', ['checks' => $site, 'prefix' => 'site'])
    </x-ui::fold>

    <x-ui::fold :title="__('Components')" icon="cube-transparent" :tone="$packagesTone" :tag="$packages === [] ? null : ($packagesTone === 'green' ? __('OK') : trans_choice(':count update|:count updates', $count($packages)))" :meta="trans_choice(':count component|:count components', count($packages)).($indirect ? ' · '.trans_choice('+ :count dependency also checked for flaws|+ :count dependencies also checked for flaws', $indirect) : '')">
        @if ($packages)
            @include('admin::partials.checks', ['checks' => $packages, 'prefix' => 'pkg'])
        @else
            <p class="muted small">{{ __('Checking…') }}</p>
        @endif
    </x-ui::fold>

    <x-ui::fold :title="__('Security flaws')" icon="shield-exclamation" :tone="$advisories ? 'red' : 'green'" :tag="$checkedAt === null ? null : ($advisories ? trans_choice(':count flaw|:count flaws', count($advisories)) : __('OK'))" :meta="__('Known for the installed packages')">
        @if ($advisories)
            @include('admin::partials.checks', ['checks' => $advisories, 'prefix' => 'adv'])
        @elseif ($checkedAt)
            <p class="muted small">{{ __('No known security advisory for the installed packages.') }}</p>
        @else
            <p class="muted small">{{ __('Checking…') }}</p>
        @endif
    </x-ui::fold>
</div>
