<?php

namespace App\Libraries;

use App\Entities\Account;
use App\Entities\Organisation;
use App\Models\AccountModel;
use App\Models\DocumentModel;
use App\Models\ExpenseModel;
use CodeIgniter\I18n\Time;

/**
 * What needs doing now, the most urgent first. It is on the dashboard and
 * under the bell.
 */
class ToDo
{
    /**
     * Bills and installments are mentioned this many days before they are due.
     */
    private const DAYS_AHEAD = 7;

    /**
     * A quote is mentioned when the client did not answer it for this many days.
     */
    private const QUOTE_DAYS = 3;

    /**
     * A balance should be compared with the real one this often.
     */
    private const CHECK_DAYS = 31;

    private const LEVELS = ['danger', 'primary', 'warning', 'info'];

    /**
     * @var list<object{level: string, icon: string, text: string, url: string, popup: bool}>
     */
    private array $items = [];

    private function __construct(private readonly Organisation $org)
    {
    }

    /**
     * @param bool $owner also what only owners can see and do
     *
     * @return list<object{level: string, icon: string, text: string, url: string, popup: bool}> text is not escaped
     */
    public static function items(Organisation $org, bool $owner): array
    {
        $list = new self($org);
        $list->documents();
        $list->installments();
        $list->bills();
        $list->certificates();

        if ($owner) {
            $list->taxKeptBack();
            $list->accounts();
        }

        usort($list->items, static fn (object $a, object $b): int => array_search($a->level, self::LEVELS, true) <=> array_search($b->level, self::LEVELS, true));

        return $list->items;
    }

    private function add(string $level, string $icon, string $text, string $url, bool $popup = false): void
    {
        $this->items[] = (object) compact('level', 'icon', 'text', 'url', 'popup');
    }

    private function documents(): void
    {
        $late = $this->withStatus('overdue')->builder()
            ->select('COUNT(*) AS number, SUM(' . DocumentModel::TOTAL . ' - ' . DocumentModel::PAID . ') AS owed', false)->get()->getRow();

        if ($late->number > 0) {
            $this->add('danger', 'exclamation-circle', self::count($late->number, 'invoice is', 'invoices are') . ' overdue: ' . $this->money($late->owed), route('documents.index', ['status' => 'overdue']));
        }

        $drafts   = $this->withStatus('draft')->countAllResults();
        $accepted = $this->withStatus('accepted')->countAllResults();
        $waiting  = $this->withStatus('waiting')->where('documents.sent_at <', $this->day(-self::QUOTE_DAYS + 1))->countAllResults();
        $noEtims  = $this->org->etims_enabled ? $this->withStatus('no_etims')->countAllResults() : 0;

        if ($drafts > 0) {
            $this->add('info', 'send', self::count($drafts, 'draft', 'drafts') . ' to check and send', route('documents.index', ['status' => 'draft']));
        }
        if ($accepted > 0) {
            $this->add('info', 'file-earmark-plus', self::count($accepted, 'accepted quote has', 'accepted quotes have') . ' no invoice yet', route('documents.index', ['status' => 'accepted']));
        }
        if ($waiting > 0) {
            $this->add('info', 'hourglass-split', self::count($waiting, 'quote has', 'quotes have') . ' had no answer for ' . self::QUOTE_DAYS . ' days or more', route('documents.index', ['status' => 'waiting']));
        }
        if ($noEtims > 0) {
            $this->add('warning', 'receipt', self::count($noEtims, 'invoice has', 'invoices have') . ' no eTIMS number yet', route('documents.index', ['status' => 'no_etims']));
        }
    }

    /**
     * Agreed installments that are due and have no invoice.
     */
    private function installments(): void
    {
        $rows = db_connect()->query(
            "SELECT i.label, i.due_date, i.project_id, p.title FROM installments i JOIN projects p ON p.id = i.project_id
             WHERE p.organisation_id = ? AND p.status NOT IN ('completed', 'cancelled') AND i.document_id IS NULL
               AND i.status <> 'paid' AND i.due_date <= ? ORDER BY i.due_date, i.id LIMIT 5",
            [$this->org->id, $this->day(self::DAYS_AHEAD)],
        )->getResult();

        foreach ($rows as $row) {
            $this->add('warning', 'calendar-event', "“{$row->label}” of {$row->title} is due on " . nice_date($row->due_date) . ' and has no invoice', route('projects.show', $row->project_id));
        }
    }

