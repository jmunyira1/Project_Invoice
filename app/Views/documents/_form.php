<?php /* Shared by documents/create page and the create modal */ ?>
<?php $selectedProjectId ??= null; $defaultTemplateId ??= null; ?>
<div class="row g-3">

    <?php /* Project */ ?>
    <div class="col-md-8">
        <label class="form-label">Project <span class="text-danger">*</span></label>
        <select name="project_id" class="form-select<?= invalid('project_id') ?>" required>
            <option value="">— Select project —</option>
            <?php foreach ($projects as $project): ?>
                <option value="<?= esc($project->id) ?>"
                    <?= field_value('project_id', $selectedProjectId) == $project->id ? 'selected' : '' ?>>
                    <?= esc($project->title) ?> (<?= esc($project->client->name) ?>)
                </option>
            <?php endforeach ?>
        </select>
        <?= error_feedback('project_id') ?>
    </div>

    <?php /* Type */ ?>
    <div class="col-md-4">
        <label class="form-label">Document Type <span class="text-danger">*</span></label>
        <select name="type" class="form-select<?= invalid('type') ?>" required>
            <option value="">— Select type —</option>
            <?php foreach (\App\Entities\Document::TYPES as $val => $label): ?>
                <option value="<?= esc($val) ?>" <?= field_value('type') === $val ? 'selected' : '' ?>><?= esc($label) ?></option>
            <?php endforeach ?>
        </select>
        <?= error_feedback('type') ?>
    </div>

    <?php /* Template */ ?>
    <div class="col-md-6">
        <label class="form-label">Template <span class="text-danger">*</span></label>
        <select name="template_id" class="form-select<?= invalid('template_id') ?>" required>
            <?php foreach ($templates as $template): ?>
                <option value="<?= esc($template->id) ?>"
                    <?= field_value('template_id', $defaultTemplateId) == $template->id ? 'selected' : '' ?>>
                    <?= esc($template->name) ?>
                </option>
            <?php endforeach ?>
        </select>
        <?= error_feedback('template_id') ?>
    </div>

    <?php /* Issue date */ ?>
    <div class="col-md-3">
        <label class="form-label">Issue Date <span class="text-danger">*</span></label>
        <input type="date" name="issue_date" class="form-control<?= invalid('issue_date') ?>"
               value="<?= esc(field_value('issue_date', date('Y-m-d'))) ?>" required>
        <?= error_feedback('issue_date') ?>
    </div>

    <?php /* Due date */ ?>
    <div class="col-md-3">
        <label class="form-label">Due Date</label>
        <input type="date" name="due_date" class="form-control<?= invalid('due_date') ?>"
               value="<?= esc(field_value('due_date')) ?>">
        <?= error_feedback('due_date') ?>
    </div>

    <?php /* Notes */ ?>
    <div class="col-12">
        <label class="form-label">Notes</label>
        <textarea name="notes" class="form-control<?= invalid('notes') ?>" rows="3"
                  placeholder="Payment terms, thank you message, special instructions..."><?= esc(field_value('notes')) ?></textarea>
        <?= error_feedback('notes') ?>
    </div>

</div>
<p class="text-muted small mt-2 mb-0">
    <i class="bi bi-info-circle me-1"></i>Deliverables are automatically copied from the selected project.
</p>
