<?php

namespace Tests\Feature;

use App\Entities\Organisation;
use App\Libraries\ToDo;
use App\Models\AccountModel;
use App\Models\DocumentModel;
use App\Models\InstallmentModel;
use App\Models\OrganisationModel;
use App\Models\RepeatExpenseModel;
use App\Models\SubscriptionModel;
use CodeIgniter\I18n\Time;
use CodeIgniter\Test\Mock\MockInputOutput;
use CodeIgniter\CLI\CLI;
use Tests\Support\AppTestCase;

/**
 * The dashboard, the list of what needs doing, and what is done by itself.
 *
 * @internal
 */
final class DashboardTest extends AppTestCase
{
    protected function tearDown(): void
    {
        Time::setTestNow();

        parent::tearDown();
    }

    public function testAnOwnerSeesHowTheBusinessStands(): void
    {
        Time::setTestNow('2026-12-23 10:00:00');
        $owner  = $this->makeOwner();
        $org    = $owner->getOrganisation();
        $client = $this->makeClient($org);
        $this->openAccounts($org, '2026-12-01');

        // Two unpaid invoices of which one is late, and two that do not count.
        $this->makeInvoice($client, 1000, 0, ['issue_date' => '2026-12-01', 'due_date' => '2026-12-22']);
        $this->pay($this->makeInvoice($client, 500, 0, ['issue_date' => '2026-12-20', 'due_date' => '2027-01-03']), 200, ['paid_on' => '2026-12-21']);
        $this->makeDocument($client, 7777);
        $this->makeDocument($client, 8888, 0, ['type' => 'quote', 'sent_at' => '2026-12-23 09:00:00']);
        $this->makeInvoice($this->makeClient($this->makeOrganisation()), 9999); // not ours
        // One bill is paid, one is late.
        $this->payExpense($this->makeExpense($org->id, 50, ['incurred_on' => '2026-12-05']), 50, ['paid_on' => '2026-12-05']);
        $this->makeExpense($org->id, 80, ['incurred_on' => '2026-12-05', 'due_on' => '2026-12-10']);
        $this->actingAs($owner);

        $text = $this->textOf('/');

        $this->assertStringContainsString('Money you have KES 150.00', $text);
        $this->assertStringContainsString('Profit this month KES 150.00 KES 200.00 came in November 2026: KES 0.00', $text);
        $this->assertStringContainsString('Clients owe you KES 1,300.00 KES 1,000.00 overdue', $text);
        $this->assertStringContainsString('You owe KES 80.00 KES 80.00 late', $text);
        $this->assertStringContainsString('Dec 2026 200.00 50.00 150.00', $text); // the table under the chart
    }

    public function testMembersSeeNoBalancesAndNoProfit(): void
    {
        $org = $this->makeOrganisation();
        $this->pay($this->makeClient($org), 123);
        $this->actingAs($this->makeUser($org));

        $text = $this->textOf('/');

        $this->assertStringContainsString('Clients owe you', $text);
        $this->assertStringContainsString('123.00', $text); // the latest payments are for everybody
        foreach (['Money you have', 'Profit', 'Income and expenses', 'Reports', 'Accounts', 'Enter how much'] as $hidden) {
            $this->assertStringNotContainsString($hidden, $text);
        }
    }

