<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?><?= esc($project->title) ?><?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('projects.index') ?>">Projects</a></li>
    <li class="breadcrumb-item active"><?= esc($project->title) ?></li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?= $this->include('projects/partials/_body') ?>
<?= $this->endSection() ?>
