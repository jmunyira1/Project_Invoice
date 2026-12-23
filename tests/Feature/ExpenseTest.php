<?php

namespace Tests\Feature;

use App\Libraries\DailyWork;
use App\Libraries\Ledger;
use App\Models\ExpenseModel;
use App\Models\ExpensePaymentModel;
use App\Models\RepeatExpenseModel;
use App\Models\SupplierModel;
use CodeIgniter\I18n\Time;
use Tests\Support\AppTestCase;

/**
 * What the business buys, and what it still has to pay.
 *
 * @internal
 */
final class ExpenseTest extends AppTestCase
{
    protected function tearDown(): void
    {
        Time::setTestNow();
        parent::tearDown();
    }

    public function testAnExpenseIsRecordedAndPaidInOneForm(): void
    {
        $owner   = $this->makeOwner();
        $project = $this->makeProject($owner->getOrganisation());
        $mpesa   = $this->accountOf($owner->organisation_id);
        $this->actingAs($owner);
        $this->htmx('GET', 'expenses/create', ['project_id' => $project->id])->assertSee('Record an Expense');

        $this->htmx('POST', 'expenses', $this->form($owner->organisation_id, [
            'supplier' => 'Kamau Prints', 'project_id' => $project->id, 'paid' => 'now', 'account_id' => $mpesa->id, 'fee' => 23, 'payment_reference' => 'QZ9',
        ]))->assertStatus(204);

        $expense = model(ExpenseModel::class)->first();
        $this->assertSame([1500.0, 1500.0, 0.0], [$expense->amount, $expense->paid, $expense->balance]);
        $this->assertSame(['Kamau Prints', $project->id], [$expense->supplier->name, $expense->project_id]);
        $this->seeInDatabase('expense_payments', ['expense_id' => $expense->id, 'account_id' => $mpesa->id, 'amount' => 1500, 'fee' => 23, 'reference' => 'QZ9']);
        $this->assertSame(-1523.0, (new Ledger($owner->organisation_id))->balances()[$mpesa->id]);

        // Editing changes the payment along with it.
        $this->htmx('PATCH', "expenses/{$expense->id}", $this->form($owner->organisation_id, ['amount' => 1600, 'supplier' => 'Kamau Prints', 'paid' => 'now', 'account_id' => $mpesa->id]))->assertStatus(204);
        $this->assertSame([1600.0, 0.0], [$this->fresh(ExpenseModel::class, $expense)->paid, $this->fresh(ExpenseModel::class, $expense)->balance]);
        $this->seeNumRecords(1, 'suppliers', []);
        $this->seeNumRecords(1, 'expense_payments', []);
    }

    public function testABillIsPaidLaterInParts(): void
    {
        $owner = $this->makeOwner();
        $bank  = $this->accountOf($owner->organisation_id, 'bank');
        $this->actingAs($owner);
        $this->htmx('POST', 'expenses', $this->form($owner->organisation_id, ['paid' => 'later', 'due_on' => date('Y-m-d', strtotime('-1 day'))]))->assertStatus(204);
        $expense = model(ExpenseModel::class)->first();
        $this->assertSame(1500.0, $expense->balance);
        $this->send('GET', 'expenses', ['show' => 'to_pay'])->assertSee('1,500.00');
        $pay = fn (float $amount) => $this->htmx('POST', "expenses/{$expense->id}/pay", ['account_id' => $bank->id, 'amount' => $amount, 'paid_on' => date('Y-m-d')]);

        $pay(1000)->assertStatus(204);
        $pay(501)->assertSee('more than the KES 500.00');
        $pay(500)->assertStatus(204);

        $this->assertSame(0.0, $this->fresh(ExpenseModel::class, $expense)->balance);
        $this->assertSame([], model(ExpenseModel::class)->unpaid($owner->organisation_id)->findAll());
    }

    public function testEditingKeepsTheDayItWasPaid(): void
    {
        $owner = $this->makeOwner();
        $bank  = $this->accountOf($owner->organisation_id, 'bank');
        $this->actingAs($owner);
        $form = $this->form($owner->organisation_id, ['incurred_on' => '2026-10-25']);
        $this->htmx('POST', 'expenses', ['paid' => 'later'] + $form)->assertStatus(204);
        $expense = model(ExpenseModel::class)->first();
        $this->htmx('POST', "expenses/{$expense->id}/pay", ['account_id' => $bank->id, 'amount' => 1500, 'paid_on' => '2026-11-02'])->assertStatus(204);

        $this->assertStringContainsString('value="2026-11-02"', $this->htmx('GET', "expenses/{$expense->id}/edit")->response()->getBody());
        $this->htmx('PATCH', "expenses/{$expense->id}", ['paid' => 'now', 'account_id' => $bank->id, 'paid_on' => '2026-11-02', 'etims_number' => 'KRA77'] + $form)->assertStatus(204);
        $this->seeInDatabase('expense_payments', ['expense_id' => $expense->id, 'paid_on' => '2026-11-02', 'voided_at' => null]);

        // Paid the same day: both dates are corrected together.
        $this->htmx('PATCH', "expenses/{$expense->id}", ['paid' => 'now', 'account_id' => $bank->id, 'paid_on' => '', 'incurred_on' => '2026-10-24'] + $form)->assertStatus(204);
        $this->seeInDatabase('expense_payments', ['expense_id' => $expense->id, 'paid_on' => '2026-10-24', 'voided_at' => null]);
    }

