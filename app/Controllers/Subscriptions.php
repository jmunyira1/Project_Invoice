<?php

namespace App\Controllers;

use App\Entities\BaseEntity;
use App\Entities\Subscription;
use App\Libraries\DailyWork;
use App\Libraries\DocumentWriter;
use App\Libraries\RepeatPeriod;
use App\Models\ClientModel;
use App\Models\ItemModel;
use App\Models\SubscriptionModel;
use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\I18n\Time;

/**
 * Services that clients pay for every month or year. App\Libraries\DailyWork
 * prepares their invoices.
 */
class Subscriptions extends BaseController
{
    public function index(): string
    {
        $all = model(SubscriptionModel::class)->where('organisation_id', $this->org()->id)
            ->orderBy("FIELD(status, 'active', 'paused', 'ended')", '', false)->orderBy('next_on')->orderBy('id')->findAll();
        BaseEntity::preload($all, 'client', ClientModel::class, 'client_id');
        $active = array_filter($all, static fn (Subscription $s): bool => $s->status === 'active');

        return view('subscriptions/index', [
            'subscriptions' => $all,
            'monthly'       => array_sum(array_map(static fn (Subscription $s): float => $s->monthly_price, $active)),
            'costs'         => array_sum(array_map(static fn (Subscription $s): float => $s->quantity * (float) $s->unit_cost / RepeatPeriod::MONTHS[$s->period], $active)),
        ]);
    }

    public function create(): string
    {
        return $this->subscriptionForm(null);
    }

    public function store(): ResponseInterface|string
    {
        $data = $this->validSubscription();

        if ($data === null) {
            return $this->again(fn () => $this->create());
        }

        $this->findOwned(ClientModel::class, (int) $data['client_id']);
        model(SubscriptionModel::class)->insert($this->complete($data) + ['organisation_id' => $this->org()->id]);

        return $this->saved("{$data['name']} added." . $this->prepared(), route('subscriptions.index'));
    }

    public function edit(int $id): string
    {
        return $this->subscriptionForm($this->findSubscription($id));
    }

    public function update(int $id): ResponseInterface|string
    {
        $subscription = $this->findSubscription($id);
        $data         = $this->validSubscription($subscription);

        if ($data === null) {
            return $this->again(fn () => $this->edit($id));
        }

        $this->findOwned(ClientModel::class, (int) $data['client_id']);
        model(SubscriptionModel::class)->update($subscription->id, $this->complete($data, $subscription));

        return $this->saved("{$data['name']} saved." . $this->prepared(), route('subscriptions.index'));
    }

    /**
     * Go on, pause or end.
     */
    public function status(int $id): ResponseInterface
    {
        $subscription = $this->findSubscription($id);
        $data         = $this->validated(['status' => 'required|in_list[active,paused,ended]']);

        if ($data === null) {
            return $this->goBack('Choose what to do with it.', 'error');
        }

        $changes = $data;

        if ($data['status'] === 'active' && is_past($subscription->next_on)) {
            // The time that it did not run is not invoiced.
            $next = $subscription->next_on->toDateString();
            while ($next < Time::today()->toDateString()) {
                $next = RepeatPeriod::next($next, $subscription->period, $subscription->anchor_day);
            }
            $changes['next_on'] = $next;
        }

        model(SubscriptionModel::class)->update($subscription->id, $changes);

        return $this->goBack($subscription->name . match ($data['status']) {
            'active' => ' goes on.' . $this->prepared(),
            'paused' => ' is paused. No invoices are made until you go on with it.',
            default  => ' has ended.',
        });
    }

    /**
     * Prepare the invoice for the next period now, before it is due.
     */
    public function invoice(int $id): ResponseInterface
    {
        $subscription = $this->findSubscription($id);

        if ($subscription->status !== 'active') {
            return $this->goBack('It is not active, so there is nothing to invoice.', 'error');
        }

        $db = db_connect();
        $db->transStart();
        $invoice = (new DocumentWriter($this->org()))->create(
            ['type' => 'invoice', 'client_id' => $subscription->client_id],
            DailyWork::renew($subscription),
        );
        $db->transComplete();

        return redirect()->to(route('documents.show', $invoice))->with('success', "Invoice {$invoice->number} is ready to check and send.");
    }

