<?php /* The fields of a project: $project, or null for a new one */ ?>
<div class="row g-3">
    <?= field('text', 'title', 'Title', $project?->title, ['required' => true, 'col' => 'col-md-8', 'placeholder' => 'e.g. New website', 'attributes' => 'maxlength="255" autofocus']) ?>
    <?= field('select', 'status', 'Status', $project->status ?? 'draft', ['required' => true, 'col' => 'col-md-4', 'options' => array_combine(\App\Entities\Project::STATUSES, array_map(ucfirst(...), \App\Entities\Project::STATUSES))]) ?>
    <?= field('select', 'client_id', 'Client', $clientId, ['required' => true, 'col' => 'col-md-8', 'options' => $clients, 'empty' => 'Choose …']) ?>
    <?= field('date', 'due_date', 'Due date', $project?->due_date, ['col' => 'col-md-4']) ?>
    <?= field('money', 'value', 'Agreed price', $project?->value, ['attributes' => 'min="0"', 'hint' => 'Leave it empty to add up the deliverables.']) ?>
    <?= field('textarea', 'description', 'Description', $project?->description, ['col' => 'col-12', 'placeholder' => 'What you will do, and notes']) ?>
</div>
