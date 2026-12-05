<?php

namespace Modules\Admin\Domain\Support;

use Illuminate\Support\Str;
use Modules\Admin\Domain\Models\AdminLog;

/**
 * A line of the journal as a sentence a person can read ("Ada Lovelace approved the account of ada@example.com"), with the
 * useful details after it. The code of the action stays in the database for searching; it is shown only when unknown.
 */
final class JournalSentence
{
    public static function for(AdminLog $log): string
    {
        $who = $log->admin_label ?: __('Someone');
        $what = $log->subject_label ?: __('an item');
        $with = ['who' => $who, 'what' => $what];

        $sentence = match ($log->action) {
            'user.created' => __(':who created the account of :what', $with),
            'user.approved' => __(':who approved the account of :what', $with),
            'user.rejected' => __(':who refused the account of :what', $with),
            'user.suspended' => __(':who suspended the account of :what', $with),
            'user.active' => __(':who reactivated the account of :what', $with),
            'user.role' => __(':who changed the role of :what', $with),
            'user.email_changed' => __(':who changed the sign-in e-mail of :what', $with),
            'user.password_reset_sent' => __(':who sent a password reset link to :what', $with),
            'user.password_set' => __(':who set a new password for :what', $with),
            'user.deleted' => __(':who deleted the account of :what', $with),
            'user.deleted_self' => __(':who deleted their own account (:what)', $with),
            'registration.opened' => __(':who opened the registrations', $with),
            'registration.closed' => __(':who closed the registrations', $with),
            'system.update_cancelled' => __(':who cancelled an update', $with),
            'system.update_queued' => __(':who started the installation of release :what', $with),
            'system.update_rollback_queued' => __(':who started the return to release :what', $with),
            'system.update_mode_changed' => __(':who changed the update mode (:what)', $with),
            'system.caches_cleared' => __(':who cleared the caches', $with),
            'system.migrated' => __(':who ran the database migrations', $with),
            'system.jobs_retried' => __(':who retried the failed jobs', $with),
            'system.test_email_sent' => __(':who sent a test e-mail', $with),
            'system.maintenance_on' => __(':who put the site in maintenance', $with),
            'system.maintenance_off' => __(':who brought the site back online', $with),
            default => null,
        };

        return $sentence ?? $who.' · '.$log->action;
    }

    /** What changed, in words ("Role: member → admin"); empty when the line has nothing more to say. */
    public static function details(AdminLog $log): string
    {
        $d = (array) $log->details;
        $parts = [];

        foreach ((array) ($d['changes'] ?? []) as $field => $pair) {
            $label = __(Str::headline((string) $field));
            $parts[] = is_array($pair) ? $label.': '.self::value($pair[0] ?? null).' → '.self::value($pair[1] ?? null) : $label;
        }
        if (isset($d['from'], $d['to'])) {
            $parts[] = self::value($d['from']).' → '.self::value($d['to']);
        }
        if (! empty($d['role'])) {
            $parts[] = __('Role: :role', ['role' => $d['role']]);
        }
        if (! empty($d['reason'])) {
            $parts[] = __('Reason: :reason', ['reason' => $d['reason']]);
        }

        return implode(' · ', array_filter($parts, fn ($p) => $p !== ''));
    }

    private static function value(mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            is_bool($value) => $value ? __('Yes') : __('No'),
            is_array($value) => implode(', ', array_map(fn ($v) => (string) $v, $value)),
            default => (string) $value,
        };
    }
}