    // ── The parts ──────────────────────────────────────────────────

    private function subscriptionForm(?Subscription $subscription): string
    {
        $client = $subscription === null ? (int) $this->request->getGet('client_id') : $subscription->client_id;

        return $this->form('subscriptions/_form', [
            'title'  => $subscription === null ? 'New Repeat Service' : 'Edit Repeat Service',
            'action' => $subscription === null ? route('subscriptions.store') : route('subscriptions.update', $subscription),
            'method' => $subscription === null ? 'POST' : 'PATCH',
            'icon'   => 'arrow-repeat',
        ], [
            'subscription' => $subscription,
            'clientId'     => $client ?: null,
            'clients'      => array_column(model(ClientModel::class)->select('id, name')->where('organisation_id', $this->org()->id)->orderBy('name')->asArray()->findAll(), 'name', 'id'),
            'items'        => model(ItemModel::class)->where('organisation_id', $this->org()->id)->orderBy('name')->asArray()->findAll(),
        ]);
    }

    /**
     * The data with what follows from it.
     *
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    private function complete(array $data, ?Subscription $before = null): array
    {
        // The day of the month it comes back on. When only other fields
        // change, the 31st stays the 31st also if the next date is 28 February.
        $sameDate = $before?->next_on->toDateString() === $data['next_on'];
        $data['anchor_day'] = $sameDate ? $before->anchor_day : (int) substr($data['next_on'], 8, 2);

        $item = model(ItemModel::class)->where('organisation_id', $this->org()->id)->where('name', $data['name'])->first();
        $data['item_id'] = $item?->id;

        return $data;
    }

    /**
     * Its first invoice may be due already: then it is made at once.
     */
    private function prepared(): string
    {
        $made = DailyWork::run($this->org())['invoices'];

        return $made === 0 ? '' : ($made === 1 ? ' An invoice is ready to send, under Documents.' : " {$made} invoices are ready to send, under Documents.");
    }

    private function findSubscription(int $id): Subscription
    {
        return $this->findOwned(SubscriptionModel::class, $id);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function validSubscription(?Subscription $before = null): ?array
    {
        $running = $before === null || $before->status === 'active';

        $data = $this->validated([
            'client_id'   => ['label' => 'Client', 'rules' => 'required|integer|is_not_unique[clients.id]'],
            'name'        => ['label' => 'Service', 'rules' => 'required|max_length[255]'],
            'description' => 'permit_empty|max_length[5000]',
            'quantity'    => 'required|numeric|greater_than_equal_to[0.01]|less_than[100000000]',
            'unit_price'  => ['label' => 'Price', 'rules' => 'required|' . self::MONEY],
            'unit_cost'   => ['label' => 'What it costs you', 'rules' => 'permit_empty|' . self::MONEY_OR_ZERO],
            'tax_rate'    => ['label' => 'VAT', 'rules' => 'permit_empty|numeric|greater_than_equal_to[0]|less_than_equal_to[100]'],
            'period'      => 'required|in_list[' . implode(',', array_keys(RepeatPeriod::LABELS)) . ']',
            'next_on'     => ['label' => 'Next period', 'rules' => 'required|sensible_date' . ($running ? '|not_over_a_year_ago' : '')],
            'days_before' => ['label' => 'Days before', 'rules' => 'required|integer|greater_than_equal_to[0]|less_than_equal_to[90]'],
            'notes'       => 'permit_empty|max_length[5000]',
        ]);

        if ($data !== null && $data['quantity'] * $data['unit_price'] >= self::TOO_MUCH) {
            $this->validator->setError('unit_price', 'That many at this price is too large an amount.');

            return null;
        }

        return $data;
    }
}
