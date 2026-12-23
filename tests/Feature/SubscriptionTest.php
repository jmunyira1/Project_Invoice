<?php

namespace Tests\Feature;

use App\Libraries\DailyWork;
use App\Libraries\RepeatPeriod;
use App\Models\DocumentModel;
use App\Models\ItemModel;
use App\Models\SubscriptionModel;
use CodeIgniter\I18n\Time;
use Tests\Support\AppTestCase;

/**
 * Services that are invoiced every month or year.
 *
 * @internal
 */
final class SubscriptionTest extends AppTestCase
{
    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    public function testTheEndOfTheMonthStaysTheEndOfTheMonth(): void
    {
        $this->assertSame('2027-02-28', RepeatPeriod::next('2027-01-31', 'month', 31));
        $this->assertSame('2027-03-31', RepeatPeriod::next('2027-02-28', 'month', 31));
        $this->assertSame('2028-02-29', RepeatPeriod::next('2028-01-30', 'month', 30));
        $this->assertSame('2027-03-15', RepeatPeriod::next('2026-12-15', 'quarter', 15));
        $this->assertSame('2027-12-14', RepeatPeriod::end('2026-12-15', 'year', 15));
    }

    public function testInvoicesArePreparedWhenServicesAreDue(): void
    {
        Time::setTestNow('2026-11-24 08:00:00');
        $owner  = $this->makeOwner($this->makeOrganisation(['invoice_due_days' => 7]));
        $org    = $owner->getOrganisation();
        $client = $this->makeClient($org);
        $this->actingAs($owner);
        $this->htmx('POST', 'subscriptions', $this->form($client->id, ['name' => 'Hosting', 'unit_price' => 1500, 'unit_cost' => 400, 'next_on' => '2026-12-01']))->assertStatus(204);
        $this->htmx('POST', 'subscriptions', $this->form($client->id, ['name' => 'Domain', 'unit_price' => 1200, 'period' => 'year', 'next_on' => '2026-12-01']))->assertStatus(204);
        $this->seeNumRecords(0, 'documents', []);

        Time::setTestNow('2026-11-26 08:00:00'); // five days before
        $this->assertSame(1, DailyWork::run($org)['invoices'], 'One invoice for both services.');
        $this->assertSame(0, DailyWork::run($org)['invoices'], 'Only once.');

        $invoice = model(DocumentModel::class)->first();
        $this->assertSame([2700.0, 'Draft', 400.0], [$invoice->total, $invoice->status_label, $invoice->expected_cost]);
        $this->assertStringContainsString('1 Dec 2026 – 31 Dec 2026', $invoice->lines[0]->description);
        $this->assertStringContainsString('1 Dec 2026 – 30 Nov 2027', $invoice->lines[1]->description);
        $this->seeInDatabase('subscriptions', ['name' => 'Hosting', 'next_on' => '2027-01-01']);
        $this->seeInDatabase('subscriptions', ['name' => 'Domain', 'next_on' => '2027-12-01']);
    }

    public function testMissedMonthsAreCaughtUp(): void
    {
        Time::setTestNow('2026-09-01 08:00:00');
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation());
        $this->actingAs($owner);
        $this->htmx('POST', 'subscriptions', $this->form($client->id, ['next_on' => '2026-10-10']))->assertStatus(204);

        Time::setTestNow('2026-12-23 08:00:00'); // nobody looked for months
        $this->assertSame(1, DailyWork::run($owner->getOrganisation())['invoices']);

