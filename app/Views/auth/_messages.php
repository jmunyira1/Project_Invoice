<?php /* Messages that Shield leaves for the next page */ ?>
<?php if (session('error')): ?>
    <div class="alert alert-danger small py-2" role="alert"><?= esc(session('error')) ?></div>
<?php endif ?>
<?php if (session('message')): ?>
    <div class="alert alert-success small py-2" role="alert"><?= esc(session('message')) ?></div>
<?php endif ?>