    public function testTheListSaysWhatNeedsDoing(): void
    {
        Time::setTestNow('2026-12-23 10:00:00');
        $org = $this->makeOrganisation();
        $this->assertSame([
            'Enter how much is in M-Pesa, the bank and cash now',
            'Fill in how clients can pay you: it is printed on your invoices',
        ], $this->todo($org));

        $this->openAccounts($org, '2026-12-01');
        model(AccountModel::class)->update($this->accountOf($org->id)->id, ['pay_to' => 'Till 123456']);
        model(OrganisationModel::class)->update($org->id, ['etims_enabled' => true]);
        $org = $this->fresh(OrganisationModel::class, $org);
        $this->assertSame([], $this->todo($org));

        $client  = $this->makeClient($org);
        $project = $this->makeProject($org, ['title' => 'Website'], $client);
        $quote   = ['type' => 'quote', 'issue_date' => '2026-12-18', 'due_date' => '2027-01-20'];
        $this->makeInvoice($client, 1000, 0, ['issue_date' => '2026-12-01', 'due_date' => '2026-12-22']);
        $this->makeInvoice($client, 60, 0, ['issue_date' => '2026-12-01', 'due_date' => '2026-12-23', 'etims_number' => 'KRA1']); // due today: not late
        $this->makeDocument($client, 10);
        $this->makeDocument($client, 10, 0, $quote + ['sent_at' => '2026-12-20 23:00:00']);
        $this->makeDocument($client, 10, 0, $quote + ['sent_at' => '2026-12-21 01:00:00']); // only two days ago
        $accepted = $this->makeDocument($client, 10, 0, $quote + ['sent_at' => '2026-12-20 23:00:00', 'accepted' => 1]);
        $invoiced = $this->makeDocument($client, 10, 0, $quote + ['sent_at' => '2026-12-20 23:00:00', 'accepted' => 1]);
        $this->makeInvoice($client, 10, 0, ['source_id' => $invoiced->id, 'due_date' => '2027-01-20', 'etims_number' => 'KRA2']);
        $ids = ['organisation_id' => $org->id, 'project_id' => $project->id];
        model(InstallmentModel::class)->insert($ids + ['label' => 'Deposit', 'amount' => 580, 'due_date' => '2026-12-28']);
        model(InstallmentModel::class)->insert($ids + ['label' => 'Later', 'amount' => 580, 'due_date' => '2027-01-28']);
        $this->makeExpense($org->id, 80, ['due_on' => '2026-12-10']);
        $this->payExpense($this->makeExpense($org->id, 100, ['due_on' => '2026-12-30']), 40, ['withheld' => 5]);
        $this->makeExpense($org->id, 3000, ['due_on' => '2027-02-01']);
        $this->pay($client, 95, ['withheld' => 5]);
        model(AccountModel::class)->update($this->accountOf($org->id, 'bank')->id, ['name' => 'Equity', 'opened_on' => '2026-11-01', 'checked_on' => '2026-11-10']);

        $this->assertSame([
            '1 invoice is overdue: KES 900.00', // the client paid 100 of it
            '1 bill is late: KES 80.00',
            '1 invoice has no eTIMS number yet',
            '“Deposit” of Website is due on 28 Dec 2026 and has no invoice',
            '1 bill to pay this week: KES 55.00',
            'Pay KES 5.00 to KRA: tax you kept back from freelancers',
            '1 draft to check and send',
            '1 accepted quote has no invoice yet',
            '1 quote has had no answer for 3 days or more',
            'Ask Acme Ltd for the certificate of the KES 5.00 tax they kept back',
            'Check Equity: is the balance still right?',
        ], $this->todo($org));
        $this->assertNotContains('Pay KES 5.00 to KRA: tax you kept back from freelancers', $this->todo($org, owner: false));

        // The links open lists with exactly those documents.
        $this->actingAs($this->makeOwner($org));
        $this->assertStringContainsString($accepted->number, $this->textOf('documents', ['status' => 'accepted']));
        $this->assertStringNotContainsString($invoiced->number, $this->textOf('documents', ['status' => 'accepted']));
        $this->assertStringContainsString('KES 900.00 to be paid', $this->textOf('documents', ['status' => 'overdue']));
        $this->assertStringContainsString('1 invoice is overdue', $this->textOf('clients')); // under the bell
    }

    public function testOpeningTheDashboardDoesTheDailyWork(): void
    {
        Time::setTestNow('2026-12-23 10:00:00');
        $owner = $this->makeOwner();
        $this->addRepeats($owner->getOrganisation());
        $this->actingAs($owner);

        $text = $this->textOf('/');
        $this->textOf('/'); // again changes nothing

        $this->assertStringContainsString('1 draft to check and send', $text);
        $this->seeNumRecords(1, 'documents', ['organisation_id' => $owner->organisation_id, 'sent_at' => null]);
        $this->seeNumRecords(1, 'expenses', ['organisation_id' => $owner->organisation_id, 'title' => 'Rent', 'due_on' => '2026-12-28']);
    }

    public function testTheDailyCommandWorksForEveryOrganisation(): void
    {
        Time::setTestNow('2026-12-23 10:00:00');
        [$first, $second] = [$this->makeOrganisation(), $this->makeOrganisation()];
        $this->addRepeats($first);
        $this->addRepeats($second);

        $io = new MockInputOutput();
        CLI::setInputOutput($io);
        command('app:daily');
        CLI::resetInputOutput();

        $output = $io->getOutput();
        foreach ([$first, $second] as $org) {
            $this->assertStringContainsString("{$org->name}: 1 invoices prepared, 1 expenses added.", $output);
            $this->assertSame(1, model(DocumentModel::class)->where('organisation_id', $org->id)->countAllResults());
        }
    }

    // ── Helpers ────────────────────────────────────────────────────

    /**
     * @return list<string>
     */
    private function todo(Organisation $org, bool $owner = true): array
    {
        return array_map(static fn (object $item): string => $item->text, ToDo::items($org, $owner));
    }

    private function openAccounts(Organisation $org, string $day): void
    {
        model(OrganisationModel::class)->update($org->id, ['money_since' => $day]);
        model(AccountModel::class)->where('organisation_id', $org->id)->set('opened_on', $day)->update();
    }

    private function addRepeats(Organisation $org): void
    {
        model(SubscriptionModel::class)->insert([
            'organisation_id' => $org->id, 'client_id' => $this->makeClient($org)->id, 'name' => 'Hosting', 'quantity' => 1,
            'unit_price'      => 500, 'period' => 'month', 'next_on' => '2026-12-28', 'anchor_day' => 28, 'days_before' => 7,
        ]);
        model(RepeatExpenseModel::class)->insert([
            'organisation_id' => $org->id, 'category_id' => $this->categoryOf($org->id), 'title' => 'Rent', 'amount' => 900,
            'period'          => 'month', 'next_on' => '2026-12-28', 'anchor_day' => 28,
        ]);
    }

    /**
     * The visible text of a page, with single spaces.
     */
    private function textOf(string $path, array $query = []): string
    {
        $body = $this->send('GET', $path, $query)->response()->getBody();

        return trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $body)))));
    }
}
