<?php

namespace Modules\Scans\Http\Livewire;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Core\Support\Concerns\Paginates;
use Modules\Core\Support\Format;
use Modules\Scans\Domain\Actions\SaveSchedule;
use Modules\Scans\Domain\Actions\StartScan;
use Modules\Scans\Domain\Support\Engine;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\FollowUp;
use Modules\Scans\Domain\Support\Recipients;
use Modules\Scans\Domain\Support\ScanAccess;

/**
 * Scheduled analyses: a site analysed again every day, week, month or year at a given time, its report e-mailed to
 * one or several people. Each schedule (a "section" of follow-up, e.g. a client's site) carries its own recipients.
 */
#[Layout('core::layouts.app')]
class ScheduleList extends Component
{
    use Paginates;

    public const FREQUENCIES = ['daily', 'weekly', 'monthly', 'yearly'];

    /** null = no form, 'new' = creating, otherwise the id of the schedule being edited. */
    public ?string $editing = null;

    public string $name = '';

    public string $address = '';

    public string $frequency = 'monthly';

    public string $time = '08:00';

    public int $day = 1;

    public int $month = 1;

    /** First and last moment of the schedule as a `datetime-local` value in Paris time (empty = no limit). */
    public string $startsAt = '';

    public string $endsAt = '';

    public string $recipients = '';

    public string $locale = 'fr';

    public bool $active = true;

    /** @var array<int, mixed> ticked schedules: the browser sends it, so nothing is trusted about its content */
    public array $selected = [];

    public function mount(): void
    {
        $this->normalizePaging();
    }

    protected function pagingChanged(): void
    {
        $this->selected = [];
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->reset('name', 'address', 'frequency', 'time', 'day', 'month', 'recipients', 'active', 'startsAt', 'endsAt');
        $this->locale = app()->getLocale() === 'en' ? 'en' : 'fr';
        $this->recipients = ScanAccess::isAdministrator() ? '' : (string) auth()->user()->email;
        $this->editing = 'new';
    }

    public function edit(SaveSchedule $schedules, string $id): void
    {
        $schedule = $schedules->find($id);
        abort_if($schedule === null, 404);
        $this->resetErrorBag();
        $this->editing = $schedule['id'];
        $this->name = $schedule['name'];
        $this->address = $schedule['url'];
        $this->frequency = $schedule['frequency'];
        $this->time = $schedule['time'];
        $this->day = (int) ($schedule['day'] ?? 1);
        $this->month = (int) ($schedule['month'] ?? 1);
        $this->recipients = implode("\n", $schedule['recipients']);
        $this->locale = $schedule['locale'];
        $this->active = (bool) $schedule['active'];
        $this->startsAt = self::local($schedule['startsAt'] ?? null);
        $this->endsAt = self::local($schedule['endsAt'] ?? null);
    }

    public function updatedFrequency(): void
    {
        $this->day = $this->frequency === 'weekly' ? min(max($this->day, 1), 7) : min(max($this->day, 1), 28);
    }

    public function close(): void
    {
        $this->editing = null;
        $this->resetErrorBag();
    }

