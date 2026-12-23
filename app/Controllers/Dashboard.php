<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Document;
use App\Entities\Expense;
use App\Entities\Organisation;
use App\Libraries\DailyWork;
use App\Libraries\Figures;
use App\Libraries\Ledger;
use App\Libraries\Period;
use App\Libraries\ToDo;
use App\Models\ClientModel;
use App\Models\DocumentModel;
use App\Models\ExpenseModel;
use App\Models\PaymentModel;
use App\Models\ProjectModel;
use CodeIgniter\I18n\Time;

/**
 * How the business stands today. Balances and profit are for owners only.
 */
class Dashboard extends BaseController
{
    private const MONTHS = 6;

    public function index(): string
    {
        $org   = $this->org();
        $owner = $this->user()->isOwner();
        DailyWork::run($org);

        $invoices = model(DocumentModel::class)->unpaid($org->id)->findAll();
        $listed   = array_slice($invoices, 0, 6);
        BaseEntity::preload($listed, 'client', ClientModel::class, 'client_id');

        $bills    = model(ExpenseModel::class)->unpaid($org->id)->findAll();
        $payments = model(PaymentModel::class)->withInvoiceNumbers()->where('payments.organisation_id', $org->id)->where('payments.voided_at', null)
            ->orderBy('payments.paid_on', 'DESC')->orderBy('payments.id', 'DESC')->findAll(5);
        BaseEntity::preload($payments, 'client', ClientModel::class, 'client_id');

        $projects = model(ProjectModel::class)->where('organisation_id', $org->id)->where('status', 'active')
            ->orderBy('due_date IS NULL, due_date, id', '', false)->findAll(6);
        BaseEntity::preload($projects, 'client', ClientModel::class, 'client_id');

        return view('dashboard/index', [
            'owner'         => $owner,
            'todo'          => ToDo::items($org, $owner),
            'invoices'      => $listed,
            'invoicesCount' => count($invoices),
            'owedToYou'     => array_sum(array_map(static fn (Document $d): float => $d->owed, $invoices)),
            'overdue'       => array_sum(array_map(static fn (Document $d): float => is_past($d->due_date) ? $d->owed : 0.0, $invoices)),
            'youOwe'        => array_sum(array_map(static fn (Expense $e): float => $e->owed, $bills)),
            'late'          => array_sum(array_map(static fn (Expense $e): float => is_past($e->due_on) ? $e->owed : 0.0, $bills)),
            'payments'      => $payments,
            'projects'      => $projects,
        ] + ($owner ? $this->forOwner($org) : []));
    }

    /**
     * @return array<string, mixed>
     */
    private function forOwner(Organisation $org): array
    {
        $figures = new Figures($org);
        $month   = Period::named('this_month');
        $before  = $month->previous();
        $start   = Time::today()->setDay(1)->subMonths(self::MONTHS - 1)->toDateString();
        $result  = $figures->result($month->from, $month->to);

        return [
            'accounts'     => (new Ledger($org->id))->accounts(),
            'income'       => array_sum($result['income']),
            'profit'       => Figures::profitOf($result),
            'profitBefore' => $figures->profit($before->from, $before->to),
            'before'       => $before->label(),
            'months'       => $figures->byMonth(new Period($start, $month->to)),
        ];
    }
}
