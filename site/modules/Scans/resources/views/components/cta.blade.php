{{-- Banner at the end of a report: an invitation to book a call. A plain link (the button component keeps `target` for Livewire, and in an iframe this one must open a new tab). --}}
<aside class="scans__cta" aria-labelledby="cta-title">
    <span class="scans__cta-icon" aria-hidden="true"><x-ui::icon name="question-mark-circle" /></span>
    <div class="scans__cta-text">
        <h2 id="cta-title">{{ __('Need help to improve the quality of your website?') }}</h2>
        <p>{{ __('Let’s talk for free for 30 minutes about your project, to find your priorities and define an action plan.') }}</p>
    </div>
    <a class="btn scans__cta-button" href="{{ \Modules\Scans\Domain\Support\ReportSettings::bookingUrl() }}" target="_blank" rel="noopener"><x-ui::icon name="calendar-days" /> {{ __('Book an appointment') }}</a>
</aside>