    public function testADollarPurchaseCostsWhatWasReallyPaid(): void
    {
        $owner = $this->makeOwner();
        $bank  = $this->accountOf($owner->organisation_id, 'bank');
        $this->actingAs($owner);
        $this->htmx('POST', 'expenses', $this->form($owner->organisation_id, ['amount' => 2600, 'foreign_currency' => 'USD', 'foreign_amount' => 20, 'paid' => 'later']))->assertStatus(204);
        $expense = model(ExpenseModel::class)->first();
        $this->assertSame(['USD', 20.0], [$expense->foreign_currency, $expense->foreign_amount]);

        // The bank took more than expected.
        $this->htmx('POST', "expenses/{$expense->id}/pay", ['account_id' => $bank->id, 'amount' => 2675.5, 'paid_on' => date('Y-m-d'), 'in_full' => 1])->assertStatus(204);

        $expense = $this->fresh(ExpenseModel::class, $expense);
        $this->assertSame([2675.5, 0.0], [$expense->amount, $expense->balance]);
    }

    public function testTheCurrencyIsLeftOutWhenItIsInShillings(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);

        $this->htmx('POST', 'expenses', $this->form($owner->organisation_id, ['foreign_currency' => 'USD', 'foreign_amount' => '']))->assertStatus(204);

