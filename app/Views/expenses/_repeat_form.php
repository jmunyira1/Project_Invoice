<div class="row g-3">
    <?= field('text', 'title', 'What it is for', $repeat->title, ['required' => true, 'col' => 'col-12', 'attributes' => 'maxlength="255"']) ?>
    <?= field('select', 'category_id', 'Category', $repeat->category_id, ['required' => true, 'options' => $categories]) ?>
    <?= field('money', 'amount', 'Amount', $repeat->amount, ['required' => true, 'attributes' => 'min="0.01"']) ?>
    <?php if ($repeat->foreign_amount): ?>
        <?= field('number', 'foreign_amount', "Price in {$repeat->foreign_currency}", $repeat->foreign_amount) ?>
    <?php endif ?>
    <?= field('select', 'period', 'How often', $repeat->period, ['required' => true, 'options' => \App\Libraries\RepeatPeriod::LABELS]) ?>
    <?= field('date', 'next_on', 'Next date', $repeat->next_on, ['required' => true]) ?>
</div>
