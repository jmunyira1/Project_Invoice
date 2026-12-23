<?php

namespace App\Controllers;

use App\Entities\AccountMove;
use App\Models\AccountModel;
use App\Models\AccountMoveModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Money between accounts, and money in or out that is not a client's payment
 * or an expense. Owners only.
 */
class AccountMoves extends BaseController
{
    /**
     * What can be recorded by hand. Corrections come from checking a balance.
     */
    private const RECORDABLE = ['transfer', 'owner_in', 'owner_out', 'other_in', 'loan_in', 'loan_out', 'tax', 'tax_withheld'];
    private const TITLES = [
        'both' => ['Move Between Accounts', 'arrow-left-right'],
        'in'   => ['Money In', 'box-arrow-in-down'],
        'out'  => ['Money Out', 'box-arrow-up'],
    ];

    /**
     * ?direction=both|in|out, and maybe the type that is already chosen.
     */
    public function create(): string
    {
        $type      = (string) $this->request->getGet('type');
        $direction = AccountMove::TYPES[$type][1] ?? (string) $this->request->getGet('direction');

        return $this->moveForm(isset(self::TITLES[$direction]) ? $direction : 'both', $type);
    }

    public function store(): ResponseInterface|string
    {
        $type      = (string) (request_data()['type'] ?? '');
        $direction = in_array($type, self::RECORDABLE, true) ? AccountMove::TYPES[$type][1] : 'both';
        $from      = in_array($direction, ['both', 'out'], true);
        $to        = in_array($direction, ['both', 'in'], true);

        $data = $this->validated([
            'type'            => 'required|in_list[' . implode(',', self::RECORDABLE) . ']',
            'amount'          => 'required|' . self::MONEY,
            'moved_on'        => ['label' => 'Date', 'rules' => 'required|sensible_date|not_in_future'],
            'reference'       => 'permit_empty|max_length[100]',
            'description'     => 'permit_empty|max_length[255]',
        ] + ($from ? [
            'from_account_id' => ['label' => 'From', 'rules' => 'required|integer'],
            'fee'             => ['label' => 'Charges', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
        ] : []) + ($to ? [
            'to_account_id'   => ['label' => 'To', 'rules' => 'required|integer' . ($from ? '|differs[from_account_id]' : ''), 'errors' => ['differs' => 'Choose two different accounts.']],
        ] : []));

        if ($data === null) {
            return $this->again(fn () => $this->moveForm($direction, $type));
        }

        foreach (['from_account_id', 'to_account_id'] as $field) {
            if (isset($data[$field])) {
                $this->findOwned(AccountModel::class, (int) $data[$field]);
            }
        }

        $data['fee'] ??= 0;
        model(AccountMoveModel::class)->insert($data + ['organisation_id' => $this->org()->id]);

        return $this->saved(AccountMove::label($type) . ': ' . money($data['amount']) . ' recorded.', route('accounts.index'));
    }

    public function cancel(int $id): string
    {
        $move = $this->findMove($id);

        return $this->cancelForm('Cancel This Entry', route('moves.cancel.save', $move), $move->type_label . ' of ' . money($move->amount)
            . ' on ' . nice_date($move->moved_on) . ' will no longer count.');
    }

    public function saveCancel(int $id): ResponseInterface|string
    {
        $move   = $this->findMove($id);
        $reason = $this->cancelReason();

        if ($reason === null) {
            return $this->again(fn () => $this->cancel($id));
        }

        model(AccountMoveModel::class)->update($move->id, ['voided_at' => Time::now()->toDateTimeString(), 'void_reason' => $reason]);

        return $this->saved('Entry cancelled.', route('accounts.index'));
    }

    private function moveForm(string $direction, string $type): string
    {
        [$title, $icon] = self::TITLES[$direction];
        $types          = array_filter(AccountMove::TYPES, static fn (array $t): bool => $t[1] === $direction);

        return $this->form('accounts/_move', [
            'title' => $title, 'action' => route('moves.store'), 'icon' => $icon,
        ], [
            'direction' => $direction,
            'types'     => $types,
            'type'      => isset($types[$type]) ? $type : array_key_first($types),
            'accounts'  => $this->accountOptions(),
            'from'      => $this->request->getGet('from'),
        ]);
    }

    private function findMove(int $id): AccountMove
    {
        return $this->findOwned(AccountMoveModel::class, $id);
    }
}
