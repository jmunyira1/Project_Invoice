<?php /* A form as a page of its own: see BaseController::form() */ ?>
<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= esc($form['title']) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active"><?= esc($form['title']) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row justify-content-center">
    <div class="col-xl-8 col-lg-10">
        <form class="card" method="POST" action="<?= esc($form['action']) ?>" <?php if ($form['files']): ?>enctype="multipart/form-data"<?php endif ?>>
            <div class="card-body">
                <?= csrf_field() ?>
                <?php if ($form['method'] !== 'POST'): ?><input type="hidden" name="_method" value="<?= esc($form['method']) ?>"><?php endif ?>
                <?= $this->include($fields) ?>
            </div>
            <div class="card-footer d-flex gap-2">
                <button type="submit" class="btn btn-<?= $form['danger'] ? 'danger' : 'primary' ?>"><?= esc($form['submit']) ?></button>
                <a href="<?= esc(back_url(route('dashboard'))) ?>" class="btn btn-light">Back</a>
            </div>
        </form>
    </div>
</div>
<?= $this->endSection() ?>
