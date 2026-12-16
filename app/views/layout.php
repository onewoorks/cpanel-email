<?php /** @var string $title @var string $appName @var ?array $user @var array $flashes @var string $content */ ?>
<!doctype html>
<html lang="ms">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> · <?= e($appName) ?></title>
    <link rel="stylesheet" href="assets/style.css">
    <link rel="stylesheet" href="assets/vendor/sweetalert2.min.css">
    <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
    <script src="assets/vendor/sweetalert2.all.min.js" defer></script>
    <script src="assets/app.js" defer></script>
</head>
<body>
<?php if ($user): ?>
    <header class="topbar">
        <div class="topbar-inner">
            <div class="brand"><?= e($appName) ?> <span class="muted">· <?= e($user['domain']) ?></span></div>
            <div class="topbar-right">
                <span class="muted"><?= e($user['name']) ?></span>
                <form method="post" action="?r=logout" class="inline">
                    <?= Csrf::field() ?>
                    <button class="btn btn-ghost btn-sm">Log keluar</button>
                </form>
            </div>
        </div>
    </header>
<?php endif; ?>

<main class="container">
    <?php /* Flash messages are shown as SweetAlert popups by assets/app.js.
             JSON goes in a data attribute (no inline script, CSP-safe). */ ?>
    <div id="flash-data" hidden data-flashes="<?= e(json_encode($flashes, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)) ?>"></div>
    <noscript>
        <?php foreach ($flashes as $f): ?>
            <div class="flash flash-<?= e($f['type']) ?>" role="status"><?= e($f['message']) ?></div>
        <?php endforeach; ?>
    </noscript>

    <?= $content ?>
</main>
</body>
</html>
