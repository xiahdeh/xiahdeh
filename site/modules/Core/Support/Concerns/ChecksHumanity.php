<?php

namespace Modules\Core\Support\Concerns;

use Modules\Core\Support\Turnstile;

/**
 * The Cloudflare Turnstile check of a Livewire form (put `<x-ui::turnstile />` in its view). The answer is single-use, so the widget
 * starts again whatever happens next. Without keys (development) the check is skipped.
 */
trait ChecksHumanity
{
    public string $turnstile = '';

    private function humanVerified(): bool
    {
        if (! Turnstile::enabled()) {
            return true;
        }
        $token = $this->turnstile;
        $this->turnstile = '';
        $this->dispatch('turnstile-reset');
        if (! Turnstile::verify($token, request()->ip())) {
            $this->addError('turnstile', __('The anti-robot check failed. Reload the page and try again.'));

            return false;
        }

        return true;
    }
}
