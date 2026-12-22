<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Not allowed</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; font-family: system-ui, sans-serif; background: Canvas; color: CanvasText; }
        main { max-width: 28rem; padding: 2rem; text-align: center; }
        h1 { font-size: 1.4rem; margin: 0 0 .5rem; }
        p { opacity: .75; line-height: 1.5; }
        a, button { font: inherit; color: #0d6efd; background: none; border: 0; padding: 0; cursor: pointer; text-decoration: underline; }
        form { display: inline; }
    </style>
</head>
<body>
<main>
    <h1>You can't open this page</h1>
    <p><?= esc($message) ?></p>
    <p>
        <a href="<?= base_url() ?>">Go to the start page</a>
        <?php if (auth()->loggedIn()): ?>
            &nbsp;·&nbsp;
            <form method="POST" action="<?= url_to('logout') ?>">
                <?= csrf_field() ?>
                <button type="submit">Log out</button>
            </form>
        <?php endif ?>
    </p>
</main>
</body>
</html>
