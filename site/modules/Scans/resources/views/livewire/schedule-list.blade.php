@php
    use Illuminate\Support\Carbon;

    $locale = app()->getLocale();
    $frequencyLabels = ['daily' => __('Every day'), 'weekly' => __('Every week'), 'monthly' => __('Every month'), 'yearly' => __('Every year')];
    // 2026-01-05 is a Monday: ISO weekdays 1 (Monday) to 7 (Sunday).
    $weekdays = collect(range(1, 7))->mapWithKeys(fn ($d) => [$d => Carbon::create(2026, 1, 4 + $d)->locale($locale)->translatedFormat('l')])->all();
    $months = collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => Carbon::create(2026, $m, 1)->locale($locale)->translatedFormat('F')])->all();
    $monthDays = collect(range(1, 28))->mapWithKeys(fn ($d) => [$d => (string) $d])->all();
    $when = function (array $s) use ($weekdays, $months, $frequencyLabels) {
        return match ($s['frequency']) {
            'daily' => __('Every day at :time', ['time' => $s['time']]),
            'weekly' => __('Every :day at :time', ['day' => $weekdays[$s['day']] ?? '', 'time' => $s['time']]),
            'monthly' => __('On day :day of every month at :time', ['day' => $s['day'], 'time' => $s['time']]),
            default => __('Every year on :day :month at :time', ['day' => $s['day'], 'month' => $months[$s['month']] ?? '', 'time' => $s['time']]),
        };
    };
