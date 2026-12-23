<?php /* A table of repeat services: $subscriptions, and maybe $without ('client') */ ?>
<?php $without ??= null ?>
<div class="table-responsive">
    <table class="table table-clean table-hover align-middle mb-0">
        <thead><tr><th>Service</th><th class="text-end">Price</th><th class="d-none d-sm-table-cell">Next period</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($subscriptions as $subscription): ?>
            <tr class="<?= $subscription->status === 'ended' ? 'opacity-50' : '' ?>">
                <td>
                    <?= modal_link(route('subscriptions.edit', $subscription), $subscription->name, 'fw-semibold') ?>
                    <?php if ($subscription->status !== 'active'): ?><span class="badge badge-soft-<?= esc($subscription->status_badge) ?>"><?= esc(ucfirst($subscription->status)) ?></span><?php endif ?>
                    <?php if ($without !== 'client'): ?><div class="small"><a class="text-muted" href="<?= route('clients.show', $subscription->client) ?>"><?= esc($subscription->client->name) ?></a></div><?php endif ?>
                    <?php if ($subscription->status === 'active'): ?><div class="text-muted small d-sm-none">Next: <?= nice_date($subscription->next_on) ?></div><?php endif ?>
                </td>
                <td class="text-end text-nowrap"><?= number_format($subscription->price, 2) ?><div class="text-muted small"><?= esc(strtolower($subscription->period_label)) ?></div></td>
                <td class="text-nowrap small d-none d-sm-table-cell"><?= $subscription->status === 'active' ? nice_date($subscription->next_on) : '—' ?></td>
                <td class="text-end">
                    <div class="dropdown">
                        <button type="button" class="btn btn-light btn-sm" data-bs-toggle="dropdown" aria-label="More"><?= icon('three-dots-vertical', '') ?></button>
                        <div class="dropdown-menu dropdown-menu-end">
                            <?php if ($subscription->status === 'active'): ?>
                                <?= post_button(route('subscriptions.invoice', $subscription), 'Make the next invoice now', 'dropdown-item', 'file-earmark-plus') ?>
                                <?= post_button(route('subscriptions.status', $subscription), 'Pause', 'dropdown-item', 'pause', 'PATCH', fields: ['status' => 'paused']) ?>
                            <?php else: ?>
                                <?= post_button(route('subscriptions.status', $subscription), 'Go on', 'dropdown-item', 'play', 'PATCH', fields: ['status' => 'active']) ?>
                            <?php endif ?>
                            <?php if ($subscription->status !== 'ended'): ?>
                                <?= post_button(route('subscriptions.status', $subscription), 'End it', 'dropdown-item text-danger', 'stop', 'PATCH', 'End this service? No more invoices are made for it.', ['status' => 'ended']) ?>
                            <?php endif ?>
                        </div>
                    </div>
                </td>
            </tr>
        <?php endforeach ?>
        </tbody>
    </table>
</div>
