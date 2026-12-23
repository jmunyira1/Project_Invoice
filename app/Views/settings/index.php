<?= $this->extend('layouts/app') ?>

<?= $this->section('title') ?>Settings<?= $this->endSection() ?>
<?= $this->section('breadcrumb') ?>
    <li class="breadcrumb-item active">Settings</li>
<?= $this->endSection() ?>

<?= $this->section('content') ?>
<?php /* Tab nav */ ?>
<ul class="nav nav-tabs border-tab mb-4" id="settingsTabs" role="tablist">
    <?php if ($user->isOwner()): ?>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'organisation' ? 'active' : '' ?>"
           href="?tab=organisation">
            <i class="bi bi-briefcase me-1"></i>
            Organisation
        </a>
    </li>
    <?php endif ?>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'team' ? 'active' : '' ?>"
           href="?tab=team">
            <i class="bi bi-people me-1"></i>
            Team
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'account' ? 'active' : '' ?>"
           href="?tab=account">
            <i class="bi bi-person me-1"></i>
            My Account
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?= $tab === 'password' ? 'active' : '' ?>"
           href="?tab=password">
            <i class="bi bi-lock me-1"></i>
            Password
        </a>
    </li>
</ul>

<?php /* ── TAB: Organisation ─────────────────────────────────── */ ?>
<?php if ($tab === 'organisation'): ?>

    <div class="row">
        <?php /* Logo card */ ?>
        <div class="col-xl-4 col-lg-5">
            <div class="card">
                <div class="card-body text-center">
                    <h6 class="mb-4">Organisation Logo</h6>

                    <?php /* Logo display */ ?>
                    <div class="mb-3">
                        <?php if ($org->logo_path): ?>
                            <img src="<?= upload_url($org->logo_path) ?>"
                                 alt="<?= esc($org->name) ?>"
                                 class="img-fluid rounded mb-2"
                                 style="max-height:100px;max-width:200px;object-fit:contain;">
                        <?php else: ?>
                            <div
                                class="rounded bg-light d-flex align-items-center justify-content-center mx-auto mb-2"
                                style="width:100px;height:100px;">
                                <i class="bi bi-image text-muted" style="font-size:36px"></i>
                            </div>
                        <?php endif ?>
                        <p class="text-muted small">
                            <?= $org->logo_path ? 'Current logo' : 'No logo uploaded' ?>
                        </p>
                    </div>

                    <?php /* Upload form */ ?>
                    <form method="POST"
                          action="<?= route('settings.logo.upload') ?>"
                          enctype="multipart/form-data">
                        <?= csrf_field() ?>
                        <div class="mb-3">
                            <input type="file"
                                   name="logo"
                                   id="logo"
                                   accept="image/png,image/jpeg"
                                   class="form-control form-control-sm<?= invalid('logo') ?>">
                            <?= error_feedback('logo') ?>
                            <small class="text-muted">PNG or JPG · max 2MB</small>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100">
                            Upload Logo
                        </button>
                    </form>

                    <?php if ($org->logo_path): ?>
                        <form method="POST"
                              action="<?= route('settings.logo.remove') ?>"
                              class="mt-2"
                              onsubmit="return confirm('Remove the logo?')">
                            <?= csrf_field() ?> <input type="hidden" name="_method" value="DELETE">
                            <button type="submit" class="btn btn-light btn-sm w-100 text-danger">
                                Remove Logo
                            </button>
                        </form>
                    <?php endif ?>
                </div>
            </div>
        </div>

        <?php /* Organisation profile form */ ?>
        <div class="col-xl-8 col-lg-7">
            <div class="card">
                <div class="card-header pb-0">
                    <h5>Organisation Details</h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="<?= route('settings.organisation.update') ?>">
                        <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                        <div class="row g-3">

                            <div class="col-md-8">
                                <label class="form-label">Organisation Name <span
                                        class="text-danger">*</span></label>
                                <input type="text"
                                       name="name"
                                       class="form-control<?= invalid('name') ?>"
                                       value="<?= esc(field_value('name', $org->name)) ?>"
                                       required>
                                <?= error_feedback('name') ?>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Currency <span class="text-danger">*</span></label>
                                <select name="currency"
                                        class="form-select<?= invalid('currency') ?>">
                                    <?php foreach (['KES' => 'KES — Kenyan Shilling', 'USD' => 'USD — US Dollar', 'GBP' => 'GBP — British Pound', 'EUR' => 'EUR — Euro', 'ZAR' => 'ZAR — South African Rand', 'UGX' => 'UGX — Ugandan Shilling', 'TZS' => 'TZS — Tanzanian Shilling'] as $code => $label): ?>
                                        <option
                                            value="<?= esc($code) ?>" <?= field_value('currency', $org->currency) === $code ? 'selected' : '' ?>>
                                            <?= esc($label) ?>
                                        </option>
                                    <?php endforeach ?>
                                </select>
                                <?= error_feedback('currency') ?>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email"
                                       name="email"
                                       class="form-control<?= invalid('email') ?>"
                                       value="<?= esc(field_value('email', $org->email)) ?>"
                                       required>
                                <?= error_feedback('email') ?>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Phone</label>
                                <input type="text"
                                       name="phone"
                                       class="form-control<?= invalid('phone') ?>"
                                       value="<?= esc(field_value('phone', $org->phone)) ?>"
                                       placeholder="+254 7XX XXX XXX">
                                <?= error_feedback('phone') ?>
                            </div>

                            <div class="col-12">
                                <label class="form-label">Address</label>
                                <textarea name="address"
                                          rows="3"
                                          class="form-control<?= invalid('address') ?>"
                                          placeholder="Street, City, Country"><?= esc(field_value('address', $org->address)) ?></textarea>
                                <?= error_feedback('address') ?>
                            </div>

                            <?php /* ── Quotes and invoices ───────────────────── */ ?>
                            <div class="col-12">
                                <hr class="my-1">
                                <h6 class="mb-0"><i class="bi bi-file-earmark-text me-2"></i>Quotes &amp; Invoices</h6>
                                <small class="text-muted">For new ones. You can still change each one before you send it.</small>
                            </div>
                            <?= field('number', 'invoice_due_days', 'Days a client has to pay', $org->invoice_due_days, ['required' => true, 'attributes' => 'min="0" max="365"', 'hint' => '0 means: due on the day of the invoice.']) ?>
                            <?= field('number', 'quote_valid_days', 'Days a quote is valid', $org->quote_valid_days, ['required' => true, 'attributes' => 'min="0" max="365"']) ?>
                            <?= field('textarea', 'invoice_notes', 'Text on every invoice', $org->invoice_notes, ['col' => 'col-12', 'rows' => 2, 'placeholder' => 'For example your terms, or a thank-you.']) ?>
                            <div class="col-12">
                                <small class="text-muted">How clients can pay you (paybill, till or bank account) is filled in for each account:
                                    <a href="<?= route('accounts.index') ?>">Accounts</a>, then Edit.</small>
                            </div>

                            <?php /* ── Tax / VAT ─────────────────────────────── */ ?>
                            <div class="col-12">
                                <hr class="my-1">
                                <h6 class="mb-0"><i class="bi bi-receipt me-2"></i>Tax &amp; VAT</h6>
                                <small class="text-muted">Kenya: KRA PIN and 16% VAT on tax invoices.</small>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">KRA PIN</label>
                                <input type="text"
                                       name="kra_pin"
                                       class="form-control text-uppercase<?= invalid('kra_pin') ?>"
                                       value="<?= esc(field_value('kra_pin', $org->kra_pin)) ?>"
                                       placeholder="e.g. P051234567X">
                                <?= error_feedback('kra_pin') ?>
                                <small class="text-muted">Shown on every document.</small>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Default VAT Rate (%)</label>
                                <input type="number" step="0.01" min="0" max="100"
                                       name="default_tax_rate"
                                       class="form-control<?= invalid('default_tax_rate') ?>"
                                       value="<?= esc(field_value('default_tax_rate', $org->default_tax_rate)) ?>">
                                <?= error_feedback('default_tax_rate') ?>
                                <small class="text-muted">Kenya standard rate is 16%.</small>
                            </div>

                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch"
                                           id="vat_registered" name="vat_registered" value="1"
                                           <?= field_value('vat_registered', $org->vat_registered) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="vat_registered">
                                        We are VAT registered — charge VAT on documents
                                    </label>
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" role="switch"
                                           id="etims_enabled" name="etims_enabled" value="1"
                                           <?= field_value('etims_enabled', $org->etims_enabled) ? 'checked' : '' ?>>
                                    <label class="form-check-label" for="etims_enabled">
                                        We use KRA eTIMS — remind us to add the eTIMS number to each invoice
                                    </label>
                                </div>
                                <div class="alert alert-warning py-2 px-3 mt-2 mb-0 small">
                                    <i class="bi bi-exclamation-triangle me-1"></i>
                                    Leave this <strong>off</strong> until you are registered for eTIMS and make your invoices there too.
                                    This app does not send anything to KRA: you add the number that eTIMS gives you to the invoice here.
                                    When this is on, invoices with VAT are titled “Tax Invoice”.
                                </div>
                            </div>

                            <div class="col-12">
                                <button type="submit" class="btn btn-primary">
                                    Save Organisation Details
                                </button>
                            </div>

                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

