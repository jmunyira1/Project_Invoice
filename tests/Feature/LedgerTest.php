<?php

namespace Tests\Feature;

use App\Libraries\Ledger;
use App\Libraries\Settlement;
use App\Models\AccountModel;
use App\Models\AccountMoveModel;
use App\Models\OrganisationModel;
use Tests\Support\AppTestCase;

/**
 * What is in the accounts.
 *
 * @internal
 */
final class LedgerTest extends AppTestCase
{
    public function testABalanceIsEverythingThatWentInAndOut(): void
    {
        $org     = $this->makeOrganisation();
        $mpesa   = $this->accountOf($org->id);
        $bank    = $this->accountOf($org->id, 'bank');
        $payment = $this->pay($this->makeClient($org), 10000);
        (new Settlement())->refund($payment, ['amount' => 1000, 'account_id' => $mpesa->id, 'method' => 'mpesa', 'paid_on' => date('Y-m-d')]);
        $this->payExpense($this->makeExpense($org->id, 2000), 2000, ['fee' => 30]);
        $this->payExpense($this->makeExpense($org->id, 500), 500, ['account_id' => null]);                       // the owner's own money
        $this->payExpense($this->makeExpense($org->id, 700), 700, ['voided_at' => date('Y-m-d H:i:s')]);          // cancelled
        $this->move($org->id, 'transfer', 3000, $mpesa->id, $bank->id, ['fee' => 50]);
        $this->move($org->id, 'owner_in', 400, null, $bank->id);
        $this->move($org->id, 'owner_out', 100, $bank->id, null);

        $balances = (new Ledger($org->id))->balances();

        $this->assertSame(3920.0, $balances[$mpesa->id]);  // 10000 - 1000 - 2030 - 3050
        $this->assertSame(3300.0, $balances[$bank->id]);   // 3000 + 400 - 100
        $this->assertSame(0.0, $balances[$this->accountOf($org->id, 'cash')->id]);
        $flows = [];
        foreach ((new Ledger($org->id))->flows(date('Y-m-01'), date('Y-m-t')) as $flow) {
            $flows[$flow->kind] = ($flows[$flow->kind] ?? 0.0) + $flow->in - $flow->out;
        }
        ksort($flows);
        $this->assertSame(
            ['client' => 10000.0, 'expense' => -2000.0, 'fee' => -80.0, 'owner_in' => 400.0, 'owner_out' => -100.0, 'refund' => -1000.0, 'transfer' => 0.0],
            $flows,
        );
    }

    public function testTheStartingBalanceIsWhatIsInItNow(): void
    {
        $owner = $this->makeOwner();
        $org   = $owner->getOrganisation();
        $mpesa = $this->accountOf($org->id);
        $this->pay($this->makeClient($org), 2500);                                                              // today, before starting
        $this->pay($this->makeClient($org), 9999, ['paid_on' => date('Y-m-d', strtotime('-10 days'))]);         // long before
        $this->actingAs($owner);
        $this->send('GET', 'accounts')->assertSee('how much do you have now');

        $this->htmx('POST', 'accounts/start', ["now_{$mpesa->id}" => '12000'])->assertStatus(204);

        $this->assertSame(12000.0, (new Ledger($org->id))->balances()[$mpesa->id]);
        $this->assertSame(date('Y-m-d'), $this->fresh(OrganisationModel::class, $org)->money_since->toDateString());

        // From now on, everything counts.
        $this->payExpense($this->makeExpense($org->id, 200), 200);
        $this->assertSame(11800.0, (new Ledger($org->id))->balances()[$mpesa->id]);
    }

    public function testTheHistoryShowsTheBalanceAfterEachEntry(): void
    {
        $owner  = $this->makeOwner();
        $org    = $owner->getOrganisation();
        $mpesa  = $this->accountOf($org->id);
        $client = $this->makeClient($org, ['name' => 'Baraka']);
        model(AccountModel::class)->update($mpesa->id, ['opened_on' => '2026-10-01', 'opening_balance' => 1000]);
        $this->pay($client, 500, ['paid_on' => '2026-10-20', 'reference' => 'QA1']);
        $this->pay($client, 300, ['paid_on' => '2026-11-05', 'reference' => 'QB2']);
        $this->payExpense($this->makeExpense($org->id, 100), 100, ['paid_on' => '2026-11-06', 'fee' => 5]);

        $entries = (new Ledger($org->id))->history($this->fresh(AccountModel::class, $mpesa), '2026-11-01', '2026-11-30');

        $this->assertSame([[-5.0, 1695.0], [-100.0, 1700.0], [300.0, 1800.0]], array_map(static fn ($e) => [$e->amount, $e->balance], $entries));
        $this->assertSame(['Transaction charges', 'Expense', 'Payment from client'], array_column($entries, 'label'));

        $this->actingAs($owner);
        $page = $this->send('GET', "accounts/{$mpesa->id}", ['month' => '2026-11'])->response()->getBody();
        $this->assertStringContainsString('QB2', $page);
        $this->assertStringNotContainsString('QA1', $page);
        $this->assertStringContainsString('1,695.00', $page);
        $this->assertStringContainsString('1,500.00', $page, 'What it was at the start of the month.');
    }

