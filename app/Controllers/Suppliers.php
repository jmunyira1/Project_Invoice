<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Supplier;
use App\Models\ExpenseCategoryModel;
use App\Models\ExpenseModel;
use App\Models\ExpensePaymentModel;
use App\Models\RepeatExpenseModel;
use App\Models\SupplierModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The shops, companies and freelancers the business pays.
 */
class Suppliers extends BaseController
{
    public function index(): string
    {
        $model     = model(SupplierModel::class);
        $suppliers = $model->select('suppliers.*')
            ->select('(SELECT COALESCE(SUM(expenses.amount - ' . ExpenseModel::PAID . '), 0) FROM expenses WHERE expenses.supplier_id = suppliers.id AND expenses.voided_at IS NULL) AS owed', false)
            ->select('(SELECT COALESCE(SUM(expenses.amount), 0) FROM expenses WHERE expenses.supplier_id = suppliers.id AND expenses.voided_at IS NULL) AS spent', false)
            ->where('organisation_id', $this->org()->id)->orderBy('name')->paginate(25);

        return view('suppliers/index', ['suppliers' => $suppliers, 'pager' => $model->pager]);
    }

    public function create(): string
    {
        return $this->supplierForm();
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validSupplier();

        if ($data === null) {
            return $this->again(fn () => $this->supplierForm());
        }

        model(SupplierModel::class)->insert($data + ['organisation_id' => $this->org()->id]);

        return $this->saved("{$data['name']} added.", route('suppliers.index'));
    }

    public function show(int $id): string
    {
        $supplier = $this->findSupplier($id);
        $model    = model(ExpenseModel::class);
        $expenses = $model->where('supplier_id', $supplier->id)->orderBy('incurred_on', 'DESC')->orderBy('id', 'DESC')->paginate(25);
        $pager    = $model->pager;
        BaseEntity::preloadMany($expenses, 'payments', ExpensePaymentModel::class, 'expense_id');
        BaseEntity::preload($expenses, 'category', ExpenseCategoryModel::class, 'category_id');

        $totals = $model->builder()->select('SUM(amount) AS spent, SUM(amount - ' . ExpenseModel::PAID . ') AS owed', false)
            ->where('supplier_id', $supplier->id)->where('voided_at', null)->get()->getRow();

        return view('suppliers/show', [
            'supplier' => $supplier,
            'expenses' => $expenses,
            'pager'    => $pager,
            'spent'    => (float) $totals->spent,
            'owed'     => (float) $totals->owed,
        ]);
    }

    public function edit(int $id): string
    {
        return $this->supplierForm($this->findSupplier($id));
    }

    public function update(int $id): ResponseInterface|string
    {
        $supplier = $this->findSupplier($id);
        $data     = $this->validSupplier($supplier);

        if ($data === null) {
            return $this->again(fn () => $this->supplierForm($supplier));
        }

        model(SupplierModel::class)->update($supplier->id, $data);

        return $this->saved("{$data['name']} saved.", route('suppliers.show', $supplier));
    }

    public function destroy(int $id): ResponseInterface
    {
        $supplier = $this->findSupplier($id);

        foreach ([ExpenseModel::class, RepeatExpenseModel::class] as $model) {
            if (model($model)->where('supplier_id', $supplier->id)->countAllResults() > 0) {
                return $this->goBack("{$supplier->name} cannot be deleted, because there are expenses with that name.", 'error');
            }
        }

        model(SupplierModel::class)->delete($supplier->id);

        return redirect()->to(route('suppliers.index'))->with('success', "{$supplier->name} deleted.");
    }

    /**
     * @return array<string, mixed>|null
     */
    private function validSupplier(?Supplier $supplier = null): ?array
    {
        $data = $this->validated([
            'name'    => 'required|max_length[150]',
            'type'    => 'required|in_list[' . implode(',', array_keys(Supplier::TYPES)) . ']',
            'phone'   => 'permit_empty|max_length[50]',
            'email'   => 'permit_empty|valid_email|max_length[255]',
            'kra_pin' => ['label' => 'KRA PIN', 'rules' => 'permit_empty|max_length[20]'],
            'pay_to'  => ['label' => 'How to pay them', 'rules' => 'permit_empty|max_length[1000]'],
            'notes'   => 'permit_empty|max_length[5000]',
        ]);

        if ($data !== null) {
            $same = model(SupplierModel::class)->where('organisation_id', $this->org()->id)->where('name', $data['name'])->first();

            if ($same !== null && $same->id !== $supplier?->id) {
                $this->validator->setError('name', 'You already have a supplier with this name.');

                return null;
            }
        }

        return $data;
    }

    private function supplierForm(?Supplier $supplier = null): string
    {
        return $this->form('suppliers/_form', [
            'title'  => $supplier === null ? 'New Supplier or Freelancer' : "Edit {$supplier->name}",
            'action' => $supplier === null ? route('suppliers.store') : route('suppliers.update', $supplier),
            'method' => $supplier === null ? 'POST' : 'PATCH',
            'icon'   => 'person-badge',
        ], ['supplier' => $supplier]);
    }

    private function findSupplier(int $id): Supplier
    {
        return $this->findOwned(SupplierModel::class, $id);
    }
}
