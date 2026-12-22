<?php /* Shared by create/edit pages and the create/edit modal */ ?>
<?php $project ??= null; $selectedClientId ??= null; ?>
<div class="row g-3">

    <div class="col-md-8">
        <label class="form-label" for="title">Project Title <span class="text-danger">*</span></label>
        <input type="text"
               id="title"
               name="title"
               class="form-control<?= invalid('title') ?>"
               value="<?= esc(field_value('title', $project?->title ?? '')) ?>"
               placeholder="e.g. Brand Identity Design"
               required autofocus>
        <?= error_feedback('title') ?>
    </div>

    <div class="col-md-4">
        <label class="form-label" for="status">Status</label>
        <select id="status" name="status"
                class="form-select<?= invalid('status') ?>">
            <?php foreach (\App\Entities\Project::STATUSES as $s): ?>
                <option value="<?= esc($s) ?>"
                    <?= field_value('status', $project?->status ?? 'draft') === $s ? 'selected' : '' ?>>
                    <?= esc(ucfirst($s)) ?>
                </option>
            <?php endforeach ?>
        </select>
        <?= error_feedback('status') ?>
    </div>

    <div class="col-md-8">
        <label class="form-label" for="client_id">Client <span class="text-danger">*</span></label>
        <select id="client_id" name="client_id"
                class="form-select<?= invalid('client_id') ?>" required>
            <option value="">— Select client —</option>
            <?php foreach ($clients as $client): ?>
                <option value="<?= esc($client->id) ?>"
                    <?= field_value('client_id', $project?->client_id ?? $selectedClientId ?? '') == $client->id ? 'selected' : '' ?>>
                    <?= esc($client->name) ?>
                </option>
            <?php endforeach ?>
        </select>
        <?= error_feedback('client_id') ?>
    </div>

    <div class="col-md-4">
        <label class="form-label" for="due_date">Due Date</label>
        <input type="date"
               id="due_date"
               name="due_date"
               class="form-control<?= invalid('due_date') ?>"
               value="<?= esc(field_value('due_date', $project?->due_date?->format('Y-m-d') ?? '')) ?>">
        <?= error_feedback('due_date') ?>
    </div>

    <div class="col-md-4">
        <label class="form-label" for="value">
            Project Value
            <i class="bi bi-info-circle text-muted" data-bs-toggle="tooltip"
               title="Optional agreed/contract value. Leave blank to use the sum of deliverables."></i>
        </label>
        <div class="input-group">
            <span class="input-group-text"><?= esc(current_org()->currency) ?></span>
            <input type="number"
                   id="value"
                   name="value"
                   class="form-control<?= invalid('value') ?>"
                   value="<?= esc(field_value('value', $project?->value ?? '')) ?>"
                   min="0" step="0.01"
                   placeholder="e.g. 150000">
            <?= error_feedback('value') ?>
        </div>
    </div>

    <div class="col-12">
        <label class="form-label" for="description">Description</label>
        <textarea id="description"
                  name="description"
                  class="form-control<?= invalid('description') ?>"
                  rows="4"
                  placeholder="Scope of work, notes, context..."><?= esc(field_value('description', $project?->description ?? '')) ?></textarea>
        <?= error_feedback('description') ?>
    </div>

</div>