<?php endif ?>

<?php /* ── TAB: Team ─────────────────────────────────────────── */ ?>
<?php if ($tab === 'team'): ?>

    <div class="row">
        <div class="col-xl-8">

            <?php /* Current members */ ?>
            <div class="card mb-4">
                <div class="card-header pb-0">
                    <h5>Team Members</h5>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead class="table-light">
                            <tr>
                                <th>Member</th>
                                <th>Role</th>
                                <th>Joined</th>
                                <?php if ($user->isOwner()): ?>
                                    <th class="text-end">Actions</th>
                                <?php endif ?>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($members as $member): ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div
                                                class="rounded-circle bg-primary text-white d-flex align-items-center justify-content-center flex-shrink-0"
                                                style="width:34px;height:34px;font-size:12px;font-weight:600;">
                                                <?= esc($member->initials) ?>
                                            </div>
                                            <div>
                                                <span class="fw-semibold d-block"><?= esc($member->name) ?></span>
                                                <small class="text-muted"><?= esc($member->email) ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <?php if ($user->isOwner() && $member->id !== $user->id): ?>
                                            <form method="POST"
                                                  action="<?= route('settings.team.role', $member) ?>">
                                                <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                                                <select name="role"
                                                        class="form-select form-select-sm"
                                                        style="width:auto"
                                                        onchange="this.form.submit()">
                                                    <option
                                                        value="member" <?= $member->role === 'member' ? 'selected' : '' ?>>
                                                        Member
                                                    </option>
                                                    <option
                                                        value="owner" <?= $member->role === 'owner'  ? 'selected' : '' ?>>
                                                        Owner
                                                    </option>
                                                </select>
                                            </form>
                                        <?php else: ?>
                                            <span
                                                class="badge badge-soft-<?= $member->role === 'owner' ? 'primary' : 'secondary' ?> text-capitalize">
                                            <?= esc($member->role) ?>
                                        </span>
                                            <?php if ($member->id === $user->id): ?>
                                                <small class="text-muted ms-1">(you)</small>
                                            <?php endif ?>
                                        <?php endif ?>
                                    </td>
                                    <td class="text-muted small">
                                        <?= esc($member->created_at->format('d M Y')) ?>
                                    </td>
                                    <?php if ($user->isOwner()): ?>
                                        <td class="text-end">
                                            <?php if ($member->id !== $user->id): ?>
                                                <form method="POST"
                                                      action="<?= route('settings.team.remove', $member) ?>"
                                                      onsubmit="return confirm('Remove <?= esc(addslashes($member->name)) ?> from the team?')">
                                                    <?= csrf_field() ?> <input type="hidden" name="_method" value="DELETE">
                                                    <button type="submit" class="btn btn-light btn-sm text-danger">
                                                        <i class="bi bi-person-x"></i>
                                                    </button>
                                                </form>
                                            <?php endif ?>
                                        </td>
                                    <?php endif ?>
                                </tr>
                            <?php endforeach ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

        </div>

        <?php /* Add member */ ?>
        <?php if ($user->isOwner()): ?>
            <div class="col-xl-4">
                <div class="card">
                    <div class="card-header pb-0">
                        <h5>Add Team Member</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="<?= route('settings.team.invite') ?>">
                            <?= csrf_field() ?>
                            <div class="mb-3">
                                <label class="form-label">Name <span class="text-danger">*</span></label>
                                <input type="text"
                                       name="name"
                                       class="form-control<?= invalid('name') ?>"
                                       value="<?= esc(field_value('name')) ?>"
                                       placeholder="Full name"
                                       required>
                                <?= error_feedback('name') ?>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email"
                                       name="email"
                                       class="form-control<?= invalid('email') ?>"
                                       value="<?= esc(field_value('email')) ?>"
                                       placeholder="email@example.com"
                                       required>
                                <?= error_feedback('email') ?>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Role <span class="text-danger">*</span></label>
                                <select name="role"
                                        class="form-select<?= invalid('role') ?>">
                                    <option value="member" selected>Member</option>
                                    <option value="owner">Owner</option>
                                </select>
                                <?= error_feedback('role') ?>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Temporary Password <span
                                        class="text-danger">*</span></label>
                                <input type="password"
                                       name="password"
                                       class="form-control<?= invalid('password') ?>"
                                       placeholder="Min 8 characters"
                                       required>
                                <small class="text-muted">They can change this after logging in.</small>
                                <?= error_feedback('password') ?>
                            </div>

                            <button type="submit" class="btn btn-primary w-100">
                                Add Member
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        <?php endif ?>
    </div>

