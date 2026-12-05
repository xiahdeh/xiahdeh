<?php

namespace Modules\Core\Support;

/**
 * The kinds of notification the application can send ("analysis finished", "update installed"...).
 * Each module registers its own in its provider; the Notifications module lists them in the user's settings.
 * A user chooses, per category, two channels: app (the bell) and e-mail.
 * A category flagged `admin` is system news (security advisory, update result): only administrators see and set it.
 */
final class NotificationCategories
{
    /** @var array<string, array{label: string, description: string, module: ?string, admin: bool}> */
    private array $categories = [];

    public function add(string $key, string $label, string $description = '', ?string $module = null, bool $admin = false): void
    {
        $this->categories[$key] = compact('label', 'description', 'module', 'admin');
    }

    public function has(string $key): bool
    {
        return isset($this->categories[$key]);
    }

    /** @return array<string, array{label: string, description: string, module: ?string, admin: bool}> what every user may choose (English sources: translate when rendering) */
    public function forUsers(): array
    {
        return array_filter($this->categories, fn (array $category) => ! $category['admin']);
    }

    /** @return array<string, array{label: string, description: string, module: ?string, admin: bool}> the system categories, for administrators */
    public function forAdministrators(): array
    {
        return array_filter($this->categories, fn (array $category) => $category['admin']);
    }
}