    private function bills(): void
    {
        $late = $soon = [];

        foreach (model(ExpenseModel::class)->unpaid($this->org->id)->findAll() as $expense) {
            if (is_past($expense->due_on)) {
                $late[] = $expense->owed;
            } elseif ($expense->due_on === null || $expense->due_on->toDateString() <= $this->day(self::DAYS_AHEAD)) {
                $soon[] = $expense->owed;
            }
        }

        $url = route('expenses.index', ['show' => 'to_pay']);

        if ($late !== []) {
            $this->add('danger', 'exclamation-circle', self::count(count($late), 'bill is', 'bills are') . ' late: ' . $this->money(array_sum($late)), $url);
        }
        if ($soon !== []) {
            $this->add('warning', 'receipt', self::count(count($soon), 'bill', 'bills') . ' to pay this week: ' . $this->money(array_sum($soon)), $url);
        }
    }

    /**
     * Clients who kept back tax have to give a certificate for it.
     */
    private function certificates(): void
    {
        $rows = db_connect()->query(
            "SELECT p.id, p.withheld, c.name FROM payments p JOIN clients c ON c.id = p.client_id
             WHERE p.organisation_id = ? AND p.voided_at IS NULL AND p.withheld > 0 AND COALESCE(p.certificate, '') = '' ORDER BY p.paid_on, p.id LIMIT 3",
            [$this->org->id],
        )->getResult();

        foreach ($rows as $row) {
            $this->add('info', 'patch-question', "Ask {$row->name} for the certificate of the " . $this->money($row->withheld) . ' tax they kept back', route('payments.show', $row->id));
        }
    }

    private function taxKeptBack(): void
    {
        $tax = (new Figures($this->org))->taxToPassOn();

        if ($tax > 0) {
            $this->add('warning', 'bank', 'Pay ' . $this->money($tax) . ' to KRA: tax you kept back from freelancers', route('moves.create', ['type' => 'tax_withheld']), popup: true);
        }
    }

    private function accounts(): void
    {
        $accounts = model(AccountModel::class)->where('organisation_id', $this->org->id)->where('closed_at', null)->orderBy('id')->findAll();

        if ($this->org->money_since === null) {
            $this->add('primary', 'flag', 'Enter how much is in M-Pesa, the bank and cash now', route('accounts.start'), popup: true);
        }
        if ($accounts !== [] && array_filter($accounts, static fn (Account $a): bool => (string) $a->pay_to !== '') === []) {
            $this->add('primary', 'credit-card', 'Fill in how clients can pay you: it is printed on your invoices', route('accounts.edit', $accounts[0]), popup: true);
        }

        foreach ($this->org->money_since === null ? [] : $accounts as $account) {
            if (substr((string) ($account->checked_on ?? $account->opened_on), 0, 10) < $this->day(-self::CHECK_DAYS)) {
                $this->add('info', 'check2-square', "Check {$account->name}: is the balance still right?", route('accounts.check', $account), popup: true);
            }
        }
    }

    // ── Small helpers ──────────────────────────────────────────────

    private function withStatus(string $status): DocumentModel
    {
        return model(DocumentModel::class, false)->withStatus($status)->where('documents.organisation_id', $this->org->id);
    }

    private function money(float|string|null $amount): string
    {
        return $this->org->currency . ' ' . number_format((float) $amount, 2);
    }

    private function day(int $fromToday): string
    {
        return Time::today()->addDays($fromToday)->toDateString();
    }

    /**
     * "1 invoice is", "3 invoices are".
     */
    private static function count(int|string $number, string $one, string $many): string
    {
        return $number . ' ' . ((int) $number === 1 ? $one : $many);
    }
}
