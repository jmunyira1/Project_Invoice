<?php

namespace App\Libraries;

use App\Entities\Organisation;
use App\Entities\RepeatExpense;
use App\Entities\Subscription;
use App\Models\ExpenseModel;
use App\Models\RepeatExpenseModel;
use App\Models\SubscriptionModel;
use CodeIgniter\I18n\Time;

/**
 * What happens by itself: the invoices for monthly and yearly services are
 * prepared, and expenses that come back are added.
 *
 * It runs when an owner or member opens the dashboard, and with
 * `php spark app:daily`. Running it again changes nothing, because everything
 * it does moves the next date on.
 */
class DailyWork
{
    /**
     * Expenses that come back are added this many days before they are due, so
     * that they can be seen coming.
     */
    private const EXPENSE_DAYS_AHEAD = 7;

    /**
     * @return array{invoices: int, expenses: int} how many were made
     */
    public static function run(Organisation $org): array
    {
        return ['invoices' => self::prepareInvoices($org), 'expenses' => self::addExpenses($org)];
    }

    /**
     * Prepare a draft invoice for every client with a service to renew. All of
     * a client's services that are due go on one invoice.
     */
    private static function prepareInvoices(Organisation $org): int
    {
        $today = Time::today()->toDateString();
        $db    = db_connect();
        $db->transStart();
        // Locked, so that two visits at the same time do not both make them.
        $due = $db->query(
            "SELECT id FROM subscriptions WHERE organisation_id = ? AND status = 'active' AND next_on <= DATE_ADD(?, INTERVAL days_before DAY) FOR UPDATE",
            [$org->id, $today],
        )->getResultArray();

        $invoices = [];
        foreach ($due === [] ? [] : model(SubscriptionModel::class)->orderBy('id')->find(array_column($due, 'id')) as $subscription) {
            $invoices[$subscription->client_id] = [
                ...$invoices[$subscription->client_id] ?? [],
                ...self::renew($subscription, $today),
            ];
        }
        foreach ($invoices as $clientId => $lines) {
            (new DocumentWriter($org))->create(['type' => 'invoice', 'client_id' => $clientId], $lines);
        }
        $db->transComplete();

        return count($invoices);
    }

    /**
     * The invoice lines of a service for every period that is due on a day
     * (more than one if this did not run for a long time), and move its next
     * date on. Without a day: for the next period, due or not.
     *
     * @return list<array<string, mixed>>
     */
    public static function renew(Subscription $subscription, ?string $today = null): array
    {
        $until = $today === null ? null : Time::parse($today)->addDays($subscription->days_before)->toDateString();
        $next  = $subscription->next_on->toDateString();
        $lines = [];

        do {
            $end     = RepeatPeriod::end($next, $subscription->period, $subscription->anchor_day);
            $lines[] = [
                'name'            => $subscription->name,
                'description'     => trim(nice_date($next) . ' – ' . nice_date($end) . "\n" . $subscription->description),
                'quantity'        => $subscription->quantity,
                'unit_price'      => $subscription->unit_price,
                'unit_cost'       => $subscription->unit_cost,
                'tax_rate'        => $subscription->tax_rate,
                'item_id'         => $subscription->item_id,
                'subscription_id' => $subscription->id,
            ];
            $next = RepeatPeriod::next($next, $subscription->period, $subscription->anchor_day);
        } while ($until !== null && $next <= $until);

        model(SubscriptionModel::class)->update($subscription->id, ['next_on' => $next]);

        return $lines;
    }

    private static function addExpenses(Organisation $org): int
    {
        $until = Time::today()->addDays(self::EXPENSE_DAYS_AHEAD)->toDateString();
        $db    = db_connect();
        $db->transStart();
        $due = $db->query(
            'SELECT id FROM repeat_expenses WHERE organisation_id = ? AND stopped_at IS NULL AND next_on <= ? FOR UPDATE',
            [$org->id, $until],
        )->getResultArray();
        $added = 0;

        foreach ($due === [] ? [] : model(RepeatExpenseModel::class)->find(array_column($due, 'id')) as $repeat) {
            /** @var RepeatExpense $repeat */
            for ($next = $repeat->next_on->toDateString(); $next <= $until; $next = RepeatPeriod::next($next, $repeat->period, $repeat->anchor_day)) {
                model(ExpenseModel::class)->insert([
                    'organisation_id'   => $org->id,
                    'supplier_id'       => $repeat->supplier_id,
                    'category_id'       => $repeat->category_id,
                    'repeat_expense_id' => $repeat->id,
                    'title'             => $repeat->title,
                    'amount'            => $repeat->amount,
                    'foreign_currency'  => $repeat->foreign_currency,
                    'foreign_amount'    => $repeat->foreign_amount,
                    'incurred_on'       => $next,
                    'due_on'            => $next,
                ]);
                $added++;
            }
            model(RepeatExpenseModel::class)->update($repeat->id, ['next_on' => $next]);
        }
        $db->transComplete();

        return $added;
    }
}
