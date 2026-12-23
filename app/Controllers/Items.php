<?php

namespace App\Controllers;

use App\Entities\Item;
use App\Models\ItemModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * What the business sells: products and services with their usual price. They
 * fill in the lines of quotes and invoices.
 */
class Items extends BaseController
{
    public function index(): string
    {
        $search = trim((string) $this->request->getGet('q'));
        $items  = model(ItemModel::class);
        $items->where('organisation_id', $this->org()->id);

        if ($search !== '') {
            $items->groupStart()->like('name', $search)->orLike('description', $search)->groupEnd();
        }

        return view('items/index', [
            'items'  => $items->orderBy('name')->paginate(50),
            'pager'  => $items->pager,
            'search' => $search,
        ]);
    }

    public function create(): string
    {
        return $this->itemForm(null);
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validated($this->rules());

        if ($data === null) {
            return $this->again(fn () => $this->create());
        }

        model(ItemModel::class)->insert($data + ['organisation_id' => $this->org()->id]);

        return $this->saved("{$data['name']} added.", route('items.index'));
    }

    public function edit(int $id): string
    {
        return $this->itemForm($this->findItem($id));
    }

    public function update(int $id): ResponseInterface|string
    {
        $item = $this->findItem($id);
        $data = $this->validated($this->rules());

        if ($data === null) {
            return $this->again(fn () => $this->edit($id));
        }

        model(ItemModel::class)->update($item->id, $data);

        return $this->saved("{$data['name']} saved. Documents you made before stay as they are.", route('items.index'));
    }

    public function destroy(int $id): ResponseInterface
    {
        $item = $this->findItem($id);
        model(ItemModel::class)->delete($item->id); // documents keep their lines

        return redirect()->to(route('items.index'))->with('success', "{$item->name} deleted.");
    }

    private function itemForm(?Item $item): string
    {
        return $this->form('items/_form', [
            'title'  => $item === null ? 'New Product or Service' : 'Edit ' . $item->type_label,
            'action' => $item === null ? route('items.store') : route('items.update', $item),
            'method' => $item === null ? 'POST' : 'PATCH',
            'icon'   => 'box-seam',
        ], ['item' => $item]);
    }

    private function findItem(int $id): Item
    {
        return $this->findOwned(ItemModel::class, $id);
    }

    /**
     * @return array<string, array<string, string>|string>
     */
    private function rules(): array
    {
        return [
            'type'        => 'required|in_list[' . implode(',', array_keys(Item::TYPES)) . ']',
            'name'        => 'required|max_length[255]',
            'description' => 'permit_empty|max_length[5000]',
            'unit_price'  => ['label' => 'Price', 'rules' => 'required|' . self::MONEY_OR_ZERO],
            'unit_cost'   => ['label' => 'Buying price', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
            'tax_rate'    => ['label' => 'VAT', 'rules' => 'permit_empty|numeric|greater_than_equal_to[0]|less_than_equal_to[100]'],
        ];
    }
}
