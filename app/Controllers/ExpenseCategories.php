<?php

namespace App\Controllers;

use App\Entities\ExpenseCategory;
use App\Models\ExpenseCategoryModel;
use App\Models\ExpenseModel;
use App\Models\RepeatExpenseModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * The kinds of expenses, as they appear in the profit report.
 */
class ExpenseCategories extends BaseController
{
    public function index(): string
    {
        $categories = model(ExpenseCategoryModel::class)->select('expense_categories.*')
            ->select('(SELECT COUNT(*) FROM expenses e WHERE e.category_id = expense_categories.id AND e.voided_at IS NULL) AS used', false)
            ->where('organisation_id', $this->org()->id)->orderBy('is_direct', 'DESC')->orderBy('id')->findAll();

        return view('expenses/categories', ['categories' => $categories]);
    }

    public function create(): string
    {
        return $this->categoryForm();
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validCategory();

        if ($data === null) {
            return $this->again(fn () => $this->categoryForm());
        }

        model(ExpenseCategoryModel::class)->insert($data + ['organisation_id' => $this->org()->id]);

        return $this->saved("{$data['name']} added.", route('expense-categories.index'));
    }

    public function edit(int $id): string
    {
        return $this->categoryForm($this->findOwned(ExpenseCategoryModel::class, $id));
    }

    public function update(int $id): ResponseInterface|string
    {
        $category = $this->findOwned(ExpenseCategoryModel::class, $id);
        $data     = $this->validCategory($category);

        if ($data === null) {
            return $this->again(fn () => $this->categoryForm($category));
        }

        model(ExpenseCategoryModel::class)->update($category->id, $data);

        return $this->saved("{$data['name']} saved.", route('expense-categories.index'));
    }

    public function destroy(int $id): ResponseInterface
    {
        $category = $this->findOwned(ExpenseCategoryModel::class, $id);

        if ($category->code !== null) {
            return $this->goBack("{$category->name} cannot be deleted, because the app uses it. You can rename it.", 'error');
        }
        foreach ([ExpenseModel::class, RepeatExpenseModel::class] as $model) {
            if (model($model)->where('category_id', $category->id)->countAllResults() > 0) {
                return $this->goBack("{$category->name} cannot be deleted, because there are expenses in it.", 'error');
            }
        }

        model(ExpenseCategoryModel::class)->delete($category->id);

        return redirect()->to(route('expense-categories.index'))->with('success', "{$category->name} deleted.");
    }

    /**
     * @return array<string, mixed>|null
     */
    private function validCategory(?ExpenseCategory $category = null): ?array
    {
        $data = $this->validated([
            'name'      => 'required|max_length[100]',
            'is_direct' => ['label' => 'Kind', 'rules' => 'required|in_list[0,1]'],
        ]);

        if ($data !== null) {
            $same = model(ExpenseCategoryModel::class)->where('organisation_id', $this->org()->id)->where('name', $data['name'])->first();

            if ($same !== null && $same->id !== $category?->id) {
                $this->validator->setError('name', 'You already have a category with this name.');

                return null;
            }
        }

        return $data;
    }

    private function categoryForm(?ExpenseCategory $category = null): string
    {
        return $this->form('expenses/_category_form', [
            'title'  => $category === null ? 'New Category' : "Edit {$category->name}",
            'action' => $category === null ? route('expense-categories.store') : route('expense-categories.update', $category),
            'method' => $category === null ? 'POST' : 'PATCH',
            'icon'   => 'tags',
        ], ['category' => $category]);
    }
}