        $this->assertCount(3, model(DocumentModel::class)->first()->lines); // October, November and December
        $this->seeInDatabase('subscriptions', ['next_on' => '2027-01-10']);
    }

    public function testAWrongYearOrPriceIsRefused(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation());
        $this->actingAs($owner);

        // A year typed as "26" arrives like this.
        $this->htmx('POST', 'subscriptions', $this->form($client->id, ['next_on' => '0026-12-23']))->assertSee('Check the year');
        $this->htmx('POST', 'subscriptions', $this->form($client->id, ['next_on' => '2006-12-23']))->assertSee('more than a year ago');
        $this->htmx('POST', 'subscriptions', $this->form($client->id, ['next_on' => date('Y-m-d'), 'quantity' => 90_000_000, 'unit_price' => 900_000_000]))->assertSee('too large');

        $this->seeNumRecords(0, 'subscriptions', []);
    }

    public function testAPausedServiceIsNotInvoiced(): void
    {
        Time::setTestNow('2026-09-01 08:00:00');
        $owner  = $this->makeOwner();
        $org    = $owner->getOrganisation();
        $client = $this->makeClient($org);
        $this->actingAs($owner);
        $this->htmx('POST', 'subscriptions', $this->form($client->id, ['next_on' => '2026-10-10']));
        $id = model(SubscriptionModel::class)->first()->id;
        $this->send('PATCH', "subscriptions/{$id}/status", ['status' => 'paused'])->assertRedirect();

        Time::setTestNow('2026-12-23 08:00:00');
        $this->assertSame(0, DailyWork::run($org)['invoices']);

        // Going on does not invoice the time it stood still.
        $this->send('PATCH', "subscriptions/{$id}/status", ['status' => 'active'])->assertRedirect();
        $this->seeNumRecords(0, 'documents', []);
        $this->seeInDatabase('subscriptions', ['id' => $id, 'next_on' => '2027-01-10']);
    }

    public function testTheNextInvoiceCanBeMadeEarly(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation());
        $this->actingAs($owner);
        $next = date('Y-m-15', strtotime('first day of +2 months'));
        $this->htmx('POST', 'subscriptions', $this->form($client->id, ['next_on' => $next]));
        $id = model(SubscriptionModel::class)->first()->id;

        $this->send('POST', "subscriptions/{$id}/invoice")->assertRedirect();

        $this->seeNumRecords(1, 'documents', ['type' => 'invoice', 'client_id' => $client->id]);
        $this->seeInDatabase('subscriptions', ['id' => $id, 'next_on' => RepeatPeriod::next($next, 'month', 15)]);
        $this->send('GET', 'subscriptions')->assertSee('1,500.00');
    }

    public function testAProductKeepsItsPriceOnOldInvoices(): void
    {
        $owner  = $this->makeOwner();
        $client = $this->makeClient($owner->getOrganisation());
        $this->actingAs($owner);
        $this->htmx('POST', 'items', ['type' => 'product', 'name' => 'Router', 'unit_price' => 4500, 'unit_cost' => 3000])->assertStatus(204);
        $item = model(ItemModel::class)->first();
        $this->assertStringContainsString('Router', $this->send('GET', 'documents/create')->response()->getBody());
        $this->send('POST', 'documents', [
            'type'  => 'invoice', 'client_id' => $client->id, 'template_id' => $owner->getOrganisation()->default_template_id, 'issue_date' => date('Y-m-d'),
            'lines' => [['name' => 'Router', 'quantity' => 1, 'unit_price' => 4500, 'unit_cost' => 3000, 'item_id' => $item->id]],
        ])->assertRedirect();

        $this->htmx('PATCH', "items/{$item->id}", ['type' => 'product', 'name' => 'Router', 'unit_price' => 5000])->assertStatus(204);
        $this->assertSame(4500.0, model(DocumentModel::class)->first()->total);

        $this->send('DELETE', "items/{$item->id}")->assertRedirect();
        $this->seeInDatabase('document_lines', ['name' => 'Router', 'item_id' => null]);
    }

    private function form(int $clientId, array $data = []): array
    {
        return $data + [
            'client_id' => $clientId, 'name' => 'Website care', 'quantity' => 1, 'unit_price' => 1500, 'period' => 'month', 'days_before' => 5,
        ];
    }
}
