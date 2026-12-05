<?php

namespace Modules\Scans\Http\Livewire;

use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Core\Support\Concerns\ForAdministrators;
use Modules\Core\Support\Settings;
use Modules\Scans\Domain\Support\ReportSettings;

/** Settings > Reports: what the reports say about the sender, today the page where a reader books a call. Administrators only. */
#[Layout('core::layouts.app')]
class ReportSettingsPage extends Component
{
    use ForAdministrators;

    public string $bookingUrl = '';

    public function mount(Settings $settings): void
    {
        $this->bookingUrl = (string) $settings->get(ReportSettings::BOOKING_URL, '');
    }

    public function save(Settings $settings): void
    {
        $this->administratorsOnly();
        $this->bookingUrl = trim($this->bookingUrl);

        if ($this->bookingUrl !== '' && ! ReportSettings::isValidUrl($this->bookingUrl)) {
            $this->addError('bookingUrl', __('Enter a full https:// address.'));

            return;
        }

        $settings->set(ReportSettings::BOOKING_URL, $this->bookingUrl);
        $this->dispatch('toast', message: __('Saved.'), type: 'success');
    }

    public function render()
    {
        return view('scans::livewire.report-settings')->title(__('Reports'));
    }
}
