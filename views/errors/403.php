<?php $standalone = !isset($pageTitle); ?>
<?php if ($standalone): ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>"><title>Access denied</title></head><body class="setup-body"><?php endif; ?>
<main class="empty-state access-denied">
    <div class="empty-icon">403</div>
    <h1>Access restricted</h1>
    <p>Your current role does not have permission to open this workspace.</p>
    <a class="btn btn-primary" href="<?= e(page_url('dashboard')) ?>">Return to overview</a>
</main>
<?php if ($standalone): ?></body></html><?php endif; ?>

