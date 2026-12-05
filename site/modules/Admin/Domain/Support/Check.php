<?php

namespace Modules\Admin\Domain\Support;

/** One line of the System page: what was looked at, how it is, and what to do about it. */
final class Check
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const BAD = 'bad';

    public const INFO = 'info';

    private function __construct(
        public readonly string $status,
        public readonly string $label,
        public readonly string $detail = '',
        public readonly ?string $link = null,
    ) {}

    public static function ok(string $label, string $detail = '', ?string $link = null): self
    {
        return new self(self::OK, $label, $detail, $link);
    }

    public static function warn(string $label, string $detail = '', ?string $link = null): self
    {
        return new self(self::WARN, $label, $detail, $link);
    }

    public static function bad(string $label, string $detail = '', ?string $link = null): self
    {
        return new self(self::BAD, $label, $detail, $link);
    }

    /** Neutral information: nothing to act on (a feature that is simply off, a development environment…). */
    public static function info(string $label, string $detail = '', ?string $link = null): self
    {
        return new self(self::INFO, $label, $detail, $link);
    }

    /** Does this line ask for the administrator's attention? */
    public function needsAttention(): bool
    {
        return $this->status === self::WARN || $this->status === self::BAD;
    }
}
