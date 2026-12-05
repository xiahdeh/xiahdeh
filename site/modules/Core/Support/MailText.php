<?php

namespace Modules\Core\Support;

/** Text that comes from a person (a name, an address) and goes into a markdown e-mail: shown as it is, never as formatting or a link. */
final class MailText
{
    public static function plain(string $text): string
    {
        return (string) preg_replace('/([\\`*_{}\[\]()#+!|<>~])/', '\\$1', strip_tags($text));
    }
}
