{{-- Sticky banner of the simple analysis, just above the bottom bar: an invitation to book a call. A plain link (the button component keeps `target` for Livewire, and in an iframe this one must open a new tab). --}}
<aside class="scans__cta" aria-labelledby="cta-title">
    <span class="scans__info-icon scans__info-icon--inverse" aria-hidden="true"><x-ui::icon name="information-circle" /></span>
    <h2 id="cta-title">{{ __('Need to improve the quality of your website?') }}</h2>
    <a class="btn btn--sm scans__cta-button" href="{{ \Modules\Scans\Domain\Support\ReportSettings::bookingUrl() }}" target="_blank" rel="noopener"><x-ui::icon name="calendar-days" /> {{ __('Book an appointment') }}</a>
</aside>
