<?php

namespace Modules\Admin\Domain\Support;

use Modules\Admin\Domain\Updates\ReleaseSignature;
use Modules\Admin\Domain\Updates\UpdatePaths;

/**
 * What the release script wrote next to the code (`release.json` at the root of the ZIP): when it was built and the
 * result of `composer audit` at that moment, so the server needs no Composer to know about known vulnerabilities.
 * Absent in a development copy.
 */
final class ReleaseInfo
{
    /** @param ?string $file where the release file is (default: next to the code); tests point it elsewhere */
    public function __construct(private readonly ?string $file = null) {}

    public function path(): string
    {
        return $this->file ?? base_path('release.json');
    }

    /** The id of the installed release (written by the release script), or null for a development copy. */
    public function id(): ?string
    {
        return $this->build()['id'] ?? null;
    }

    /**
     * @return ?array{id: ?string, type: ?string, built_at: ?string, audit: ?array{count: int, advisories: list<array{package: string, title: string, link: ?string}>}}
     */
    public function build(): ?array
    {
        if (! is_file($this->path())) {
            return null;
        }
        $data = json_decode((string) file_get_contents($this->path()), true);
        if (! is_array($data)) {
            return null;
        }

        $audit = null;
        if (is_array($data['audit'] ?? null)) {
            $advisories = [];
            foreach (array_slice(is_array($data['audit']['advisories'] ?? null) ? $data['audit']['advisories'] : [], 0, 50) as $advisory) {
                if (! is_array($advisory)) {
                    continue;
                }
                $link = isset($advisory['link']) && is_string($advisory['link']) && str_starts_with($advisory['link'], 'https://') ? $advisory['link'] : null;
                $advisories[] = ['package' => mb_substr((string) ($advisory['package'] ?? '?'), 0, 120), 'title' => mb_substr((string) ($advisory['title'] ?? ''), 0, 200), 'link' => $link];
            }
            $audit = ['count' => max((int) ($data['audit']['count'] ?? count($advisories)), count($advisories)), 'advisories' => $advisories];
        }

        return [
            'id' => UpdatePaths::isValidId($data['id'] ?? null) ? $data['id'] : null,
            'type' => in_array($data['type'] ?? null, ReleaseSignature::TYPES, true) ? $data['type'] : null,
            'built_at' => is_string($data['built_at'] ?? null) ? $data['built_at'] : null,
            'audit' => $audit,
        ];
    }
}
