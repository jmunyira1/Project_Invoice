<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\RepeatExpense;
use App\Libraries\RepeatPeriod;
use App\Models\ExpenseCategoryModel;
use App\Models\RepeatExpenseModel;
use App\Models\SupplierModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Expenses that come back every month or year. They are made with an expense
 * ("comes back"), and changed or stopped here.
 */
class RepeatExpenses extends BaseController
{
    public function index(): string
    {
        $repeats = model(RepeatExpenseModel::class)->where('organisation_id', $this->org()->id)
            ->orderBy('stopped_at IS NOT NULL, next_on, id', '', false)->findAll();
        BaseEntity::preload($repeats, 'supplier', SupplierModel::class, 'supplier_id');
        BaseEntity::preload($repeats, 'category', ExpenseCategoryModel::class, 'category_id');

        return view('expenses/repeats', ['repeats' => $repeats]);
    }

    public function edit(int $id): string
    {
        $repeat = $this->findRepeat($id);

        return $this->form('expenses/_repeat_form', [
            'title'  => "Edit {$repeat->title}",
            'action' => route('repeat-expenses.update', $repeat),
            'method' => 'PATCH',
            'icon'   => 'arrow-repeat',
        ], ['repeat' => $repeat, 'categories' => $this->categoryOptions()]);
    }

    public function update(int $id): ResponseInterface|string
    {
        $repeat = $this->findRepeat($id);
        $data   = $this->validated([
            'title'          => ['label' => 'What it is for', 'rules' => 'required|max_length[255]'],
            'category_id'    => ['label' => 'Category', 'rules' => 'required|integer'],
            'amount'         => 'required|' . self::MONEY,
            'foreign_amount' => ['label' => 'Foreign amount', 'rules' => 'permit_empty|' . self::MONEY],
            'period'         => ['label' => 'How often', 'rules' => 'required|in_list[' . implode(',', array_keys(RepeatPeriod::LABELS)) . ']'],
            'next_on'        => ['label' => 'Next date', 'rules' => 'required|sensible_date' . ($repeat->stopped_at === null ? '|not_over_a_year_ago' : '')],
        ]);

        if ($data === null) {
            return $this->again(fn () => $this->edit($id));
        }

        $this->findOwned(ExpenseCategoryModel::class, (int) $data['category_id']);

        if ($data['next_on'] !== $repeat->next_on->toDateString()) {
            $data['anchor_day'] = (int) substr($data['next_on'], 8, 2);
        }

        model(RepeatExpenseModel::class)->update($repeat->id, $data);

        return $this->saved("“{$data['title']}” saved.", route('repeat-expenses.index'));
    }

    /**
     * Stop it, or start it again. Starting again does not add what was missed.
     */
    public function toggle(int $id): ResponseInterface
    {
        $repeat   = $this->findRepeat($id);
        $stopping = $repeat->stopped_at === null;
        $data     = ['stopped_at' => $stopping ? Time::now()->toDateTimeString() : null];

        if (! $stopping) {
            $next = $repeat->next_on->toDateString();
            while (is_past($next)) {
                $next = RepeatPeriod::next($next, $repeat->period, $repeat->anchor_day);
            }
            $data['next_on'] = $next;
        }

        model(RepeatExpenseModel::class)->update($repeat->id, $data);

        return $this->goBack($stopping ? "“{$repeat->title}” will not come back." : "“{$repeat->title}” comes back on " . nice_date($data['next_on']) . '.');
    }

    private function findRepeat(int $id): RepeatExpense
    {
        return $this->findOwned(RepeatExpenseModel::class, $id);
    }
}