        $this->seeInDatabase('expenses', ['foreign_currency' => null, 'foreign_amount' => null]);
    }

    public function testTaxKeptBackFromAFreelancerIsStillOwedToKra(): void
    {
        $owner = $this->makeOwner();
        $mpesa = $this->accountOf($owner->organisation_id);
        $this->actingAs($owner);

        $this->htmx('POST', 'expenses', $this->form($owner->organisation_id, [
            'amount' => 40000, 'category_id' => $this->categoryOf($owner->organisation_id, 'Freelancers'), 'supplier' => 'Akinyi',
            'paid'   => 'now', 'account_id' => $mpesa->id, 'withheld' => 2000,
        ]))->assertStatus(204);

        $expense = model(ExpenseModel::class)->first();
        $this->assertSame([40000.0, 0.0], [$expense->paid, $expense->balance]);
        $this->assertSame(-38000.0, (new Ledger($owner->organisation_id))->balances()[$mpesa->id]);
        $this->assertSame('freelancer', $expense->supplier->type);
    }

    public function testWhatTheOwnerPaidDoesNotTouchTheAccounts(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);

        $this->htmx('POST', 'expenses', $this->form($owner->organisation_id, ['paid' => 'now', 'account_id' => 'own']))->assertStatus(204);

        $this->assertSame(0.0, model(ExpenseModel::class)->first()->balance);
        $this->assertSame([0.0], array_values(array_unique((new Ledger($owner->organisation_id))->balances())));
    }

    public function testCancellingKeepsItOnRecord(): void
    {
        $owner   = $this->makeOwner();
        $expense = $this->makeExpense($owner->organisation_id, 300);
        $payment = $this->payExpense($expense, 300);
        $this->actingAs($owner);

        $this->htmx('POST', "expense-payments/{$payment}/cancel", ['reason' => 'Reversed'])->assertStatus(204);
        $this->assertSame(300.0, $this->fresh(ExpenseModel::class, $expense)->balance);

        $this->payExpense($expense, 300);
        $this->htmx('POST', "expenses/{$expense->id}/cancel", ['reason' => 'Private'])->assertStatus(204);
        $this->seeInDatabase('expenses', ['id' => $expense->id, 'void_reason' => 'Private']);
        $this->assertSame(0, model(ExpensePaymentModel::class)->where('expense_id', $expense->id)->where('voided_at', null)->countAllResults());
        $this->assertSame(0.0, (new Ledger($owner->organisation_id))->balances()[$this->accountOf($owner->organisation_id)->id]);
    }

    public function testMistakesAreReported(): void
    {
        $owner = $this->makeOwner();
        $this->actingAs($owner);

        $this->htmx('POST', 'expenses', $this->form($owner->organisation_id, ['title' => '', 'amount' => '-1']))->assertSee('is-invalid');
        $this->htmx('POST', 'expenses', $this->form($owner->organisation_id, ['tax_amount' => 1500]))->assertSee('part of the amount');

        $this->seeNumRecords(0, 'expenses', []);
    }

    public function testMoneyCannotHaveLeftInTheFuture(): void
    {
        $owner = $this->makeOwner();
        $org   = $owner->organisation_id;
        $this->actingAs($owner);
        $tomorrow = date('Y-m-d', strtotime('+1 day'));

        $this->htmx('POST', 'expenses', $this->form($org, ['incurred_on' => $tomorrow, 'paid' => 'now', 'account_id' => 'own']))->assertSee('cannot be in the future');
        $this->htmx('POST', 'expenses', $this->form($org, ['paid' => 'now', 'account_id' => 'own', 'paid_on' => $tomorrow]))->assertSee('cannot be in the future');
        $this->seeNumRecords(0, 'expenses', []);

        $this->htmx('POST', 'expenses', $this->form($org, ['incurred_on' => $tomorrow, 'paid' => 'later']))->assertStatus(204);
    }

    // ── What comes back ────────────────────────────────────────────

    public function testAWrongYearDoesNotFillTheBooks(): void
    {
        $owner = $this->makeOwner();
        $org   = $owner->organisation_id;
        $this->actingAs($owner);

        // A year typed as "26" arrives like this.
        $this->htmx('POST', 'expenses', $this->form($org, ['incurred_on' => '0026-12-23']))->assertSee('Check the year');
        $this->htmx('POST', 'expenses', $this->form($org, ['incurred_on' => '2006-12-23', 'repeat' => 'month']))->assertSee('more than a year ago');
        $this->seeNumRecords(0, 'expenses', []);
    }

    public function testAnExpenseComesBackEveryMonth(): void
    {
        Time::setTestNow('2026-10-31 09:00:00');
        $owner = $this->makeOwner();
        $org   = $owner->getOrganisation();
        $this->actingAs($owner);
        $this->htmx('POST', 'expenses', $this->form($org->id, ['incurred_on' => '2026-10-31', 'repeat' => 'month', 'paid' => 'now', 'account_id' => 'own']))->assertStatus(204);
        $this->seeInDatabase('repeat_expenses', ['period' => 'month', 'next_on' => '2026-11-30', 'anchor_day' => 31]);
        $this->assertSame(0, DailyWork::run($org)['expenses']);

        Time::setTestNow('2026-11-24 09:00:00'); // a week ahead
        $this->assertSame(1, DailyWork::run($org)['expenses']);
        $this->assertSame(0, DailyWork::run($org)['expenses'], 'Only once.');
        $this->seeInDatabase('expenses', ['incurred_on' => '2026-11-30', 'due_on' => '2026-11-30', 'amount' => 1500]);

        Time::setTestNow('2027-02-01 09:00:00'); // the end of the month stays the end of the month
        $this->assertSame(2, DailyWork::run($org)['expenses']);
        $this->seeInDatabase('expenses', ['incurred_on' => '2027-01-31']);
        $this->seeInDatabase('repeat_expenses', ['next_on' => '2027-02-28']);

        $id = model(RepeatExpenseModel::class)->first()->id;
        $this->send('POST', "repeat-expenses/{$id}/toggle")->assertRedirect();
        Time::setTestNow('2027-06-01 09:00:00');
        $this->assertSame(0, DailyWork::run($org)['expenses']);
    }

    // ── Suppliers ──────────────────────────────────────────────────

    public function testASupplierShowsWhatIsOwed(): void
    {
        $owner    = $this->makeOwner();
        $supplier = model(SupplierModel::class)->insert(['organisation_id' => $owner->organisation_id, 'name' => 'Otieno', 'type' => 'freelancer', 'pay_to' => 'M-Pesa 0700 000 000']);
        $this->payExpense($this->makeExpense($owner->organisation_id, 5000, ['supplier_id' => $supplier]), 2000);
        $this->actingAs($owner);

        $this->send('GET', 'suppliers')->assertSee('3,000.00');
        $this->send('GET', "suppliers/{$supplier}")->assertSee('3,000.00');
        $this->send('DELETE', "suppliers/{$supplier}")->assertSessionHas('error');
        $this->seeInDatabase('suppliers', ['id' => $supplier]);
    }

    private function form(int $organisationId, array $data = []): array
    {
        return $data + [
            'title'       => 'Business cards',
            'category_id' => $this->categoryOf($organisationId, 'Marketing'),
            'amount'      => 1500,
            'incurred_on' => date('Y-m-d'),
        ];
    }
}
