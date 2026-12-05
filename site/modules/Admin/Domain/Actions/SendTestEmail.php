<?php

namespace Modules\Admin\Domain\Actions;

use Illuminate\Support\Facades\Mail;
use Modules\Accounts\Domain\Models\User;
use Modules\Core\Events\AdminActionPerformed;

/** Sends a short message to the administrator's own address, to prove that e-mail sending works. */
final class SendTestEmail
{
    public function __invoke(User $admin): void
    {
        $name = (string) config('xiahdeh.name');
        Mail::raw(
            __('This is a test message from :name. If you can read it, e-mail sending works.', ['name' => $name]),
            fn ($message) => $message->to($admin->email)->subject(__('Test message from :name', ['name' => $name])),
        );
        AdminActionPerformed::dispatch($admin, 'system.test_email_sent');
    }
}
