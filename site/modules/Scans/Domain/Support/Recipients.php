<?php

namespace Modules\Scans\Domain\Support;

/** The e-mail addresses that receive a report, typed as free text (one per line, or separated by commas, semicolons or spaces). */
final class Recipients
{
    public const MAX = 10;

    /**
     * @return array{valid: list<string>, invalid: list<string>} lowercased, unique, in typing order
     */
    public static function parse(string $text): array
    {
        $valid = [];
        $invalid = [];
        foreach (preg_split('/[\s,;]+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $item) {
            $mail = mb_strtolower($item);
            if (mb_strlen($mail) <= 254 && filter_var($mail, FILTER_VALIDATE_EMAIL) !== false) {
                $valid[$mail] = $mail;
            } else {
                $invalid[] = mb_substr($item, 0, 60);
            }
        }

        return ['valid' => array_values($valid), 'invalid' => $invalid];
    }

    /**
     * What a user may send reports to: an administrator, any address they typed; anybody else, only their own address
     * (the site must not become a way to e-mail strangers).
     *
     * @param  list<string>  $typed
     * @return list<string>
     */
    public static function allowedFor(bool $administrator, string $ownEmail, array $typed): array
    {
        return $administrator ? array_slice($typed, 0, self::MAX) : [mb_strtolower($ownEmail)];
    }
}
