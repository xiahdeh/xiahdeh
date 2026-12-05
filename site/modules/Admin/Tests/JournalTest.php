<?php

namespace Modules\Admin\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Accounts\Domain\Factories\UserFactory;
use Modules\Admin\Domain\Models\AdminLog;
use Modules\Admin\Domain\Support\JournalSentence;
use Modules\Admin\Http\Livewire\JournalPage;
use Tests\TestCase;

/** Administration > Journal: readable sentences, search, and no way to erase it. */
class JournalTest extends TestCase
{
    use RefreshDatabase;

    private function line(string $action, ?string $subject = null, array $details = []): AdminLog
    {
        return AdminLog::query()->create([
            'admin_id' => null, 'admin_label' => 'Ada Lovelace', 'subject_label' => $subject, 'action' => $action,
            'details' => $details ?: null, 'ip' => '127.0.0.1', 'created_at' => now(),
        ]);
    }

    public function test_a_line_reads_as_a_sentence_and_never_shows_the_action_code(): void
    {
        $this->line('user.approved', 'grace@example.test');

        Livewire::actingAs(UserFactory::new()->admin()->create())->test(JournalPage::class)
            ->assertSee('Ada Lovelace approved the account of grace@example.test')
            ->assertDontSee('user.approved');
    }

    public function test_the_details_say_what_changed(): void
    {
        $log = $this->line('user.role', 'grace@example.test', ['changes' => ['role' => ['member', 'admin']], 'reason' => 'Promoted']);

        $this->assertSame('Role: member → admin · Reason: Promoted', JournalSentence::details($log));
    }

    public function test_an_unknown_action_still_shows_a_line(): void
    {
        $log = $this->line('something.new');

        $this->assertSame('Ada Lovelace · something.new', JournalSentence::for($log));
    }

    public function test_the_journal_cannot_be_emptied_from_the_page(): void
    {
        $this->line('user.suspended');

        $page = Livewire::actingAs(UserFactory::new()->admin()->create())->test(JournalPage::class);
        $page->assertDontSee('Empty the journal');

        $this->assertFalse(method_exists(JournalPage::class, 'clear'));
        $this->assertSame(1, AdminLog::query()->count());
    }

    public function test_a_member_cannot_read_it(): void
    {
        $this->line('user.suspended');

        Livewire::actingAs(UserFactory::new()->create())->test(JournalPage::class)->assertForbidden();
    }
}
