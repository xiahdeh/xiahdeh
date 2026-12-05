<?php

namespace Modules\Scans\Http\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Core\Support\Attempts;
use Modules\Core\Support\Turnstile;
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
    public string $address = '';

    public string $recipients = '';

    public string $addresses = '';

    public bool $bulk = false;

    public string $turnstile = '';

    public function toggleBulk(): void
    {
        $this->bulk = ! $this->bulk;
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

        $this->validate(['address' => ['required', 'string', 'max:2048'], 'recipients' => ['nullable', 'string', 'max:2000']], [
            'address.required' => __('Enter the address of a website.'),
        ]);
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
        if (! $this->humanVerified()) {
            return null;
        }

        try {
            $id = $startScan($normalized, $recipients);
        } catch (EngineException $e) {
            report($e);
            $this->addError('address', $e->userMessage());
            $this->dispatch('turnstile-reset');

            return null;
        }

        return $this->redirectRoute('scans.show', ['id' => $id], navigate: true);
    }

    private function startBulk(StartScan $startScan)
    {
        Attempts::limit('scan-bulk:'.auth()->id(), 5, 600, 'addresses');
        $this->validate(['addresses' => ['required', 'string', 'max:50000']], ['addresses.required' => __('Enter the address of at least one website.')]);
        if (! $this->humanVerified()) {
            return null;
        }

        try {
            $result = $startScan->bulk($this->addresses, self::bulkLimit());
        } catch (EngineException $e) {
            report($e);
            $this->addError('addresses', $e->userMessage());
            $this->dispatch('turnstile-reset');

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

    /** How many addresses one list may hold: 10 for a member, no limit of ours for an administrator (the engine caps one request). */
    private static function bulkLimit(): int
    {
        return ScanAccess::isAdministrator() ? StartScan::MAX_BULK_ADMIN : StartScan::MAX_BULK_MEMBER;
    }

    /** The anti-robot answer is single-use: whatever happens next, the widget starts again. Without keys (development) the check is skipped. */
    private function humanVerified(): bool
    {
        if (! Turnstile::enabled()) {
            return true;
        }
        $token = $this->turnstile;
        $this->turnstile = '';
        if (! Turnstile::verify($token, request()->ip())) {
            $this->addError('turnstile', __('The anti-robot check failed. Reload the page and try again.'));
            $this->dispatch('turnstile-reset');

            return false;
        }

        return true;
    }

    public function render()
    {
        return view('scans::livewire.new-scan', ['isAdmin' => ScanAccess::isAdministrator(), 'maxBulk' => self::bulkLimit()])->title(__('New scan'));
    }
}