@endphp
<div class="stack">
    <div class="page__head">
        <div class="page__title">
            <h1>{{ __('Schedules') }}</h1>
            <p class="page__subtitle">{{ __('Analyse a site again on a regular basis and e-mail the report to one or several people.') }}</p>
        </div>
        <x-ui::button class="scans__new" icon="plus" wire:click="create">{{ __('New schedule') }}</x-ui::button>
    </div>

    @if ($unavailable)
        <x-ui::alert tone="warning">{{ __('The scan engine is not available right now. Try again in a moment.') }}</x-ui::alert>
    @endif

    @if ($editing !== null)
        <x-ui::card :title="$editing === 'new' ? __('New schedule') : __('Edit the schedule')" icon="calendar-days">
            <form method="post" wire:submit="save" class="stack" novalidate>
                <div class="form-grid">
                    <x-ui::field :label="__('Name')" name="name" wire:model="name" :hint="__('For example the client or the site: it names the follow-up.')" maxlength="80" required />
                    <x-ui::field :label="__('Site address')" name="address" wire:model="address" :placeholder="'https://example.com'" inputmode="url" required />
                    <x-ui::field type="select" :label="__('Frequency')" name="frequency" wire:model.live="frequency" :options="$frequencyLabels" />
                    @if ($frequency === 'weekly')
                        <x-ui::field type="select" :label="__('Day of the week')" name="day" wire:model="day" :options="$weekdays" />
                    @elseif ($frequency === 'monthly')
                        <x-ui::field type="select" :label="__('Day of the month')" name="day" wire:model="day" :options="$monthDays" />
                    @elseif ($frequency === 'yearly')
                        <x-ui::field type="select" :label="__('Month')" name="month" wire:model="month" :options="$months" />
                        <x-ui::field type="select" :label="__('Day of the month')" name="day" wire:model="day" :options="$monthDays" />
                    @endif
                    <x-ui::field type="time" :label="__('Time (Paris)')" name="time" wire:model="time" required />
                    <x-ui::field type="datetime-local" :label="__('Starts on (Paris)')" name="startsAt" wire:model="startsAt" :hint="__('Optional: the first analysis is the first one planned from this moment.')" />
                    <x-ui::field type="datetime-local" :label="__('Ends on (Paris)')" name="endsAt" wire:model="endsAt" :hint="__('Optional: no analysis after this moment.')" />
                    <x-ui::field type="select" :label="__('Report language')" name="locale" wire:model="locale" :options="['fr' => 'Français', 'en' => 'English']" />
                </div>
                @if ($isAdmin)
                    <div wire:key="recipients-{{ $editing }}">
                        <x-ui::tags-input kind="email" :max="\Modules\Scans\Domain\Support\Recipients::MAX" :label="__('Send the report to')" name="recipients" :initial="$recipients" :placeholder="__('name@example.com')" :hint="__('Press Enter after each address, or paste several. Up to :max people.', ['max' => \Modules\Scans\Domain\Support\Recipients::MAX])" />
                    </div>
                @else
                    <p class="muted small">{{ __('The report is sent to your own e-mail address.') }}</p>
                @endif
                @if ($editing !== 'new')
                    <x-ui::switch :label="$active ? __('Enable') : __('Disable')" wire:model.live="active" />
                @endif
                <div class="scans__form-actions">
                    <x-ui::button icon="check" type="submit" target="save">{{ __('Save') }}</x-ui::button>
                    <x-ui::button icon="x-mark" variant="danger" wire:click="close">{{ __('Cancel') }}</x-ui::button>
                </div>
            </form>
        </x-ui::card>
    @endif

    @if (count($selected) > 0)
        <div class="scans__bulk" role="region" aria-label="{{ __('Actions on the selection') }}">
            <strong role="status">{{ __(':count selected', ['count' => count($selected)]) }}</strong>
            @if (count($selected) < $total)
                <button type="button" class="link-button" wire:click="selectEverySchedule">{{ trans_choice('Select all :count schedule|Select all :count schedules', $total) }}</button>
            @endif
            <button type="button" class="link-button" wire:click="clearSelection">{{ __('Clear the selection') }}</button>
            <div class="scans__bulk-actions">
                <x-ui::icon-button square variant="primary" icon="bolt" :label="__('Run now')" wire:click="bulk('run')" wire:confirm="{{ __('Run the selected analyses now?') }}" />
                <x-ui::icon-button square icon="paper-airplane" :label="__('Send the last e-mail again')" wire:click="bulk('resend')" wire:confirm="{{ __('Send the last e-mail again to the recipients of the selected schedules?') }}" />
                <x-ui::icon-button square icon="pause" :label="__('Pause')" wire:click="bulk('pause')" />
                <x-ui::icon-button square icon="play-pause" :label="__('Resume')" wire:click="bulk('resume')" />
                <x-ui::icon-button square variant="danger" icon="trash" :label="__('Delete')" wire:click="bulk('delete')" wire:confirm="{{ __('Delete the selected schedules? Past analyses are kept.') }}" />
            </div>
        </div>
    @endif

    <x-ui::card>
        @if ($items !== [])
            <label class="scans__selectall">
                <input type="checkbox" class="scans__check" wire:click="togglePage" @checked($allOnPage)>
                <span>{{ __('Select all the schedules of this page') }}</span>
            </label>
        @endif
        @forelse ($items as $schedule)
            <div class="scans__item scans__schedule" wire:key="sch-{{ $schedule['id'] }}">
                <input type="checkbox" class="scans__check" id="sel-{{ $schedule['id'] }}" value="{{ $schedule['id'] }}" wire:model.live="selected" aria-label="{{ __('Select :site', ['site' => $schedule['name']]) }}">
                @php($last = $schedule['lastScanId'] ?? null)
                <label class="scans__row-link" for="sel-{{ $schedule['id'] }}">
                    <span class="scans__row-main">
                        <span class="scans__row-title">
                            <x-scans::status-dot :tone="$schedule['active'] ? 'green' : 'gray'" :label="$schedule['active'] ? __('Active') : __('Paused')" />
                            <strong>@if ($last)<a class="scans__host" href="{{ route('scans.show', ['id' => $last]) }}" wire:navigate.hover>{{ $schedule['name'] }}</a>@else{{ $schedule['name'] }}@endif</strong>
                        </span>
                        <span class="muted small">{{ $schedule['host'] }} · {{ $when($schedule) }}</span>
                        <span class="muted small">
                            @if ($schedule['active'] && $schedule['nextRunAt'])
                                {{ __('Next run: :date', ['date' => \Modules\Core\Support\Format::dateTime(\Modules\Core\Support\Format::moment($schedule['nextRunAt']))]) }}
                            @elseif ($schedule['active'])
                                {{ __('Finished') }}
                            @else
                                {{ __('Paused') }}
                            @endif
                            @if (! empty($schedule['recipients'])) · {{ implode(', ', $schedule['recipients']) }}@endif
                        </span>
                    </span>
                </label>
                <span class="scans__row-actions">
                    <x-ui::icon-button variant="primary" icon="bolt" :label="__('Run now')" wire:click="runNow('{{ $schedule['id'] }}')" wire:confirm="{{ __('Run this analysis now?') }}" />
                    @if ($last && ! empty($schedule['recipients']))
                        <x-ui::icon-button icon="paper-airplane" :label="__('Send the last e-mail again')" wire:click="resend('{{ $schedule['id'] }}')" wire:confirm="{{ __('Send the last e-mail again to the recipients of this schedule?') }}" />
                    @endif
                    <x-ui::icon-button :icon="$schedule['active'] ? 'pause' : 'play'" :label="$schedule['active'] ? __('Pause') : __('Resume')" wire:click="toggle('{{ $schedule['id'] }}')" />
                    <x-ui::icon-button icon="pencil-square" :label="__('Edit')" wire:click="edit('{{ $schedule['id'] }}')" />
                    <x-ui::icon-button variant="danger" icon="trash" :label="__('Delete')" wire:click="delete('{{ $schedule['id'] }}')" wire:confirm="{{ __('Delete this schedule? Past analyses are kept.') }}" />
                </span>
            </div>
        @empty
            @unless ($unavailable)
                <x-ui::empty :title="__('No schedule yet')" :text="__('Follow a site over time: a monthly analysis with its report by e-mail.')" />
            @endunless
        @endforelse
    </x-ui::card>

    <x-ui::pager :page="$page" :per-page="$perPage" :total="$total" />
</div>
