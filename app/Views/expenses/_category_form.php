<div class="row g-3">
    <?= field('text', 'name', 'Name', $category?->name, ['required' => true, 'attributes' => 'maxlength="100" autofocus']) ?>
    <?= field('select', 'is_direct', 'What is it for?', (int) ($category->is_direct ?? 0), ['required' => true, 'options' => [1 => 'For the work you sell', 0 => 'Running the business'], 'hint' => 'Costs of the work you sell are taken off first, so you see what your sales really bring in.']) ?>
</div>
