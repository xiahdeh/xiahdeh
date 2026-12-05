<?php

namespace Modules\Scans\Http\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Core\Support\Attempts;
use Modules\Scans\Domain\Actions\StartScan;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\Recipients;
use Modules\Scans\Domain\Support\ScanAccess;

/**
 * The scan form: an address in, a queued scan out, then the progress page. Administrators can also give the people who
 * get the report by e-mail (a prospect, a client), choose its language, or send a whole list of addresses at once.
 */
#[Layout('core::layouts.app')]
class NewScan extends Component
{
    public string $address = '';

    public string $recipients = '';

    public string $locale = '';

    public string $addresses = '';

    public bool $bulk = false;

    public function mount(): void
    {
        $this->locale = app()->getLocale() === 'en' ? 'en' : 'fr';
    }

    public function toggleBulk(): void
    {
        abort_unless(ScanAccess::isAdministrator(), 403);
        $this->bulk = ! $this->bulk;
        $this->resetErrorBag();
    }

    public function start(StartScan $startScan)
    {
        // A runaway script must not flood the queue (the engine has its own limits too).
        Attempts::limit('scan:'.auth()->id(), 20, 600, 'address');

        $this->validate([
            'address' => ['required', 'string', 'max:2048'],
            'locale' => ['required', 'in:fr,en'],
            'recipients' => ['nullable', 'string', 'max:2000'],
        ], attributes: ['address' => __('address'), 'recipients' => __('recipients')]);
        $normalized = StartScan::normalize($this->address);
        if (! StartScan::acceptable($normalized)) {
            $this->addError('address', __('This address is not valid. Enter a site address such as https://example.com.'));

            return null;
        }

        // Only an administrator chooses who is e-mailed: the site must not become a way to write to strangers.
        $recipients = [];
        if (ScanAccess::isAdministrator()) {
            $parsed = Recipients::parse($this->recipients);
            if ($parsed['invalid'] !== [] || count($parsed['valid']) > Recipients::MAX) {
                $this->addError('recipients', $parsed['invalid'] !== []
                    ? __('These addresses are not valid: :list', ['list' => implode(', ', $parsed['invalid'])])
                    : __('At most :max recipients.', ['max' => Recipients::MAX]));

                return null;
            }
            $recipients = $parsed['valid'];
        }

        try {
            $id = $startScan($normalized, $recipients, $this->locale);
        } catch (EngineException $e) {
            report($e);
            $this->addError('address', $e->userMessage());

            return null;
        }

        return $this->redirectRoute('scans.show', ['id' => $id], navigate: true);
    }

    public function startBulk(StartScan $startScan)
    {
        abort_unless(ScanAccess::isAdministrator(), 403);
        Attempts::limit('scan-bulk:'.auth()->id(), 5, 600, 'addresses');
        $this->validate(['addresses' => ['required', 'string', 'max:50000']], attributes: ['addresses' => __('addresses')]);

        try {
            $result = $startScan->bulk($this->addresses);
        } catch (EngineException $e) {
            report($e);
            $this->addError('addresses', $e->userMessage());

            return null;
        }
        if ($result['accepted'] === 0) {
            $this->addError('addresses', __('No valid address was found.'));

            return null;
        }

        $this->dispatch('toast', message: trans_choice(':count analysis queued.|:count analyses queued.', $result['accepted']).($result['rejected'] !== [] ? ' '.trans_choice(':count address was refused.|:count addresses were refused.', count($result['rejected'])) : ''), type: $result['rejected'] === [] ? 'success' : 'warning', duration: 8000);

        return $this->redirectRoute('scans.all', ['statut' => 'active'], navigate: true);
    }

    public function render()
    {
        return view('scans::livewire.new-scan', ['isAdmin' => ScanAccess::isAdministrator()])->title(__('New scan'));
    }
}
