<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Edit Project<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item"><a href="<?= route('projects.index') ?>">Projects</a></li>
    <li class="breadcrumb-item"><a href="<?= route('projects.show', $project) ?>"><?= esc($project->title) ?></a></li>
    <li class="breadcrumb-item active">Edit</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row justify-content-center">
    <div class="col-xl-8 col-lg-10">
        <div class="card">
            <div class="card-header pb-0"><h5>Edit Project</h5></div>
            <div class="card-body">
                <form method="POST" action="<?= route('projects.update', $project) ?>">
                    <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                    <?= $this->include('projects/_form') ?>
                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                        <a href="<?= route('projects.show', $project) ?>" class="btn btn-light">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