<?php endif ?>

<?php /* ── TAB: My Account ───────────────────────────────────── */ ?>
<?php if ($tab === 'account'): ?>

    <div class="row justify-content-center">
        <div class="col-xl-6 col-lg-8">
            <div class="card">
                <div class="card-header pb-0"><h5>My Profile</h5></div>
                <div class="card-body">
                    <form method="POST" action="<?= route('settings.profile.update') ?>">
                        <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                        <div class="mb-3">
                            <label class="form-label">Full Name <span class="text-danger">*</span></label>
                            <input type="text"
                                   name="name"
                                   class="form-control<?= invalid('name') ?>"
                                   value="<?= esc(field_value('name', $user->name)) ?>"
                                   required>
                            <?= error_feedback('name') ?>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Email <span class="text-danger">*</span></label>
                            <input type="email"
                                   name="email"
                                   class="form-control<?= invalid('email') ?>"
                                   value="<?= esc(field_value('email', $user->email)) ?>"
                                   required>
                            <?= error_feedback('email') ?>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            Update Profile
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

<?php endif ?>

<?php /* ── TAB: Password ─────────────────────────────────────── */ ?>
<?php if ($tab === 'password'): ?>

    <div class="row justify-content-center">
        <div class="col-xl-6 col-lg-8">
            <div class="card">
                <div class="card-header pb-0"><h5>Change Password</h5></div>
                <div class="card-body">
                    <form method="POST" action="<?= route('settings.password.update') ?>">
                        <?= csrf_field() ?> <input type="hidden" name="_method" value="PATCH">
                        <?php if ($askForPassword): ?>
                        <div class="mb-3">
                            <label class="form-label">Current Password <span class="text-danger">*</span></label>
                            <input type="password"
                                   name="current_password"
                                   class="form-control<?= invalid('current_password') ?>"
                                   required>
                            <?= error_feedback('current_password') ?>
                        </div>
                        <?php endif ?>
                        <div class="mb-3">
                            <label class="form-label">New Password <span class="text-danger">*</span></label>
                            <input type="password"
                                   name="password"
                                   class="form-control<?= invalid('password') ?>"
                                   placeholder="Min 8 characters"
                                   required>
                            <?= error_feedback('password') ?>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">Confirm New Password <span
                                    class="text-danger">*</span></label>
                            <input type="password"
                                   name="password_confirmation"
                                   class="form-control<?= invalid('password_confirmation') ?>"
                                   required>
                            <?= error_feedback('password_confirmation') ?>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            Change Password
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

<?php endif ?>
<?= $this->endSection() ?>
