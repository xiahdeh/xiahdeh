<?php

namespace Modules\Scans\Domain\Support;

use RuntimeException;

/** The scan engine refused a request ({@see $code} = its error code) or could not be reached ($code = "unavailable"). */
final class EngineException extends RuntimeException
{
    private function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }

    public static function rejected(string $errorCode): self
    {
        return new self($errorCode, "Engine rejected the request: {$errorCode}");
    }

    public static function unavailable(string $reason): self
    {
        return new self('unavailable', "Engine unavailable: {$reason}");
    }

    /** User-facing sentence for the error codes a form can trigger (English source string). */
    public function userMessage(): string
    {
        return match ($this->errorCode) {
            'invalid_url' => __('This address is not valid. Enter a site address such as https://example.com.'),
            'non_public_host' => __('This address cannot be analysed: it does not point to a public website.'),
            'invalid_email' => __('This e-mail address is not valid.'),
            'too_many_pending' => __('You already have analyses waiting. Wait for the report e-mail before asking for another one.'),
            'invalid_recipients' => __('One of the recipient addresses is not valid.'),
            'invalid_name', 'invalid_frequency', 'invalid_time', 'invalid_day', 'invalid_month', 'invalid_timezone' => __('The schedule settings are not valid.'),
            'too_many_schedules' => __('There are too many schedules: delete one first.'),
            'storage_full' => __('The scan storage is full. Try again later.'),
            default => __('The scan engine is not available right now. Try again in a moment.'),
        };
    }
}
