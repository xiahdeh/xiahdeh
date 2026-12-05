<?php

namespace Modules\Scans\Http\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Core\Support\Attempts;
use Modules\Core\Support\Concerns\ChecksHumanity;
use Modules\Scans\Domain\Actions\StartScan;
use Modules\Scans\Domain\Support\EngineException;
use Modules\Scans\Domain\Support\Recipients;
use Modules\Scans\Domain\Support\ScanAccess;

/**
 * The scan form: one address in, a queued scan out, then the progress page; or a list of addresses (up to StartScan::MAX_BULK_MEMBER
 * for a member, the engine's own limit for an administrator). Administrators can also give the people who get the report by e-mail
 * (a prospect, a client). The report is written in the language of the interface. Cloudflare Turnstile guards the form when its keys are set.
 */
#[Layout('core::layouts.app')]
class NewScan extends Component
{
    use ChecksHumanity;

    public string $address = '';

    public string $recipients = '';

    public string $addresses = '';

    public bool $bulk = false;

    public function setBulk(bool $bulk): void
    {
        $this->bulk = $bulk;
        $this->resetErrorBag();
    }

    public function submit(StartScan $startScan)
    {
        return $this->bulk ? $this->startBulk($startScan) : $this->start($startScan);
    }

    private function start(StartScan $startScan)
    {
        // A runaway script must not flood the queue (the engine has its own limits too).
        Attempts::limit('scan:'.auth()->id(), 20, 600, 'address');

        $this->validate(['address' => ['required', 'string', 'max:2048']], [
            'address.required' => __('Enter the address of a website.'),
        ]);
        $normalized = StartScan::normalize($this->address);
        if (! StartScan::acceptable($normalized)) {
            $this->addError('address', __('This address is not valid. Enter a site address such as https://example.com.'));

            return null;
        }

        $recipients = $this->recipientList();
        if ($recipients === null || ! $this->humanVerified()) {
            return null;
        }

        try {
            $id = $startScan($normalized, $recipients);
        } catch (EngineException $e) {
            report($e);
            $this->addError('address', $e->userMessage());

            return null;
        }

        return $this->redirectRoute('scans.show', ['id' => $id], navigate: true);
    }

    private function startBulk(StartScan $startScan)
    {
        Attempts::limit('scan-bulk:'.auth()->id(), 5, 600, 'addresses');
        $this->validate(['addresses' => ['required', 'string', 'max:50000']], ['addresses.required' => __('Enter the address of at least one website.')]);
        $recipients = $this->recipientList();
        if ($recipients === null || ! $this->humanVerified()) {
            return null;
        }

        try {
            $result = $startScan->bulk($this->addresses, self::bulkLimit(), $recipients);
        } catch (EngineException $e) {
            report($e);
            $this->addError('addresses', $e->userMessage());

            return null;
        }
        if ($result['accepted'] === 0) {
            $this->addError('addresses', __('No valid address was found.'));
            $this->dispatch('turnstile-reset');

            return null;
        }

        $this->dispatch('toast', message: trans_choice(':count analysis queued.|:count analyses queued.', $result['accepted']).($result['rejected'] !== [] ? ' '.trans_choice(':count address was refused.|:count addresses were refused.', count($result['rejected'])) : ''), type: $result['rejected'] === [] ? 'success' : 'warning', duration: 8000);

        return $this->redirectRoute(ScanAccess::isAdministrator() ? 'scans.all' : 'scans.index', ['statut' => 'active'], navigate: true);
    }

    /**
     * Who is e-mailed the report, the same for one analysis or a list. Only an administrator chooses: the site must not become a way
     * to write to strangers. Null (with the error on the field) when the entry is wrong.
     *
     * @return list<string>|null
     */
    private function recipientList(): ?array
    {
        if (! ScanAccess::isAdministrator()) {
            return [];
        }
        $this->validate(['recipients' => ['nullable', 'string', 'max:2000']]);
        $parsed = Recipients::parse($this->recipients);
        if ($parsed['invalid'] !== [] || count($parsed['valid']) > Recipients::MAX) {
            $this->addError('recipients', $parsed['invalid'] !== []
                ? __('These addresses are not valid: :list', ['list' => implode(', ', $parsed['invalid'])])
                : __('At most :max recipients.', ['max' => Recipients::MAX]));

            return null;
        }

        return $parsed['valid'];
    }

    /** How many addresses one list may hold: 10 for a member, no limit of ours for an administrator (the engine caps one request). */
    private static function bulkLimit(): int
    {
        return ScanAccess::isAdministrator() ? StartScan::MAX_BULK_ADMIN : StartScan::MAX_BULK_MEMBER;
    }

    public function render()
    {
        return view('scans::livewire.new-scan', ['isAdmin' => ScanAccess::isAdministrator(), 'maxBulk' => self::bulkLimit()])->title(__('New scan'));
    }
}