    public function save(SaveSchedule $schedules)
    {
        abort_if($this->editing === null, 400);
        $this->validate([
            'name' => ['required', 'string', 'max:80'],
            'address' => ['required', 'string', 'max:2048'],
            'frequency' => ['required', 'in:'.implode(',', self::FREQUENCIES)],
            'time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'day' => ['required_unless:frequency,daily', 'integer', 'min:1', 'max:'.($this->frequency === 'weekly' ? 7 : 28)],
            'month' => ['required_if:frequency,yearly', 'integer', 'min:1', 'max:12'],
            'locale' => ['required', 'in:fr,en'],
            'startsAt' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'endsAt' => ['nullable', 'date_format:Y-m-d\TH:i', ...($this->startsAt !== '' ? ['after:startsAt'] : [])],
            'recipients' => ['nullable', 'string', 'max:2000'],
        ], attributes: ['name' => __('name'), 'address' => __('address'), 'time' => __('time'), 'startsAt' => __('start'), 'endsAt' => __('end'), 'day' => __('day'), 'month' => __('month'), 'recipients' => __('recipients')]);

        $url = StartScan::normalize($this->address);
        if (! StartScan::acceptable($url)) {
            $this->addError('address', __('This address is not valid. Enter a site address such as https://example.com.'));

            return null;
        }

        $parsed = Recipients::parse($this->recipients);
        if ($parsed['invalid'] !== [] || count($parsed['valid']) > Recipients::MAX) {
            $this->addError('recipients', $parsed['invalid'] !== []
                ? __('These addresses are not valid: :list', ['list' => implode(', ', $parsed['invalid'])])
                : __('At most :max recipients.', ['max' => Recipients::MAX]));

            return null;
        }

        $fields = [
            'name' => trim($this->name),
            'url' => $url,
            'frequency' => $this->frequency,
            'time' => $this->time,
            'day' => $this->frequency === 'daily' ? null : $this->day,
            'month' => $this->frequency === 'yearly' ? $this->month : null,
            'recipients' => Recipients::allowedFor(ScanAccess::isAdministrator(), (string) auth()->user()->email, $parsed['valid']),
            'locale' => $this->locale,
            'active' => $this->editing === 'new' ? true : $this->active,   // a new schedule always starts; it is paused from the list or here
            'startsAt' => self::instant($this->startsAt),
            'endsAt' => self::instant($this->endsAt),
        ];

        try {
            $schedules($this->editing === 'new' ? null : $this->editing, $fields);
        } catch (EngineException $e) {
            report($e);
            $this->addError('name', $e->userMessage());

            return null;
        }

        $this->editing = null;
        $this->dispatch('toast', message: __('Saved.'), type: 'success');

        return null;
    }

    public function toggle(SaveSchedule $schedules, string $id): void
    {
        $schedule = $schedules->find($id);
        abort_if($schedule === null, 404);
        $this->guard(fn () => $schedules($id, ['active' => ! $schedule['active']]));
    }

    public function runNow(Engine $engine, SaveSchedule $schedules, string $id): void
    {
        abort_if($schedules->find($id) === null, 404);
        $this->guard(function () use ($engine, $id) {
            $engine->runSchedule($id);
            $this->dispatch('toast', message: __('The analysis was started.'), type: 'success');
        });
    }

    /** Sends again the follow-up of the last analysis of this schedule to its recipients. */
    public function resend(FollowUp $followUp, SaveSchedule $schedules, string $id): void
    {
        $schedule = $schedules->find($id);
        abort_if($schedule === null, 404);
        $this->guard(function () use ($followUp, $schedule): void {
            $sent = $this->resendOne($followUp, $schedule);
            $this->dispatch('toast', message: $sent ? __('The e-mail was sent again.') : __('There is no finished analysis to send yet.'), type: $sent ? 'success' : 'warning');
        });
    }

    public function delete(Engine $engine, SaveSchedule $schedules, string $id): void
    {
        abort_if($schedules->find($id) === null, 404);
        $this->guard(function () use ($engine, $id) {
            $engine->deleteSchedule($id);
            $this->dispatch('toast', message: __('The schedule was deleted.'), type: 'success');
        });
    }

    /** Ticks (or unticks) every schedule of the page being shown. */
    public function togglePage(Engine $engine): void
    {
        $ids = array_column($this->pageOf($this->allSchedules($engine)), 'id');
        $this->selected = $ids !== [] && array_diff($ids, $this->selected) === []
            ? array_values(array_diff($this->selected, $ids))
            : array_values(array_unique([...$this->selected, ...$ids]));
    }

    public function selectEverySchedule(Engine $engine): void
    {
        $this->selected = array_column($this->allSchedules($engine), 'id');
    }

