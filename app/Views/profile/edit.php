<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Profile<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Profile</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<div class="row justify-content-center">
    <div class="col-lg-8">

        <?php /* Name and email */ ?>
        <div class="card mb-4">
            <div class="card-body p-4">
                <h5 class="mb-1">Profile Information</h5>
                <p class="text-muted small">Update your account's name and email address.</p>

                <form method="POST" action="<?= route('profile.update') ?>">
                    <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                    <div class="mb-3">
                        <label class="form-label" for="name">Name</label>
                        <input id="name" name="name" type="text" class="form-control<?= invalid('name') ?>"
                               value="<?= esc(field_value('name', $user->name)) ?>" required autocomplete="name">
                        <?= error_feedback('name') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="email">Email</label>
                        <input id="email" name="email" type="email" class="form-control<?= invalid('email') ?>"
                               value="<?= esc(field_value('email', $user->email)) ?>" required autocomplete="username">
                        <?= error_feedback('email') ?>
                    </div>
                    <button type="submit" class="btn btn-primary">Save</button>
                </form>
            </div>
        </div>

        <?php /* Password */ ?>
        <div class="card mb-4" id="password">
            <div class="card-body p-4">
                <h5 class="mb-1"><?= $askForPassword ? 'Update Password' : 'Set a New Password' ?></h5>
                <p class="text-muted small">Use a long, random password to keep your account secure.</p>

                <form method="POST" action="<?= route('password.update') ?>">
                    <?= csrf_field() ?> <input type="hidden" name="_method" value="PUT">
                    <?php if ($askForPassword): ?>
                        <div class="mb-3">
                            <label class="form-label" for="current_password">Current Password</label>
                            <input id="current_password" name="current_password" type="password"
                                   class="form-control<?= invalid('current_password') ?>" required autocomplete="current-password">
                            <?= error_feedback('current_password') ?>
                        </div>
                    <?php endif ?>
                    <div class="mb-3">
                        <label class="form-label" for="new_password">New Password</label>
                        <input id="new_password" name="password" type="password"
                               class="form-control<?= invalid('password') ?>" required autocomplete="new-password">
                        <?= error_feedback('password') ?>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="password_confirmation">Confirm Password</label>
                        <input id="password_confirmation" name="password_confirmation" type="password"
                               class="form-control<?= invalid('password_confirmation') ?>" required autocomplete="new-password">
                        <?= error_feedback('password_confirmation') ?>
                    </div>
                    <button type="submit" class="btn btn-primary">Save</button>
                </form>
            </div>
        </div>

        <?php /* Delete account */ ?>
        <div class="card mb-4 border-danger-subtle">
            <div class="card-body p-4">
                <h5 class="mb-1 text-danger">Delete Account</h5>
                <p class="text-muted small">
                    This permanently deletes your account and your access. Your organisation's clients, projects and
                    documents are not deleted.
                </p>
                <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#confirmUserDeletion">
                    Delete Account
                </button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="confirmUserDeletion" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST" action="<?= route('profile.destroy') ?>">
                <?= csrf_field() ?> <input type="hidden" name="_method" value="DELETE">
                <div class="modal-header">
                    <h5 class="modal-title">Are you sure you want to delete your account?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p class="text-muted small">This cannot be undone. Enter your password to confirm.</p>
                    <label class="form-label" for="delete_password">Password</label>
                    <input id="delete_password" name="delete_password" type="password"
                           class="form-control<?= invalid('delete_password') ?>" required autocomplete="current-password">
                    <?= error_feedback('delete_password') ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Delete Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php if (field_error('delete_password')): ?>
    <script>
        document.addEventListener('DOMContentLoaded', () =>
            new bootstrap.Modal(document.getElementById('confirmUserDeletion')).show());
    </script>
<?php endif ?>
<?= $this->endSection() ?>
