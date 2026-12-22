<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>New Client<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item">
        <a href="<?= route('clients.index') ?>">Clients</a>
    </li>
    <li class="breadcrumb-item active">New Client</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row justify-content-center">
    <div class="col-xl-7 col-lg-9">
        <div class="card">
            <div class="card-header pb-0">
                <h5>Add New Client</h5>
            </div>
            <div class="card-body">
                <form method="POST" action="<?= route('clients.store') ?>">
                    <?= csrf_field() ?>
                    <?= $this->include('clients/_form') ?>
                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            Save Client
                        </button>
                        <a href="<?= route('clients.index') ?>" class="btn btn-light">
                            Cancel
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
<?= $this->endSection() ?>