    public function clearSelection(): void
    {
        $this->selected = [];
    }

    /**
     * One action on the ticked schedules: pause, resume, run now or delete. Each one is looked up first, so somebody else's
     * schedule (or none) is skipped.
     */
    public function bulk(SaveSchedule $schedules, Engine $engine, FollowUp $followUp, string $action): void
    {
        abort_unless(in_array($action, ['run', 'resend', 'pause', 'resume', 'delete'], true), 422);
        $ids = array_slice(array_values(array_unique(array_filter($this->selected, fn ($id) => is_string($id) && preg_match('/^[0-9a-f]{32}$/', $id) === 1))), 0, 200);

        $done = 0;
        $this->guard(function () use ($ids, $action, $schedules, $engine, $followUp, &$done): void {
            foreach ($ids as $id) {
                $schedule = $schedules->find($id);
                if ($schedule === null) {
                    continue;
                }
                match ($action) {
                    'resend' => $done += $this->resendOne($followUp, $schedule) ? 1 : 0,
                    'pause' => $schedules($id, ['active' => false]),
                    'resume' => $schedules($id, ['active' => true]),
                    'run' => $engine->runSchedule($id),
                    default => $engine->deleteSchedule($id),
                };
                $done += $action === 'resend' ? 0 : 1;
            }
        });
        $this->selected = [];
        $this->dispatch('toast', message: trans_choice(':count schedule updated.|:count schedules updated.', $done), type: $done > 0 ? 'success' : 'warning');
    }

    /** At most 30 e-mails an hour per account: the recipients are other people's inboxes. @param  array<string, mixed>  $schedule */
    private function resendOne(FollowUp $followUp, array $schedule): bool
    {
        $key = 'resend-follow-up:'.auth()->id();
        if (! is_string($schedule['lastScanId'] ?? null) || RateLimiter::tooManyAttempts($key, 30)) {
            return false;
        }
        RateLimiter::hit($key, 3600);

        return $followUp->send($schedule['lastScanId'], array_slice(array_values((array) $schedule['recipients']), 0, Recipients::MAX), (string) $schedule['locale']);
    }

    /** A moment of the engine (milliseconds) as the value of a `datetime-local` field in Paris time. */
    private static function local(?int $milliseconds): string
    {
        return $milliseconds === null ? '' : Format::moment($milliseconds)->format('Y-m-d\TH:i');
    }

    /** The `datetime-local` value (Paris time) as a moment for the engine, null when empty. */
    private static function instant(string $local): ?int
    {
        return $local === '' ? null : Carbon::createFromFormat('Y-m-d\TH:i', $local, Format::TIMEZONE)->getTimestampMs();
    }

    /** @return list<array<string, mixed>> */
    private function allSchedules(Engine $engine): array
    {
        return $engine->schedules(ScanAccess::isAdministrator() ? null : ScanAccess::owner());
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    private function pageOf(array $items): array
    {
        return array_slice($items, ($this->page - 1) * $this->perPage, $this->perPage);
    }

    private function guard(callable $action): void
    {
        try {
            $action();
        } catch (EngineException $e) {
            report($e);
            $this->dispatch('toast', message: $e->userMessage(), type: 'error');
        }
    }

    public function render(Engine $engine)
    {
        $items = [];
        $total = 0;
        $unavailable = false;
        try {
            $all = $this->allSchedules($engine);
            $total = count($all);
            $this->clampPage($total);
            $items = $this->pageOf($all);
        } catch (EngineException $e) {
            report($e);
            $unavailable = true;
        }

        return view('scans::livewire.schedule-list', [
            'items' => $items,
            'total' => $total,
            'allOnPage' => $items !== [] && array_diff(array_column($items, 'id'), $this->selected) === [],
            'unavailable' => $unavailable,
            'isAdmin' => ScanAccess::isAdministrator(),
        ])->title(__('Schedules'));
    }
}
