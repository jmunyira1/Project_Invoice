<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>New Project<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('projects.index') ?>">Projects</a></li>
    <li class="breadcrumb-item active">New Project</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row justify-content-center">
    <div class="col-xl-8 col-lg-10">
        <div class="card">
            <div class="card-header pb-0"><h5>Create New Project</h5></div>
            <div class="card-body">
                <form method="POST" action="<?= route('projects.store') ?>">
                    <?= csrf_field() ?>
                    <?= $this->include('projects/_form') ?>
                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">Create Project</button>
                        <a href="<?= route('projects.index') ?>" class="btn btn-light">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