    public function testMovingMoneyIsNeitherIncomeNorAnExpense(): void
    {
        $owner = $this->makeOwner();
        $org   = $owner->getOrganisation();
        $mpesa = $this->accountOf($org->id)->id;
        $bank  = $this->accountOf($org->id, 'bank')->id;
        $this->actingAs($owner);
        $move = fn (array $data) => $this->htmx('POST', 'moves', $data + ['moved_on' => date('Y-m-d'), 'amount' => 1000]);

        $move(['type' => 'transfer', 'from_account_id' => $mpesa, 'to_account_id' => $mpesa])->assertSee('two different accounts');
        $move(['type' => 'transfer', 'from_account_id' => $mpesa, 'to_account_id' => $bank, 'fee' => 28])->assertStatus(204);
        $move(['type' => 'correction', 'from_account_id' => $mpesa])->assertSee('is-invalid'); // only made by checking a balance
        $this->seeNumRecords(1, 'account_moves', []);

        $id = model(AccountMoveModel::class)->first()->id;
        $this->htmx('POST', "moves/{$id}/cancel", ['reason' => 'Wrong account'])->assertStatus(204);
        $this->assertSame([0.0, 0.0], [(new Ledger($org->id))->balances()[$mpesa], (new Ledger($org->id))->balances()[$bank]]);

        $move(['type' => 'owner_in', 'to_account_id' => $bank])->assertStatus(204);
        $move(['type' => 'tax', 'from_account_id' => $bank, 'amount' => 300, 'fee' => 10])->assertStatus(204);
        $this->assertSame(690.0, (new Ledger($org->id))->balances()[$bank]);
    }

    public function testCheckingABalanceCorrectsTheDifference(): void
    {
        $owner = $this->makeOwner();
        $org   = $owner->getOrganisation();
        $cash  = $this->accountOf($org->id, 'cash');
        $this->move($org->id, 'owner_in', 1000, null, $cash->id);
        $this->actingAs($owner);

        $this->htmx('POST', "accounts/{$cash->id}/check", ['real' => '940'])->assertStatus(204);

        $this->assertSame(940.0, (new Ledger($org->id))->balances()[$cash->id]);
        $this->seeInDatabase('account_moves', ['type' => 'correction', 'from_account_id' => $cash->id, 'amount' => 60]);
        $this->assertSame(date('Y-m-d'), $this->fresh(AccountModel::class, $cash)->checked_on->toDateString());
    }

    public function testAnAccountWithMoneyInItCannotBeClosed(): void
    {
        $owner = $this->makeOwner();
        $cash  = $this->accountOf($owner->organisation_id, 'cash');
        $this->move($owner->organisation_id, 'owner_in', 1, null, $cash->id);
        $this->actingAs($owner);

        $this->send('POST', "accounts/{$cash->id}/toggle")->assertSessionHas('error');
        $this->htmx('POST', "accounts/{$cash->id}/check", ['real' => '0']);
        $this->send('POST', "accounts/{$cash->id}/toggle")->assertSessionHas('success');

        $this->assertNotNull($this->fresh(AccountModel::class, $cash)->closed_at);
        $form = $this->htmx('GET', 'payments/create')->response()->getBody();
        $this->assertStringContainsString('>Bank</option>', $form);
        $this->assertStringNotContainsString("<option value=\"{$cash->id}\"", $form);
    }

    private function move(int $organisationId, string $type, float $amount, ?int $from, ?int $to, array $data = []): void
    {
        model(AccountMoveModel::class)->insert($data + [
            'organisation_id' => $organisationId, 'type' => $type, 'from_account_id' => $from, 'to_account_id' => $to,
            'amount'          => $amount, 'fee' => 0, 'moved_on' => date('Y-m-d'),
        ]);
    }

}
